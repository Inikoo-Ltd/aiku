package io.aiku.droid.data.live

import io.aiku.droid.data.api.ChannelSignUp
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.RealtimeApi
import io.aiku.droid.data.session.SessionRepository
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.CoroutineStart
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.emptyFlow
import kotlinx.coroutines.flow.filter
import kotlinx.coroutines.flow.flow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObjectBuilder
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.intOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonObject
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.Response
import okhttp3.WebSocket
import okhttp3.WebSocketListener

data class LiveEvent(val channel: String, val event: String, val data: String)

interface LiveChannels {
    val isConnected: StateFlow<Boolean>

    fun events(channel: String): Flow<LiveEvent>
}

object NoLiveChannels : LiveChannels {
    override val isConnected: StateFlow<Boolean> = MutableStateFlow(false)

    override fun events(channel: String): Flow<LiveEvent> = emptyFlow()
}

object LiveChannelNames {
    fun personal(userId: Long): String = "private-grp.personal.$userId"

    fun slackDirects(userId: Long): String = "private-grp.slack-direct.$userId"

    fun private(name: String): String = "private-$name"

    fun record(type: String, id: Long): String = "private-grp.mobile.$type.$id"

    fun dispatchingBacklog(organisationId: Long): String = "private-grp.org.$organisationId.dispatching-backlog"

    fun stock(organisationSlug: String): String = "private-grp.$organisationSlug.stock_movement"
}

object LiveEventNames {
    const val RECORD_CHANGED = "record-changed"
    const val PERMISSIONS_CHANGED = "permissions-changed"
    const val PERSONAL_NOTIFICATION = "personal-notification"
    const val TASK_BADGES = "task-badges-update"
    const val TICKET_BADGES = "ticket-badges-update"
    const val STAFF_MESSAGE = "staff-message"
    const val DISPATCHING_BACKLOG = "dispatching-backlog-changed"
    const val STOCK_CHANGED = "stock_update"
    const val MISSED = "aiku-live-missed"
}

/**
 * The Pusher protocol (version 7) over OkHttp's WebSocket while the app is in the foreground: private
 * channels are signed by the mobile API, a channel is subscribed while someone collects its events, and
 * a dropped connection, a silent one and a channel that could not be signed come back with a growing
 * pause. An event is only a hint to reload; a channel that was not listened to for a while gets a
 * [LiveEventNames.MISSED] event once it is listened to again.
 */
class LiveUpdates(
    private val client: OkHttpClient,
    private val api: RealtimeApi,
    private val sessions: SessionRepository,
    private val scope: CoroutineScope,
    private val clientName: String,
    private val clientVersion: String,
) : LiveChannels {

    private val json = Json { ignoreUnknownKeys = true }
    private val lock = Any()
    private val wanted = mutableMapOf<String, Int>()
    private val missed = mutableSetOf<String>()
    private val signUps = mutableMapOf<String, Job>()
    private val failedSignUps = mutableMapOf<String, Int>()
    private val incoming = MutableSharedFlow<LiveEvent>(extraBufferCapacity = EVENT_BUFFER)
    private val connected = MutableStateFlow(false)
    override val isConnected: StateFlow<Boolean> = connected.asStateFlow()

    private var socket: WebSocket? = null
    private var socketId: String? = null
    private var isForeground = false
    private var connectJob: Job? = null
    private var pingJob: Job? = null
    private var reconnectJob: Job? = null
    private var attempt = 0
    private var framesReceived = 0L

    fun start() {
        scope.launch {
            sessions.session.collect { session ->
                if (session == null) {
                    disconnect()
                } else {
                    connect()
                }
            }
        }
    }

    fun onForeground() {
        isForeground = true
        connect()
    }

    fun onBackground() {
        isForeground = false
        disconnect()
    }

    override fun events(channel: String): Flow<LiveEvent> = flow {
        retain(channel)
        try {
            incoming.filter { it.channel == channel }.collect { emit(it) }
        } finally {
            release(channel)
        }
    }

    private fun retain(channel: String) {
        val isFirst = synchronized(lock) {
            val count = (wanted[channel] ?: 0) + 1
            wanted[channel] = count
            if (count == 1 && socketId == null) {
                missed += channel
            }
            count == 1
        }
        if (isFirst) {
            subscribe(channel)
        }
    }

    private fun release(channel: String) {
        val isLast = synchronized(lock) {
            val count = (wanted[channel] ?: 0) - 1
            if (count <= 0) {
                wanted.remove(channel)
                missed.remove(channel)
                failedSignUps.remove(channel)
                signUps.remove(channel)?.cancel()
            } else {
                wanted[channel] = count
            }
            count <= 0
        }
        if (isLast) {
            socket?.send(message(UNSUBSCRIBE) { put(CHANNEL, channel) })
        }
    }

    private fun connect() {
        val token = sessions.session.value?.token ?: return
        if (!isForeground || socket != null || connectJob?.isActive == true) {
            return
        }
        reconnectJob?.cancel()
        connectJob = scope.launch {
            val server = when (val result = api.realtimeServer(token)) {
                is GoodsOutResult.Loaded -> result.value ?: return@launch
                GoodsOutResult.SessionExpired -> return@launch
                else -> {
                    scheduleReconnect()
                    return@launch
                }
            }
            val request = Request.Builder().url(server.socketUrl(clientName, clientVersion)).build()
            socket = client.newWebSocket(request, Listener())
        }
    }

    private fun disconnect() {
        connectJob?.cancel()
        reconnectJob?.cancel()
        pingJob?.cancel()
        socket?.close(NORMAL_CLOSURE, null)
        clearSocket()
    }

    private fun clearSocket() {
        socket = null
        socketId = null
        synchronized(lock) {
            missed += wanted.keys
            failedSignUps.clear()
            signUps.values.forEach { it.cancel() }
            signUps.clear()
        }
        connected.value = false
    }

    private fun scheduleReconnect() {
        if (!isForeground || sessions.session.value == null) {
            return
        }
        val pause = pauseAfter(attempt)
        attempt++
        reconnectJob?.cancel()
        reconnectJob = scope.launch {
            delay(pause)
            connect()
        }
    }

    private fun pauseAfter(failures: Int): Long = (FIRST_PAUSE_MILLIS shl failures.coerceAtMost(MAX_DOUBLINGS)).coerceAtMost(MAX_PAUSE_MILLIS)

    private fun subscribe(channel: String, pause: Long = 0L) {
        val id = socketId ?: return
        val signUp = scope.launch(start = CoroutineStart.LAZY) {
            delay(pause)
            val token = sessions.session.value?.token ?: return@launch
            val answer = api.authorizeChannel(token, id, channel)
            if (socketId != id || !isWanted(channel)) {
                return@launch
            }
            when (answer) {
                is ChannelSignUp.Signed -> socket?.send(
                    message(SUBSCRIBE) {
                        put(AUTH, answer.auth)
                        put(CHANNEL, channel)
                    },
                )
                ChannelSignUp.Refused -> Unit
                ChannelSignUp.Failed -> signUpFailed(channel)
            }
        }
        synchronized(lock) { signUps.put(channel, signUp) }?.cancel()
        signUp.start()
    }

    private fun signUpFailed(channel: String) {
        val failures = synchronized(lock) {
            if (channel !in wanted) {
                return
            }
            missed += channel
            val before = failedSignUps[channel] ?: 0
            failedSignUps[channel] = before + 1
            before
        }
        subscribe(channel, pause = pauseAfter(failures))
    }

    private fun signedUp(channel: String) {
        val hasMissed = synchronized(lock) {
            failedSignUps.remove(channel)
            missed.remove(channel)
        }
        if (hasMissed) {
            incoming.tryEmit(LiveEvent(channel = channel, event = LiveEventNames.MISSED, data = ""))
        }
    }

    private fun isWanted(channel: String): Boolean = synchronized(lock) { channel in wanted }

    private fun established(data: String) {
        val payload = runCatching { json.parseToJsonElement(data).jsonObject }.getOrNull() ?: return
        socketId = payload[SOCKET_ID]?.jsonPrimitive?.contentOrNull ?: return
        val activitySeconds = payload[ACTIVITY_TIMEOUT]?.jsonPrimitive?.intOrNull ?: DEFAULT_ACTIVITY_SECONDS
        attempt = 0
        connected.value = true
        synchronized(lock) { wanted.keys.toList() }.forEach { subscribe(it) }
        pingJob?.cancel()
        pingJob = scope.launch {
            while (isActive) {
                delay(activitySeconds * MILLIS_PER_SECOND)
                val pinged = socket ?: continue
                val receivedBefore = framesReceived
                pinged.send(message(PING) {})
                delay(PONG_TIMEOUT_MILLIS)
                if (framesReceived == receivedBefore && pinged == socket) {
                    pinged.cancel()
                    connectionLost()
                }
            }
        }
    }

    internal fun receive(text: String) {
        framesReceived++
        val frame = runCatching { json.parseToJsonElement(text).jsonObject }.getOrNull() ?: return
        val event = frame[EVENT]?.jsonPrimitive?.contentOrNull ?: return
        val data = frame[DATA]?.let { element -> (element as? JsonPrimitive)?.contentOrNull ?: element.toString() }.orEmpty()
        when (event) {
            CONNECTION_ESTABLISHED -> established(data)
            PING -> socket?.send(message(PONG) {})
            SUBSCRIBED -> frame[CHANNEL]?.jsonPrimitive?.contentOrNull?.let(::signedUp)
            SUBSCRIPTION_ERROR -> frame[CHANNEL]?.jsonPrimitive?.contentOrNull?.let(::signUpFailed)
            else -> frame[CHANNEL]?.jsonPrimitive?.contentOrNull
                ?.takeUnless { event.startsWith(INTERNAL_PREFIX) || event.startsWith(PUSHER_PREFIX) }
                ?.let { channel -> incoming.tryEmit(LiveEvent(channel = channel, event = event, data = data)) }
        }
    }

    private fun connectionLost() {
        clearSocket()
        scheduleReconnect()
        pingJob?.cancel()
    }

    private fun message(event: String, data: JsonObjectBuilder.() -> Unit): String = buildJsonObject {
        put(EVENT, event)
        putJsonObject(DATA, data)
    }.toString()

    private inner class Listener : WebSocketListener() {
        override fun onMessage(webSocket: WebSocket, text: String) {
            scope.launch { if (webSocket == socket) receive(text) }
        }

        override fun onClosed(webSocket: WebSocket, code: Int, reason: String) = dropped(webSocket)

        override fun onFailure(webSocket: WebSocket, t: Throwable, response: Response?) = dropped(webSocket)

        private fun dropped(webSocket: WebSocket) {
            scope.launch {
                if (webSocket == socket) {
                    connectionLost()
                }
            }
        }
    }

    private companion object {
        const val EVENT = "event"
        const val DATA = "data"
        const val CHANNEL = "channel"
        const val AUTH = "auth"
        const val SOCKET_ID = "socket_id"
        const val ACTIVITY_TIMEOUT = "activity_timeout"
        const val CONNECTION_ESTABLISHED = "pusher:connection_established"
        const val SUBSCRIBE = "pusher:subscribe"
        const val UNSUBSCRIBE = "pusher:unsubscribe"
        const val PING = "pusher:ping"
        const val PONG = "pusher:pong"
        const val SUBSCRIBED = "pusher_internal:subscription_succeeded"
        const val SUBSCRIPTION_ERROR = "pusher:subscription_error"
        const val PUSHER_PREFIX = "pusher:"
        const val INTERNAL_PREFIX = "pusher_internal:"
        const val NORMAL_CLOSURE = 1000
        const val EVENT_BUFFER = 64
        const val DEFAULT_ACTIVITY_SECONDS = 30
        const val MILLIS_PER_SECOND = 1000L
        const val PONG_TIMEOUT_MILLIS = 15_000L
        const val FIRST_PAUSE_MILLIS = 1000L
        const val MAX_PAUSE_MILLIS = 60_000L
        const val MAX_DOUBLINGS = 6
    }
}

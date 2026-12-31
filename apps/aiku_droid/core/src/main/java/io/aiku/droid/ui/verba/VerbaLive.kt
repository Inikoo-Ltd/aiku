package io.aiku.droid.ui.verba

import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.rememberUpdatedState
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.repeatOnLifecycle
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaMessage
import androidx.compose.runtime.Composable
import androidx.compose.runtime.key
import androidx.lifecycle.compose.LifecycleStartEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.compose.runtime.getValue
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.data.live.LiveChannels
import io.aiku.droid.ui.live.LiveEffect
import io.aiku.droid.ui.live.LiveEventEffect
import io.aiku.droid.ui.live.LiveReconnectEffect
import kotlinx.coroutines.delay
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.longOrNull

object VerbaLive {
    private const val KIND_CHANGED = "changed"
    private const val KIND_NEW = "new"
    private const val KIND_DELETED = "deleted"

    fun payloadOf(data: String): JsonObject? = runCatching { VerbaJson.json.parseToJsonElement(data) as? JsonObject }.getOrNull()

    fun textOf(payload: JsonObject, key: String): String? = (payload[key] as? JsonPrimitive)?.contentOrNull

    fun numberOf(payload: JsonObject, key: String): Long? = (payload[key] as? JsonPrimitive)?.longOrNull

    fun messageOf(payload: JsonObject): VerbaMessage? = runCatching { VerbaJson.json.decodeFromJsonElement(VerbaMessage.serializer(), payload) }.getOrNull()

    fun isDeletion(payload: JsonObject): Boolean = textOf(payload, "kind") == KIND_DELETED

    fun isNewInStream(payload: JsonObject): Boolean = textOf(payload, "kind") == KIND_NEW && textOf(payload, "in_thread") != "true"

    fun carriesSlackMessage(payload: JsonObject): Boolean = payload["message"] is JsonObject

    fun slackMessagesOf(payload: JsonObject, myId: Long): List<VerbaSlackMessage> {
        val mine = (payload["reactors"] as? JsonObject).orEmpty()
            .filterValues { people -> (people as? JsonArray)?.any { (it as? JsonPrimitive)?.longOrNull == myId } == true }
            .keys.toList()
        val message = slackMessageOf(payload["message"])?.copy(myReactions = mine)
        return listOfNotNull(message, slackMessageOf(payload["parent"])).filter { it.threadTs == null || it.threadTs == it.ts || it.isBroadcast }
    }

    private fun slackMessageOf(element: JsonElement?): VerbaSlackMessage? =
        (element as? JsonObject)?.let { runCatching { VerbaJson.json.decodeFromJsonElement(VerbaSlackMessage.serializer(), it) }.getOrNull() }

    fun channelIdOf(data: String): Long? = (payloadOf(data)?.get("channel_id") as? JsonPrimitive)?.longOrNull

    fun isAboutSlackChannel(data: String, channelId: Long): Boolean =
        (payloadOf(data)?.get("channel_id") as? JsonPrimitive)?.longOrNull?.let { it == channelId } ?: true

    fun movesUnreadCounts(data: String): Boolean = (payloadOf(data)?.get("kind") as? JsonPrimitive)?.contentOrNull != KIND_CHANGED

    fun mentions(element: JsonElement?, myId: Long): Boolean = when (element) {
        is JsonArray -> element.any { mentions(it, myId) }
        is JsonObject -> isMention(element, myId) || element.values.any { it !is JsonPrimitive && mentions(it, myId) }
        else -> false
    }

    private fun isMention(node: JsonObject, myId: Long): Boolean = when ((node["type"] as? JsonPrimitive)?.contentOrNull) {
        "user" -> (node["user_id"] as? JsonPrimitive)?.longOrNull == myId
        "broadcast" -> (node["range"] as? JsonPrimitive)?.contentOrNull in setOf("here", "channel")
        else -> false
    }

    fun counted(desks: VerbaSlackDesks, data: String, myId: Long, readingKey: String?, mutedDeskIds: Set<Long> = VerbaDeskMutes.idsOf(emptyList(), desks)): VerbaSlackDesks? {
        val payload = payloadOf(data) ?: return null
        val channelId = (payload["channel_id"] as? JsonPrimitive)?.longOrNull
        val message = payload["message"] as? JsonObject
        val isKnown = desks.channels.any { it.id == channelId } || desks.privateChannels.any { it.id == channelId }
        if (!isKnown || message == null || (payload["kind"] as? JsonPrimitive)?.contentOrNull != KIND_NEW) {
            return null
        }
        val text = { key: String -> (message[key] as? JsonPrimitive)?.contentOrNull }
        val isSet = { key: String -> text(key) == "true" }
        val isInThread = text("thread_ts") != null && text("thread_ts") != text("ts") && !isSet("is_broadcast")
        val isMine = ((message["author"] as? JsonObject)?.get("user_id") as? JsonPrimitive)?.longOrNull == myId
        if (isInThread || isSet("is_system") || isSet("is_deleted")) {
            return desks
        }
        val isMention = mentions(message["nodes"], myId)
        val count = { channel: VerbaSlackChannel ->
            when {
                channel.id != channelId -> channel
                isMine || channel.starKey == readingKey -> channel.copy(lastMessageAt = text("sent_at") ?: channel.lastMessageAt)
                else -> channel.copy(
                    unread = channel.unread + 1,
                    mentions = channel.mentions + if (isMention && channel.countsMentions && !VerbaDeskMutes.isMuted(channel, mutedDeskIds)) 1 else 0,
                    lastMessageAt = text("sent_at") ?: channel.lastMessageAt,
                )
            }
        }
        return desks.copy(channels = desks.channels.map(count), privateChannels = desks.privateChannels.map(count))
    }

    @Serializable
    data class ChatLists(val starred: List<String>, val categories: List<VerbaChatCategory>, val muted: List<Long>? = null)

    fun chatLists(data: String): ChatLists? = runCatching { VerbaJson.json.decodeFromString<ChatLists>(data) }.getOrNull()

    fun slackChannelsRead(data: String, desks: VerbaSlackDesks): List<Long> =
        (payloadOf(data)?.get("channel_ids") as? JsonArray)?.mapNotNull { (it as? JsonPrimitive)?.longOrNull }
            ?: (desks.channels + desks.privateChannels).map { it.id }

    fun channelsOf(myId: Long, vararg names: String?): List<String> =
        (listOf(LiveChannelNames.slackDirects(myId)) + names.filterNotNull().map(LiveChannelNames::private)).distinct()
}

@Composable
fun VerbaMinuteEffect(onMinute: () -> Unit) {
    val lifecycleOwner = LocalLifecycleOwner.current
    val latest by rememberUpdatedState(onMinute)
    LaunchedEffect(lifecycleOwner) {
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            while (true) {
                delay(MINUTE_MILLIS)
                latest()
            }
        }
    }
}

private const val MINUTE_MILLIS = 60_000L

@Composable
fun VerbaHubLiveEffects(hub: VerbaHubController, userId: Long, live: LiveChannels) {
    val state by hub.state.collectAsStateWithLifecycle()
    val personal = LiveChannelNames.personal(userId)
    LiveEffect(channel = personal, events = LIVE_VERBA_LIST_EVENTS, live = live, reloadsAfterGap = false) { hub.refresh() }
    LiveEffect(channel = personal, events = LIVE_VERBA_COUNT_EVENTS, live = live, reloadsAfterGap = false) { hub.refreshCounts() }
    LiveEventEffect(channel = personal, event = LIVE_CHAT_LISTS, live = live) { event -> hub.onMyChatLists(event.data) }
    LiveEventEffect(channel = personal, event = LIVE_SLACK_READ, live = live) { event -> hub.onSlackRead(event.data) }
    LiveEventEffect(channel = personal, event = LIVE_SLACK_DESK_COUNTS, live = live) { event -> hub.onSlackDeskCounts(event.data) }
    LiveEventEffect(channel = personal, event = LIVE_STAFF_READ, live = live) { event ->
        val payload = VerbaLive.payloadOf(event.data) ?: return@LiveEventEffect
        hub.onConversationRead(
            conversationUlid = (payload["conversation_ulid"] as? JsonPrimitive)?.contentOrNull.orEmpty(),
            userId = (payload["user_id"] as? JsonPrimitive)?.longOrNull ?: 0L,
            lastReadAt = (payload["last_read_at"] as? JsonPrimitive)?.contentOrNull,
        )
    }
    VerbaLive.channelsOf(userId, state.desks.liveChannel, *state.desks.liveTeamChannels.toTypedArray()).forEach { channel ->
        key(channel) {
            LIVE_VERBA_SLACK_EVENTS.forEach { name ->
                LiveEventEffect(channel = channel, event = name, live = live) { event ->
                    hub.onSlackChange(event.data)
                    if (VerbaLive.movesUnreadCounts(event.data)) {
                        hub.onSlackMessage(event.data)
                    }
                }
            }
        }
    }
    LIVE_VERBA_MESSAGE_EVENTS.forEach { name ->
        key(name) { LiveEventEffect(channel = personal, event = name, live = live, onEvent = hub::onChatEvent) }
    }
    LiveReconnectEffect(live = live) { hub.onReconnected() }
}

@Composable
fun VerbaWatchEffect(chatKey: String, isKeptUnread: () -> Boolean, onStart: () -> Unit, onStop: () -> Unit) {
    val hub = LocalVerbaHub.current
    LifecycleStartEffect(chatKey, hub) {
        hub.openChat(chatKey, isReading = !isKeptUnread())
        onStart()
        onStopOrDispose {
            onStop()
            hub.closeChat(chatKey)
        }
    }
}

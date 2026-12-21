package io.aiku.droid.ui.verba

import android.Manifest
import android.app.Activity
import android.app.Application
import android.content.Context
import android.content.pm.PackageManager
import android.net.ConnectivityManager
import android.net.Network
import android.net.NetworkCapabilities
import android.net.Uri
import android.os.Bundle
import android.os.SystemClock
import androidx.core.content.ContextCompat
import com.twilio.audioswitch.AudioDevice
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.ui.navigation.VerbaCallRoute
import io.livekit.android.AudioOptions
import io.livekit.android.LiveKit
import io.livekit.android.LiveKitOverrides
import io.livekit.android.RoomOptions
import io.livekit.android.audio.AudioSwitchHandler
import io.livekit.android.events.RoomEvent
import io.livekit.android.room.Room
import io.livekit.android.room.participant.Participant
import io.livekit.android.room.track.CameraPosition
import io.livekit.android.room.track.DataPublishReliability
import io.livekit.android.room.track.LocalVideoTrack
import io.livekit.android.room.track.LocalVideoTrackOptions
import io.livekit.android.room.track.RemoteTrackPublication
import io.livekit.android.room.track.Track
import io.livekit.android.room.track.VideoTrack
import io.livekit.android.room.participant.VideoTrackPublishOptions
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.channels.Channel
import kotlinx.coroutines.cancel
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.receiveAsFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.util.concurrent.ConcurrentHashMap

@Serializable
data class VerbaCall(
    val ulid: String = "",
    @SerialName("conversation_ulid") val conversationUlid: String? = null,
    val kind: String = "voice",
    @SerialName("is_direct") val isDirect: Boolean = false,
    @SerialName("conversation_name") val conversationName: String? = null,
    @SerialName("started_by_user_id") val startedByUserId: Long? = null,
    @SerialName("started_by_name") val startedByName: String? = null,
    @SerialName("answered_at") val answeredAt: String? = null,
    @SerialName("ended_at") val endedAt: String? = null,
    val outcome: String? = null,
    @SerialName("present_user_ids") val presentUserIds: List<Long> = emptyList(),
    @SerialName("conversation_type") val conversationType: String? = null,
    @SerialName("meeting_url") val meetingUrl: String? = null,
    @SerialName("meeting_locked") val isMeetingLocked: Boolean = false,
    @SerialName("guests_waiting") val guestsWaiting: List<VerbaMeetingGuest> = emptyList(),
    @SerialName("guests_in") val guestsIn: List<VerbaMeetingGuest> = emptyList(),
    val invites: List<VerbaCallInvite> = emptyList(),
    @SerialName("can_record") val canRecord: Boolean = false,
    @SerialName("recording_by") val recordingBy: String? = null,
) {
    val isVideo: Boolean get() = kind == KIND_VIDEO

    fun pendingInvites(): List<VerbaCallInvite> = invites.filter { it.userId !in presentUserIds }

    companion object {
        const val KIND_VOICE = "voice"
        const val KIND_VIDEO = "video"
    }
}

@Serializable
data class VerbaMeetingGuest(val ulid: String = "", val name: String = "")

@Serializable
data class VerbaCallInvite(
    @SerialName("user_id") val userId: Long = 0,
    val name: String? = null,
    val state: String = STATE_MISSED,
) {
    val isRinging: Boolean get() = state == STATE_RINGING

    companion object {
        const val STATE_RINGING = "ringing"
        const val STATE_DECLINED = "declined"
        const val STATE_MISSED = "missed"
    }
}

@Serializable
data class VerbaMeetingLink(val url: String = "")

@Serializable
data class VerbaNewMeeting(val url: String = "", val code: String = "", val title: String? = null)

@Serializable
data class VerbaMeetingEnded(@SerialName("ended") val isEnded: Boolean = false)

enum class VerbaGuestDecision(val key: String) { Admit("admit"), Deny("deny"), Remove("remove") }

@Serializable
data class VerbaCallJoin(val call: VerbaCall, val token: String, val url: String)

@Serializable
data class VerbaCallEnvelope(val call: VerbaCall)

suspend fun VerbaClient.startCall(conversationUlid: String, isVideo: Boolean): GoodsOutResult<VerbaCallJoin> =
    postAs("conversations/$conversationUlid/calls", buildJsonObject { put("kind", if (isVideo) VerbaCall.KIND_VIDEO else VerbaCall.KIND_VOICE) })

suspend fun VerbaClient.joinCall(callUlid: String): GoodsOutResult<VerbaCallJoin> = postAs("calls/$callUlid/join")

suspend fun VerbaClient.leaveCall(callUlid: String, isRingTimeout: Boolean = false): GoodsOutResult<Unit> =
    send("calls/$callUlid/leave", buildJsonObject { if (isRingTimeout) put("reason", "ring_timeout") })

suspend fun VerbaClient.declineCall(callUlid: String): GoodsOutResult<Unit> = send("calls/$callUlid/decline")

suspend fun VerbaClient.pingCall(callUlid: String): GoodsOutResult<Unit> = send("calls/$callUlid/ping")

suspend fun VerbaClient.joinMeeting(code: String): GoodsOutResult<VerbaCallJoin> = postAs("meetings/$code/join")

suspend fun VerbaClient.createMeeting(title: String?): GoodsOutResult<VerbaNewMeeting> =
    postAs("meetings", buildJsonObject { title?.trim()?.takeIf { it.isNotEmpty() }?.let { put("title", it) } })

suspend fun VerbaClient.endMeeting(code: String): GoodsOutResult<VerbaMeetingEnded> = removeAs("meetings/$code")

suspend fun VerbaClient.inviteToCall(callUlid: String, userIds: List<Long>): GoodsOutResult<VerbaCallEnvelope> =
    postAs("calls/$callUlid/invite", buildJsonObject { put("user_ids", JsonArray(userIds.map { JsonPrimitive(it) })) })

suspend fun VerbaClient.meetingLink(callUlid: String): GoodsOutResult<VerbaMeetingLink> = postAs("calls/$callUlid/link")

suspend fun VerbaClient.lockMeeting(callUlid: String, isLocked: Boolean): GoodsOutResult<VerbaCallEnvelope> =
    postAs("calls/$callUlid/lock", buildJsonObject { put("locked", isLocked) })

suspend fun VerbaClient.decideGuest(callUlid: String, guestUlid: String, decision: VerbaGuestDecision): GoodsOutResult<VerbaCallEnvelope> =
    postAs("calls/$callUlid/guests/$guestUlid", buildJsonObject { put("decision", decision.key) })

suspend fun VerbaClient.startRecording(callUlid: String, keepAudioMonths: Int): GoodsOutResult<VerbaCallEnvelope> =
    postAs("calls/$callUlid/recording", buildJsonObject { put("keep_audio_months", keepAudioMonths) })

suspend fun VerbaClient.stopRecording(callUlid: String): GoodsOutResult<VerbaCallEnvelope> = removeAs("calls/$callUlid/recording")

object VerbaCallHandoff {
    private val started = ConcurrentHashMap<String, VerbaCallJoin>()

    fun hand(join: VerbaCallJoin) {
        started[join.call.ulid] = join
    }

    fun take(callUlid: String): VerbaCallJoin? = started.remove(callUlid)

    fun clear() = started.clear()
}

enum class VerbaCallPhase { Incoming, Connecting, Ringing, InCall, Ended, Failed }

data class VerbaCallTile(
    val identity: String,
    val name: String,
    val isLocal: Boolean,
    val isSpeaking: Boolean,
    val isMicrophoneOn: Boolean,
    val video: VideoTrack?,
    val isGuest: Boolean = false,
    val signal: VerbaSignal? = null,
)

data class VerbaSharedScreen(val identity: String, val name: String, val video: VideoTrack)

data class VerbaCallUiState(
    val phase: VerbaCallPhase,
    val call: VerbaCall? = null,
    val people: List<VerbaCallTile> = emptyList(),
    val sharedScreen: VerbaSharedScreen? = null,
    val isMicrophoneOn: Boolean = true,
    val isCameraOn: Boolean = false,
    val isFrontCamera: Boolean = true,
    val isVideo: Boolean = false,
    val audioOptions: List<VerbaAudioOption> = emptyList(),
    val audioOption: VerbaAudioOption? = null,
    val isMetered: Boolean = false,
    val isInBackground: Boolean = false,
    val wasUnanswered: Boolean = false,
    val connectedAtMillis: Long? = null,
    val background: VerbaCallBackground = VerbaCallBackground.None,
    val hasBackgroundPicture: Boolean = false,
    val cameraPreview: VerbaCameraPreview? = null,
    val myIdentity: String = "",
    val isReconnecting: Boolean = false,
    val dataMode: VerbaDataMode = VerbaDataMode.Auto,
    val recordingBy: String? = null,
    val chat: List<VerbaChatLine> = emptyList(),
    val chatUnread: Int = 0,
    val lastSpeaker: String? = null,
    val isSharerDrawingOff: Boolean = false,
    val marksVersion: Long = 0,
    val layout: VerbaCallLayout = VerbaCallLayout.Grid,
    val pinned: String? = null,
) {
    val hasChat: Boolean get() = call?.isDirect != true
    val markedScreen: String? get() = sharedScreen?.identity
    val canDraw: Boolean get() = markedScreen != null && !isSharerDrawingOff
}

data class VerbaCameraPreview(val video: VideoTrack? = null)

enum class VerbaCallNotice { BackgroundFailed, PictureFailed, AudioOnlyCamera }

enum class VerbaChatSend { Sent, TooFast, NotSent }

object VerbaOngoingCall {
    private val engines = ConcurrentHashMap<String, VerbaCallEngine>()
    private val mutableActive = MutableStateFlow<VerbaCallEngine?>(null)
    val active: StateFlow<VerbaCallEngine?> = mutableActive.asStateFlow()

    fun engineFor(callUlid: String, create: () -> VerbaCallEngine): VerbaCallEngine =
        engines[callUlid]?.takeUnless { it.isOver } ?: create().also { engines[callUlid] = it }

    internal fun becameActive(engine: VerbaCallEngine) {
        mutableActive.value?.takeIf { it !== engine }?.hangUp()
        mutableActive.value = engine
    }

    internal fun ended(engine: VerbaCallEngine) {
        engines.remove(engine.callUlid, engine)
        if (mutableActive.value === engine) {
            mutableActive.value = null
        }
    }
}

class VerbaCallEngine(
    private val client: VerbaClient,
    private val appContext: Context,
    callEvents: Flow<String>,
    val callUlid: String,
    val conversationUlid: String,
    val title: String,
    isIncoming: Boolean,
    isVideo: Boolean,
    val isMeeting: Boolean = false,
) {
    private val scope = CoroutineScope(SupervisorJob() + Dispatchers.Main.immediate)
    private val backgrounds = VerbaCallBackgroundStore(appContext)
    private val mutableState = MutableStateFlow(
        VerbaCallUiState(
            phase = if (isIncoming) VerbaCallPhase.Incoming else VerbaCallPhase.Connecting,
            isVideo = isVideo,
            background = backgrounds.choice,
            hasBackgroundPicture = backgrounds.hasPicture,
            dataMode = backgrounds.dataMode,
            layout = backgrounds.layout,
        ),
    )
    val state: StateFlow<VerbaCallUiState> = mutableState.asStateFlow()
    private val noticeChannel = Channel<VerbaCallNotice>(Channel.BUFFERED)
    val notices: Flow<VerbaCallNotice> = noticeChannel.receiveAsFlow()

    private val isOutgoing = !isIncoming
    private var room: Room? = null
    private var audioHandler: AudioSwitchHandler? = null
    private var devices: List<AudioDevice> = emptyList()
    private var pingJob: Job? = null
    private var backgroundProcessor: VerbaBackgroundProcessor? = null
    private var previewTrack: LocalVideoTrack? = null
    val marks = VerbaMarkBoard()
    private val marksLimiter = VerbaMarks.limiter()
    private val chatSendLimiter = VerbaMeetingChat.sendLimiter()
    private val chatReceiveLimiter = VerbaMeetingChat.receiveLimiter()
    private var lastChatId = 0L
    private var isChatOpen = false
    private var strokeKey = 0
    private val strokeBatch = mutableListOf<Float>()
    private var strokeJob: Job? = null
    private var lastStrokePoint: Pair<Float, Float>? = null
    private var markedScreen: String? = null
    private var hasLeft = false
    private var wasCameraOnBeforeBackground = false
    private var startedActivities = 0
    private val activityWatcher = ActivityWatcher()
    private val networkWatcher = NetworkWatcher()

    val activeRoom: Room? get() = room

    val isOver: Boolean get() = mutableState.value.phase == VerbaCallPhase.Ended || mutableState.value.phase == VerbaCallPhase.Failed

    val route: VerbaCallRoute
        get() = VerbaCallRoute(
            callId = 0,
            conversationUlid = conversationUlid,
            title = title,
            isVideo = mutableState.value.isVideo,
            isIncoming = false,
            callUlid = callUlid,
            isMeeting = isMeeting,
        )

    init {
        scope.launch { callEvents.collect { onCallEvent(it) } }
        if (isIncoming) {
            scope.launch {
                delay(INCOMING_GIVE_UP_MILLIS)
                if (mutableState.value.phase == VerbaCallPhase.Incoming) {
                    finish(wasUnanswered = true)
                }
            }
        }
    }

    fun answer(withCamera: Boolean = false) {
        if (mutableState.value.phase != VerbaCallPhase.Incoming) {
            return
        }
        val wantsPreview = withCamera && VerbaDataModes.allowsCamera(mutableState.value.dataMode)
        mutableState.update { it.copy(phase = VerbaCallPhase.Connecting, cameraPreview = if (wantsPreview) VerbaCameraPreview() else it.cameraPreview) }
        connect()
    }

    fun startIfOutgoing() {
        if (isOutgoing && room == null && mutableState.value.phase == VerbaCallPhase.Connecting) {
            connect()
        }
    }

    fun decline() {
        scope.launch { client.declineCall(callUlid) }
        finish(wasUnanswered = false)
    }

    fun hangUp() {
        leave(isRingTimeout = false)
    }

    fun toggleMicrophone() {
        val next = !mutableState.value.isMicrophoneOn
        mutableState.update { it.copy(isMicrophoneOn = next) }
        scope.launch { runCatching { room?.localParticipant?.setMicrophoneEnabled(next) } }
    }

    fun toggleCamera() {
        when {
            mutableState.value.isCameraOn -> turnCameraOff()
            !VerbaDataModes.allowsCamera(mutableState.value.dataMode) -> noticeChannel.trySend(VerbaCallNotice.AudioOnlyCamera)
            else -> openPreview()
        }
    }

    fun chooseDataMode(mode: VerbaDataMode) {
        backgrounds.dataMode = mode
        mutableState.update { it.copy(dataMode = mode) }
        applyRemoteVideo()
        if (!VerbaDataModes.allowsCamera(mode)) {
            closePreview()
        }
        val current = room ?: return
        if (!mutableState.value.isCameraOn) {
            return
        }
        if (!VerbaDataModes.allowsCamera(mode)) {
            turnCameraOff()
            return
        }
        scope.launch {
            if (!restartCamera(current)) {
                cameraFailed(current)
            }
            refreshPeople()
        }
    }

    fun setChatOpen(isOpen: Boolean) {
        isChatOpen = isOpen
        if (isOpen) {
            mutableState.update { it.copy(chatUnread = 0) }
        }
    }

    suspend fun sendChat(draft: String): VerbaChatSend {
        val text = VerbaMeetingChat.clean(draft).take(VerbaMeetingChat.MAX_LENGTH)
        val local = room?.localParticipant ?: return VerbaChatSend.NotSent
        val identity = local.identity?.value ?: return VerbaChatSend.NotSent
        if (text.isEmpty()) {
            return VerbaChatSend.NotSent
        }
        if (!chatSendLimiter.allow(identity, 1, SystemClock.uptimeMillis())) {
            return VerbaChatSend.TooFast
        }
        val isSent = runCatching { local.publishData(VerbaMeetingChat.encode(text), DataPublishReliability.RELIABLE, VerbaMeetingChat.TOPIC).isSuccess }.getOrDefault(false)
        if (!isSent) {
            return VerbaChatSend.NotSent
        }
        addChat(identity, local.name.orEmpty(), isMine = true, text = text)
        return VerbaChatSend.Sent
    }

    suspend fun invite(userIds: List<Long>): Boolean = userIds.isNotEmpty() && applied(client.inviteToCall(callUlid, userIds))

    suspend fun meetingLink(): String? =
        mutableState.value.call?.meetingUrl?.takeIf { it.isNotBlank() }
            ?: (client.meetingLink(callUlid) as? GoodsOutResult.Loaded)?.value?.url?.takeIf { it.isNotBlank() }?.also(VerbaMeetingCodes.madeHere::rememberLink)

    suspend fun endMeetingLink(): Boolean {
        val code = VerbaMeetingCodes.codeOf(mutableState.value.call?.meetingUrl) ?: return false
        val isEnded = (client.endMeeting(code) as? GoodsOutResult.Loaded)?.value?.isEnded == true
        if (isEnded) {
            hangUp()
        }
        return isEnded
    }

    fun lockMeeting(isLocked: Boolean) {
        scope.launch { applied(client.lockMeeting(callUlid, isLocked)) }
    }

    fun decideGuest(guestUlid: String, decision: VerbaGuestDecision) {
        scope.launch { applied(client.decideGuest(callUlid, guestUlid, decision)) }
    }

    suspend fun setRecording(isOn: Boolean, keepAudioMonths: Int = 0): Boolean =
        applied(if (isOn) client.startRecording(callUlid, keepAudioMonths) else client.stopRecording(callUlid))

    fun strokePoint(x: Float, y: Float) {
        val screen = mutableState.value.markedScreen?.takeIf { mutableState.value.canDraw } ?: return
        if (!VerbaMarks.isStep(lastStrokePoint, x, y)) {
            return
        }
        lastStrokePoint = x to y
        showMine(VerbaMark.Stroke(screen, strokeKey, listOf(x, y), isLast = false))
        strokeBatch += listOf(x, y)
        if (strokeBatch.size >= VerbaMarks.STROKE_BATCH_VALUES) {
            sendStrokeBatch(screen, isLast = false)
        }
        if (strokeJob == null) {
            strokeJob = scope.launch {
                while (isActive) {
                    delay(VerbaMarks.STROKE_BATCH_MILLIS)
                    sendStrokeBatch(screen, isLast = false)
                }
            }
        }
    }

    fun strokeEnd() {
        strokeJob?.cancel()
        strokeJob = null
        mutableState.value.markedScreen?.let { screen ->
            sendStrokeBatch(screen, isLast = true)
            showMine(VerbaMark.Stroke(screen, strokeKey, emptyList(), isLast = true))
        }
        strokeKey++
        lastStrokePoint = null
    }

    fun clearMyMarks() {
        val screen = mutableState.value.markedScreen ?: return
        showAndSendMine(VerbaMark.Clear(screen), isReliable = true)
    }

    fun chooseLayout(layout: VerbaCallLayout) {
        backgrounds.layout = layout
        mutableState.update { it.copy(layout = layout) }
    }

    fun togglePin(identity: String) {
        mutableState.update { it.copy(pinned = if (it.pinned == identity) null else identity, layout = VerbaCallLayout.Focus) }
    }

    private fun sendStrokeBatch(screen: String, isLast: Boolean) {
        if (strokeBatch.isEmpty() && !isLast) {
            return
        }
        sendMark(VerbaMark.Stroke(screen, strokeKey, strokeBatch.toList(), isLast), isReliable = true)
        strokeBatch.clear()
    }

    private fun showAndSendMine(mark: VerbaMark, isReliable: Boolean) {
        showMine(mark)
        sendMark(mark, isReliable)
    }

    private fun showMine(mark: VerbaMark) {
        val identity = mutableState.value.myIdentity.takeIf { it.isNotEmpty() } ?: return
        showMark(identity, room?.localParticipant?.name.orEmpty(), mark)
    }

    private fun showMark(identity: String, name: String, mark: VerbaMark) {
        val now = SystemClock.uptimeMillis()
        marks.prune(now)
        marks.apply(identity, name, mark, now)
        bumpMarks()
    }

    private fun bumpMarks() = mutableState.update { it.copy(marksVersion = it.marksVersion + 1) }

    private fun sendMark(mark: VerbaMark, isReliable: Boolean) {
        val local = room?.localParticipant ?: return
        scope.launch {
            runCatching { local.publishData(VerbaMarks.encode(mark), if (isReliable) DataPublishReliability.RELIABLE else DataPublishReliability.LOSSY, VerbaMarks.TOPIC) }
        }
    }

    private fun onData(payload: ByteArray, participant: Participant?, topic: String?) {
        val sender = participant ?: return
        val identity = sender.identity?.value ?: return
        when (topic) {
            VerbaMeetingChat.TOPIC -> receiveChat(identity, sender.name.orEmpty(), payload)
            VerbaMarks.TOPIC -> receiveMark(identity, sender.name.orEmpty(), payload)
        }
    }

    private fun receiveChat(identity: String, name: String, payload: ByteArray) {
        if (!chatReceiveLimiter.allow(identity, 1, SystemClock.uptimeMillis())) {
            return
        }
        val text = VerbaMeetingChat.read(payload) ?: return
        addChat(identity, name, isMine = false, text = text)
        if (!isChatOpen) {
            mutableState.update { it.copy(chatUnread = it.chatUnread + 1) }
        }
    }

    private fun addChat(identity: String, name: String, isMine: Boolean, text: String) {
        val line = VerbaChatLine(
            id = ++lastChatId,
            identity = identity,
            name = name,
            isMine = isMine,
            isGuest = VerbaMeetingChat.isGuest(identity),
            text = text,
            atMillis = System.currentTimeMillis(),
        )
        mutableState.update { it.copy(chat = VerbaMeetingChat.added(it.chat, line)) }
    }

    private fun receiveMark(identity: String, name: String, payload: ByteArray) {
        val mark = VerbaMarks.read(payload) ?: return
        val current = mutableState.value
        val screen = current.markedScreen ?: return
        if (mark.screen != screen) {
            return
        }
        if (mark is VerbaMark.DrawingOff) {
            if (identity == screen) {
                mutableState.update { it.copy(isSharerDrawingOff = mark.isOff) }
            }
            return
        }
        if (current.isSharerDrawingOff && identity != screen) {
            return
        }
        if (!marksLimiter.allow(identity, VerbaMarks.pointsIn(mark), SystemClock.uptimeMillis())) {
            return
        }
        showMark(identity, name, mark)
    }

    private fun applied(result: GoodsOutResult<VerbaCallEnvelope>): Boolean {
        val call = (result as? GoodsOutResult.Loaded)?.value?.call ?: return false
        applyCall(call)
        return true
    }

    private fun refreshRecording() {
        mutableState.update { it.copy(recordingBy = VerbaRecordings.startedBy(room?.metadata) ?: it.call?.recordingBy) }
    }

    fun shareCamera() {
        val current = room ?: return
        val track = previewTrack ?: return
        previewTrack = null
        mutableState.update { it.copy(cameraPreview = null, isCameraOn = true) }
        scope.launch {
            if (!publishCamera(current, track)) {
                cameraFailed(current)
            }
            refreshPeople()
            VerbaCallService.refresh(appContext)
        }
    }

    fun closePreview() {
        stopPreview()
        mutableState.update { it.copy(cameraPreview = null) }
    }

    private fun openPreview() {
        if (mutableState.value.cameraPreview != null) {
            return
        }
        mutableState.update { it.copy(cameraPreview = VerbaCameraPreview()) }
        room?.let(::startPreview)
    }

    private fun startPreview(current: Room) {
        scope.launch {
            val track = cameraTrackFor(current)
            if (mutableState.value.cameraPreview == null || room !== current) {
                track?.let { runCatching { it.stop() } }
                return@launch
            }
            if (track == null) {
                mutableState.update { it.copy(cameraPreview = null) }
                noticeChannel.trySend(VerbaCallNotice.BackgroundFailed)
                return@launch
            }
            previewTrack = track
            mutableState.update { it.copy(cameraPreview = VerbaCameraPreview(video = track)) }
        }
    }

    private fun restartPreview(current: Room) {
        stopPreview()
        mutableState.update { it.copy(cameraPreview = VerbaCameraPreview()) }
        startPreview(current)
    }

    private fun stopPreview() {
        previewTrack?.let { runCatching { it.stop() } }
        previewTrack = null
    }

    private fun turnCameraOff() {
        mutableState.update { it.copy(isCameraOn = false) }
        scope.launch {
            room?.let { current ->
                current.localParticipant.getTrackPublication(Track.Source.CAMERA)?.track?.let { track ->
                    runCatching { current.localParticipant.unpublishTrack(track, true) }
                }
            }
            refreshPeople()
            VerbaCallService.refresh(appContext)
        }
    }

    fun chooseBackground(choice: VerbaCallBackground) {
        backgrounds.choice = choice
        mutableState.update { it.copy(background = choice) }
        val current = room ?: return
        scope.launch {
            val processor = backgroundProcessor
            val isApplied = when {
                processor != null -> applyBackground(processor, choice)
                choice == VerbaCallBackground.None -> true
                previewTrack != null -> {
                    restartPreview(current)
                    true
                }
                !mutableState.value.isCameraOn -> true
                else -> restartCamera(current)
            }
            if (!isApplied && mutableState.value.isCameraOn) {
                cameraFailed(current)
                refreshPeople()
            }
        }
    }

    fun useBackgroundPicture(uri: Uri) {
        scope.launch {
            val isKept = withContext(Dispatchers.IO) { backgrounds.keepPicture(uri) }
            mutableState.update { it.copy(hasBackgroundPicture = backgrounds.hasPicture) }
            if (isKept) {
                chooseBackground(VerbaCallBackground.Picture)
            } else {
                noticeChannel.trySend(VerbaCallNotice.PictureFailed)
            }
        }
    }

    fun forgetBackgroundPicture() {
        val wasChosen = mutableState.value.background == VerbaCallBackground.Picture
        backgrounds.forgetPicture()
        mutableState.update { it.copy(hasBackgroundPicture = false) }
        if (wasChosen) {
            chooseBackground(VerbaCallBackground.None)
        }
    }

    fun switchCamera() {
        val track = previewTrack ?: room?.localParticipant?.getTrackPublication(Track.Source.CAMERA)?.track as? LocalVideoTrack ?: return
        val toFront = !mutableState.value.isFrontCamera
        runCatching { track.switchCamera(null, if (toFront) CameraPosition.FRONT else CameraPosition.BACK) }
            .onSuccess { mutableState.update { it.copy(isFrontCamera = toFront) } }
    }

    fun chooseAudio(option: VerbaAudioOption) {
        val handler = audioHandler ?: return
        devices.firstOrNull { VerbaCallRules.optionOf(it) == option }?.let(handler::selectDevice)
    }

    fun onCallEvent(data: String) {
        runCatching { VerbaJson.json.decodeFromString<VerbaCall>(data) }.getOrNull()?.let(::applyCall)
    }

    private fun applyCall(call: VerbaCall) {
        if (call.ulid != callUlid) {
            return
        }
        mutableState.update { it.copy(call = call) }
        refreshRecording()
        if (call.endedAt != null) {
            finish(wasUnanswered = call.answeredAt == null)
        } else if (mutableState.value.phase == VerbaCallPhase.Incoming && call.answeredAt != null && call.presentUserIds.size >= 2) {
            finish(wasUnanswered = false)
        }
    }

    private fun connect() {
        VerbaOngoingCall.becameActive(this)
        VerbaCallService.start(appContext)
        scope.launch {
            val join = VerbaCallHandoff.take(callUlid) ?: when (val result = client.joinCall(callUlid)) {
                is GoodsOutResult.Loaded -> result.value
                else -> {
                    fail()
                    return@launch
                }
            }
            mutableState.update { it.copy(call = join.call, isVideo = join.call.isVideo || it.isVideo) }
            refreshRecording()
            val handler = AudioSwitchHandler(appContext).apply {
                preferredDeviceList = VerbaCallRules.preferredDevices(mutableState.value.isVideo)
                registerAudioDeviceChangeListener { available, selected -> onAudioDevices(available, selected) }
            }
            audioHandler = handler
            val created = LiveKit.create(
                appContext,
                RoomOptions(adaptiveStream = false, dynacast = true),
                LiveKitOverrides(audioOptions = AudioOptions(audioHandler = handler)),
            )
            room = created
            launch { created.events.events.collect { event -> onRoomEvent(event) } }
            val isConnected = runCatching { created.connect(join.url, join.token) }.isSuccess
            if (!isConnected) {
                fail()
                return@launch
            }
            networkWatcher.start()
            activityWatcher.start()
            runCatching { created.localParticipant.setMicrophoneEnabled(mutableState.value.isMicrophoneOn) }
            if (mutableState.value.isCameraOn && !startCamera(created)) {
                cameraFailed(created)
            }
            if (mutableState.value.cameraPreview != null) {
                startPreview(created)
            }
            val hasOthers = created.remoteParticipants.isNotEmpty()
            val isUnderWay = hasOthers || !isOutgoing || isMeeting
            mutableState.update {
                it.copy(
                    phase = if (isUnderWay) VerbaCallPhase.InCall else VerbaCallPhase.Ringing,
                    connectedAtMillis = if (isUnderWay) System.currentTimeMillis() else null,
                )
            }
            refreshPeople()
            refreshRecording()
            applyRemoteVideo()
            startPinging()
            if (!isUnderWay) {
                launch {
                    delay(RING_TIMEOUT_MILLIS)
                    if (mutableState.value.phase == VerbaCallPhase.Ringing) {
                        leave(isRingTimeout = true)
                    }
                }
            }
        }
    }

    private fun onAudioDevices(available: List<AudioDevice>, selected: AudioDevice?) {
        devices = available
        mutableState.update {
            it.copy(audioOptions = available.map(VerbaCallRules::optionOf), audioOption = selected?.let(VerbaCallRules::optionOf))
        }
    }

    private fun onRoomEvent(event: RoomEvent) {
        when (event) {
            is RoomEvent.ParticipantConnected -> mutableState.update {
                if (it.phase == VerbaCallPhase.Ringing) it.copy(phase = VerbaCallPhase.InCall, connectedAtMillis = System.currentTimeMillis()) else it
            }
            is RoomEvent.Disconnected -> finish(wasUnanswered = false)
            is RoomEvent.Reconnecting -> mutableState.update { it.copy(isReconnecting = true) }
            is RoomEvent.Reconnected -> mutableState.update { it.copy(isReconnecting = false) }
            is RoomEvent.RoomMetadataChanged -> refreshRecording()
            is RoomEvent.DataReceived -> {
                onData(event.data, event.participant, event.topic)
                return
            }
            else -> Unit
        }
        if (event is RoomEvent.TrackPublished || event is RoomEvent.TrackSubscribed || event is RoomEvent.ParticipantConnected) {
            applyRemoteVideo()
        }
        refreshPeople()
    }

    private fun refreshPeople() {
        val current = room ?: return
        val local = current.localParticipant
        val everyone = listOf<Participant>(local) + current.remoteParticipants.values
        val people = everyone.map { participant ->
            val identity = participant.identity?.value.orEmpty()
            VerbaCallTile(
                identity = identity,
                name = participant.name.orEmpty(),
                isLocal = participant == local,
                isSpeaking = participant.isSpeaking,
                isMicrophoneOn = participant.isMicrophoneEnabled,
                video = (participant.getTrackPublication(Track.Source.CAMERA)?.track as? VideoTrack)?.takeIf { participant.isCameraEnabled },
                isGuest = VerbaMeetingChat.isGuest(identity),
                signal = VerbaDataModes.signalOf(participant.connectionQuality),
            )
        }
        val speaker = people.firstOrNull { it.isSpeaking && !it.isLocal }?.identity
        val sharedScreen = current.remoteParticipants.values.firstNotNullOfOrNull { participant ->
            val publication = participant.getTrackPublication(Track.Source.SCREEN_SHARE)
            (publication?.track as? VideoTrack)?.takeIf { !publication.muted }?.let { track ->
                VerbaSharedScreen(identity = participant.identity?.value.orEmpty(), name = participant.name.orEmpty(), video = track)
            }
        }
        mutableState.update {
            it.copy(
                people = people,
                sharedScreen = sharedScreen,
                myIdentity = local.identity?.value.orEmpty(),
                lastSpeaker = speaker ?: it.lastSpeaker,
            )
        }
        val screen = mutableState.value.markedScreen
        if (screen != markedScreen) {
            markedScreen = screen
            marks.clear()
            mutableState.update { it.copy(isSharerDrawingOff = false, marksVersion = it.marksVersion + 1) }
        }
    }

    private fun applyRemoteVideo() {
        val current = room ?: return
        val isReceiving = VerbaCallRules.isReceivingVideo(mutableState.value.isInBackground)
        val isReceivingCamera = VerbaDataModes.receivesCamera(mutableState.value.dataMode, mutableState.value.isInBackground)
        val cameraQuality = VerbaDataModes.cameraQuality(mutableState.value.dataMode, mutableState.value.isMetered)
        current.remoteParticipants.values
            .flatMap { it.trackPublications.values }
            .filterIsInstance<RemoteTrackPublication>()
            .filter { it.kind == Track.Kind.VIDEO }
            .forEach { publication ->
                runCatching {
                    publication.setEnabled(if (publication.source == Track.Source.CAMERA) isReceivingCamera else isReceiving)
                    if (publication.source == Track.Source.CAMERA) {
                        publication.setVideoQuality(cameraQuality)
                    }
                }
            }
    }

    private suspend fun startCamera(current: Room): Boolean {
        val local = current.localParticipant
        if (local.getTrackPublication(Track.Source.CAMERA) != null) {
            return runCatching { local.setCameraEnabled(true) }.getOrDefault(false)
        }
        val track = cameraTrackFor(current) ?: return false
        return publishCamera(current, track)
    }

    private suspend fun cameraTrackFor(current: Room): LocalVideoTrack? {
        val choice = mutableState.value.background
        val processor = runCatching { processorFor() }.getOrNull()
        if (processor == null && choice != VerbaCallBackground.None) {
            return null
        }
        if (processor != null && !applyBackground(processor, choice)) {
            return null
        }
        val preset = VerbaDataModes.cameraPreset(mutableState.value.dataMode, mutableState.value.isMetered)
        val position = if (mutableState.value.isFrontCamera) CameraPosition.FRONT else CameraPosition.BACK
        val track = runCatching {
            current.localParticipant.createVideoTrack(name = CAMERA_TRACK_NAME, options = LocalVideoTrackOptions(position = position, captureParams = preset.capture), videoProcessor = processor)
        }.getOrNull() ?: return null
        if (runCatching { track.startCapture() }.isFailure) {
            runCatching { track.stop() }
            return null
        }
        return track
    }

    private suspend fun publishCamera(current: Room, track: LocalVideoTrack): Boolean {
        val preset = VerbaDataModes.cameraPreset(mutableState.value.dataMode, mutableState.value.isMetered)
        val isPublished = runCatching {
            current.localParticipant.publishVideoTrack(track, VideoTrackPublishOptions(source = Track.Source.CAMERA, videoEncoding = preset.encoding))
        }.getOrDefault(false)
        if (!isPublished) {
            runCatching { track.stop() }
        }
        return isPublished
    }

    private suspend fun restartCamera(current: Room): Boolean {
        current.localParticipant.getTrackPublication(Track.Source.CAMERA)?.track?.let { track ->
            runCatching { current.localParticipant.unpublishTrack(track, true) }
        }
        return startCamera(current)
    }

    private suspend fun cameraFailed(current: Room) {
        runCatching { current.localParticipant.setCameraEnabled(false) }
        mutableState.update { it.copy(isCameraOn = false) }
        noticeChannel.trySend(VerbaCallNotice.BackgroundFailed)
    }

    private fun processorFor(): VerbaBackgroundProcessor =
        backgroundProcessor ?: VerbaBackgroundProcessor().also { backgroundProcessor = it }

    private suspend fun applyBackground(processor: VerbaBackgroundProcessor, choice: VerbaCallBackground): Boolean {
        processor.look = when (choice) {
            VerbaCallBackground.None -> VerbaBackgroundLook.None
            VerbaCallBackground.Blur -> VerbaBackgroundLook.Blur
            is VerbaCallBackground.Preset, VerbaCallBackground.Picture -> {
                val image = withContext(Dispatchers.IO) { runCatching { backgrounds.bitmapFor(choice) }.getOrNull() } ?: return false
                VerbaBackgroundLook.Image(image)
            }
        }
        return true
    }

    private fun releaseCamera() {
        stopPreview()
        backgroundProcessor?.let { runCatching { it.dispose() } }
        backgroundProcessor = null
    }

    private fun onBackgroundChanged(isInBackground: Boolean) {
        if (mutableState.value.isInBackground == isInBackground) {
            return
        }
        mutableState.update { it.copy(isInBackground = isInBackground) }
        applyRemoteVideo()
        val local = room?.localParticipant ?: return
        if (isInBackground) {
            closePreview()
            wasCameraOnBeforeBackground = mutableState.value.isCameraOn
            if (wasCameraOnBeforeBackground) {
                scope.launch { runCatching { local.setCameraEnabled(false) } }
            }
        } else if (wasCameraOnBeforeBackground && mutableState.value.isCameraOn) {
            wasCameraOnBeforeBackground = false
            scope.launch {
                runCatching { local.setCameraEnabled(true) }
                refreshPeople()
            }
        }
    }

    private fun onMeteredChanged(isMetered: Boolean) {
        if (mutableState.value.isMetered == isMetered) {
            return
        }
        mutableState.update { it.copy(isMetered = isMetered) }
        applyRemoteVideo()
    }

    private fun startPinging() {
        pingJob?.cancel()
        pingJob = scope.launch {
            while (isActive) {
                delay(PING_MILLIS)
                client.pingCall(callUlid)
            }
        }
    }

    private fun leave(isRingTimeout: Boolean) {
        if (!hasLeft && mutableState.value.phase != VerbaCallPhase.Incoming) {
            hasLeft = true
            CoroutineScope(SupervisorJob() + Dispatchers.IO).launch { client.leaveCall(callUlid, isRingTimeout) }
        }
        finish(wasUnanswered = isRingTimeout)
    }

    private fun fail() {
        mutableState.update { it.copy(phase = VerbaCallPhase.Failed, cameraPreview = null) }
        release()
    }

    private fun finish(wasUnanswered: Boolean) {
        if (isOver) {
            return
        }
        mutableState.update { it.copy(phase = VerbaCallPhase.Ended, wasUnanswered = wasUnanswered, people = emptyList(), sharedScreen = null, cameraPreview = null) }
        release()
    }

    private fun release() {
        pingJob?.cancel()
        strokeJob?.cancel()
        networkWatcher.stop()
        activityWatcher.stop()
        val current = room
        room = null
        audioHandler = null
        if (current != null) {
            runCatching {
                current.disconnect()
                current.release()
            }
        }
        releaseCamera()
        VerbaOngoingCall.ended(this)
        scope.launch {
            delay(RELEASE_DELAY_MILLIS)
            scope.cancel()
        }
    }

    private inner class ActivityWatcher : Application.ActivityLifecycleCallbacks {
        private var isWatching = false

        fun start() {
            if (isWatching) {
                return
            }
            isWatching = true
            startedActivities = 1
            (appContext as? Application)?.registerActivityLifecycleCallbacks(this)
        }

        fun stop() {
            if (isWatching) {
                isWatching = false
                (appContext as? Application)?.unregisterActivityLifecycleCallbacks(this)
            }
        }

        override fun onActivityStarted(activity: Activity) {
            startedActivities++
            onBackgroundChanged(isInBackground = false)
        }

        override fun onActivityStopped(activity: Activity) {
            startedActivities = (startedActivities - 1).coerceAtLeast(0)
            if (startedActivities == 0) {
                onBackgroundChanged(isInBackground = true)
            }
        }

        override fun onActivityCreated(activity: Activity, savedInstanceState: Bundle?) = Unit
        override fun onActivityResumed(activity: Activity) = Unit
        override fun onActivityPaused(activity: Activity) = Unit
        override fun onActivitySaveInstanceState(activity: Activity, outState: Bundle) = Unit
        override fun onActivityDestroyed(activity: Activity) = Unit
    }

    private inner class NetworkWatcher : ConnectivityManager.NetworkCallback() {
        private val connectivity = appContext.getSystemService(ConnectivityManager::class.java)
        private var isWatching = false

        fun start() {
            if (isWatching || connectivity == null) {
                return
            }
            isWatching = true
            onMeteredChanged(connectivity.isActiveNetworkMetered)
            runCatching { connectivity.registerDefaultNetworkCallback(this) }
        }

        fun stop() {
            if (isWatching) {
                isWatching = false
                runCatching { connectivity?.unregisterNetworkCallback(this) }
            }
        }

        override fun onCapabilitiesChanged(network: Network, networkCapabilities: NetworkCapabilities) {
            val isMetered = !networkCapabilities.hasCapability(NetworkCapabilities.NET_CAPABILITY_NOT_METERED)
            scope.launch { onMeteredChanged(isMetered) }
        }
    }

    companion object {
        const val PING_MILLIS = 20_000L
        const val RING_TIMEOUT_MILLIS = 35_000L
        const val INCOMING_GIVE_UP_MILLIS = 60_000L
        private const val RELEASE_DELAY_MILLIS = 2_000L
        private const val CAMERA_TRACK_NAME = "camera"

        fun hasPermission(context: Context, permission: String): Boolean =
            ContextCompat.checkSelfPermission(context, permission) == PackageManager.PERMISSION_GRANTED

        fun hasCamera(context: Context): Boolean = hasPermission(context, Manifest.permission.CAMERA)
    }
}

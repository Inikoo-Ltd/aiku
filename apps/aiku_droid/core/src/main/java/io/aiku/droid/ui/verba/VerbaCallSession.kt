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
import androidx.annotation.OptIn
import androidx.camera.camera2.interop.ExperimentalCamera2Interop
import androidx.camera.core.ImageAnalysis
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleOwner
import androidx.lifecycle.LifecycleRegistry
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
import io.livekit.android.room.track.LocalVideoTrack
import io.livekit.android.room.track.LocalVideoTrackOptions
import io.livekit.android.room.track.RemoteTrackPublication
import io.livekit.android.room.track.Track
import io.livekit.android.room.track.VideoTrack
import io.livekit.android.room.participant.VideoTrackPublishDefaults
import io.livekit.android.room.participant.VideoTrackPublishOptions
import io.livekit.android.room.track.video.CameraCapturerUtils
import io.livekit.android.track.processing.video.VirtualBackgroundVideoProcessor
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.asExecutor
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
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import livekit.org.webrtc.CameraXHelper
import livekit.org.webrtc.CameraXProvider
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
) {
    val isVideo: Boolean get() = kind == KIND_VIDEO

    companion object {
        const val KIND_VOICE = "voice"
        const val KIND_VIDEO = "video"
    }
}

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

object VerbaCallHandoff {
    private val started = ConcurrentHashMap<String, VerbaCallJoin>()

    fun hand(join: VerbaCallJoin) {
        started[join.call.ulid] = join
    }

    fun take(callUlid: String): VerbaCallJoin? = started.remove(callUlid)
}

enum class VerbaCallPhase { Incoming, Connecting, Ringing, InCall, Ended, Failed }

data class VerbaCallTile(
    val identity: String,
    val name: String,
    val isLocal: Boolean,
    val isSpeaking: Boolean,
    val isMicrophoneOn: Boolean,
    val video: VideoTrack?,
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
)

enum class VerbaCallNotice { BackgroundFailed, PictureFailed }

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

@OptIn(ExperimentalCamera2Interop::class)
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
    private var backgroundProcessor: VirtualBackgroundVideoProcessor? = null
    private var cameraProvider: CameraXProvider? = null
    private var cameraLifecycle: CallCameraLifecycle? = null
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

    fun answer() {
        if (mutableState.value.phase != VerbaCallPhase.Incoming) {
            return
        }
        mutableState.update { it.copy(phase = VerbaCallPhase.Connecting) }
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
        val next = !mutableState.value.isCameraOn
        mutableState.update { it.copy(isCameraOn = next) }
        scope.launch {
            room?.let { current ->
                if (next) {
                    if (!startCamera(current)) {
                        cameraFailed(current)
                    }
                } else {
                    runCatching { current.localParticipant.setCameraEnabled(false) }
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
                !mutableState.value.isCameraOn || choice == VerbaCallBackground.None -> true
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
        val track = room?.localParticipant?.getTrackPublication(Track.Source.CAMERA)?.track as? LocalVideoTrack ?: return
        val toFront = !mutableState.value.isFrontCamera
        runCatching { track.switchCamera(null, if (toFront) CameraPosition.FRONT else CameraPosition.BACK) }
            .onSuccess { mutableState.update { it.copy(isFrontCamera = toFront) } }
    }

    fun chooseAudio(option: VerbaAudioOption) {
        val handler = audioHandler ?: return
        devices.firstOrNull { VerbaCallRules.optionOf(it) == option }?.let(handler::selectDevice)
    }

    fun onCallEvent(data: String) {
        val call = runCatching { VerbaJson.json.decodeFromString<VerbaCall>(data) }.getOrNull() ?: return
        if (call.ulid != callUlid) {
            return
        }
        mutableState.update { it.copy(call = call) }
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
            val hasOthers = created.remoteParticipants.isNotEmpty()
            val isUnderWay = hasOthers || !isOutgoing || isMeeting
            mutableState.update {
                it.copy(
                    phase = if (isUnderWay) VerbaCallPhase.InCall else VerbaCallPhase.Ringing,
                    connectedAtMillis = if (isUnderWay) System.currentTimeMillis() else null,
                )
            }
            refreshPeople()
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
            VerbaCallTile(
                identity = participant.identity?.value.orEmpty(),
                name = participant.name.orEmpty(),
                isLocal = participant == local,
                isSpeaking = participant.isSpeaking,
                isMicrophoneOn = participant.isMicrophoneEnabled,
                video = (participant.getTrackPublication(Track.Source.CAMERA)?.track as? VideoTrack)?.takeIf { participant.isCameraEnabled },
            )
        }
        val sharedScreen = current.remoteParticipants.values.firstNotNullOfOrNull { participant ->
            val publication = participant.getTrackPublication(Track.Source.SCREEN_SHARE)
            (publication?.track as? VideoTrack)?.takeIf { !publication.muted }?.let { track ->
                VerbaSharedScreen(identity = participant.identity?.value.orEmpty(), name = participant.name.orEmpty(), video = track)
            }
        }
        mutableState.update { it.copy(people = people, sharedScreen = sharedScreen) }
    }

    private fun applyRemoteVideo() {
        val current = room ?: return
        val isReceiving = VerbaCallRules.isReceivingVideo(mutableState.value.isInBackground)
        val cameraQuality = VerbaCallRules.cameraQuality(mutableState.value.isMetered)
        current.remoteParticipants.values
            .flatMap { it.trackPublications.values }
            .filterIsInstance<RemoteTrackPublication>()
            .filter { it.kind == Track.Kind.VIDEO }
            .forEach { publication ->
                runCatching {
                    publication.setEnabled(isReceiving)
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
        val choice = mutableState.value.background
        val processor = runCatching { processorFor(current) }.getOrNull()
        if (processor == null) {
            if (choice != VerbaCallBackground.None) {
                return false
            }
            useCameraPreset(current)
            return runCatching { local.setCameraEnabled(true) }.getOrDefault(false)
        }
        if (!applyBackground(processor, choice)) {
            return false
        }
        val preset = VerbaCallRules.cameraPreset(mutableState.value.isMetered)
        val position = if (mutableState.value.isFrontCamera) CameraPosition.FRONT else CameraPosition.BACK
        val track = runCatching {
            local.createVideoTrack(name = CAMERA_TRACK_NAME, options = LocalVideoTrackOptions(position = position, captureParams = preset.capture), videoProcessor = processor)
        }.getOrNull() ?: return false
        val isPublished = runCatching {
            track.startCapture()
            local.publishVideoTrack(track, VideoTrackPublishOptions(source = Track.Source.CAMERA, videoEncoding = preset.encoding))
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

    private fun processorFor(current: Room): VirtualBackgroundVideoProcessor {
        backgroundProcessor?.let { return it }
        val lifecycle = CallCameraLifecycle()
        val processor = VirtualBackgroundVideoProcessor(current.lkObjects.eglBase, Dispatchers.IO, VerbaCallBackgrounds.BLUR_RADIUS)
        val analysis = ImageAnalysis.Builder()
            .setBackpressureStrategy(ImageAnalysis.STRATEGY_KEEP_ONLY_LATEST)
            .build()
            .apply { setAnalyzer(Dispatchers.IO.asExecutor(), processor.imageAnalyzer) }
        val provider = CameraXHelper.createCameraProvider(lifecycle, arrayOf(analysis))
        if (!provider.isSupported(appContext)) {
            processor.dispose()
            lifecycle.close()
            error("CameraX is not supported on this phone")
        }
        CameraCapturerUtils.registerCameraProvider(provider)
        cameraLifecycle = lifecycle
        cameraProvider = provider
        backgroundProcessor = processor
        return processor
    }

    private suspend fun applyBackground(processor: VirtualBackgroundVideoProcessor, choice: VerbaCallBackground): Boolean {
        when (choice) {
            VerbaCallBackground.None -> processor.enabled = false
            VerbaCallBackground.Blur -> {
                processor.backgroundImage = null
                processor.updateBlurRadius(VerbaCallBackgrounds.BLUR_RADIUS)
                processor.enabled = true
            }
            is VerbaCallBackground.Preset, VerbaCallBackground.Picture -> {
                val image = withContext(Dispatchers.IO) { runCatching { backgrounds.bitmapFor(choice) }.getOrNull() } ?: return false
                processor.backgroundImage = image
                processor.enabled = true
            }
        }
        return true
    }

    private fun releaseCamera() {
        cameraProvider?.let { CameraCapturerUtils.unregisterCameraProvider(it) }
        cameraProvider = null
        backgroundProcessor?.let { runCatching { it.dispose() } }
        backgroundProcessor = null
        cameraLifecycle?.close()
        cameraLifecycle = null
    }

    private fun useCameraPreset(current: Room) {
        val preset = VerbaCallRules.cameraPreset(mutableState.value.isMetered)
        val position = if (mutableState.value.isFrontCamera) CameraPosition.FRONT else CameraPosition.BACK
        current.videoTrackCaptureDefaults = LocalVideoTrackOptions(position = position, captureParams = preset.capture)
        current.videoTrackPublishDefaults = VideoTrackPublishDefaults(videoEncoding = preset.encoding)
    }

    private fun onBackgroundChanged(isInBackground: Boolean) {
        if (mutableState.value.isInBackground == isInBackground) {
            return
        }
        mutableState.update { it.copy(isInBackground = isInBackground) }
        applyRemoteVideo()
        val local = room?.localParticipant ?: return
        if (isInBackground) {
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
        mutableState.update { it.copy(phase = VerbaCallPhase.Failed) }
        release()
    }

    private fun finish(wasUnanswered: Boolean) {
        if (isOver) {
            return
        }
        mutableState.update { it.copy(phase = VerbaCallPhase.Ended, wasUnanswered = wasUnanswered, people = emptyList(), sharedScreen = null) }
        release()
    }

    private fun release() {
        pingJob?.cancel()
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

    private class CallCameraLifecycle : LifecycleOwner {
        private val registry = LifecycleRegistry(this).apply { currentState = Lifecycle.State.RESUMED }

        override val lifecycle: Lifecycle get() = registry

        fun close() {
            registry.currentState = Lifecycle.State.DESTROYED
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

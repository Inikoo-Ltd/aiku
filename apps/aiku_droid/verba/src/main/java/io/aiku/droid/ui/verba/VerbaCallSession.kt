package io.aiku.droid.ui.verba

import android.content.Context
import android.media.AudioDeviceInfo
import android.media.AudioManager
import android.os.Build
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaJson
import io.livekit.android.LiveKit
import io.livekit.android.events.RoomEvent
import io.livekit.android.room.Room
import io.livekit.android.room.participant.Participant
import io.livekit.android.room.track.Track
import io.livekit.android.room.track.VideoTrack
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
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

data class VerbaCallUiState(
    val phase: VerbaCallPhase,
    val call: VerbaCall? = null,
    val people: List<VerbaCallTile> = emptyList(),
    val isMicrophoneOn: Boolean = true,
    val isCameraOn: Boolean = false,
    val isSpeakerOn: Boolean = false,
    val isVideo: Boolean = false,
    val wasUnanswered: Boolean = false,
    val connectedAtMillis: Long? = null,
)

class VerbaCallViewModel(
    private val client: VerbaClient,
    private val appContext: Context,
    val callUlid: String,
    isIncoming: Boolean,
    isVideo: Boolean,
) : ViewModel() {

    private val mutableState = MutableStateFlow(
        VerbaCallUiState(
            phase = if (isIncoming) VerbaCallPhase.Incoming else VerbaCallPhase.Connecting,
            isVideo = isVideo,
            isCameraOn = isVideo,
            isSpeakerOn = isVideo,
        ),
    )
    val state: StateFlow<VerbaCallUiState> = mutableState.asStateFlow()

    private val isOutgoing = !isIncoming
    private var room: Room? = null
    private var pingJob: Job? = null
    private var hasLeft = false

    val activeRoom: Room? get() = room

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
        viewModelScope.launch { client.declineCall(callUlid) }
        mutableState.update { it.copy(phase = VerbaCallPhase.Ended) }
    }

    fun hangUp() {
        leave(isRingTimeout = false)
    }

    fun toggleMicrophone() {
        val next = !mutableState.value.isMicrophoneOn
        mutableState.update { it.copy(isMicrophoneOn = next) }
        viewModelScope.launch { runCatching { room?.localParticipant?.setMicrophoneEnabled(next) } }
    }

    fun toggleCamera() {
        val next = !mutableState.value.isCameraOn
        mutableState.update { it.copy(isCameraOn = next) }
        viewModelScope.launch {
            runCatching { room?.localParticipant?.setCameraEnabled(next) }
            refreshPeople()
        }
    }

    fun toggleSpeaker() {
        val next = !mutableState.value.isSpeakerOn
        mutableState.update { it.copy(isSpeakerOn = next) }
        routeAudio(next)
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
        viewModelScope.launch {
            val join = VerbaCallHandoff.take(callUlid) ?: when (val result = client.joinCall(callUlid)) {
                is GoodsOutResult.Loaded -> result.value
                else -> {
                    mutableState.update { it.copy(phase = VerbaCallPhase.Failed) }
                    return@launch
                }
            }
            mutableState.update { it.copy(call = join.call, isVideo = join.call.isVideo || it.isVideo) }
            val created = LiveKit.create(appContext)
            room = created
            launch { created.events.events.collect { event -> onRoomEvent(event) } }
            val isConnected = runCatching { created.connect(join.url, join.token) }.isSuccess
            if (!isConnected) {
                mutableState.update { it.copy(phase = VerbaCallPhase.Failed) }
                return@launch
            }
            runCatching { created.localParticipant.setMicrophoneEnabled(mutableState.value.isMicrophoneOn) }
            if (mutableState.value.isCameraOn) {
                runCatching { created.localParticipant.setCameraEnabled(true) }
            }
            routeAudio(mutableState.value.isSpeakerOn)
            val hasOthers = created.remoteParticipants.isNotEmpty()
            mutableState.update {
                it.copy(
                    phase = if (hasOthers || !isOutgoing) VerbaCallPhase.InCall else VerbaCallPhase.Ringing,
                    connectedAtMillis = if (hasOthers || !isOutgoing) System.currentTimeMillis() else null,
                )
            }
            refreshPeople()
            startPinging()
            if (isOutgoing && !hasOthers) {
                launch {
                    delay(RING_TIMEOUT_MILLIS)
                    if (mutableState.value.phase == VerbaCallPhase.Ringing) {
                        leave(isRingTimeout = true)
                    }
                }
            }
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
        mutableState.update { it.copy(people = people) }
    }

    private fun startPinging() {
        pingJob?.cancel()
        pingJob = viewModelScope.launch {
            while (isActive) {
                delay(PING_MILLIS)
                client.pingCall(callUlid)
            }
        }
    }

    private fun leave(isRingTimeout: Boolean) {
        if (!hasLeft) {
            hasLeft = true
            viewModelScope.launch { client.leaveCall(callUlid, isRingTimeout) }
        }
        finish(wasUnanswered = isRingTimeout)
    }

    private fun finish(wasUnanswered: Boolean) {
        if (mutableState.value.phase == VerbaCallPhase.Ended) {
            return
        }
        pingJob?.cancel()
        releaseRoom()
        mutableState.update { it.copy(phase = VerbaCallPhase.Ended, wasUnanswered = wasUnanswered, people = emptyList()) }
    }

    private fun releaseRoom() {
        val current = room ?: return
        room = null
        routeAudio(false)
        runCatching {
            current.disconnect()
            current.release()
        }
    }

    private fun routeAudio(isSpeakerOn: Boolean) {
        val audio = appContext.getSystemService(AudioManager::class.java) ?: return
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.S) {
            if (isSpeakerOn) {
                audio.availableCommunicationDevices.firstOrNull { it.type == AudioDeviceInfo.TYPE_BUILTIN_SPEAKER }?.let { audio.setCommunicationDevice(it) }
            } else {
                audio.clearCommunicationDevice()
            }
        } else {
            @Suppress("DEPRECATION")
            audio.isSpeakerphoneOn = isSpeakerOn
        }
    }

    override fun onCleared() {
        if (!hasLeft && mutableState.value.phase in setOf(VerbaCallPhase.InCall, VerbaCallPhase.Ringing, VerbaCallPhase.Connecting) && room != null) {
            hasLeft = true
            val ulid = callUlid
            kotlinx.coroutines.CoroutineScope(kotlinx.coroutines.Dispatchers.IO).launch { client.leaveCall(ulid) }
        }
        pingJob?.cancel()
        releaseRoom()
    }

    companion object {
        const val PING_MILLIS = 20_000L
        const val RING_TIMEOUT_MILLIS = 35_000L
    }
}

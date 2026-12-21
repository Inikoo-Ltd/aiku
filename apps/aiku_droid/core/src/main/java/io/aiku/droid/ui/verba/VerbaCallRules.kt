package io.aiku.droid.ui.verba

import android.Manifest
import android.content.pm.ServiceInfo
import android.os.Build
import com.twilio.audioswitch.AudioDevice
import io.livekit.android.events.DisconnectReason
import io.livekit.android.room.track.VideoPreset169
import io.livekit.android.room.track.VideoQuality

enum class VerbaAudioRoute { Phone, Speaker, Wired, Bluetooth }

data class VerbaAudioOption(val route: VerbaAudioRoute, val deviceName: String)

data class VerbaZoom(val scale: Float = 1f, val offsetX: Float = 0f, val offsetY: Float = 0f) {
    val isZoomed: Boolean get() = scale > 1f
}

enum class VerbaCallEnding { Moved, Over, Dropped }

object VerbaCallRules {
    const val MAX_ZOOM = 5f
    const val DOUBLE_TAP_ZOOM = 2.5f

    fun routeOf(device: AudioDevice): VerbaAudioRoute = when (device) {
        is AudioDevice.BluetoothHeadset -> VerbaAudioRoute.Bluetooth
        is AudioDevice.WiredHeadset -> VerbaAudioRoute.Wired
        is AudioDevice.Speakerphone -> VerbaAudioRoute.Speaker
        is AudioDevice.Earpiece -> VerbaAudioRoute.Phone
    }

    fun optionOf(device: AudioDevice): VerbaAudioOption = VerbaAudioOption(routeOf(device), device.name)

    fun preferredDevices(isVideo: Boolean): List<Class<out AudioDevice>> = listOf(
        AudioDevice.BluetoothHeadset::class.java,
        AudioDevice.WiredHeadset::class.java,
    ) + if (isVideo) {
        listOf(AudioDevice.Speakerphone::class.java, AudioDevice.Earpiece::class.java)
    } else {
        listOf(AudioDevice.Earpiece::class.java, AudioDevice.Speakerphone::class.java)
    }

    fun needsRouteChoice(options: List<VerbaAudioOption>): Boolean = options.size > 2

    fun quickSwitch(options: List<VerbaAudioOption>, current: VerbaAudioOption?): VerbaAudioOption? =
        options.firstOrNull { it != current }.takeIf { options.size == 2 }

    fun cameraQuality(isMetered: Boolean): VideoQuality = if (isMetered) VideoQuality.LOW else VideoQuality.HIGH

    fun cameraPreset(isMetered: Boolean): VideoPreset169 = if (isMetered) VideoPreset169.H360 else VideoPreset169.H720

    fun isReceivingVideo(isInBackground: Boolean): Boolean = !isInBackground

    fun zoomed(current: VerbaZoom, zoom: Float, panX: Float, panY: Float, width: Float, height: Float): VerbaZoom {
        val scale = (current.scale * zoom).coerceIn(1f, MAX_ZOOM)
        if (scale == 1f) {
            return VerbaZoom()
        }
        val limitX = (scale - 1f) * width / 2f
        val limitY = (scale - 1f) * height / 2f
        return VerbaZoom(
            scale = scale,
            offsetX = (current.offsetX + panX).coerceIn(-limitX, limitX),
            offsetY = (current.offsetY + panY).coerceIn(-limitY, limitY),
        )
    }

    fun frameRatio(width: Int, height: Int): Float = if (width > 0 && height > 0) width.toFloat() / height else 0f

    fun doubleTapped(current: VerbaZoom): VerbaZoom = if (current.isZoomed) VerbaZoom() else VerbaZoom(scale = DOUBLE_TAP_ZOOM)

    fun serviceTypes(isCameraOn: Boolean, hasCameraPermission: Boolean, sdk: Int = Build.VERSION.SDK_INT): Int {
        if (sdk < Build.VERSION_CODES.R) {
            return 0
        }
        val microphone = ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE
        return if (isCameraOn && hasCameraPermission) microphone or ServiceInfo.FOREGROUND_SERVICE_TYPE_CAMERA else microphone
    }

    fun nearbyDevicesPermission(sdk: Int = Build.VERSION.SDK_INT): String? =
        Manifest.permission.BLUETOOTH_CONNECT.takeIf { sdk >= Build.VERSION_CODES.S }

    fun endingOf(reason: DisconnectReason?): VerbaCallEnding = when (reason) {
        DisconnectReason.DUPLICATE_IDENTITY -> VerbaCallEnding.Moved
        DisconnectReason.PARTICIPANT_REMOVED, DisconnectReason.ROOM_DELETED, DisconnectReason.CLIENT_INITIATED -> VerbaCallEnding.Over
        else -> VerbaCallEnding.Dropped
    }

    fun isAnsweredWhileRinging(phase: VerbaCallPhase, call: VerbaCall): Boolean = phase == VerbaCallPhase.Ringing && call.answeredAt != null

    fun staysOpen(phase: VerbaCallPhase): Boolean = isLive(phase) || phase == VerbaCallPhase.Lost

    fun titleOf(call: VerbaCall?, myId: Long, opened: String, meeting: String, nameOf: (Long?, String) -> String): String = when {
        call == null -> opened
        call.conversationType == VerbaCall.TYPE_MEETING -> call.conversationName?.takeIf { it.isNotBlank() } ?: meeting
        call.isDirect && call.startedByUserId != null && call.startedByUserId != myId && !call.startedByName.isNullOrBlank() -> nameOf(call.startedByUserId, call.startedByName)
        else -> opened
    }

    fun isLive(phase: VerbaCallPhase): Boolean = phase in setOf(VerbaCallPhase.Connecting, VerbaCallPhase.Ringing, VerbaCallPhase.InCall)
}

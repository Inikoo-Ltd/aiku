package io.aiku.droid.ui.verba

import android.Manifest
import android.content.pm.ServiceInfo
import android.os.Build
import com.twilio.audioswitch.AudioDevice
import io.livekit.android.room.track.VideoPreset169
import io.livekit.android.room.track.VideoQuality
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaCallRulesTest {

    private val phone = VerbaAudioOption(VerbaAudioRoute.Phone, "Earpiece")
    private val speaker = VerbaAudioOption(VerbaAudioRoute.Speaker, "Speakerphone")
    private val headset = VerbaAudioOption(VerbaAudioRoute.Bluetooth, "Jabra Evolve2")

    @Test
    fun `a headset always wins and video calls start on the speaker`() {
        val voice = VerbaCallRules.preferredDevices(isVideo = false)
        val video = VerbaCallRules.preferredDevices(isVideo = true)

        assertEquals(AudioDevice.BluetoothHeadset::class.java, voice.first())
        assertEquals(AudioDevice.WiredHeadset::class.java, voice[1])
        assertTrue(voice.indexOf(AudioDevice.Earpiece::class.java) < voice.indexOf(AudioDevice.Speakerphone::class.java))
        assertTrue(video.indexOf(AudioDevice.Speakerphone::class.java) < video.indexOf(AudioDevice.Earpiece::class.java))
    }

    @Test
    fun `with only phone and speaker the audio button switches, with a headset it asks`() {
        assertFalse(VerbaCallRules.needsRouteChoice(listOf(phone, speaker)))
        assertEquals(speaker, VerbaCallRules.quickSwitch(listOf(phone, speaker), phone))
        assertEquals(phone, VerbaCallRules.quickSwitch(listOf(phone, speaker), speaker))

        assertTrue(VerbaCallRules.needsRouteChoice(listOf(phone, speaker, headset)))
        assertNull(VerbaCallRules.quickSwitch(listOf(phone, speaker, headset), headset))
        assertNull(VerbaCallRules.quickSwitch(emptyList(), null))
    }

    @Test
    fun `mobile data lowers camera video both ways`() {
        assertEquals(VideoQuality.LOW, VerbaCallRules.cameraQuality(isMetered = true))
        assertEquals(VideoQuality.HIGH, VerbaCallRules.cameraQuality(isMetered = false))
        assertEquals(VideoPreset169.H360, VerbaCallRules.cameraPreset(isMetered = true))
        assertEquals(VideoPreset169.H720, VerbaCallRules.cameraPreset(isMetered = false))
    }

    @Test
    fun `video stops coming in while the app is in the background`() {
        assertTrue(VerbaCallRules.isReceivingVideo(isInBackground = false))
        assertFalse(VerbaCallRules.isReceivingVideo(isInBackground = true))
    }

    @Test
    fun `pinch zoom stays between full size and five times and never pans off the screen`() {
        val start = VerbaZoom()

        val zoomedIn = VerbaCallRules.zoomed(start, zoom = 3f, panX = 500f, panY = -500f, width = 400f, height = 300f)
        assertEquals(3f, zoomedIn.scale)
        assertEquals(400f, zoomedIn.offsetX)
        assertEquals(-300f, zoomedIn.offsetY)

        assertEquals(VerbaCallRules.MAX_ZOOM, VerbaCallRules.zoomed(zoomedIn, zoom = 10f, panX = 0f, panY = 0f, width = 400f, height = 300f).scale)
        assertEquals(VerbaZoom(), VerbaCallRules.zoomed(zoomedIn, zoom = 0.1f, panX = 0f, panY = 0f, width = 400f, height = 300f))
        assertEquals(VerbaZoom(), VerbaCallRules.zoomed(start, zoom = 1f, panX = 80f, panY = 80f, width = 400f, height = 300f))
    }

    @Test
    fun `double tap zooms in and back out`() {
        val zoomedIn = VerbaCallRules.doubleTapped(VerbaZoom())

        assertEquals(VerbaCallRules.DOUBLE_TAP_ZOOM, zoomedIn.scale)
        assertEquals(VerbaZoom(), VerbaCallRules.doubleTapped(zoomedIn.copy(offsetX = 40f)))
    }

    @Test
    fun `the call keeps the microphone in the background and adds the camera only when it is on and allowed`() {
        val microphone = ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE
        val camera = ServiceInfo.FOREGROUND_SERVICE_TYPE_CAMERA

        assertEquals(microphone, VerbaCallRules.serviceTypes(isCameraOn = false, hasCameraPermission = true, sdk = Build.VERSION_CODES.UPSIDE_DOWN_CAKE))
        assertEquals(microphone or camera, VerbaCallRules.serviceTypes(isCameraOn = true, hasCameraPermission = true, sdk = Build.VERSION_CODES.UPSIDE_DOWN_CAKE))
        assertEquals(microphone, VerbaCallRules.serviceTypes(isCameraOn = true, hasCameraPermission = false, sdk = Build.VERSION_CODES.UPSIDE_DOWN_CAKE))
        assertEquals(0, VerbaCallRules.serviceTypes(isCameraOn = true, hasCameraPermission = true, sdk = Build.VERSION_CODES.Q))
    }

    @Test
    fun `Bluetooth headsets need the nearby devices permission from Android 12`() {
        assertEquals(Manifest.permission.BLUETOOTH_CONNECT, VerbaCallRules.nearbyDevicesPermission(sdk = Build.VERSION_CODES.S))
        assertNull(VerbaCallRules.nearbyDevicesPermission(sdk = Build.VERSION_CODES.R))
    }

    @Test
    fun `only a call that is connecting, ringing or under way is live`() {
        assertTrue(VerbaCallRules.isLive(VerbaCallPhase.Connecting))
        assertTrue(VerbaCallRules.isLive(VerbaCallPhase.Ringing))
        assertTrue(VerbaCallRules.isLive(VerbaCallPhase.InCall))
        assertFalse(VerbaCallRules.isLive(VerbaCallPhase.Incoming))
        assertFalse(VerbaCallRules.isLive(VerbaCallPhase.Ended))
        assertFalse(VerbaCallRules.isLive(VerbaCallPhase.Failed))
    }

    @Test
    fun `a shared screen keeps its own shape and a frame without a size has none yet`() {
        assertEquals(16f / 9f, VerbaCallRules.frameRatio(1920, 1080), 0.0001f)
        assertEquals(1440f / 900f, VerbaCallRules.frameRatio(1440, 900), 0.0001f)
        assertEquals(0f, VerbaCallRules.frameRatio(0, 1080), 0f)
        assertEquals(0f, VerbaCallRules.frameRatio(1920, 0), 0f)
    }
}

package io.aiku.droid.ui.verba

import android.Manifest
import android.content.pm.ServiceInfo
import android.os.Build
import com.twilio.audioswitch.AudioDevice
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJoinState
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMyPresence
import io.aiku.droid.data.api.VerbaQuietHours
import io.livekit.android.events.DisconnectReason
import io.livekit.android.room.track.VideoPreset169
import io.livekit.android.room.track.VideoQuality
import kotlinx.serialization.json.JsonObject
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

    private val me = 7L
    private val direct = VerbaCall(ulid = "C1", conversationUlid = "D1", conversationType = "dm", isDirect = true, startedByUserId = 3, startedByName = "Ana", presentUserIds = listOf(3), joinedUserIds = listOf(3), elapsedSeconds = 5)
    private val meeting = VerbaCall(ulid = "M1", conversationType = "meeting", conversationName = "Supplier catch-up", startedByUserId = 3, startedByName = "Ana", answeredAt = "2026-12-21T09:00:00Z", presentUserIds = listOf(3, 4), joinedUserIds = listOf(3, 4))
    private val ringingInvite = VerbaCallInvite(userId = me, state = VerbaCallInvite.STATE_RINGING, invitedById = 4, invitedByName = "Ben", rungAt = "2026-12-21T09:01:00Z")

    @Test
    fun `a direct call rings until it is answered, ended or silenced`() {
        assertEquals(VerbaRingKind.Direct, VerbaRingRules.ringOf(direct, me)?.kind)
        assertNull(VerbaRingRules.ringOf(direct, 3))
        assertNull(VerbaRingRules.ringOf(direct.copy(answeredAt = "2026-12-21T09:00:00Z"), me))
        assertTrue(VerbaCallRules.isAnsweredWhileRinging(VerbaCallPhase.Ringing, direct.copy(answeredAt = "2026-12-21T09:00:00Z")))
        assertFalse(VerbaCallRules.isAnsweredWhileRinging(VerbaCallPhase.Ringing, direct))
        assertFalse(VerbaCallRules.isAnsweredWhileRinging(VerbaCallPhase.Lost, direct.copy(answeredAt = "2026-12-21T09:00:00Z")))
        assertNull(VerbaRingRules.ringOf(direct.copy(endedAt = "2026-12-21T09:00:00Z"), me))
        assertNull(VerbaRingRules.ringOf(direct.copy(silencedUserIds = listOf(me)), me))
        assertTrue(VerbaRingRules.isStillRinging(direct.copy(silencedUserIds = listOf(me)), me))
    }

    @Test
    fun `an invite into a running meeting rings, someone starting your meeting only tells you`() {
        val invited = VerbaRingRules.ringOf(meeting.copy(invites = listOf(ringingInvite)), me)
        val started = VerbaRingRules.ringOf(meeting, me)

        assertEquals(VerbaRingKind.Invite, invited?.kind)
        assertEquals("Ben", invited?.callerName)
        assertTrue(invited?.routeOf("Supplier catch-up", withCamera = false)?.isAnswering == true)
        assertEquals(VerbaRingKind.MeetingStarted, started?.kind)
        assertFalse(started!!.isRinging)
        assertFalse(started.routeOf("Supplier catch-up", withCamera = false).isIncoming)
        assertEquals(VerbaRingKind.MeetingStarted, VerbaRingRules.ringOf(meeting.copy(conversationType = "group"), me)?.kind)
        assertNull(VerbaRingRules.ringOf(meeting.copy(joinedUserIds = listOf(3, me)), me))
        assertNull(VerbaRingRules.ringOf(meeting.copy(invites = listOf(ringingInvite.copy(state = VerbaCallInvite.STATE_DECLINED))), me))
        assertTrue(VerbaRingRules.isStillRinging(meeting.copy(invites = listOf(ringingInvite)), me))
    }

    @Test
    fun `a ring stops after its time, when handled and during do not disturb, and rings again when called again`() {
        val state = VerbaRingRules.received(VerbaIncomingState(), direct, me, nowMillis = 100_000)

        assertEquals(1, VerbaRingRules.ringsIn(state, me, nowMillis = 100_000, isQuiet = false).size)
        assertTrue(VerbaRingRules.ringsIn(state, me, nowMillis = 100_000, isQuiet = true).isEmpty())
        assertTrue(VerbaRingRules.ringsIn(state, me, nowMillis = 130_000, isQuiet = false).isEmpty())
        assertTrue(VerbaRingRules.ringsIn(VerbaRingRules.settled(state, "C1"), me, nowMillis = 100_000, isQuiet = false).isEmpty())

        val invited = meeting.copy(invites = listOf(ringingInvite))
        val declined = VerbaRingRules.settled(VerbaRingRules.received(VerbaIncomingState(), invited, me, 0), "M1")
        val again = VerbaRingRules.received(declined, invited.copy(invites = listOf(ringingInvite.copy(rungAt = "2026-12-21T09:05:00Z"))), me, 60_000)
        assertTrue(VerbaRingRules.ringsIn(declined, me, 0, isQuiet = false).isEmpty())
        assertEquals(1, VerbaRingRules.ringsIn(again, me, 60_000, isQuiet = false).size)
    }

    @Test
    fun `reloading drops calls that are over and keeps what arrived meanwhile`() {
        val state = VerbaRingRules.received(VerbaRingRules.received(VerbaIncomingState(), direct, me, 100), meeting, me, 300)

        assertEquals(setOf("M1"), VerbaRingRules.reloaded(state, emptyList(), me, askedAtMillis = 200, nowMillis = 400).calls.keys)
        assertTrue(VerbaRingRules.received(state, direct.copy(endedAt = "x"), me, 500).calls.keys == setOf("M1"))
    }

    @Test
    fun `only a direct call fills the screen, and never during a call`() {
        val rings = listOfNotNull(VerbaRingRules.ringOf(meeting, me), VerbaRingRules.ringOf(direct, me))

        assertEquals("C1", VerbaRingRules.fullScreenRing(rings, isInCall = false, folded = emptySet())?.callUlid)
        assertNull(VerbaRingRules.fullScreenRing(rings, isInCall = true, folded = emptySet()))
        assertNull(VerbaRingRules.fullScreenRing(rings, isInCall = false, folded = setOf("C1")))
    }

    @Test
    fun `the reason a call stopped decides between moved, over and dropped`() {
        assertEquals(VerbaCallEnding.Moved, VerbaCallRules.endingOf(DisconnectReason.DUPLICATE_IDENTITY))
        assertEquals(VerbaCallEnding.Over, VerbaCallRules.endingOf(DisconnectReason.ROOM_DELETED))
        assertEquals(VerbaCallEnding.Over, VerbaCallRules.endingOf(DisconnectReason.PARTICIPANT_REMOVED))
        assertEquals(VerbaCallEnding.Dropped, VerbaCallRules.endingOf(DisconnectReason.CONNECTION_TIMEOUT))
        assertEquals(VerbaCallEnding.Dropped, VerbaCallRules.endingOf(null))
        assertFalse(VerbaCallRules.isLive(VerbaCallPhase.Lost))
        assertTrue(VerbaCallRules.staysOpen(VerbaCallPhase.Lost))
        assertFalse(VerbaCallRules.staysOpen(VerbaCallPhase.Ended))
    }

    @Test
    fun `left behind in a direct call only after the other was there`() {
        val mine = VerbaCallTile(identity = "7", name = "Me", isLocal = true, isSpeaking = false, isMicrophoneOn = true, video = null)
        val alone = VerbaCallUiState(phase = VerbaCallPhase.InCall, call = direct.copy(answeredAt = "x"), people = listOf(mine), hasMetOthers = true)

        assertTrue(alone.isLeftAlone)
        assertFalse(alone.copy(hasMetOthers = false).isLeftAlone)
        assertFalse(alone.copy(isReconnecting = true).isLeftAlone)
        assertFalse(alone.copy(people = listOf(mine, mine.copy(identity = "3", isLocal = false))).isLeftAlone)
        assertFalse(alone.copy(call = meeting).isLeftAlone)
        assertFalse(alone.hasChat)
        assertTrue(alone.copy(call = meeting).hasChat)
    }

    @Test
    fun `a call is named after the caller or the meeting`() {
        val nameOf = { id: Long?, name: String -> if (id == 3L) "Annie" else name }

        assertEquals("Annie", VerbaCallRules.titleOf(direct, me, opened = "Ana is calling you", meeting = "Meeting", nameOf = nameOf))
        assertEquals("Ben", VerbaCallRules.titleOf(direct, 3, opened = "Ben", meeting = "Meeting", nameOf = nameOf))
        assertEquals("Supplier catch-up", VerbaCallRules.titleOf(meeting, me, opened = "x", meeting = "Meeting", nameOf = nameOf))
        assertEquals("Meeting", VerbaCallRules.titleOf(meeting.copy(conversationName = null), me, opened = "x", meeting = "Meeting", nameOf = nameOf))
    }

    @Test
    fun `do not disturb covers a pause and quiet hours over midnight`() {
        val zone = java.time.ZoneId.of("Europe/London")
        val night = java.time.Instant.parse("2026-12-21T23:30:00Z")
        val noon = java.time.Instant.parse("2026-12-21T12:00:00Z")
        val quiet = VerbaMyPresence(quietHours = VerbaQuietHours(from = "22:00", to = "07:00"))

        assertTrue(VerbaPresenceRules.isQuiet(quiet, night, zone))
        assertFalse(VerbaPresenceRules.isQuiet(quiet, noon, zone))
        assertTrue(VerbaPresenceRules.isQuiet(VerbaMyPresence(focusUntil = "2026-12-21T13:00:00Z"), noon, zone))
        assertFalse(VerbaPresenceRules.isQuiet(null, night, zone))
    }

    @Test
    fun `noise, echo and volume are on until switched off`() {
        val options = VerbaMicrophoneCleaning().copy(isEchoRemoved = false).asOptions()

        assertTrue(options.noiseSuppression)
        assertFalse(options.echoCancellation)
        assertTrue(options.autoGainControl)
    }

    @Test
    fun `work chats close only once joining is overdue`() {
        val overdue = VerbaJoinState(ops = JsonObject(emptyMap()), isDeadlinePassed = true)

        assertTrue(VerbaJoinRules.isOpsClosed("DeliveryNote", overdue))
        assertFalse(VerbaJoinRules.isOpsClosed("DeliveryNote", overdue.copy(isDeadlinePassed = false)))
        assertFalse(VerbaJoinRules.isOpsClosed("DeliveryNote", overdue.copy(ops = null)))
        assertFalse(VerbaJoinRules.isOpsClosed(null, overdue))
        assertFalse(VerbaJoinRules.isOpsClosed("DeliveryNote", null))
    }

    @Test
    fun `a chat with a colleague closes until Slack is connected and the chat with Aiku stays open`() {
        val join = VerbaJson.json.decodeFromString<VerbaJoinState>("""{"dm":{"state":"join"},"ops":null,"web_url":"https://app.aiku.io/vx"}""")
        val colleague = VerbaJson.json.decodeFromString<VerbaConversation>("""{"ulid":"01A","type":"dm","is_bot_direct":false}""")

        assertTrue(VerbaJoinRules.isDirectClosed(colleague, join))
        assertFalse(VerbaJoinRules.isDirectClosed(colleague, join.copy(dm = null)))
        assertFalse(VerbaJoinRules.isDirectClosed(colleague, null))
        assertFalse(VerbaJoinRules.isDirectClosed(colleague.copy(isBotDirect = true), join))
        assertFalse(VerbaJoinRules.isDirectClosed(colleague.copy(isBotDirect = null), join))
        assertFalse(VerbaJoinRules.isDirectClosed(colleague.copy(type = "group"), join))
        assertFalse(VerbaJoinRules.isDirectClosed(null, join))
    }
}

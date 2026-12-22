package io.aiku.droid.ui.verba

import io.livekit.android.room.participant.ConnectionQuality
import io.livekit.android.room.track.VideoPreset169
import io.livekit.android.room.track.VideoQuality
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaCallMeetingTest {

    @Test
    fun `chat text is cleaned like the web`() {
        assertEquals("a b\n\nc", VerbaMeetingChat.clean("  a‮b\r\n\r\n\r\n\nc \u0007"))
        assertEquals("tab here", VerbaMeetingChat.clean("tab\there"))
    }

    @Test
    fun `chat payload round trips and rejects bad payloads`() {
        assertEquals("Hello there", VerbaMeetingChat.read(VerbaMeetingChat.encode("Hello there")))
        assertNull(VerbaMeetingChat.read("{\"m\":3}".encodeToByteArray()))
        assertNull(VerbaMeetingChat.read("not json".encodeToByteArray()))
        assertNull(VerbaMeetingChat.read(VerbaMeetingChat.encode("x".repeat(VerbaMeetingChat.MAX_LENGTH + 1))))
        assertNull(VerbaMeetingChat.read(VerbaMeetingChat.encode("   ")))
    }

    @Test
    fun `chat groups lines from one sender within five minutes`() {
        val first = VerbaChatLine(1, "u-1", "Ana", isMine = false, isGuest = false, text = "a", atMillis = 0)
        val second = first.copy(id = 2, atMillis = 60_000)
        val late = first.copy(id = 3, atMillis = 60_000 + 5 * 60_000)
        val other = first.copy(id = 4, identity = "u-2", atMillis = 400_000)
        val lines = listOf(first, second, late, other)
        assertFalse(VerbaMeetingChat.continuesPrevious(lines, 0))
        assertTrue(VerbaMeetingChat.continuesPrevious(lines, 1))
        assertFalse(VerbaMeetingChat.continuesPrevious(lines, 2))
        assertFalse(VerbaMeetingChat.continuesPrevious(lines, 3))
    }

    @Test
    fun `chat keeps the last three hundred messages`() {
        var lines = emptyList<VerbaChatLine>()
        repeat(VerbaMeetingChat.MAX_MESSAGES + 5) { index ->
            lines = VerbaMeetingChat.added(lines, VerbaChatLine(index.toLong(), "u", "U", isMine = true, isGuest = false, text = "$index", atMillis = 0))
        }
        assertEquals(VerbaMeetingChat.MAX_MESSAGES, lines.size)
        assertEquals(5L, lines.first().id)
        assertTrue(VerbaMeetingChat.isGuest("guest-01HX"))
        assertFalse(VerbaMeetingChat.isGuest("user-7"))
    }

    @Test
    fun `rate limiter allows a burst then refills`() {
        val limiter = VerbaRateLimiter(perSecond = 1.0, burst = 5.0)
        repeat(5) { assertTrue(limiter.allow("a", 1, 0)) }
        assertFalse(limiter.allow("a", 1, 0))
        assertTrue(limiter.allow("b", 1, 0))
        assertTrue(limiter.allow("a", 1, 1_000))
        assertFalse(limiter.allow("a", 1, 1_000))
    }

    @Test
    fun `colour index matches the web hash`() {
        assertEquals(VerbaCallData.colourIndex("user-12", 8), VerbaCallData.colourIndex("user-12", 8))
        var hash = 0
        "user-12".forEach { hash = hash * 31 + it.code }
        assertEquals((kotlin.math.abs(hash.toLong()) % 8).toInt(), VerbaCallData.colourIndex("user-12", 8))
    }

    @Test
    fun `marks round trip through the web format`() {
        val marks = listOf(
            VerbaMark.Pointer("s", 0.25f, 0.5f),
            VerbaMark.PointerGone("s"),
            VerbaMark.Clear("s"),
            VerbaMark.DrawingOff("s", isOff = true),
            VerbaMark.Stroke("s", 3, listOf(0.1f, 0.2f, 0.3f, 0.4f), isLast = true),
            VerbaMark.Stroke("s", 4, listOf(0.5f, 0.5f), isLast = false),
        )
        marks.forEach { assertEquals(it, VerbaMarks.read(VerbaMarks.encode(it))) }
    }

    @Test
    fun `marks are clamped and bad ones refused`() {
        assertEquals(VerbaMark.Pointer("s", 1f, 0f), VerbaMarks.read("{\"t\":\"p\",\"s\":\"s\",\"x\":4,\"y\":-2}".encodeToByteArray()))
        assertNull(VerbaMarks.read("{\"t\":\"d\",\"s\":\"s\",\"k\":1,\"p\":[0.1]}".encodeToByteArray()))
        assertNull(VerbaMarks.read("{\"t\":\"d\",\"s\":\"s\",\"k\":\"1\",\"p\":[0.1,0.2]}".encodeToByteArray()))
        assertNull(VerbaMarks.read("{\"t\":\"p\",\"x\":0.1,\"y\":0.2}".encodeToByteArray()))
        assertNull(VerbaMarks.read("{\"t\":\"z\",\"s\":\"s\"}".encodeToByteArray()))
        val tooMany = (1..130).joinToString(",") { "0.5" }
        assertNull(VerbaMarks.read("{\"t\":\"d\",\"s\":\"s\",\"k\":1,\"p\":[$tooMany]}".encodeToByteArray()))
        assertEquals(2, VerbaMarks.pointsIn(VerbaMark.Stroke("s", 1, listOf(0f, 0f, 1f, 1f), isLast = false)))
        assertFalse(VerbaMarks.isStep(0.5f to 0.5f, 0.5005f, 0.5f))
        assertTrue(VerbaMarks.isStep(null, 0.5f, 0.5f))
    }

    @Test
    fun `mark board fades strokes and forgets them`() {
        val board = VerbaMarkBoard()
        board.apply("a", "Ana", VerbaMark.Stroke("s", 1, listOf(0.1f, 0.1f, 0.2f, 0.2f), isLast = false), 0)
        board.apply("a", "Ana", VerbaMark.Stroke("s", 1, emptyList(), isLast = true), 100)
        val stroke = board.people.getValue("a").strokes.getValue(1)
        assertEquals(1f, board.strokeAlpha(stroke, 100 + VerbaMarkBoard.FADE_AFTER_MILLIS))
        assertEquals(0.5f, board.strokeAlpha(stroke, 100 + VerbaMarkBoard.FADE_AFTER_MILLIS + VerbaMarkBoard.FADE_MILLIS / 2), 0.01f)
        assertTrue(board.prune(100 + VerbaMarkBoard.FADE_AFTER_MILLIS))
        assertFalse(board.prune(100 + VerbaMarkBoard.FADE_AFTER_MILLIS + VerbaMarkBoard.FADE_MILLIS + VerbaMarkBoard.POINTER_MILLIS + 1))
    }

    @Test
    fun `clear removes only that person`() {
        val board = VerbaMarkBoard()
        board.apply("a", "Ana", VerbaMark.Pointer("s", 0.1f, 0.1f), 0)
        board.apply("b", "Ben", VerbaMark.Pointer("s", 0.2f, 0.2f), 0)
        board.apply("a", "Ana", VerbaMark.Clear("s"), 10)
        assertEquals(setOf("b"), board.people.keys)
    }

    @Test
    fun `data mode sets camera quality and reception`() {
        assertEquals(VideoPreset169.H360, VerbaDataModes.cameraPreset(VerbaDataMode.Low, isMetered = false))
        assertEquals(VerbaCallRules.cameraPreset(false), VerbaDataModes.cameraPreset(VerbaDataMode.Auto, isMetered = false))
        assertEquals(VideoQuality.LOW, VerbaDataModes.cameraQuality(VerbaDataMode.Low, isMetered = false))
        assertFalse(VerbaDataModes.receivesCamera(VerbaDataMode.Audio, isInBackground = false))
        assertTrue(VerbaDataModes.receivesCamera(VerbaDataMode.Low, isInBackground = false))
        assertFalse(VerbaDataModes.allowsCamera(VerbaDataMode.Audio))
        assertEquals(VerbaDataMode.Auto, VerbaDataMode.of("nonsense"))
        assertEquals(VerbaDataMode.Low, VerbaDataMode.of("low"))
        assertEquals(VerbaSignal.Weak, VerbaDataModes.signalOf(ConnectionQuality.POOR))
        assertNull(VerbaDataModes.signalOf(ConnectionQuality.UNKNOWN))
    }

    @Test
    fun `layout picks the focus tile and pages`() {
        val keys = listOf("me", "a", "b", "c")
        assertEquals("b", VerbaCallLayouts.focusKey(keys, "me", pinnedKey = "b", lastSpeakerKey = "c"))
        assertEquals("c", VerbaCallLayouts.focusKey(keys, "me", pinnedKey = "gone", lastSpeakerKey = "c"))
        assertEquals("a", VerbaCallLayouts.focusKey(keys, "me", pinnedKey = null, lastSpeakerKey = null))
        assertEquals(2, VerbaCallLayouts.pageCount(5, VerbaCallLayouts.perPage(isLandscape = false)))
        assertEquals(1, VerbaCallLayouts.pageCount(6, VerbaCallLayouts.perPage(isLandscape = true)))
        assertFalse(VerbaCallLayouts.canChooseLayout(2, hasSharedScreen = false))
        assertFalse(VerbaCallLayouts.canChooseLayout(4, hasSharedScreen = true))
        assertTrue(VerbaCallLayouts.canChooseLayout(3, hasSharedScreen = false))
    }

    @Test
    fun `recording starter is read from room metadata`() {
        assertEquals("Ana", VerbaRecordings.startedBy("{\"recording\":{\"by\":\"Ana\"}}"))
        assertNull(VerbaRecordings.startedBy("{\"recording\":null}"))
        assertNull(VerbaRecordings.startedBy(""))
        assertNull(VerbaRecordings.startedBy(null))
    }

    @Test
    fun `pending invites leave out people already in the call`() {
        val call = VerbaCall(
            ulid = "c",
            presentUserIds = listOf(1),
            invites = listOf(VerbaCallInvite(userId = 1, state = VerbaCallInvite.STATE_RINGING), VerbaCallInvite(userId = 2, state = VerbaCallInvite.STATE_DECLINED)),
        )
        assertEquals(listOf(2L), call.pendingInvites().map { it.userId })
    }

    private fun tile(identity: String, isLocal: Boolean = false, isMicrophoneOn: Boolean = true, isSharingScreen: Boolean = false) =
        VerbaCallTile(identity = identity, name = "N", isLocal = isLocal, isSpeaking = false, isMicrophoneOn = isMicrophoneOn, video = null, isGuest = VerbaMeetingChat.isGuest(identity), isSharingScreen = isSharingScreen)

    private val meeting = VerbaCall(ulid = "c", conversationType = VerbaCall.TYPE_MEETING, meetingUrl = "https://x/meet/abc", hostUserId = 7)

    @Test
    fun `only the host sees host actions, and never on themselves or the host`() {
        assertTrue(VerbaHostRules.actionsFor(meeting, myId = 9, person = tile("4")).isEmpty)
        assertTrue(VerbaHostRules.actionsFor(meeting, myId = 7, person = tile("7", isLocal = true)).isEmpty)
        assertTrue(VerbaHostRules.actionsFor(meeting.copy(hostUserId = null), myId = 7, person = tile("4")).isEmpty)

        val colleague = VerbaHostRules.actionsFor(meeting, myId = 7, person = tile("4", isSharingScreen = true))
        assertTrue(colleague.canMute && colleague.canStopScreenShare && colleague.canRemove && colleague.canMakeHost)
        assertFalse(colleague.canAllowScreenShare)

        val guest = VerbaHostRules.actionsFor(meeting.copy(screenShareBlockedIdentities = listOf("guest-01J")), myId = 7, person = tile("guest-01J", isMicrophoneOn = false))
        assertFalse(guest.canLetSpeak || guest.canStopScreenShare || guest.canMakeHost)
        assertTrue(guest.canMute && guest.canAllowScreenShare && guest.canRemove)
    }

    @Test
    fun `lock and guest removal stay open in ordinary calls and are the host's in a meeting`() {
        assertTrue(VerbaHostRules.mayManageMeeting(VerbaCall(ulid = "d"), myId = 9))
        assertFalse(VerbaHostRules.mayManageMeeting(meeting.copy(hostUserId = null), myId = 9))
        assertTrue(VerbaHostRules.mayManageMeeting(meeting, myId = 7))
        assertFalse(VerbaHostRules.mayManageMeeting(meeting, myId = 9))
        assertNull(VerbaHostRules.hostOf(VerbaCall(ulid = "d", hostUserId = 7)))
        assertTrue(VerbaHostRules.isHostIdentity(meeting, "7"))
        assertTrue(VerbaHostRules.isRemoved(meeting.copy(removedUserIds = listOf(9)), myId = 9))
        assertFalse(VerbaHostRules.isRemoved(meeting, myId = 9))
        assertTrue(VerbaHostRules.isRemovedFromMeeting(meeting.copy(removedUserIds = listOf(9)), myId = 9, isParticipantRemoved = true))
        assertFalse(VerbaHostRules.isRemovedFromMeeting(meeting.copy(removedUserIds = listOf(9)), myId = 9, isParticipantRemoved = false))
        assertFalse(VerbaHostRules.isRemovedFromMeeting(VerbaCall(ulid = "d", removedUserIds = listOf(9)), myId = 9, isParticipantRemoved = true))
    }

    @Test
    fun `host messages are read by kind and anything else is ignored`() {
        assertEquals(VerbaHostNotice(VerbaHostNoticeKind.Muted, "Ana"), VerbaHostRules.read("""{"kind":"muted","by":"Ana"}""".encodeToByteArray()))
        assertEquals(VerbaHostNoticeKind.Removed, VerbaHostRules.read("""{"kind":"removed","by":"Ana"}""".encodeToByteArray())?.kind)
        assertNull(VerbaHostRules.read("""{"kind":"kicked"}""".encodeToByteArray()))
        assertNull(VerbaHostRules.read("nope".encodeToByteArray()))
    }

    @Test
    fun `the call reads the host, removed people and blocked sharers`() {
        val call = io.aiku.droid.data.api.VerbaJson.json.decodeFromString<VerbaCall>(
            """{"ulid":"c","host_user_id":7,"removed_user_ids":[9],"screen_share_blocked_identities":["4","guest-01J"]}""",
        )
        assertEquals(7L, call.hostUserId)
        assertEquals(listOf(9L), call.removedUserIds)
        assertEquals(listOf("4", "guest-01J"), call.screenShareBlockedIdentities)
    }

    @Test
    fun `a host-muted person gets Let speak instead of Mute, and a self-muted one still gets Mute`() {
        val held = meeting.copy(micBlockedIdentities = listOf("4"))
        val hostMuted = VerbaHostRules.actionsFor(held, myId = 7, person = tile("4", isMicrophoneOn = false))
        assertTrue(hostMuted.canLetSpeak)
        assertFalse(hostMuted.canMute)
        val selfMuted = VerbaHostRules.actionsFor(held, myId = 7, person = tile("5", isMicrophoneOn = false))
        assertTrue(selfMuted.canMute)
        assertFalse(selfMuted.canLetSpeak)
        assertEquals(
            listOf(VerbaHostMenuItem.LetSpeak, VerbaHostMenuItem.MakeHost, VerbaHostMenuItem.Remove),
            VerbaHostRules.menuFor(held, myId = 7, person = tile("4", isMicrophoneOn = false)),
        )
        assertTrue(VerbaHostRules.menuFor(held, myId = 9, person = tile("4")).isEmpty())
    }

    @Test
    fun `menu items turn into the host calls`() {
        assertEquals(VerbaHostAction.Mute("4", isMuted = true), VerbaHostRules.actionOf(VerbaHostMenuItem.Mute, "4"))
        assertEquals(VerbaHostAction.Mute("4", isMuted = false), VerbaHostRules.actionOf(VerbaHostMenuItem.LetSpeak, "4"))
        assertEquals(VerbaHostAction.ScreenShare("4", isAllowed = false), VerbaHostRules.actionOf(VerbaHostMenuItem.StopScreenShare, "4"))
        assertEquals(VerbaHostAction.MakeHost("4", 4), VerbaHostRules.actionOf(VerbaHostMenuItem.MakeHost, "4"))
        assertNull(VerbaHostRules.actionOf(VerbaHostMenuItem.MakeHost, "guest-01J"))
    }

    @Test
    fun `mute shows orange for the host's mute and red for one's own`() {
        val held = meeting.copy(micBlockedIdentities = listOf("4"))
        assertEquals(VerbaMuteState.MutedByHost, VerbaHostRules.muteStateOf(held, tile("4", isMicrophoneOn = false)))
        assertEquals(VerbaMuteState.MutedByThemselves, VerbaHostRules.muteStateOf(held, tile("5", isMicrophoneOn = false)))
        assertEquals(VerbaMuteState.Speaking, VerbaHostRules.muteStateOf(held, tile("5")))
        assertEquals(VerbaMuteState.MutedByThemselves, VerbaHostRules.muteStateOf(VerbaCall(ulid = "d", micBlockedIdentities = listOf("4")), tile("4", isMicrophoneOn = false)))
    }

    @Test
    fun `a host-muted person may not turn the microphone on`() {
        val held = meeting.copy(micBlockedIdentities = listOf("9"))
        assertFalse(VerbaHostRules.mayTurnMicrophoneOn(held, "9"))
        assertTrue(VerbaHostRules.mayTurnMicrophoneOn(held, "4"))
        assertTrue(VerbaHostRules.mayTurnMicrophoneOn(held, ""))
        assertTrue(uiStateFor(held, "9").isHostMuted)
    }

    @Test
    fun `mute all is the host's and turns into let everyone speak once all others are held`() {
        val people = listOf(tile("7", isLocal = true), tile("4"), tile("guest-01J"))
        assertTrue(VerbaHostRules.canMuteAll(meeting, myId = 7, people = people))
        assertFalse(VerbaHostRules.canMuteAll(meeting, myId = 4, people = people))
        assertFalse(VerbaHostRules.canMuteAll(VerbaCall(ulid = "d", hostUserId = 7), myId = 7, people = people))
        assertFalse(VerbaHostRules.canMuteAll(meeting, myId = 7, people = listOf(tile("7", isLocal = true))))
        assertTrue(VerbaHostRules.muteAllMutes(meeting.copy(micBlockedIdentities = listOf("4")), people))
        assertFalse(VerbaHostRules.muteAllMutes(meeting.copy(micBlockedIdentities = listOf("4", "guest-01J")), people))
    }

    @Test
    fun `a join is refused as removed only for the removed reason`() {
        assertTrue(VerbaHostRules.isJoinRefusedAsRemoved("removed"))
        assertFalse(VerbaHostRules.isJoinRefusedAsRemoved(null))
        assertFalse(VerbaHostRules.isJoinRefusedAsRemoved("ended"))
        val refused = io.aiku.droid.data.api.GoodsOutResponses.failure(403, """{"message":"The host removed you from this meeting.","reason":"removed"}""")
        assertEquals(io.aiku.droid.data.api.GoodsOutResult.Forbidden("The host removed you from this meeting.", "removed"), refused)
        assertEquals(io.aiku.droid.data.api.GoodsOutResult.Forbidden("Call ended."), io.aiku.droid.data.api.GoodsOutResponses.failure(403, """{"message":"Call ended."}"""))
    }

    @Test
    fun `host messages include let you speak again and the call reads who is held`() {
        assertEquals(VerbaHostNoticeKind.Unmuted, VerbaHostRules.read("""{"kind":"unmuted","by":"Ana"}""".encodeToByteArray())?.kind)
        val call = io.aiku.droid.data.api.VerbaJson.json.decodeFromString<VerbaCall>("""{"ulid":"c","mic_blocked_identities":["4","guest-01J"]}""")
        assertEquals(listOf("4", "guest-01J"), call.micBlockedIdentities)
    }

    private fun uiStateFor(call: VerbaCall, myIdentity: String) = VerbaCallUiState(phase = VerbaCallPhase.InCall, call = call, myIdentity = myIdentity)
}

package io.aiku.droid.ui.verba

import io.aiku.droid.data.session.SavedVerbaDraft
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.data.session.StaffSession
import io.aiku.droid.data.session.VerbaDraftStore
import kotlinx.coroutines.CompletableDeferred
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.runTest
import io.aiku.droid.data.api.VerbaScheduleTarget
import io.aiku.droid.data.api.VerbaScheduledMessage
import io.aiku.droid.data.api.VerbaUpload
import java.time.ZoneId
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaReplyTo
import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Test
import java.time.LocalDateTime

class VerbaMessageExtrasTest {

    @Test
    fun `a long message is counted as aiku counts it and refused past the limit, never cut`() {
        assertFalse(VerbaTextLimit.Verba.isShownFor("a".repeat(3_999)))
        assertTrue(VerbaTextLimit.Verba.isShownFor("a".repeat(4_000)))
        assertFalse(VerbaTextLimit.Verba.isTooLong(" " + "a".repeat(5_000) + "\n"))
        assertTrue(VerbaTextLimit.Verba.isTooLong("a".repeat(5_001)))
        assertFalse(VerbaTextLimit.Slack.isTooLong("a".repeat(5_001)))
        assertEquals(2, VerbaTextLimit.countOf("👍👍"))
        assertEquals(VerbaTextLimit.Verba, VerbaChatUiState().textLimit(VerbaDraft()))
        assertEquals(VerbaTextLimit.Slack, VerbaChatUiState(slack = VerbaDirectSlack(sendsToSlack = true)).textLimit(VerbaDraft()))
        assertEquals(VerbaTextLimit.Verba, VerbaChatUiState(slack = VerbaDirectSlack(sendsToSlack = true)).textLimit(VerbaDraft(replyTo = VerbaMessage(id = 1))))
    }

    @Test
    fun `a reminder in an hour drops the seconds and is sent as local date and minutes`() {
        val moment = VerbaReminders.inOneHour(LocalDateTime.of(2026, 12, 4, 23, 30, 45))

        assertEquals(LocalDateTime.of(2026, 12, 5, 0, 30), moment)
        assertEquals("2026-12-05 00:30", VerbaReminders.wireOf(moment))
    }

    @Test
    fun `a reminder for tomorrow rings at nine in the morning`() {
        assertEquals("2026-12-05 09:00", VerbaReminders.wireOf(VerbaReminders.tomorrowMorning(LocalDateTime.of(2026, 12, 4, 22, 10))))
    }

    @Test
    fun `voice clocks read as minutes and seconds`() {
        assertEquals("0:00", VerbaVoiceFormat.clock(0))
        assertEquals("0:24", VerbaVoiceFormat.clock(24))
        assertEquals("3:00", VerbaVoiceFormat.clock(180))
        assertEquals("0:00", VerbaVoiceFormat.clock(-5))
    }

    @Test
    fun `voice progress stays between nothing and the whole note`() {
        assertEquals(0f, VerbaVoiceFormat.progress(500, 0))
        assertEquals(0.5f, VerbaVoiceFormat.progress(500, 1000))
        assertEquals(1f, VerbaVoiceFormat.progress(1500, 1000))
    }

    @Test
    fun `a deleted message leaves the chat and the replies quoting it lose the quote`() {
        val quoted = VerbaReplyTo(id = 2, text = "secret")
        val messages = listOf(VerbaMessage(id = 1), VerbaMessage(id = 2, body = "secret"), VerbaMessage(id = 3, replyTo = quoted))

        val left = VerbaChatViewModel.withoutMessage(messages, 2)

        assertEquals(listOf(1L, 3L), left.map { it.id })
        assertNull(left.last().replyTo)
    }

    private fun file(name: String, megabytes: Long) =
        VerbaAttachmentDraft(key = name, upload = VerbaUpload(name = name, mimeType = "application/pdf", sizeBytes = megabytes * 1024 * 1024) { null }, isImage = false)

    @Test
    fun `the box takes as many files as allowed and says how many were left out`() {
        val files = (1..12).map { file("f$it", 1) }

        val verba = VerbaDraft().attaching(files, VerbaFileRules.Verba)
        val slack = VerbaDraft().attaching(files, VerbaFileRules.slack(null, null))

        assertEquals(5, verba.attachments.size)
        assertEquals(7, verba.fitted?.leftOutCount)
        assertEquals(10, slack.attachments.size)
        assertEquals(2, slack.fitted?.leftOutCount)
        assertNull(verba.withoutFile("f1").fitted)
    }

    @Test
    fun `a chat that goes to Slack follows the channel's size and a reply in it follows Verba's`() {
        val big = file("plan.pdf", 60)
        val routed = VerbaChatUiState(slack = VerbaDirectSlack(sendsToSlack = true, channelId = 1, maxFileBytes = 95L * 1024 * 1024))

        assertTrue(routed.fileRules(VerbaDraft()).fit(listOf(big)).isComplete)
        assertEquals(VerbaTooBig("plan.pdf", 25L * 1024 * 1024), routed.fileRules(VerbaDraft(replyTo = VerbaMessage(id = 1))).fit(listOf(big)).tooBig)
        assertEquals(25L, VerbaChatUiState().fileRules(VerbaDraft()).fit(listOf(big)).tooBig?.limitMegabytes)
    }

    @Test
    fun `trying the same message again keeps its key and any change makes a new one`() {
        val keys = ('a'..'z').map { it.toString() }.iterator()
        val draft = VerbaDraft(text = "Hello")
        val first = draft.parcel(keys::next)
        val failed = draft.starting(first).settled(first, VerbaDelivery.Refused(null))

        assertEquals("Hello", failed.text)
        assertEquals(first.key, failed.parcel(keys::next).key)
        assertEquals(first.key, failed.parcel(keys::next, isNotifyingEveryone = true).key)
        assertTrue(failed.typed("Hello!").parcel(keys::next).key != first.key)
        assertTrue(failed.copy(isAlsoToChannel = true).parcel(keys::next).key != first.key)
        assertTrue(failed.attaching(listOf(file("f", 1)), VerbaFileRules.Verba).parcel(keys::next).key != first.key)

        val sent = failed.starting(first).settled(first, VerbaDelivery.Sent)
        assertEquals("", sent.text)
        assertTrue(sent.typed("Hello").parcel(keys::next).key != first.key)
    }

    @Test
    fun `a GIF goes by itself, what is typed stays and it takes the reply`() {
        val gif = VerbaParcel(key = "g", kind = VerbaParcelKind.Gif, text = "https://static.klipy.com/a.gif", parentId = 7)
        val draft = VerbaDraft(text = "Half a thought", replyTo = VerbaMessage(id = 7))

        val sent = draft.starting(gif).settled(gif, VerbaDelivery.Sent)
        assertEquals("Half a thought", sent.text)
        assertNull(sent.replyTo)

        val refused = draft.starting(gif).settled(gif, VerbaDelivery.Refused("Not here"))
        assertEquals(listOf(gif), refused.unsent)
        assertEquals("Not here", refused.problem)
        assertTrue(refused.starting(gif).settled(gif, VerbaDelivery.Sent).unsent.isEmpty())
    }

    @Test
    fun `what is typed or added while a message goes out is kept`() {
        val draft = VerbaDraft(text = "One", attachments = listOf(file("a", 1)), replyTo = VerbaMessage(id = 3))
        val parcel = draft.parcel({ "k" })

        val left = draft.starting(parcel).typed("One and two").copy(attachments = listOf(file("a", 1), file("b", 1))).settled(parcel, VerbaDelivery.Sent)

        assertEquals("One and two", left.text)
        assertEquals(listOf("b"), left.attachments.map { it.key })
        assertNull(left.replyTo)
    }

    @Test
    fun `a suggested reply is added after what is typed`() {
        assertEquals("Yes", VerbaQuickReplies.added("", "Yes"))
        assertEquals("Hi Yes", VerbaQuickReplies.added("Hi ", "Yes"))
    }

    @Test
    fun `the account's zone comes from the settings and an unknown one is ignored`() {
        assertEquals(ZoneId.of("Asia/Makassar"), VerbaSchedule.zoneOrNull("Asia/Makassar"))
        assertNull(VerbaSchedule.zoneOrNull("Mars/Base"))
        assertNull(VerbaSchedule.zoneOrNull(null))
        assertEquals(ZoneId.of("Europe/London"), VerbaScheduledState(accountZone = ZoneId.of("Asia/Tokyo"), settingsZone = ZoneId.of("Europe/London")).zone)
        assertEquals(ZoneId.of("Asia/Tokyo"), VerbaScheduledState(accountZone = ZoneId.of("Asia/Tokyo")).zone)
    }

    @Test
    fun `a voice note in Slack carries its transcript or says it is a voice message`() {
        val voice = VerbaParcel(key = "v", kind = VerbaParcelKind.Voice, voiceLabel = "Voice message")

        assertEquals("🎤 On my way", voice.voiceTextOf(" On my way\n"))
        assertEquals("🎤 Voice message", voice.voiceTextOf("  "))
        assertEquals("🎤 Voice message", voice.voiceTextOf(null))
    }

    @Test
    fun `a scheduled message follows the length limit of where it goes`() {
        assertEquals(VerbaTextLimit.Slack, VerbaTextLimit.of(VerbaScheduleTarget(kind = "slack")))
        assertEquals(VerbaTextLimit.Verba, VerbaTextLimit.of(VerbaScheduleTarget(kind = "verba")))
    }

    @Test
    fun `a reworded scheduled message keeps its own time`() {
        val item = VerbaScheduledMessage(id = 1, sendAt = "2026-12-15T01:00:00+00:00", sendAtLocal = "2026-12-15 09:00")

        assertEquals("2026-12-15 09:00", VerbaSchedule.sendAtOf(item, ZoneId.of("Europe/London")))
        assertEquals("2026-12-15 09:00", VerbaSchedule.sendAtOf(item.copy(sendAtLocal = ""), ZoneId.of("Asia/Makassar")))
    }

    private class KnownSession(userId: Long?) : SessionRepository {
        val current = MutableStateFlow(userId?.let { StaffSession(token = "t", userId = it, username = "ana", displayName = "Ana") })
        override val session = current
        override fun start(session: StaffSession, rememberOnDevice: Boolean) = Unit
        override fun end() {
            current.value = null
        }
    }

    private class KeptDrafts(var kept: Map<String, SavedVerbaDraft>) : VerbaDraftStore {
        override fun read(userId: Long) = kept
        override fun save(userId: Long, drafts: Map<String, SavedVerbaDraft>) {
            kept = drafts
        }
        override fun clear() {
            kept = emptyMap()
        }
    }

    @Test
    fun `unsent work waits per chat, comes back after closing the app and is wiped at sign out`() = runTest(UnconfinedTestDispatcher()) {
        val sessions = KnownSession(42)
        val store = KeptDrafts(mapOf("chat-a" to SavedVerbaDraft("From yesterday")))
        val drafts = VerbaDrafts(store, sessions, backgroundScope)
        drafts.start()
        val answer = CompletableDeferred<VerbaDelivery>()

        assertEquals("From yesterday", drafts.box("chat-a").state.value.text)
        drafts.box("slack-4").change { it.typed("On its way") }
        drafts.box("slack-4").send(VerbaTextLimit.Slack) { answer.await() }

        assertTrue(drafts.box("slack-4").state.value.isSending)
        assertEquals("", drafts.box("slack-4-1.1").state.value.text)

        answer.complete(VerbaDelivery.Refused("Slack is busy"))
        assertEquals("On its way", drafts.box("slack-4").state.value.text)
        assertEquals("Slack is busy", drafts.box("slack-4").state.value.problem)

        sessions.end()

        assertEquals(VerbaDraft(), drafts.box("slack-4").state.value)
        assertEquals(VerbaDraft(), drafts.box("chat-a").state.value)
        assertTrue(store.kept.isEmpty())
    }
}

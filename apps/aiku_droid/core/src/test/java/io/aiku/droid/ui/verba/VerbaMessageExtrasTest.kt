package io.aiku.droid.ui.verba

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
        assertEquals(VerbaTextLimit.Verba, VerbaChatUiState().textLimit)
        assertEquals(VerbaTextLimit.Slack, VerbaChatUiState(slack = VerbaDirectSlack(sendsToSlack = true)).textLimit)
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
}

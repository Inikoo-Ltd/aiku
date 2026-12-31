package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaMyPresence
import io.aiku.droid.data.api.VerbaMyStatus
import io.aiku.droid.data.api.VerbaPresenceStatus
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.time.Instant
import java.time.ZoneId
import java.time.ZonedDateTime
import java.util.Locale

class VerbaStatusMarksTest {

    private val now = ZonedDateTime.of(2026, 12, 31, 12, 0, 0, 0, ZoneId.of("Asia/Makassar"))
    private val later = "2026-12-31T13:00:00+08:00"
    private val earlier = "2026-12-31T11:00:00+08:00"
    private val lunch = VerbaPresenceStatus(emoji = "🍽️", text = "At lunch", until = later)
    private val phoneLocale = Locale.getDefault()

    @Before
    fun useEnglish() = Locale.setDefault(Locale.UK)

    @After
    fun restoreLocale() = Locale.setDefault(phoneLocale)

    private fun emojisOf(quietUntil: String? = null, leaveUntil: String? = null, status: VerbaPresenceStatus? = null) =
        VerbaNameMarks.of(quietUntil, leaveUntil, status, now).map { it.emoji }

    @Test
    fun `do not disturb shows before the status`() {
        assertEquals(listOf("🧘", "🍽️"), emojisOf(quietUntil = later, status = lunch))
        assertEquals(listOf("🍽️"), emojisOf(quietUntil = earlier, status = lunch))
    }

    @Test
    fun `leave shows alone`() {
        assertEquals(listOf("🌴"), emojisOf(quietUntil = later, leaveUntil = "2026-12-31", status = lunch))
        assertEquals(listOf("🍽️"), emojisOf(leaveUntil = "2026-12-30", status = lunch))
    }

    @Test
    fun `a status that has ended does not show`() {
        assertEquals(emptyList<String>(), emojisOf(status = lunch.copy(until = earlier)))
        assertEquals(listOf("🍽️"), emojisOf(status = lunch.copy(until = null)))
        assertEquals(listOf("💬"), emojisOf(status = VerbaPresenceStatus(text = "Busy")))
        assertEquals(emptyList<String>(), emojisOf(status = VerbaPresenceStatus(emoji = " ", text = "")))
    }

    @Test
    fun `leave ends on a day or at a time`() {
        assertEquals("Thu 31 Dec", VerbaNameMarks.leaveEnd("2026-12-31", now))
        assertEquals("14:00", VerbaNameMarks.leaveEnd("2026-12-31T06:00:00+00:00", now))
        assertEquals("Fri 1 Jan", VerbaNameMarks.leaveEnd("2027-01-01T15:59:59+00:00", now))
        assertNull(VerbaNameMarks.leaveEnd("2026-12-31T03:00:00+00:00", now))
        assertNull(VerbaNameMarks.leaveEnd("soon", now))
        assertNull(VerbaNameMarks.leaveEnd(null, now))
    }

    @Test
    fun `the minute refresh changes only presence`() {
        val shown = listOf(VerbaCoworker(id = 1, name = "Ani", isInTeam = true, status = lunch), VerbaCoworker(id = 2, name = "Budi"))
        val fresh = listOf(VerbaCoworker(id = 1, name = "Other", quietUntil = later, leaveUntil = "2027-01-02"), VerbaCoworker(id = 3, name = "New"))

        val updated = VerbaNameMarks.withPresence(shown, fresh)

        assertEquals(listOf("Ani", "Budi"), updated.map { it.name })
        assertTrue(updated.first().isInTeam)
        assertNull(updated.first().status)
        assertEquals(later, updated.first().quietUntil)
        assertEquals("2027-01-02", updated.first().leaveUntil)
        assertEquals(shown.last(), updated.last())
    }

    @Test
    fun `my own status goes when it has ended`() {
        val presence = VerbaMyPresence(status = VerbaMyStatus(emoji = "🍽️", text = "At lunch", until = later))

        assertEquals("At lunch", VerbaMeRules.statusOf(presence, now.toInstant())?.text)
        assertNull(VerbaMeRules.statusOf(presence, Instant.parse("2026-12-31T05:00:00Z")))
    }

    @Test
    fun `changing only the text keeps the end time`() {
        val current = VerbaMyStatus(emoji = "🍽️", text = "At lunch", until = later, clearAfter = "week")
        val draft = VerbaStatusDraft.of(current).copy(text = "Late lunch")

        assertEquals(later, draft.untilOf(current, now))
        assertEquals("week", draft.clearAfterKeyOf(current, now))
        assertTrue(draft.hasValidEnd(current, now))
    }

    @Test
    fun `choosing the same duration again counts from now`() {
        val current = VerbaMyStatus(text = "At lunch", until = later, clearAfter = "60")
        val draft = VerbaStatusDraft.of(current).clearingAfter(VerbaClearAfter.Hour)

        assertEquals("2026-12-31T13:30:00+08:00", draft.untilOf(current, now.plusMinutes(30)))
        assertEquals("60", draft.clearAfterKeyOf(current, now))
    }

    @Test
    fun `an end time that has passed is never sent again`() {
        val current = VerbaMyStatus(text = "At lunch", until = earlier, clearAfter = "60")

        assertEquals("2026-12-31T13:00:00+08:00", VerbaStatusDraft.of(current).untilOf(current, now))
        assertFalse(VerbaStatusDraft.of(current.copy(clearAfter = "pick")).hasValidEnd(current, now))
    }

    @Test
    fun `a status without an end stays without one`() {
        val current = VerbaMyStatus(text = "Remote")

        assertNull(VerbaStatusDraft.of(current).copy(text = "Remote today").untilOf(current, now))
        assertEquals("never", VerbaStatusDraft.of(current).clearAfterKeyOf(current, now))
    }

    @Test
    fun `my own end time must be ahead`() {
        val draft = VerbaStatusDraft(text = "Away").clearingAt(now.plusDays(2))

        assertEquals("2027-01-02T12:00:00+08:00", draft.untilOf(null, now))
        assertEquals("pick", draft.clearAfterKeyOf(null, now))
        assertTrue(draft.hasValidEnd(null, now))
        assertFalse(draft.hasValidEnd(null, now.plusDays(3)))
    }

    @Test
    fun `the office shows its place once`() {
        val office = VerbaWorkplace(name = "Bali office", locality = "Denpasar", area = "Bali", countryCode = "ID")

        assertEquals("Bali office", office.title)
        assertEquals("Denpasar, Bali, Indonesia", office.address(Locale.UK))
        assertEquals("Bali, Indonesia", office.copy(name = null).address(Locale.UK))
        assertNull(VerbaWorkplace().title)
        assertNull(VerbaWorkplace(name = "Office", countryCode = "?").address(Locale.UK))
    }

    @Test
    fun `emoji are found by name`() {
        assertTrue("👍" in VerbaEmojiNames.found("thumbs", hasCustom = false))
        assertTrue(VerbaEmojiNames.found("catjam", hasCustom = false).isEmpty())
        assertEquals(1, VerbaEmojiNames.found("catjam", hasCustom = true).size)
        assertEquals("🚗", VerbaEmojiNames.found("car", hasCustom = false).first())
        assertEquals("🍽️", VerbaEmojiNames.found("Lunch", hasCustom = false).first())
    }

    @Test
    fun `the status picker offers what the old row had`() {
        val offered = VerbaReactionGroup.shown(isForStatus = true)

        assertEquals(VerbaReactionGroup.Status, offered.first())
        assertFalse(VerbaReactionGroup.Custom in offered)
        assertFalse(VerbaReactionGroup.Status in VerbaReactionGroup.shown(isForStatus = false))
        assertTrue(offered.first().emojis.containsAll(listOf("💬", "📅", "🍽️", "🏠", "🤒", "🚗", "🎧", "🌴", "📦", "☕")))
    }
}

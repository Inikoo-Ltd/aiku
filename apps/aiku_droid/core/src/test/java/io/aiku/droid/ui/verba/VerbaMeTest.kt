package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaMyPresence
import io.aiku.droid.data.api.VerbaMyStatus
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test
import java.time.Instant
import java.time.ZoneId
import java.time.ZonedDateTime
import java.util.Locale

class VerbaMeTest {

    private val now = ZonedDateTime.of(2026, 12, 17, 9, 30, 0, 0, ZoneId.of("Europe/London"))

    @Test
    fun `a pause ending today shows only the time`() {
        assertEquals("18:00", VerbaMeRules.momentOf(Instant.parse("2026-12-17T18:00:00Z"), now, Locale.UK))
    }

    @Test
    fun `a pause ending another day shows the day too`() {
        assertEquals("Fri 18 Dec 08:00", VerbaMeRules.momentOf(Instant.parse("2026-12-18T08:00:00Z"), now, Locale.UK))
    }

    @Test
    fun `a pause until turned back on has no time`() {
        assertNull(VerbaMeRules.momentOf(Instant.parse("2099-12-31T23:59:59Z"), now, Locale.UK))
    }

    @Test
    fun `a status needs an emoji or some text`() {
        assertNull(VerbaMeRules.statusOf(null))
        assertNull(VerbaMeRules.statusOf(VerbaMyPresence(status = VerbaMyStatus(emoji = " ", text = ""))))
        assertEquals("At lunch", VerbaMeRules.statusOf(VerbaMyPresence(status = VerbaMyStatus(emoji = "🍽️", text = "At lunch")))?.text)
    }

    @Test
    fun `verba settings opens on the tab it is asked for`() {
        assertEquals(2, VerbaSettingsTabs.all.indexOf(VerbaSettingsTabs.STATUS))
        assertEquals(0, VerbaSettingsTabs.all.indexOf(VerbaSettingsTabs.LOOK))
    }
}

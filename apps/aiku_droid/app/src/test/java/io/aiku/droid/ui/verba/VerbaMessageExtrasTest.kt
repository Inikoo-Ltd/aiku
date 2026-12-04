package io.aiku.droid.ui.verba

import org.junit.Assert.assertEquals
import org.junit.Test
import java.time.LocalDateTime

class VerbaMessageExtrasTest {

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
}

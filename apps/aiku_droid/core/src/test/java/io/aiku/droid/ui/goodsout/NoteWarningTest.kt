package io.aiku.droid.ui.goodsout

import io.aiku.droid.data.api.DeliveryNote
import io.aiku.droid.data.api.DeliveryNoteLine
import io.aiku.droid.data.api.StaffRef
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class NoteWarningTest {

    private val inSession = DeliveryNote(
        id = 9,
        state = "handling",
        picker = StaffRef(id = 5, name = "Ana"),
        warning = "Someone is already picking this",
        lines = listOf(DeliveryNoteLine(id = 1, inPickingSession = true)),
    )

    @Test
    fun `a colleague is told who picks the note in its session, the picker is not warned about themself`() {
        assertEquals(NoteWarning.InPickingSession(picker = "Ana"), inSession.warningFor(userId = 6))
        assertNull(inSession.warningFor(userId = 5))
        assertEquals(NoteWarning.InPickingSession(picker = null), inSession.copy(state = "queued", picker = null).warningFor(userId = 5))
    }

    @Test
    fun `nobody is told about picking once the note is picked`() {
        listOf("picked", "packing", "packed", "finalised", "dispatched").forEach { state ->
            assertNull(inSession.copy(state = state).warningFor(userId = 6))
        }
    }

    @Test
    fun `any other warning keeps its text`() {
        val waitsForLabel = inSession.copy(state = "packed", isShippingByExternal = true, warning = "Waiting for the carrier label")
        val outsideSession = inSession.copy(lines = listOf(DeliveryNoteLine(id = 1)), warning = "Check the address")

        assertEquals(NoteWarning.Text("Waiting for the carrier label"), waitsForLabel.warningFor(userId = 6))
        assertEquals(NoteWarning.Text("Check the address"), outsideSession.warningFor(userId = 5))
        assertNull(inSession.copy(warning = null).warningFor(userId = 6))
    }
}

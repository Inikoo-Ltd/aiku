package io.aiku.droid.ui.inventory

import io.aiku.droid.data.api.AuditCount
import io.aiku.droid.data.api.MoveTarget
import io.aiku.droid.data.api.MovementReason
import io.aiku.droid.data.api.StockMovementReasons
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class AuditDraftTest {

    private val draft = AuditDraft(
        lines = listOf(
            AuditLine(locationOrgStockId = 5501, title = "A-03-02", current = 30.0),
            AuditLine(locationOrgStockId = 5502, title = "C-04-02", current = 6.5),
        ),
    )

    @Test
    fun `only the counted lines are sent, with the stock seen, and an unchanged count needs no reason`() {
        assertEquals(emptyList<AuditCount>(), draft.counts())
        assertEquals(
            listOf(AuditCount(locationOrgStockId = 5502, quantity = 6.5, reason = null, note = null, seenQuantity = 6.5)),
            draft.withCount(5502, 6.5).counts(),
        )
    }

    @Test
    fun `a count keeps the stock it was made against until it is refused`() {
        val live = draft.lines.map { it.copy(current = it.current - 2.0) }
        val counted = draft.withCount(5501, 30.0)

        val refreshed = counted.withLive(live)
        assertEquals(listOf(30.0, 4.5), refreshed.lines.map { it.current })
        assertEquals(30.0, refreshed.counts()!!.single().seenQuantity!!, 0.0)

        val rebased = refreshed.rebasedOn(live)
        assertEquals(30.0, rebased.countedOf(rebased.lines[0]), 0.0)
        assertNull(rebased.counts())
        assertEquals(28.0, rebased.withReason(5501, AuditDirection.Increase, "count_gain").counts()!!.single().seenQuantity!!, 0.0)
    }

    @Test
    fun `a move over several locations never leaves more than the source has and takes the last units along`() {
        val source = 2.916667

        assertEquals(mapOf(1L to 2.0, 2L to 0.916667), fittedTo(mapOf(1L to 2.0, 2L to 5.0), source))
        assertEquals(listOf(MoveTarget(1, 1.333333), MoveTarget(2, 1.583334)), moveTargets(mapOf(1L to 1.333333, 2L to 1.583333), source, packedIn = 12.0))
        assertEquals(listOf(MoveTarget(1, 0.333333)), moveTargets(mapOf(1L to 0.33), source, packedIn = 3.0))
        assertTrue(moveTargets(emptyMap(), source, packedIn = 12.0).isEmpty())
    }

    @Test
    fun `a changed count needs a reason of its own direction`() {
        val counted = draft.withCount(5501, 28.0).withCount(5502, 7.5)

        assertNull(counted.counts())
        assertEquals(listOf("A-03-02", "C-04-02"), counted.linesNeedingReason.map { it.title })

        val wrongDirection = counted.withReason(5501, AuditDirection.Increase, "count_gain")
        assertNull(wrongDirection.reasonOf(wrongDirection.lines[0]))

        val reasoned = wrongDirection
            .withReason(5501, AuditDirection.Decrease, "damaged")
            .withReason(5502, AuditDirection.Increase, "count_gain")
            .copy(note = "  Wet box  ")

        assertEquals(
            listOf(
                AuditCount(locationOrgStockId = 5501, quantity = 28.0, reason = "damaged", note = "Wet box", seenQuantity = 30.0),
                AuditCount(locationOrgStockId = 5502, quantity = 7.5, reason = "count_gain", note = "Wet box", seenQuantity = 6.5),
            ),
            reasoned.counts(),
        )
    }

    @Test
    fun `turning a count back drops the need for a reason and a count never goes below zero`() {
        val back = draft.withCount(5501, 29.0).withCount(5501, 30.0).withCount(5502, -3.0)

        assertEquals(0.0, back.countedOf(back.lines[1]), 0.0)
        assertEquals(listOf("C-04-02"), back.linesNeedingReason.map { it.title })
        assertNull(back.direction(back.lines[0]))
    }

    @Test
    fun `negative stock is counted from zero and asks for a reason`() {
        val negative = AuditDraft(lines = listOf(AuditLine(locationOrgStockId = 5503, title = "B-01", current = -4.0)))

        assertEquals(0.0, negative.countedOf(negative.lines[0]), 0.0)
        assertEquals(AuditDirection.Increase, negative.direction(negative.lines[0]))
        assertNull(negative.counts())
    }

    @Test
    fun `reasons are offered for the direction of the change`() {
        val reasons = StockMovementReasons(
            increase = listOf(MovementReason("count_gain", "Count Gain")),
            decrease = listOf(MovementReason("count_short", "Count Shortage"), MovementReason("damaged", "Damaged Stock")),
        )

        assertEquals(listOf("count_gain"), reasons.forDirection(AuditDirection.Increase).map { it.key })
        assertEquals(2, reasons.forDirection(AuditDirection.Decrease).size)
        assertTrue(draft.linesNeedingReason.isEmpty())

        val counted = draft.withCount(5501, 28.0)
        assertNull(reasons.labelOf(counted, counted.lines[0]))
        val reasoned = counted.withReason(5501, AuditDirection.Decrease, "damaged")
        assertEquals("Damaged Stock", reasons.labelOf(reasoned, reasoned.lines[0]))
    }
}

package io.aiku.droid.ui.components

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class SwipeLimitsTest {

    private val limits = swipeLimits(rowWidth = 328f, leadingWidth = 120f, trailingWidth = 200f, openAfter = 50f, fullExtra = 48f)

    @Test
    fun `a short swipe closes again and a longer one keeps the buttons open`() {
        assertNull(limits.sideAt(40f))
        assertNull(limits.sideAt(-50f))
        assertEquals(SwipeSide.Leading, limits.sideAt(51f))
        assertEquals(SwipeSide.Trailing, limits.sideAt(-51f))
        assertEquals(120f, limits.restingOffset(SwipeSide.Leading))
        assertEquals(-200f, limits.restingOffset(SwipeSide.Trailing))
        assertEquals(0f, limits.restingOffset(null))
    }

    @Test
    fun `only a swipe well past the buttons counts as a full swipe`() {
        assertNull(limits.fullSideAt(200f))
        assertEquals(SwipeSide.Leading, limits.fullSideAt(231f))
        assertNull(limits.fullSideAt(-240f))
        assertEquals(SwipeSide.Trailing, limits.fullSideAt(-250f))
    }
}

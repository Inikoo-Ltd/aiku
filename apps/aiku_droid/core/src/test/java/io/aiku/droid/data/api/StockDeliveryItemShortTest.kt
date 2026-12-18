package io.aiku.droid.data.api

import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class StockDeliveryItemShortTest {

    @Test
    fun `a line closed with the rest not received counts as placed short`() {
        val line = StockDeliveryItem(id = 1, state = StockDeliveryState.PLACED, skoExpected = 144.0, skoChecked = 5.0, skoPlaced = 5.0, isRestNotReceived = true)

        assertTrue(line.isPlacedShort)
    }

    @Test
    fun `a line placed in full is not short, nor is one still being put away`() {
        assertFalse(StockDeliveryItem(id = 2, state = StockDeliveryState.PLACED, skoExpected = 40.0, skoChecked = 40.0, skoPlaced = 40.0).isPlacedShort)
        assertFalse(StockDeliveryItem(id = 3, state = StockDeliveryState.CHECKED, skoExpected = 40.0, skoChecked = 7.0, skoPlaced = 7.0).isPlacedShort)
    }

    @Test
    fun `an over delivered line is not short`() {
        assertFalse(StockDeliveryItem(id = 4, state = StockDeliveryState.PLACED, skoExpected = 30.0, skoChecked = 35.0, skoPlaced = 35.0).isPlacedShort)
    }
}

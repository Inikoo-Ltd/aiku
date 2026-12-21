package io.aiku.droid.ui.components

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Test

class QuantityInputTest {

    private fun typed(text: String, min: Double = 0.0, max: Double = 95.0, allowsDecimals: Boolean = true): TypedQuantity? =
        typedQuantity(typed = text, min = min, max = max, allowsDecimals = allowsDecimals)

    @Test
    fun `a typed number is the quantity`() {
        assertEquals(TypedQuantity(text = "42", value = 42.0, isBelowMinimum = false), typed("42"))
    }

    @Test
    fun `a comma and a dot both start the decimals`() {
        assertEquals(TypedQuantity(text = "2.5", value = 2.5, isBelowMinimum = false), typed("2,5"))
        assertEquals(TypedQuantity(text = "2.", value = 2.0, isBelowMinimum = false), typed("2."))
    }

    @Test
    fun `a number above the maximum becomes the maximum`() {
        assertEquals(TypedQuantity(text = "95", value = 95.0, isBelowMinimum = false), typed("951"))
    }

    @Test
    fun `a number below the minimum is marked and counts as the minimum`() {
        assertEquals(TypedQuantity(text = "0", value = 1.0, isBelowMinimum = true), typed("0", min = 1.0))
    }

    @Test
    fun `an empty field counts as the minimum`() {
        assertEquals(TypedQuantity(text = "", value = 1.0, isBelowMinimum = false), typed("", min = 1.0))
    }

    @Test
    fun `whole quantities refuse decimals, and no quantity takes letters, signs or a barcode`() {
        assertNull(typed("2.5", allowsDecimals = false))
        assertNull(typed("2a"))
        assertNull(typed("-2"))
        assertNull(typed("1.2345"))
        assertNull(typed("5060123456789", max = Double.MAX_VALUE))
    }

    @Test
    fun `a quantity is edited as a plain number`() {
        assertEquals("4", editableQuantity(4.0))
        assertEquals("1.25", editableQuantity(1.25))
        assertEquals("100", editableQuantity(100.0))
    }
}

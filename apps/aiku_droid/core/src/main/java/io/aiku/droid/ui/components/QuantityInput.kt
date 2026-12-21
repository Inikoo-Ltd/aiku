package io.aiku.droid.ui.components

import java.math.BigDecimal

private const val MAX_TYPED_LENGTH = 8
private const val MAX_TYPED_DECIMALS = 3

internal data class TypedQuantity(val text: String, val value: Double, val isBelowMinimum: Boolean)

internal fun editableQuantity(value: Double): String = BigDecimal.valueOf(value).stripTrailingZeros().toPlainString()

internal fun typedQuantity(typed: String, min: Double, max: Double, allowsDecimals: Boolean): TypedQuantity? {
    val text = typed.trim().replace(',', '.')
    if (text.isEmpty()) {
        return TypedQuantity(text = "", value = min, isBelowMinimum = false)
    }
    val whole = text.substringBefore('.')
    val decimals = text.substringAfter('.', missingDelimiterValue = "")
    val isNumber = whole.all(Char::isDigit) && decimals.all(Char::isDigit) && (allowsDecimals || '.' !in text)
    if (!isNumber || text.length > MAX_TYPED_LENGTH || decimals.length > MAX_TYPED_DECIMALS) {
        return null
    }
    val value = text.toDoubleOrNull() ?: 0.0
    return when {
        value > max -> TypedQuantity(text = editableQuantity(max), value = max, isBelowMinimum = false)
        value < min -> TypedQuantity(text = text, value = min, isBelowMinimum = true)
        else -> TypedQuantity(text = text, value = value, isBelowMinimum = false)
    }
}

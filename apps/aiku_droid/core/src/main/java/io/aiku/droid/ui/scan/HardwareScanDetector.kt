package io.aiku.droid.ui.scan

sealed interface ScanKey {
    data class Typed(val character: Char) : ScanKey
    data object Enter : ScanKey
    data object Modifier : ScanKey
    data object Other : ScanKey
}

data class ScanKeyResult(val isConsumed: Boolean, val code: String? = null, val isCutShort: Boolean = false) {
    companion object {
        val Passed = ScanKeyResult(isConsumed = false)
        val Swallowed = ScanKeyResult(isConsumed = true)
        val CutShort = ScanKeyResult(isConsumed = true, isCutShort = true)
    }
}

class HardwareScanDetector(
    private val maxKeyGapMillis: Long = DEFAULT_MAX_KEY_GAP_MILLIS,
    private val minCodeLength: Int = DEFAULT_MIN_CODE_LENGTH,
    private val maxPauseMillis: Long = DEFAULT_MAX_PAUSE_MILLIS,
    private val newStartMillis: Long = DEFAULT_NEW_START_MILLIS,
) {
    private val burst = StringBuilder()
    private val keyGaps = mutableListOf<Long>()
    private var lastKeyAt = 0L
    private var hasLostStart = false
    private var hasSeenFastKeys = false

    fun onKey(key: ScanKey, atMillis: Long): ScanKeyResult = when (key) {
        is ScanKey.Typed -> onTyped(key.character, atMillis)
        ScanKey.Enter -> onEnter(atMillis)
        ScanKey.Modifier -> ScanKeyResult.Passed
        ScanKey.Other -> {
            reset()
            ScanKeyResult.Passed
        }
    }

    fun reset() {
        burst.clear()
        keyGaps.clear()
        hasLostStart = false
        hasSeenFastKeys = false
    }

    private val isTypedByMachine: Boolean get() = keyGaps.isNotEmpty() && keyGaps.sorted()[(keyGaps.size - 1) / 2] <= maxKeyGapMillis

    private val isTypedByHand: Boolean get() = keyGaps.isNotEmpty() && !isTypedByMachine

    private fun onTyped(character: Char, atMillis: Long): ScanKeyResult {
        if (burst.isNotEmpty()) {
            val gap = atMillis - lastKeyAt
            when {
                gap <= maxPauseMillis -> {
                    keyGaps += gap
                    hasSeenFastKeys = hasSeenFastKeys || gap <= maxKeyGapMillis
                }
                gap <= newStartMillis && !isTypedByHand -> {
                    burst.clear()
                    keyGaps.clear()
                    hasLostStart = true
                }
                else -> reset()
            }
        }
        if (burst.isEmpty() && !hasLostStart && character.isWhitespace()) {
            return ScanKeyResult.Passed
        }
        burst.append(character)
        lastKeyAt = atMillis
        return ScanKeyResult.Swallowed
    }

    private fun onEnter(atMillis: Long): ScanKeyResult {
        val code = burst.toString().trim()
        val gap = atMillis - lastKeyAt
        val isWholeCode = burst.length >= minCodeLength && code.isNotEmpty() && isTypedByMachine
        val result = when {
            burst.isEmpty() || gap > newStartMillis -> ScanKeyResult.Passed
            hasLostStart && hasSeenFastKeys -> ScanKeyResult.CutShort
            !isWholeCode || hasLostStart -> ScanKeyResult.Passed
            gap > maxPauseMillis -> ScanKeyResult.CutShort
            else -> ScanKeyResult(isConsumed = true, code = code)
        }
        reset()
        return result
    }

    companion object {
        const val DEFAULT_MAX_KEY_GAP_MILLIS = 50L
        const val DEFAULT_MIN_CODE_LENGTH = 3
        const val DEFAULT_MAX_PAUSE_MILLIS = 300L
        const val DEFAULT_NEW_START_MILLIS = 1_000L
    }
}

class RepeatedScanFilter(private val quietMillis: Long = DEFAULT_QUIET_MILLIS) {
    private var lastCode: String? = null
    private var lastSeenAt = 0L

    fun accepts(code: String, atMillis: Long): Boolean {
        val isRepeat = code == lastCode && atMillis - lastSeenAt <= quietMillis
        lastCode = code
        lastSeenAt = atMillis
        return !isRepeat
    }

    companion object {
        const val DEFAULT_QUIET_MILLIS = 2_000L
    }
}

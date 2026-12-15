package io.aiku.droid.ui.verba

import kotlin.math.max
import kotlin.math.min

object VerbaBackgroundMath {
    private const val PERSON_FROM = 0.35f
    private const val PERSON_FULL = 0.75f

    private const val PROCESSING_SIDE = 640

    fun processingWidth(width: Int, height: Int): Int = processingSide(width, max(width, height))

    fun processingHeight(width: Int, height: Int): Int = processingSide(height, max(width, height))

    private fun processingSide(side: Int, longest: Int): Int =
        if (longest <= PROCESSING_SIDE) side else max(2, side * PROCESSING_SIDE / longest and 1.inv())

    fun normalRotation(rotation: Int): Int = ((rotation % 360 + 360) % 360) / 90 * 90

    fun uprightWidth(width: Int, height: Int, rotation: Int): Int = if (rotation % 180 == 0) width else height

    fun uprightHeight(width: Int, height: Int, rotation: Int): Int = if (rotation % 180 == 0) height else width

    fun uprightX(x: Int, y: Int, width: Int, height: Int, rotation: Int): Int = when (rotation) {
        90 -> height - 1 - y
        180 -> width - 1 - x
        270 -> y
        else -> x
    }

    fun uprightY(x: Int, y: Int, width: Int, height: Int, rotation: Int): Int = when (rotation) {
        90 -> x
        180 -> height - 1 - y
        270 -> width - 1 - x
        else -> y
    }

    fun scaled(value: Int, from: Int, to: Int): Int = min(value * to / from, to - 1)

    fun alphaOf(personConfidence: Float): Int = when {
        personConfidence <= PERSON_FROM -> 0
        personConfidence >= PERSON_FULL -> 255
        else -> ((personConfidence - PERSON_FROM) / (PERSON_FULL - PERSON_FROM) * 255).toInt()
    }

    fun blend(front: Int, back: Int, alpha: Int): Int = (front * alpha + back * (255 - alpha) + 127) / 255

    fun lumaOf(red: Int, green: Int, blue: Int): Int = ((66 * red + 129 * green + 25 * blue + 128) shr 8) + 16

    fun chromaUOf(red: Int, green: Int, blue: Int): Int = ((-38 * red - 74 * green + 112 * blue + 128) shr 8) + 128

    fun chromaVOf(red: Int, green: Int, blue: Int): Int = ((112 * red - 94 * green - 18 * blue + 128) shr 8) + 128
}

class VerbaBlurAxis(size: Int, smallSize: Int) {
    val low = IntArray(size)
    val high = IntArray(size)
    val weight = IntArray(size)

    init {
        val last = (smallSize - 1) * 256
        for (index in 0 until size) {
            val position = ((2 * index + 1) * smallSize * 256 / (2 * size) - 128).coerceIn(0, last)
            low[index] = position shr 8
            weight[index] = position and 255
            high[index] = min(low[index] + 1, smallSize - 1)
        }
    }
}

class VerbaBlurPlane(val width: Int, val height: Int, private val values: IntArray) {
    fun at(x: Int, y: Int): Int = values[y * width + x]

    fun sample(columns: VerbaBlurAxis, rows: VerbaBlurAxis, x: Int, y: Int): Int {
        val left = columns.low[x]
        val right = columns.high[x]
        val across = columns.weight[x]
        val top = rows.low[y]
        val bottom = rows.high[y]
        val down = rows.weight[y]
        val upper = at(left, top) * (256 - across) + at(right, top) * across
        val lower = at(left, bottom) * (256 - across) + at(right, bottom) * across
        return (upper * (256 - down) + lower * down + 32768) shr 16
    }

    companion object {
        fun of(plane: ByteArray, width: Int, height: Int, factor: Int): VerbaBlurPlane {
            val smallWidth = max(1, width / factor)
            val smallHeight = max(1, height / factor)
            val averages = IntArray(smallWidth * smallHeight)
            for (smallY in 0 until smallHeight) {
                for (smallX in 0 until smallWidth) {
                    var sum = 0
                    var count = 0
                    var y = smallY * height / smallHeight
                    val yEnd = (smallY + 1) * height / smallHeight
                    while (y < yEnd) {
                        var x = smallX * width / smallWidth
                        val xEnd = (smallX + 1) * width / smallWidth
                        while (x < xEnd) {
                            sum += plane[y * width + x].toInt() and 0xFF
                            count++
                            x += 2
                        }
                        y += 2
                    }
                    averages[smallY * smallWidth + smallX] = if (count == 0) 0 else sum / count
                }
            }
            return VerbaBlurPlane(smallWidth, smallHeight, smoothed(averages, smallWidth, smallHeight))
        }

        private fun smoothed(values: IntArray, width: Int, height: Int): IntArray {
            val result = IntArray(values.size)
            for (y in 0 until height) {
                for (x in 0 until width) {
                    var sum = 0
                    var count = 0
                    for (dy in -1..1) {
                        for (dx in -1..1) {
                            val nx = x + dx
                            val ny = y + dy
                            if (nx in 0 until width && ny in 0 until height) {
                                sum += values[ny * width + nx]
                                count++
                            }
                        }
                    }
                    result[y * width + x] = sum / count
                }
            }
            return result
        }
    }
}

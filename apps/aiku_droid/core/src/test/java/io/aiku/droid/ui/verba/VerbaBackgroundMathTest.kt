package io.aiku.droid.ui.verba

import org.junit.Assert.assertEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaBackgroundMathTest {

    @Test
    fun `a sideways camera frame maps every pixel onto the upright picture exactly once`() {
        listOf(0, 90, 180, 270).forEach { rotation ->
            val width = 6
            val height = 4
            val uprightWidth = VerbaBackgroundMath.uprightWidth(width, height, rotation)
            val seen = mutableSetOf<Int>()
            for (y in 0 until height) {
                for (x in 0 until width) {
                    val uprightX = VerbaBackgroundMath.uprightX(x, y, width, height, rotation)
                    val uprightY = VerbaBackgroundMath.uprightY(x, y, width, height, rotation)
                    seen += uprightY * uprightWidth + uprightX
                }
            }
            assertEquals("rotation $rotation", width * height, seen.size)
            assertEquals("rotation $rotation", (0 until width * height).toSet(), seen)
        }
    }

    @Test
    fun `a quarter turn moves the frame's first pixel to the matching corner of the upright picture`() {
        assertEquals(3, VerbaBackgroundMath.uprightX(0, 0, width = 6, height = 4, rotation = 90))
        assertEquals(0, VerbaBackgroundMath.uprightY(0, 0, width = 6, height = 4, rotation = 90))
        assertEquals(0, VerbaBackgroundMath.uprightX(0, 0, width = 6, height = 4, rotation = 270))
        assertEquals(5, VerbaBackgroundMath.uprightY(0, 0, width = 6, height = 4, rotation = 270))
    }

    @Test
    fun `a 720p camera frame is shrunk to 640 by 360 before the background is drawn and a small one is kept`() {
        assertEquals(640, VerbaBackgroundMath.processingWidth(1280, 720))
        assertEquals(360, VerbaBackgroundMath.processingHeight(1280, 720))
        assertEquals(360, VerbaBackgroundMath.processingWidth(720, 1280))
        assertEquals(640, VerbaBackgroundMath.processingHeight(720, 1280))
        assertEquals(640, VerbaBackgroundMath.processingWidth(640, 360))
        assertEquals(480, VerbaBackgroundMath.processingWidth(480, 360))
        assertEquals(0, VerbaBackgroundMath.processingHeight(1920, 1081) % 2)
    }

    @Test
    fun `rotations are read as quarter turns`() {
        assertEquals(270, VerbaBackgroundMath.normalRotation(-90))
        assertEquals(0, VerbaBackgroundMath.normalRotation(360))
        assertEquals(90, VerbaBackgroundMath.normalRotation(90))
    }

    @Test
    fun `the person shows fully only when the mask is sure and the edge fades in between`() {
        assertEquals(0, VerbaBackgroundMath.alphaOf(0.1f))
        assertEquals(255, VerbaBackgroundMath.alphaOf(0.9f))
        val edge = VerbaBackgroundMath.alphaOf(0.55f)
        assertTrue(edge in 100..155)
    }

    @Test
    fun `blending keeps the person, the background or a mix of both`() {
        assertEquals(200, VerbaBackgroundMath.blend(front = 200, back = 40, alpha = 255))
        assertEquals(40, VerbaBackgroundMath.blend(front = 200, back = 40, alpha = 0))
        assertEquals(120, VerbaBackgroundMath.blend(front = 200, back = 40, alpha = 128))
    }

    @Test
    fun `colours convert to the video colours the encoder expects`() {
        assertEquals(16, VerbaBackgroundMath.lumaOf(0, 0, 0))
        assertEquals(235, VerbaBackgroundMath.lumaOf(255, 255, 255))
        assertEquals(128, VerbaBackgroundMath.chromaUOf(128, 128, 128))
        assertEquals(128, VerbaBackgroundMath.chromaVOf(128, 128, 128))
    }

    @Test
    fun `the mask is read at the matching spot whatever its size`() {
        val layout = VerbaBackgroundLayout(width = 8, height = 4, rotation = 0, maskWidth = 4, maskHeight = 2)

        assertEquals(0, layout.lumaMask[0])
        assertEquals(3, layout.lumaMask[7])
        assertEquals(7, layout.lumaMask[3 * 8 + 7])
        assertEquals(0, VerbaBackgroundLayout(8, 4, 0, 0, 0).lumaMask.size)
    }

    @Test
    fun `blurring an even plane gives the same plane back and smooths a sharp edge`() {
        val width = 32
        val height = 16
        val flat = ByteArray(width * height) { 90.toByte() }
        val flatBlur = VerbaBlurPlane.of(flat, width, height, factor = 8)
        val columns = VerbaBlurAxis(width, flatBlur.width)
        val rows = VerbaBlurAxis(height, flatBlur.height)
        assertEquals(90, flatBlur.sample(columns, rows, 5, 5))

        val split = ByteArray(width * height) { index -> (if (index % width < width / 2) 0 else 240).toByte() }
        val splitBlur = VerbaBlurPlane.of(split, width, height, factor = 8)
        val middle = splitBlur.sample(VerbaBlurAxis(width, splitBlur.width), VerbaBlurAxis(height, splitBlur.height), width / 2, 4)
        assertTrue(middle in 40..200)
    }

    @Test
    fun `the blur grid stays inside the small picture at both ends`() {
        val axis = VerbaBlurAxis(size = 640, smallSize = 40)

        assertEquals(0, axis.low.first())
        assertEquals(39, axis.high.last())
        assertTrue(axis.low.all { it in 0..39 } && axis.weight.all { it in 0..255 })
    }
}

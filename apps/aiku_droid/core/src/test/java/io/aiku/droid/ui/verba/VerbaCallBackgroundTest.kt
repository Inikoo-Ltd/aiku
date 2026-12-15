package io.aiku.droid.ui.verba

import org.junit.Assert.assertEquals
import org.junit.Test

class VerbaCallBackgroundTest {

    @Test
    fun `every background choice is remembered and read back the same`() {
        val choices = listOf(VerbaCallBackground.None, VerbaCallBackground.Blur, VerbaCallBackground.Picture) +
            VerbaCallBackgrounds.presets.map { VerbaCallBackground.Preset(it.id) }

        choices.forEach { choice ->
            assertEquals(choice, VerbaCallBackgrounds.decode(VerbaCallBackgrounds.encode(choice), hasPicture = true))
        }
    }

    @Test
    fun `the web's five colour backgrounds are offered in the same order`() {
        assertEquals(listOf("studio", "ocean", "forest", "sunset", "night"), VerbaCallBackgrounds.presets.map { it.id })
    }

    @Test
    fun `a missing picture, an unknown preset or nothing saved falls back to no background`() {
        assertEquals(VerbaCallBackground.None, VerbaCallBackgrounds.decode("picture", hasPicture = false))
        assertEquals(VerbaCallBackground.None, VerbaCallBackgrounds.decode("preset:jungle", hasPicture = true))
        assertEquals(VerbaCallBackground.None, VerbaCallBackgrounds.decode(null, hasPicture = true))
        assertEquals(VerbaCallBackground.None, VerbaCallBackgrounds.decode("sparkles", hasPicture = true))
    }

    @Test
    fun `a chosen picture is shrunk to fit 1920 by 1080 and a small one is kept as it is`() {
        assertEquals(0.5f, VerbaCallBackgrounds.shrinkScale(3840, 2160))
        assertEquals(0.5f, VerbaCallBackgrounds.shrinkScale(2000, 2160))
        assertEquals(1f, VerbaCallBackgrounds.shrinkScale(1280, 720))
        assertEquals(1f, VerbaCallBackgrounds.shrinkScale(0, 0))
    }

    @Test
    fun `a large photo is read at a lower resolution but never below the size it is shrunk to`() {
        assertEquals(1, VerbaCallBackgrounds.sampleSizeFor(1920, 1080))
        assertEquals(2, VerbaCallBackgrounds.sampleSizeFor(4000, 3000))
        assertEquals(4, VerbaCallBackgrounds.sampleSizeFor(8000, 6000))
        assertEquals(1, VerbaCallBackgrounds.sampleSizeFor(3000, 1500))
    }
}

package io.aiku.droid

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNotEquals
import org.junit.Test

class DeviceNameTest {

    @Test
    fun `each app signs in under its own device name so signing into one never signs the other out`() {
        val pika = deviceNameFor(AikuApp.Pika, manufacturer = "Google", model = "Pixel 8")
        val hiru = deviceNameFor(AikuApp.Hiru, manufacturer = "Google", model = "Pixel 8")
        val verba = deviceNameFor(AikuApp.Verba, manufacturer = "Google", model = "Pixel 8")

        assertEquals("Google Pixel 8 · Pika", pika)
        assertEquals("Google Pixel 8 · Hiru", hiru)
        assertEquals("Google Pixel 8 · Verba", verba)
        assertNotEquals(pika, hiru)
    }

    @Test
    fun `a phone without a maker or model still names the app`() {
        assertEquals("Pika", deviceNameFor(AikuApp.Pika, manufacturer = "", model = ""))
    }

    @Test
    fun `a long device name stays within aiku's limit`() {
        assertEquals(100, deviceNameFor(AikuApp.Pika, manufacturer = "M".repeat(80), model = "X".repeat(40)).length)
    }
}

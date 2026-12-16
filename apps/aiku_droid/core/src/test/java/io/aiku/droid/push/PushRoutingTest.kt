package io.aiku.droid.push

import io.aiku.droid.AikuApp
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class PushRoutingTest {

    private val verbaMessage = mapOf(PushData.TYPE to PushData.TYPE_VERBA, PushData.CONVERSATION to "01J")
    private val verbaCall = mapOf(PushData.TYPE to PushData.TYPE_VERBA_CALL, PushData.KIND to PushData.CALL_RING)
    private val workNotification = mapOf(PushData.NOTIFICATION_ID to "9", PushData.RECORD_TYPE to "DeliveryNote")

    @Test
    fun verbaPushesShowInVerbaAlone() {
        listOf(verbaMessage, verbaCall).forEach { data ->
            assertTrue(PushRouting.shows(AikuApp.Verba, data, isSignedIn = true) { true })
            assertFalse(PushRouting.shows(AikuApp.Pika, data, isSignedIn = true) { true })
            assertFalse(PushRouting.shows(AikuApp.Hiru, data, isSignedIn = true) { true })
        }
    }

    @Test
    fun workNotificationsShowInPika() {
        assertTrue(PushRouting.shows(AikuApp.Pika, workNotification, isSignedIn = true) { true })
        assertFalse(PushRouting.shows(AikuApp.Verba, workNotification, isSignedIn = true) { true })
    }

    @Test
    fun hiruShowsWorkNotificationsOnlyWithoutPika() {
        assertFalse(PushRouting.shows(AikuApp.Hiru, workNotification, isSignedIn = true) { it == AikuApp.Pika })
        assertTrue(PushRouting.shows(AikuApp.Hiru, workNotification, isSignedIn = true) { false })
    }

    @Test
    fun nothingShowsWithNobodySignedIn() {
        listOf(verbaMessage, verbaCall, workNotification).forEach { data ->
            AikuApp.entries.forEach { app -> assertFalse(PushRouting.shows(app, data, isSignedIn = false) { false }) }
        }
    }
}

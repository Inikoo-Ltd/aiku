package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaAlert
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaParticipant
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaAlertsTest {

    @Test
    fun `the alerts feed gets its own section and leaves V·Desks`() {
        val hub = VerbaHubState(
            conversations = listOf(
                VerbaConversation(ulid = "feed", type = "group", isAlertsFeed = true, unreadCount = 2, participants = listOf(VerbaParticipant(id = 7, name = "Me"))),
                VerbaConversation(ulid = "desk", type = "group", name = "Packing"),
            ),
            signedInUserId = 7,
            hasLoaded = true,
        )

        assertEquals("feed", hub.alertsFeed?.ulid)
        assertTrue(hub.hasUnreadAlerts)
        assertEquals(listOf("desk"), hub.deskConversations.map { it.ulid })
    }

    @Test
    fun `there is no alerts section for someone outside the feed`() {
        val me = VerbaParticipant(id = 7, name = "Me")
        val colleague = VerbaParticipant(id = 8, name = "Rina")
        val feed = VerbaConversation(ulid = "feed", type = "group", isAlertsFeed = true, unreadCount = 2)
        val left = feed.copy(myLeftAt = "2026-12-01T00:00:00Z", participants = listOf(me, colleague))
        val neverIn = feed.copy(participants = listOf(colleague))

        listOf(left, neverIn).forEach { conversation ->
            val hub = VerbaHubState(conversations = listOf(conversation), hasLoaded = true, signedInUserId = 7)

            assertNull(hub.alertsFeed)
            assertFalse(hub.hasUnreadAlerts)
        }
    }

    @Test
    fun `a message reads the alert aiku raised with it`() {
        val message = VerbaJson.json.decodeFromString<VerbaMessage>(
            """{"id":9,"user_name":"Aiku","body":"awgifts.sk returns 502","alert":{"id":4,"status":"acknowledged","occurrences":3,"last_seen_at":"2026-12-17T08:40:00Z","acknowledged_by":"Rina","acknowledged_at":"2026-12-17T08:41:00Z","resolved_by":null,"resolved_at":null,"resolution_message_id":null,"resolution_note":null}}""",
        )
        val alert = message.alert!!

        assertEquals(4L, alert.id)
        assertEquals(VerbaAlert.ACKNOWLEDGED, alert.status)
        assertEquals(3, alert.occurrences)
        assertEquals("Rina", alert.acknowledgedBy)
        assertFalse(alert.isOpen)
        assertFalse(alert.isResolved)
    }

    @Test
    fun `an ordinary message has no alert`() {
        assertNull(VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":10,"body":"Hello"}""").alert)
    }
}

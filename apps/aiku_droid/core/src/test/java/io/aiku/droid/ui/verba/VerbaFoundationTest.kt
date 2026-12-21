package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaTeam
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.LocalDate
import java.time.ZoneOffset

class VerbaFoundationTest {

    @Test
    fun `the hub sorts chats into V·Ops, Verbs and V·Desks and counts unread chats`() {
        val hub = VerbaHubState(
            settings = VerbaSettings(userId = 1, nicknames = mapOf("2" to "Pri")),
            conversations = listOf(
                VerbaConversation(ulid = "a", type = "dm", unreadCount = 2),
                VerbaConversation(ulid = "b", type = "group", contextType = "DeliveryNote", unreadCount = 3),
                VerbaConversation(ulid = "c", type = "group", team = VerbaTeam()),
                VerbaConversation(ulid = "d", type = "group", unreadCount = 1, isMuted = true),
                VerbaConversation(ulid = "f", type = "group", name = "Packing", unreadCount = 5, badgeCount = 2),
                VerbaConversation(ulid = "e", type = "dm", myLeftAt = "2026-12-01T00:00:00Z"),
            ),
            desks = VerbaSlackDesks(
                channels = listOf(VerbaSlackChannel(id = 1, mentions = 1), VerbaSlackChannel(id = 2, isInList = false)),
                directChannels = listOf(VerbaSlackChannel(id = 3, unread = 4)),
            ),
        )

        assertEquals(listOf("b"), hub.opsConversations.map { it.ulid })
        assertEquals(listOf("a", "d"), hub.verbConversations.map { it.ulid })
        assertEquals(listOf("c", "f"), hub.deskConversations.map { it.ulid })
        assertEquals(listOf(1L), hub.deskChannels.map { it.id })
        assertEquals(0, hub.unreadOps)
        assertEquals(6, hub.unreadVerbs)
        assertEquals(3, hub.unreadDesks)
        assertEquals("Pri", hub.nameOf(2, "Priya Shah"))
        assertEquals("Tom Novak", hub.nameOf(3, "Tom Novak"))
    }

    @Test
    fun `a video attachment is read as a video and the reaction groups never repeat an emoji`() {
        val message = io.aiku.droid.data.api.VerbaJson.json.decodeFromString<VerbaMessage>(
            """{"id":1,"attachments":[{"id":"1-0","name":"pallet.mp4","is_image":false,"is_video":true,"mime":"video/mp4","url":"https://app.aiku.test/vx/messages/1/attachments/0"}]}""",
        )

        assertTrue(message.attachments.single().isVideo)
        assertEquals("video/mp4", message.attachments.single().mime)
        VerbaReactionGroup.entries.forEach { group -> assertEquals(group.emojis.size, group.emojis.distinct().size) }
    }

    @Test
    fun `a coworker is online while active in the last fifteen minutes or in Slack`() {
        val now = 10_000L

        assertEquals(VerbaPresence.Active, VerbaCoworker(id = 1, lastActiveAt = now - 60).presence(now))
        assertEquals(VerbaPresence.Offline, VerbaCoworker(id = 1, lastActiveAt = now - 16 * 60).presence(now))
        assertEquals(VerbaPresence.Active, VerbaCoworker(id = 1, isSlackActive = true).presence(now))
        assertEquals(VerbaPresence.Offline, VerbaCoworker(id = 1).presence(now))
    }

    @Test
    fun `do not disturb shows its own mark until it ends, also for someone who is active`() {
        val now = java.time.Instant.parse("2026-12-21T10:00:00Z").epochSecond
        val quiet = io.aiku.droid.data.api.VerbaJson.json.decodeFromString<VerbaCoworker>("""{"id":1,"last_active_at":$now,"quiet_until":"2026-12-21T11:00:00+00:00"}""")

        assertEquals(VerbaPresence.Quiet, quiet.presence(now))
        assertEquals(VerbaPresence.Active, quiet.copy(lastActiveAt = now + 3_600).presence(now + 3_601))
        assertEquals(VerbaPresence.Active, quiet.copy(quietUntil = null).presence(now))
        assertEquals(VerbaPresence.Quiet, VerbaProfileCard(quietUntil = "2099-12-31T00:00:00Z").presence(now))
    }

    @Test
    fun `the last person's data is cleared at sign out and when someone else signs in, never for the same person`() {
        val change = PersonChange()

        assertFalse(change.leavesSomeone(3))
        assertFalse(change.leavesSomeone(3))
        assertTrue(change.leavesSomeone(4))
        assertTrue(change.leavesSomeone(null))
        assertFalse(change.leavesSomeone(4))
        assertTrue(PersonChange().leavesSomeone(null))
    }

    @Test
    fun `each person has their own screens' memory and signing out empties it`() {
        val stores = io.aiku.droid.ui.app.PersonStores()
        val first = stores.ownerFor(3)

        assertTrue(first === stores.ownerFor(3))
        assertFalse(first === stores.ownerFor(4))
        val again = stores.ownerFor(4)
        stores.forget()
        assertFalse(again === stores.ownerFor(4))
    }

    @Test
    fun `messages merge by id, keep the newest copy and stay in order`() {
        val merged = VerbaChatViewModel.merge(
            listOf(VerbaMessage(id = 3, body = "old"), VerbaMessage(id = 1, body = "first")),
            listOf(VerbaMessage(id = 3, body = "edited"), VerbaMessage(id = 2, body = "second")),
        )

        assertEquals(listOf(1L, 2L, 3L), merged.map { it.id })
        assertEquals("edited", merged.last().body)
    }

    @Test
    fun `list times say the clock today, yesterday, the weekday this week and the date before`() {
        val today = LocalDate.of(2026, 12, 4)
        val zone = ZoneOffset.UTC

        assertEquals("10:08", VerbaTime.listLabel("2026-12-04T10:08:00Z", today, "Yesterday", zone))
        assertEquals("Yesterday", VerbaTime.listLabel("2026-12-03T16:00:00Z", today, "Yesterday", zone))
        assertEquals("27 Nov", VerbaTime.listLabel("2026-11-27T16:00:00Z", today, "Yesterday", zone).replace(".", ""))
        assertEquals("", VerbaTime.listLabel(null, today, "Yesterday", zone))
    }
}

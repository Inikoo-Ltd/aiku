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
                VerbaConversation(ulid = "e", type = "dm", myLeftAt = "2026-12-01T00:00:00Z"),
            ),
            desks = VerbaSlackDesks(
                channels = listOf(VerbaSlackChannel(id = 1, mentions = 1), VerbaSlackChannel(id = 2, isInList = false)),
                directChannels = listOf(VerbaSlackChannel(id = 3, unread = 4)),
            ),
        )

        assertEquals(listOf("b"), hub.opsConversations.map { it.ulid })
        assertEquals(listOf("a", "c"), hub.verbConversations.map { it.ulid })
        assertEquals(listOf("d"), hub.deskConversations.map { it.ulid })
        assertEquals(listOf(1L), hub.deskChannels.map { it.id })
        assertEquals(1, hub.unreadOps)
        assertEquals(2, hub.unreadVerbs)
        assertEquals(4, hub.unreadChats)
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

        assertTrue(VerbaCoworker(id = 1, lastActiveAt = now - 60).isOnline(now))
        assertFalse(VerbaCoworker(id = 1, lastActiveAt = now - 16 * 60).isOnline(now))
        assertTrue(VerbaCoworker(id = 1, isSlackActive = true).isOnline(now))
        assertFalse(VerbaCoworker(id = 1).isOnline(now))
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

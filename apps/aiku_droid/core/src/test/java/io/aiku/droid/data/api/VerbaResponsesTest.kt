package io.aiku.droid.data.api

import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaResponsesTest {

    @Test
    fun `a web media link becomes the same path under the mobile api`() {
        assertEquals("messages/7/voice", VerbaResponses.mobilePathOf("https://app.aiku.io/vx/messages/7/voice"))
        assertEquals("messages/7/attachments/0", VerbaResponses.mobilePathOf("https://app.aiku.test/vx/messages/7/attachments/0"))
        assertNull(VerbaResponses.mobilePathOf("https://media.aiku.io/abc.png"))
    }

    @Test
    fun `a conversation is read when its participants were last seen at a text date`() {
        val conversation = VerbaJson.json.decodeFromString<VerbaConversation>(
            """{"ulid":"01HX","participants":[{"id":2,"name":"Priya","last_seen_at":"2026-12-10 09:51:19+00","last_read_at":"2026-12-10T09:51:19.000000Z"},{"id":3,"name":"Tom","last_seen_at":null}]}""",
        )

        assertEquals(listOf(2L, 3L), conversation.participants.map { it.id })
        assertEquals("2026-12-10T09:51:19.000000Z", conversation.participants.first().lastReadAt)
    }

    @Test
    fun `a message reads reactions and translations whether php sent an object or an empty list`() {
        val withBoth = VerbaJson.json.decodeFromString<VerbaMessage>(
            """{"id":5,"user_id":2,"user_name":"Priya","body":"Hola","reactions":{"👍":[2,3]},"translations":{"1":"Hello"},"created_at":"2026-12-04T10:08:00Z","unknown":1}""",
        )
        val withNone = VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":6,"reactions":[],"translations":[]}""")

        assertEquals(mapOf("👍" to listOf(2L, 3L)), withBoth.reactionsByEmoji)
        assertEquals(mapOf("1" to "Hello"), withBoth.translationsByLanguage)
        assertTrue(withNone.reactionsByEmoji.isEmpty())
        assertTrue(withNone.translationsByLanguage.isEmpty())
    }

    @Test
    fun `a message shows the translation in the reader's language only`() {
        val message = VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":7,"body":"Hola","translations":{"31":"Hallo","68":"Hello","12":"Hola"}}""")

        assertEquals("Hello", message.translationFor(68))
        assertEquals("Hallo", message.translationFor(31))
        assertNull(message.translationFor(12))
        assertNull(message.translationFor(5))
        assertNull(message.translationFor(null))
    }

    @Test
    fun `the settings read the look and feel, stars and nicknames`() {
        val settings = VerbaJson.json.decodeFromString<VerbaSettingsEnvelope>(
            """{"data":{"user_id":9,"chat_name":"Alex","wallpaper":{"stored":{"style":"bubbles","own_side":"right","bubble_colour":"#dcfce7"}},"starred":["dm-01HX"],"nicknames":{"4":"Priya · Madrid"},"calls_enabled":true,"join":{"dm":null,"ops":null}}}""",
        ).data

        assertTrue(settings.isBubbles)
        assertTrue(settings.isOwnOnRight)
        assertTrue(settings.isStarred("dm-01HX"))
        assertEquals("Priya · Madrid", settings.nicknameOf(4))
        assertNull(settings.nicknameOf(5))
        assertTrue(settings.isCallsEnabled)
        assertTrue(!settings.join.isPending)
    }

    @Test
    fun `a slack message is read from its formatted nodes`() {
        val message = VerbaJson.json.decodeFromString<VerbaSlackMessage>(
            """{"id":1,"ts":"1733300000.000100","author":{"name":"Tom"},"nodes":[{"type":"paragraph","children":[{"type":"text","text":"DPD moves to "},{"type":"bold","children":[{"type":"text","text":"15:30"}]},{"type":"user","name":"Alex"},{"type":"emoji","name":"truck","unicode":"🚚"}]},{"type":"paragraph","children":[{"type":"link","url":"https://x","text":"details"}]}]}""",
        )

        assertEquals("DPD moves to 15:30@Alex🚚\ndetails", message.text)
    }

    @Test
    fun `a forwarded slack message is added only when it went to aiku`() {
        val toAiku = VerbaJson.json.decodeFromString<VerbaSlackForward>(
            """{"message":{"id":81,"user_id":2,"body":"DPD moves to 15:30","is_forwarded":true,"created_at":"2026-12-22T10:00:00Z"},"sends_to":"aiku"}""",
        )
        val toSlack = VerbaJson.json.decodeFromString<VerbaSlackForward>("""{"message":null,"sends_to":"slack"}""")

        assertEquals(81L, toAiku.addedMessage?.id)
        assertTrue(toAiku.addedMessage?.isForwarded == true)
        assertNull(toSlack.addedMessage)
        assertNull(toSlack.message)
    }
}

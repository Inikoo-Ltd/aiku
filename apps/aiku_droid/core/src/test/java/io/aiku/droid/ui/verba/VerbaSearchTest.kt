package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.LocalDate

class VerbaSearchTest {

    private val sarah = VerbaSearchPerson(userId = 12, name = "Sarah")
    private val me = VerbaSearchPerson(userId = 7, name = "Eka", isMe = true)
    private val chat = VerbaSearchPlace.Chat(ulid = "01JCHAT0000000000000000000", title = "Packing team")
    private val desk = VerbaSearchPlace.Desk(channelId = 31, title = "#warehouse")

    @Test
    fun `a verba search answer is read with where each message was`() {
        val hits = VerbaJson.json.decodeFromString<VerbaMessageHits>(
            """
            {"items":[{"message_id":901,"conversation_ulid":"01JCHAT0000000000000000000","where":"Packing team","is_ops":false,"is_direct":false,
              "user_id":12,"author":"Sarah","sent_at":"2026-12-16T09:15:00+00:00","text":"…the pallet for AR24811 is ready"}],
             "has_more":true}
            """.trimIndent(),
        )

        assertTrue(hits.hasMore)
        val hit = hits.items.single()
        assertEquals(901L, hit.messageId)
        assertEquals("01JCHAT0000000000000000000", hit.conversationUlid)
        assertEquals("Packing team", hit.where)
        assertEquals(12L, hit.userId)
        assertEquals("Sarah", hit.author)
        assertEquals("…the pallet for AR24811 is ready", hit.text)
    }

    @Test
    fun `hits from a search inside one chat take that chat as their place`() {
        val hits = VerbaJson.json.decodeFromString<VerbaMessageHits>(
            """{"items":[{"message_id":5,"author":"Sarah","sent_at":"2026-12-16T09:15:00+00:00","text":"pallet"}],"has_more":false}""",
        )

        val placed = VerbaSearchRules.placed(hits.items, chat).single()

        assertEquals(chat.ulid, placed.conversationUlid)
        assertEquals("Packing team", placed.where)
        assertNull(hits.items.single().userId)
    }

    @Test
    fun `slack people are matched to aiku users by their user id`() {
        val people = VerbaJson.json.decodeFromString<List<VerbaSlackPerson>>(
            """[{"slack_id":"U01","name":"Sarah","user_id":12},{"slack_id":"B02","name":"Deploy bot","user_id":null},{"slack_id":"U03","name":"Sarah again","user_id":12}]""",
        )

        assertEquals(mapOf(12L to "U01"), VerbaSearchRules.slackIdsByUserId(people))
    }

    @Test
    fun `a v desk page keeps its cursor for show more`() {
        val page = VerbaJson.json.decodeFromString<VerbaSearchPage>(
            """{"data":[{"id":4,"channel":{"id":31,"name":"warehouse"},"author":{"name":"Raul"},"sent_at":"2026-12-15T08:00:00+00:00","segments":[{"text":"pallet","hit":true}],"url":"/vx/slack/31"}],"next_cursor":"eyJ0cyI6IjEifQ","too_short":false}""",
        )

        assertEquals("eyJ0cyI6IjEifQ", page.nextCursor)
        assertEquals(listOf("q" to "pallet", "cursor" to "eyJ0cyI6IjEifQ"), VerbaSearchRules.slackParameters("pallet", VerbaSearchFilter(), null, page.nextCursor))
    }

    @Test
    fun `words alone search verba chats and v desks`() {
        val plan = VerbaSearchRules.plan("  pallet  ", VerbaSearchFilter(), null)

        assertEquals(listOf("q" to "pallet"), plan.verbaParameters)
        assertEquals(listOf("q" to "pallet"), plan.slackParameters)
        assertNull(plan.inChatUlid)
    }

    @Test
    fun `too few letters or nothing to look for searches nothing`() {
        assertTrue(VerbaSearchRules.plan("pa", VerbaSearchFilter(), null).isEmpty)
        assertTrue(VerbaSearchRules.plan("", VerbaSearchFilter(), null).isEmpty)
        assertTrue(VerbaSearchRules.isTooShort("pa"))
        assertFalse(VerbaSearchRules.isTooShort(""))
    }

    @Test
    fun `words inside one chat use the chat search`() {
        val plan = VerbaSearchRules.plan("pallet", VerbaSearchFilter(place = chat), null)

        assertEquals(chat.ulid, plan.inChatUlid)
        assertNull(plan.verbaParameters)
        assertNull(plan.slackParameters)
    }

    @Test
    fun `a chat with more filters uses the verba search limited to it`() {
        val plan = VerbaSearchRules.plan("pallet", VerbaSearchFilter(place = chat, hasFile = true), null)

        assertNull(plan.inChatUlid)
        assertEquals(listOf("q" to "pallet", "conversation" to chat.ulid, "has_file" to "1"), plan.verbaParameters)
        assertNull(plan.slackParameters)
    }

    @Test
    fun `a chat without words lists its messages through the verba search`() {
        val plan = VerbaSearchRules.plan("", VerbaSearchFilter(place = chat), null)

        assertEquals(listOf("conversation" to chat.ulid), plan.verbaParameters)
        assertNull(plan.inChatUlid)
    }

    @Test
    fun `a v desk is searched on slack only`() {
        val plan = VerbaSearchRules.plan("pallet", VerbaSearchFilter(place = desk), null)

        assertNull(plan.verbaParameters)
        assertEquals(listOf("q" to "pallet", "channel" to "31"), plan.slackParameters)
    }

    @Test
    fun `from me searches my verba messages only`() {
        val plan = VerbaSearchRules.plan("pallet", VerbaSearchFilter(person = me), null)

        assertEquals(listOf("q" to "pallet", "from" to "7"), plan.verbaParameters)
        assertNull(plan.slackParameters)
        assertEquals(listOf("from" to "7"), VerbaSearchRules.plan("", VerbaSearchFilter(person = me), null).verbaParameters)
    }

    @Test
    fun `a person searches v desks only when they are on slack`() {
        assertNull(VerbaSearchRules.plan("pallet", VerbaSearchFilter(person = sarah), null).slackParameters)

        val plan = VerbaSearchRules.plan("pallet", VerbaSearchFilter(person = sarah), "U01")

        assertEquals(listOf("q" to "pallet", "from" to "12"), plan.verbaParameters)
        assertEquals(listOf("q" to "pallet", "person" to "U01"), plan.slackParameters)
    }

    @Test
    fun `dates and files go to both searches in their own names`() {
        val filter = VerbaSearchFilter(after = LocalDate.of(2026, 12, 1), before = LocalDate.of(2026, 12, 10), hasFile = true)

        val plan = VerbaSearchRules.plan("pallet", filter, null)

        assertEquals(listOf("q" to "pallet", "after" to "2026-12-01", "before" to "2026-12-10", "has_file" to "1"), plan.verbaParameters)
        assertEquals(listOf("q" to "pallet", "from" to "2026-12-01", "to" to "2026-12-10", "has_file" to "1"), plan.slackParameters)
    }

    @Test
    fun `filters without words search verba only`() {
        val plan = VerbaSearchRules.plan("", VerbaSearchFilter(hasFile = true), null)

        assertEquals(listOf("has_file" to "1"), plan.verbaParameters)
        assertNull(plan.slackParameters)
    }

    @Test
    fun `verba and v desk hits are shown newest first`() {
        val verba = listOf(
            VerbaMessageHit(messageId = 1, sentAt = "2026-12-14T10:00:00+00:00"),
            VerbaMessageHit(messageId = 2, sentAt = "2026-12-16T10:00:00+00:00"),
        )
        val desks = listOf(VerbaSearchHit(id = 3, sentAt = "2026-12-15T10:00:00+00:00"), VerbaSearchHit(id = 4))

        val keys = VerbaSearchRules.merged(verba, desks).map { it.key }

        assertEquals(listOf("verba-2", "desk-3", "verba-1", "desk-4"), keys)
    }

    @Test
    fun `a direct chat hit says whose verbs it was`() {
        val direct = VerbaMessageHit(messageId = 1, where = "Sarah", isDirect = true, userId = 7)

        assertEquals(VerbaHitPlace.VerbsWith("Sarah"), VerbaSearchRules.placeOf(direct, myId = 7))
        assertEquals(VerbaHitPlace.VerbsWithYou, VerbaSearchRules.placeOf(direct.copy(userId = 12), myId = 7))
        assertEquals(VerbaHitPlace.Named("AR24811"), VerbaSearchRules.placeOf(VerbaMessageHit(messageId = 2, where = "AR24811", isOps = true), myId = 7))
    }

    @Test
    fun `every word of the query is marked in the text`() {
        assertEquals(listOf(4..9, 16..21), VerbaSearchRules.wordRanges("the Pallet is a pallet", "pallet a"))
        assertEquals(listOf(0..1), VerbaSearchRules.wordRanges("box", "bo x"))
    }

    @Test
    fun `search opened from a chat starts limited to it`() {
        assertEquals(VerbaSearchFilter(place = chat), VerbaSearchRules.filterFor(VerbaSearchRoute(conversationUlid = chat.ulid, title = "Packing team")))
        assertEquals(VerbaSearchFilter(place = desk), VerbaSearchRules.filterFor(VerbaSearchRoute(slackChannelId = 31, title = "#warehouse")))
        assertEquals(VerbaSearchFilter(), VerbaSearchRules.filterFor(VerbaSearchRoute()))
    }

    @Test
    fun `a chat opened at an older message loads older pages until it is there`() {
        assertTrue(VerbaChatFocus.needsOlder(focusMessageId = 100, oldestLoadedId = 150, hasOlder = true))
        assertFalse(VerbaChatFocus.needsOlder(focusMessageId = 100, oldestLoadedId = 150, hasOlder = false))
        assertFalse(VerbaChatFocus.needsOlder(focusMessageId = 100, oldestLoadedId = 90, hasOlder = true))
        assertFalse(VerbaChatFocus.needsOlder(focusMessageId = 100, oldestLoadedId = null, hasOlder = true))
    }

    @Test
    fun `mentions and links search verba only, also without words`() {
        val mentionsMe = VerbaSearchRules.plan("pallet", VerbaSearchFilter(mentions = me), null)
        val withLink = VerbaSearchRules.plan("", VerbaSearchFilter(hasLink = true), null)

        assertEquals(listOf("q" to "pallet", "mentions" to "7"), mentionsMe.verbaParameters)
        assertNull(mentionsMe.slackParameters)
        assertEquals(listOf("has_link" to "1"), withLink.verbaParameters)
        assertTrue(VerbaSearchFilter(mentions = me).mentionsMe)
        assertFalse(VerbaSearchFilter(mentions = sarah).mentionsMe)
    }

    @Test
    fun `a chat with a mention or a link uses the verba search limited to it`() {
        val plan = VerbaSearchRules.plan("pallet", VerbaSearchFilter(place = chat, mentions = sarah, hasLink = true), null)

        assertNull(plan.inChatUlid)
        assertEquals(listOf("q" to "pallet", "mentions" to "12", "conversation" to chat.ulid, "has_link" to "1"), plan.verbaParameters)
        assertTrue(VerbaSearchRules.plan("pallet", VerbaSearchFilter(place = desk, hasLink = true), null).isEmpty)
    }
}

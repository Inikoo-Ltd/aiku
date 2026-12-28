package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackDeskAllowed
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.push.PushData
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotEquals
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaDeskMuteAndForwardTest {

    @Test
    fun `a forward tried again in the same picker keeps its key until aiku answers`() {
        var made = 0
        val keys = VerbaForwardKeys { "key-${++made}" }

        val first = keys.keyFor("01CHAT")
        keys.settle("01CHAT", GoodsOutResult.Unreachable)
        assertEquals(first, keys.keyFor("01CHAT"))
        keys.settle("01CHAT", GoodsOutResult.ServerError(503))
        assertEquals(first, keys.keyFor("01CHAT"))
        keys.settle("01CHAT", GoodsOutResult.Invalid("This message is already being sent."))
        assertEquals(first, keys.keyFor("01CHAT"))

        assertNotEquals(first, keys.keyFor("01OTHER"))

        keys.settle("01CHAT", GoodsOutResult.Loaded(Unit))
        assertNotEquals(first, keys.keyFor("01CHAT"))

        val refused = keys.keyFor("01REFUSED")
        keys.settle("01REFUSED", GoodsOutResult.Invalid("No", mapOf("conversation" to listOf("No"))))
        assertNotEquals(refused, keys.keyFor("01REFUSED"))

        val forbidden = keys.keyFor("01FORBIDDEN")
        keys.settle("01FORBIDDEN", GoodsOutResult.Forbidden("No"))
        assertNotEquals(forbidden, keys.keyFor("01FORBIDDEN"))
    }

    @Test
    fun `a new picker makes new keys`() {
        var made = 0
        val newKey = { "key-${++made}" }
        val firstPicker = VerbaForwardKeys(newKey)
        val key = firstPicker.keyFor("01CHAT")
        firstPicker.settle("01CHAT", GoodsOutResult.Unreachable)

        assertNotEquals(key, VerbaForwardKeys(newKey).keyFor("01CHAT"))
    }

    @Test
    fun `desk options follow aiku's options when it sends them`() {
        val privateDesk = VerbaSlackChannelHeader(id = 1, isPrivate = true, isListed = true, isMine = true, write = VerbaSlackWrite(allowed = true))
        assertTrue(VerbaDeskOptionRules.of(privateDesk, isVerbaAdmin = false, isAttachedToVerba = false).canArchive)

        val fromAiku = privateDesk.copy(options = VerbaSlackDeskAllowed(canRename = true, canChangeTopic = true, canJoin = true))
        val options = VerbaDeskOptionRules.of(fromAiku, isVerbaAdmin = false, isAttachedToVerba = false)
        assertTrue(options.canRename && options.canChangeTopic && options.canJoin)
        assertFalse(options.canAddPeople || options.canLeave || options.canArchive || options.canMoveToVerba)
        assertEquals(true, options.listing)

        assertTrue(VerbaDeskOptionRules.of(fromAiku.copy(isDirect = true), isVerbaAdmin = true, isAttachedToVerba = false).isEmpty)
        assertEquals(null, VerbaDeskOptionRules.of(fromAiku.copy(isArchived = true), isVerbaAdmin = false, isAttachedToVerba = false).listing)
    }

    @Test
    fun `desk options are read from the header`() {
        val header = VerbaJson.json.decodeFromString(
            VerbaSlackChannelHeader.serializer(),
            """{"id":5,"options":{"can_add_people":true,"can_change_topic":false,"can_rename":true,"can_leave":true,"can_archive":false,"can_join":false,"can_move_to_verba":true}}""",
        )
        assertEquals(VerbaSlackDeskAllowed(canAddPeople = true, canRename = true, canLeave = true, canMoveToVerba = true), header.options)
        assertEquals(null, VerbaJson.json.decodeFromString(VerbaSlackChannelHeader.serializer(), """{"id":5}""").options)
    }

    @Test
    fun `only a new message refused because the chat now goes to Slack reloads the route`() {
        val moved = GoodsOutResult.Invalid("Messages in this chat now go to Slack. Send it again.", mapOf("slack" to listOf("Messages in this chat now go to Slack. Send it again.")))
        assertTrue(VerbaDirectSlackRules.hasRouteMoved(moved, parentId = null))
        assertFalse(VerbaDirectSlackRules.hasRouteMoved(moved, parentId = 7))
        assertFalse(VerbaDirectSlackRules.hasRouteMoved(GoodsOutResult.Invalid("Too long", mapOf("body" to listOf("Too long"))), parentId = null))
        assertFalse(VerbaDirectSlackRules.hasRouteMoved(GoodsOutResult.Unreachable, parentId = null))
    }

    @Test
    fun `the V·Desks tab counts new messages only in desks that are private or starred`() {
        val desks = VerbaSlackDesks(
            channels = listOf(VerbaSlackChannel(id = 1, unread = 4), VerbaSlackChannel(id = 2, unread = 2), VerbaSlackChannel(id = 3, unread = 1, mentions = 1)),
            privateChannels = listOf(VerbaSlackChannel(id = 4, unread = 3), VerbaSlackChannel(id = 5, unread = 3)),
        )
        val hub = VerbaHubState(settings = VerbaSettings(userId = 3, starred = listOf("slack-2"), mutedDesks = listOf(5)), desks = desks)

        assertEquals(2, hub.desksWithNew)
        assertTrue(hub.hasFaintNew(desks.channels[0]))
        assertFalse(hub.hasFaintNew(desks.channels[1]))
        assertFalse(hub.hasFaintNew(desks.channels[2]))
        assertFalse(hub.hasFaintNew(hub.deskChannels.first { it.id == 4L }))
    }

    @Test
    fun `a muted desk shows no mentions and its list is saved whole`() {
        val desks = VerbaSlackDesks(
            channels = listOf(VerbaSlackChannel(id = 9, mentions = 2, unread = 4), VerbaSlackChannel(id = 8, mentions = 1, isMuted = true), VerbaSlackChannel(id = 7, mentions = 3)),
        )
        val hub = VerbaHubState(settings = VerbaSettings(userId = 3, mutedDesks = listOf(9)), desks = desks)

        assertEquals(setOf(9L, 8L), hub.mutedDeskIds)
        assertEquals(0, hub.deskBadgeOf(desks.channels[0]))
        assertEquals(3, hub.deskBadgeOf(desks.channels[2]))
        assertEquals(3, hub.unreadDesks)

        assertEquals(listOf(9L, 7L), VerbaDeskMutes.toggled(listOf(9, 7), 7, isMuting = true))
        assertEquals(listOf(9L, 7L), VerbaDeskMutes.toggled(listOf(9), 7, isMuting = true))
        assertEquals(listOf(9L), VerbaDeskMutes.toggled(listOf(9, 7), 7, isMuting = false))

        val muted = VerbaDeskMutes.applied(hub, 7, isMuted = true)
        assertEquals(listOf(9L, 7L), muted.settings?.mutedDesks)
        assertEquals(0, muted.unreadDesks)
        val reverted = VerbaDeskMutes.applied(muted, 7, isMuted = false)
        assertEquals(listOf(9L), reverted.settings?.mutedDesks)
        assertEquals(3, reverted.unreadDesks)

        val unmutedFlagged = VerbaDeskMutes.applied(hub, 8, isMuted = false)
        assertFalse(unmutedFlagged.isDeskMuted(8))
    }

    @Test
    fun `a Slack chat follows the mute of the Verba chat with the same person`() {
        val desks = VerbaSlackDesks(directChannels = listOf(VerbaSlackChannel(id = 7, directType = "im", otherUserId = 5, unread = 2, isMuted = true)))
        val people = listOf(VerbaParticipant(id = 3), VerbaParticipant(id = 5))
        fun hub(isMuted: Boolean) = VerbaHubState(
            settings = VerbaSettings(userId = 3, mutedDesks = listOf(7)),
            desks = desks,
            conversations = listOf(VerbaConversation(ulid = "a", type = "dm", participants = people, isMuted = isMuted)),
        )

        assertEquals(emptySet<Long>(), hub(isMuted = false).mutedDeskIds)
        assertEquals(setOf(7L), hub(isMuted = true).mutedDeskIds)
        assertEquals(setOf(7L), hub(isMuted = false).copy(conversations = emptyList()).mutedDeskIds)
    }

    @Test
    fun `a failed mute takes aiku's list instead of undoing one desk`() {
        val desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 1), VerbaSlackChannel(id = 2)))
        val shown = VerbaDeskMutes.applied(VerbaDeskMutes.applied(VerbaHubState(settings = VerbaSettings(userId = 3), desks = desks), 1, isMuted = true), 2, isMuted = true)
        assertEquals(setOf(1L, 2L), shown.mutedDeskIds)

        val alreadySaved = VerbaDeskMutes.reloaded(shown.copy(settings = VerbaSettings(userId = 3, mutedDesks = listOf(1, 2))), channelId = 2)
        assertEquals(setOf(1L, 2L), alreadySaved.mutedDeskIds)

        val notSaved = VerbaDeskMutes.reloaded(shown.copy(settings = VerbaSettings(userId = 3, mutedDesks = listOf(1))), channelId = 2)
        assertEquals(setOf(1L), notSaved.mutedDeskIds)
    }

    @Test
    fun `V-Desks and Slack chats offer mute`() {
        assertTrue(VerbaDeskMutes.canMute(VerbaSlackChannel(id = 1)))
        assertTrue(VerbaDeskMutes.canMute(VerbaSlackChannel(id = 1, directType = "im")))
        assertFalse(VerbaDeskMutes.canMute(VerbaSlackChannel(id = 1, directType = "im", isNotes = true)))
        assertFalse(VerbaDeskMutes.canMute(VerbaSlackChannel(id = 1, isArchived = true)))
        assertTrue(VerbaDeskMutes.canMute(VerbaSlackChannelHeader(id = 1)))
        assertFalse(VerbaDeskMutes.canMute(VerbaSlackChannelHeader(id = 1, isDirect = true)))
    }

    @Test
    fun `a muted desk's mentions are not counted live`() {
        val desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 9)))
        val forMe = """[{"type":"list","items":[[{"type":"user","id":"U1","user_id":3}]]}]"""
        val event = """{"channel_id":9,"kind":"new","ts":"2.0","message":{"ts":"2.0","author":{"user_id":5},"nodes":$forMe}}"""

        assertEquals(listOf(1 to 1), VerbaLive.counted(desks, event, myId = 3, readingKey = null)?.channels?.map { it.unread to it.mentions })
        assertEquals(listOf(1 to 0), VerbaLive.counted(desks, event, myId = 3, readingKey = null, mutedDeskIds = setOf(9))?.channels?.map { it.unread to it.mentions })
    }

    @Test
    fun `my chat lists carry the muted desks when aiku sends them`() {
        assertEquals(listOf(4L, 5L), VerbaLive.chatLists("""{"starred":[],"categories":[],"muted":[4,5]}""")?.muted)
        assertEquals(null, VerbaLive.chatLists("""{"starred":[],"categories":[]}""")?.muted)
    }

    @Test
    fun `a muted desk does not pop up on the phone`() {
        val mention = mapOf(PushData.TYPE to PushData.TYPE_VERBA, PushData.SLACK_CHANNEL to "88", PushData.TAG to "slack-mention-88")
        val inThread = mention + (PushData.IN_THREAD to "1") + (PushData.THREAD_TS to "1.0")
        val call = mapOf(PushData.TYPE to PushData.TYPE_VERBA_CALL, PushData.SLACK_CHANNEL to "88")

        assertTrue(PushData.showsVerba(mention, isPhonePushOn = true))
        assertFalse(PushData.showsVerba(mention, isPhonePushOn = true, mutedDesks = setOf(88)))
        assertFalse(PushData.showsVerba(inThread, isPhonePushOn = true, mutedDesks = setOf(88)))
        assertTrue(PushData.showsVerba(mention, isPhonePushOn = true, mutedDesks = setOf(7)))
        assertTrue(PushData.showsVerba(call, isPhonePushOn = true, mutedDesks = setOf(88)))
    }

    @Test
    fun `the phone keeps the muted desks it was told and drops their notifications`() {
        var kept = emptySet<Long>()
        val gone = mutableListOf<String>()
        val front = VerbaFront(dismissNotification = { gone += it }, keptMutedDesks = { kept }, keepMutedDesks = { kept = it })

        front.muteDesks(setOf(4))
        assertEquals(setOf(4L), front.mutedDesks)
        assertEquals(listOf("slack-direct-4", "slack-mention-4"), gone)
        front.muteDesks(setOf(4))
        assertEquals(2, gone.size)
        front.muteDesks(emptySet())
        assertEquals(emptySet<Long>(), front.mutedDesks)
    }
}

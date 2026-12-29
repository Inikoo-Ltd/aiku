package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaCategoryJson
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMarkedUnread
import io.aiku.droid.data.api.VerbaMemberEvent
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaMessageQuery
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackAuthor
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaTeam
import io.aiku.droid.data.api.VerbaUnreadCounts
import kotlinx.serialization.json.jsonArray
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaListRulesTest {

    private val ulidA = "01JD5Z7Q8XK3M4N5P6R7S8T9V0"
    private val ulidB = "01JD5Z7Q8XK3M4N5P6R7S8T9V1"
    private val ulidC = "01JD5Z7Q8XK3M4N5P6R7S8T9V2"

    private val work = VerbaChatCategory(id = "c1", section = VerbaSections.VERBS, name = "Work", items = listOf("dm-$ulidA"))
    private val friends = VerbaChatCategory(id = "c2", section = VerbaSections.VERBS, name = "Friends")
    private val shipping = VerbaChatCategory(id = "c3", section = VerbaSections.DESKS, name = "Shipping", items = listOf("slack-7"))
    private val urgent = VerbaChatCategory(id = "c4", section = VerbaSections.VERBS, name = "Urgent")

    @Test
    fun settingsReadTheCategoriesSavedOnTheAccount() {
        val settings = VerbaJson.json.decodeFromString<VerbaSettings>(
            """{"user_id":3,"starred":["dm-$ulidB"],"categories":[{"id":"c1","section":"verbs","name":"Work","items":["dm-$ulidA","slack-9"]},{"id":"c3","section":"desks","name":"Shipping","items":[]}]}""",
        )

        assertEquals(2, settings.categories.size)
        assertEquals(listOf("dm-$ulidA", "slack-9"), settings.categories[0].items)
        assertEquals("desks", settings.categories[1].section)
        assertTrue(VerbaJson.json.decodeFromString<VerbaSettings>("""{"user_id":3}""").categories.isEmpty())
    }

    @Test
    fun categoriesAreSentWithEveryField() {
        val sent = VerbaCategoryJson.of(listOf(friends, work))

        assertEquals("c2", sent[0].jsonObject["id"]?.jsonPrimitive?.content)
        assertEquals("verbs", sent[0].jsonObject["section"]?.jsonPrimitive?.content)
        assertEquals(0, sent[0].jsonObject["items"]?.jsonArray?.size)
        assertEquals("dm-$ulidA", sent[1].jsonObject["items"]?.jsonArray?.get(0)?.jsonPrimitive?.content)
    }

    @Test
    fun unreadAnswersAndCountsAreRead() {
        val verba = VerbaJson.json.decodeFromString<VerbaMarkedUnread>("""{"unread_count":4,"has_mention":true}""")
        val slack = VerbaJson.json.decodeFromString<VerbaMarkedUnread>("""{"unread_count":2,"unread_mentions":1,"last_read_ts":"1733212800.000100"}""")
        val quiet = VerbaJson.json.decodeFromString<VerbaMarkedUnread>("""{"unread_count":1,"unread_mentions":0}""")
        val counts = VerbaJson.json.decodeFromString<VerbaUnreadCounts>("""{"unread":5,"call_summaries":2,"missed_calls":3}""")

        assertEquals(4, verba.unreadCount)
        assertTrue(verba.isMentioned)
        assertTrue(slack.isMentioned)
        assertEquals(1, slack.unreadMentions)
        assertFalse(quiet.isMentioned)
        assertEquals(VerbaUnreadCounts(unread = 5, callSummaries = 2, missedCalls = 3), counts)
    }

    @Test
    fun callsCountMissedCallsAndSummariesOnlyWhileCallsAreOn() {
        val counts = VerbaHubState(activityUnread = 4, missedCalls = 2, callSummariesUnread = 1)

        assertEquals(4, counts.unreadActivity)
        assertEquals(0, counts.unreadCalls)
        assertEquals(3, counts.copy(settings = VerbaSettings(isCallsEnabled = true)).unreadCalls)
    }

    @Test
    fun aNewCategoryIsTrimmedAndTakesTheChatFromItsOldCategory() {
        val created = VerbaChatCategoryRules.created(listOf(work, shipping), VerbaSections.VERBS, "  Suppliers and partners from abroad, every one  ", "dm-$ulidA", "c9")!!

        assertEquals(listOf("c1", "c3", "c9"), created.map { it.id })
        assertTrue(created[0].items.isEmpty())
        assertEquals(listOf("dm-$ulidA"), created[2].items)
        assertEquals(VerbaChatCategoryRules.NAME_LENGTH, created[2].name.length)
        assertNull(VerbaChatCategoryRules.created(listOf(work), VerbaSections.VERBS, "   ", null, "c9"))
        assertNull(VerbaChatCategoryRules.created(emptyList(), VerbaSections.HOME, "Home", null, "c9"))
    }

    @Test
    fun aSectionHoldsAtMostThirtyCategories() {
        val full = (1..VerbaChatCategoryRules.PER_SECTION).map { VerbaChatCategory(id = "v$it", section = VerbaSections.VERBS, name = "V$it") }

        assertFalse(VerbaChatCategoryRules.canAdd(full, VerbaSections.VERBS))
        assertTrue(VerbaChatCategoryRules.canAdd(full, VerbaSections.DESKS))
        assertNull(VerbaChatCategoryRules.created(full, VerbaSections.VERBS, "One more", null, "c99"))
    }

    @Test
    fun newIdsFitWhatAikuAccepts() {
        val id = VerbaChatCategoryRules.newId(1_765_900_000_000, 1_679_615)

        assertTrue(id.length <= 24)
        assertTrue(Regex("^[A-Za-z0-9_-]{1,24}$").matches(id))
        assertTrue(id.startsWith("c"))
    }

    @Test
    fun renamingKeepsTheOrderAndIgnoresBlankOrUnchangedNames() {
        val renamed = VerbaChatCategoryRules.renamed(listOf(work, friends), "c2", " Family ")!!

        assertEquals(listOf("Work", "Family"), renamed.map { it.name })
        assertNull(VerbaChatCategoryRules.renamed(listOf(work), "c1", "Work"))
        assertNull(VerbaChatCategoryRules.renamed(listOf(work), "c1", " "))
        assertNull(VerbaChatCategoryRules.renamed(listOf(work), "missing", "Other"))
    }

    @Test
    fun movingSwapsWithTheNextCategoryOfTheSameSection() {
        val categories = listOf(work, shipping, friends, urgent)

        assertEquals(listOf("c2", "c3", "c1", "c4"), VerbaChatCategoryRules.moved(categories, "c1", 1)!!.map { it.id })
        assertEquals(listOf("c1", "c3", "c4", "c2"), VerbaChatCategoryRules.moved(categories, "c2", 1)!!.map { it.id })
        assertFalse(VerbaChatCategoryRules.canMove(categories, "c1", -1))
        assertFalse(VerbaChatCategoryRules.canMove(categories, "c3", 1))
        assertFalse(VerbaChatCategoryRules.canMove(categories, "c4", 1))
        assertNull(VerbaChatCategoryRules.moved(categories, "c4", 1))
    }

    @Test
    fun deletingACategoryKeepsTheOthers() {
        assertEquals(listOf("c3"), VerbaChatCategoryRules.deleted(listOf(work, shipping), "c1")!!.map { it.id })
        assertNull(VerbaChatCategoryRules.deleted(listOf(work), "missing"))
    }

    @Test
    fun aChatMovesBetweenCategoriesOrOutOfThem() {
        val moved = VerbaChatCategoryRules.withChatIn(listOf(work, friends), "dm-$ulidA", "c2")!!
        val removed = VerbaChatCategoryRules.withChatIn(listOf(work, friends), "dm-$ulidA", null)!!

        assertTrue(moved[0].items.isEmpty())
        assertEquals(listOf("dm-$ulidA"), moved[1].items)
        assertTrue(removed.all { it.items.isEmpty() })
        assertNull(VerbaChatCategoryRules.withChatIn(listOf(work), "dm-$ulidA", "c1"))
        assertNull(VerbaChatCategoryRules.withChatIn(listOf(work), "dm-$ulidB", "missing"))
        assertEquals(work, VerbaChatCategoryRules.categoryOf(listOf(work, shipping), VerbaSections.VERBS, "dm-$ulidA"))
        assertNull(VerbaChatCategoryRules.categoryOf(listOf(work, shipping), VerbaSections.DESKS, "dm-$ulidA"))
    }

    @Test
    fun listsPlaceCategorisedChatsAndLeaveStarredTeamsAndNotesInTheirPlace() {
        val inWork = VerbaConversation(ulid = ulidA)
        val starred = VerbaConversation(ulid = ulidB)
        val team = VerbaConversation(ulid = ulidC, type = "group", team = VerbaTeam())
        val categories = listOf(work.copy(items = listOf("dm-$ulidA", "dm-$ulidB", "dm-$ulidC")), friends)
        val starredKeys = setOf("dm-$ulidB")

        val split = VerbaChatCategoryRules.split(listOf(inWork, starred, team), categories) { VerbaCategoryKeys.of(it, starredKeys) }

        assertEquals(listOf(ulidA), split.inCategory("c1").map { it.ulid })
        assertTrue(split.inCategory("c2").isEmpty())
        assertEquals(listOf(ulidB, ulidC), split.rest.map { it.ulid })
        assertNull(VerbaCategoryKeys.of(VerbaSlackChannel(id = 1, isNotes = true), emptySet()))
        assertFalse(VerbaCategoryKeys.canCategorise(team))
        assertEquals(listOf(categories[0], friends), VerbaChatCategoryRules.shown(categories, isFiltering = false) { split.inCategory(it.id).isNotEmpty() })
        assertEquals(listOf(categories[0]), VerbaChatCategoryRules.shown(categories, isFiltering = true) { split.inCategory(it.id).isNotEmpty() })
    }

    @Test
    fun categorisedDesksStayInTheList() {
        val hub = VerbaHubState(
            settings = VerbaSettings(categories = listOf(shipping)),
            desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 7, isInList = false), VerbaSlackChannel(id = 8, isInList = false))),
        )

        assertEquals(listOf(7L), hub.deskChannels.map { it.id })
    }

    @Test
    fun aPublicDeskNeitherJoinedNorStarredShowsOnlyWhatIsForThePersonAlone() {
        val quiet = VerbaSlackChannel(id = 7, unread = 3, isJoined = false)
        val hub = VerbaHubState(
            settings = VerbaSettings(starred = listOf("slack-9")),
            desks = VerbaSlackDesks(
                channels = listOf(quiet, VerbaSlackChannel(id = 8, unread = 3, isJoined = true), quiet.copy(id = 9), quiet.copy(id = 10, isInList = false), VerbaSlackChannel(id = 11, unread = 3), quiet.copy(id = 12, mentions = 1, isInList = false)),
            ),
        )
        val channels = hub.desks.channels.associateBy { it.id }

        assertEquals(listOf(7L, 10L), hub.desks.channels.filter(hub::isQuiet).map { it.id })
        assertEquals(0, hub.deskBadgeOf(channels.getValue(7)))
        assertEquals(1, hub.deskBadgeOf(channels.getValue(12)))
        assertFalse(hub.hasFaintNew(channels.getValue(12)))
        assertFalse(hub.hasFaintNew(channels.getValue(7)))
        assertTrue(hub.hasFaintNew(channels.getValue(8)))
        assertTrue(hub.hasFaintNew(channels.getValue(11)))
        assertEquals(setOf(7L, 8L, 9L, 11L, 12L), hub.deskChannels.map { it.id }.toSet())
        assertEquals(42L, VerbaLive.channelIdOf("""{"channel_id":42,"ts":"1.2"}"""))
        assertNull(VerbaLive.channelIdOf("{}"))
    }

    @Test
    fun markAllAsReadInVDesksSendsEveryDeskItShowsAsRead() {
        val hub = VerbaHubState(
            conversations = listOf(VerbaConversation(ulid = ulidA, type = "group", name = "Packing", unreadCount = 2), VerbaConversation(ulid = ulidB, type = "group", name = "Office")),
            desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 7, unread = 3), VerbaSlackChannel(id = 8))),
        )

        val plan = VerbaReadAll.planFor(VerbaSections.DESKS, hub)
        assertEquals(listOf(ulidA), plan.conversationUlids)
        assertEquals(listOf(7L), plan.slackChannelIds)
        assertEquals(listOf(7L), plan.oneByOne)

        val many = hub.copy(
            desks = VerbaSlackDesks(
                channels = listOf(VerbaSlackChannel(id = 7, unread = 3), VerbaSlackChannel(id = 8, unread = 1)),
                privateChannels = listOf(VerbaSlackChannel(id = 10, unread = 2)),
            ),
        )
        val manyPlan = VerbaReadAll.planFor(VerbaSections.DESKS, many)
        assertTrue(manyPlan.isEveryDeskAtOnce)
        assertEquals(listOf(7L, 8L, 10L), manyPlan.slackChannelIds)
        assertEquals(listOf(10L), manyPlan.oneByOne)

        val withDirect = hub.copy(desks = hub.desks.copy(directChannels = listOf(VerbaSlackChannel(id = 9, unread = 1))))
        assertEquals(listOf(7L), VerbaReadAll.planFor(VerbaSections.DESKS, withDirect).slackChannelIds)
        assertEquals(listOf(9L), VerbaReadAll.planFor(VerbaSections.VERBS, withDirect).slackChannelIds)

        val applied = VerbaReadAll.applied(hub, plan)
        assertEquals(0, applied.conversations.first { it.ulid == ulidA }.unreadCount)
        assertEquals(0, applied.desks.channels.first { it.id == 7L }.unread)
        assertTrue(VerbaReadAll.planFor(VerbaSections.DESKS, applied).isEmpty)
    }

    @Test
    fun markAllAsReadIsOfferedOnlyWhenSomethingShowsAsUnread() {
        val quiet = VerbaHubState(desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 7, unread = 3, isJoined = false))))
        assertFalse(VerbaReadAll.hasSomethingUnread(VerbaSections.DESKS, quiet))
        assertTrue(VerbaReadAll.hasSomethingUnread(VerbaSections.DESKS, quiet.copy(desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 7, unread = 3, isJoined = true))))))
        assertTrue(VerbaReadAll.hasSomethingUnread(VerbaSections.DESKS, quiet.copy(conversations = listOf(VerbaConversation(ulid = ulidA, type = "group", name = "Packing", unreadCount = 2)))))
        assertFalse(VerbaReadAll.hasSomethingUnread(VerbaSections.VERBS, quiet))
    }

    @Test
    fun aCategoryNameIsCutBetweenWholeCharacters() {
        assertEquals("a".repeat(39) + "😀", VerbaChatCategoryRules.cleanName("a".repeat(39) + "😀" + "b"))
    }

    @Test
    fun markAllAsReadInVOpsTakesOnlyUnreadOpsChats() {
        val hub = VerbaHubState(
            conversations = listOf(
                VerbaConversation(ulid = ulidA, type = "group", contextType = "Order", hasMention = true),
                VerbaConversation(ulid = ulidB, type = "group", contextType = "Order"),
                VerbaConversation(ulid = ulidC, unreadCount = 1),
            ),
        )

        assertEquals(listOf(ulidA), VerbaReadAll.planFor(VerbaSections.OPS, hub).conversationUlids)
        assertEquals(listOf(ulidC), VerbaReadAll.planFor(VerbaSections.VERBS, hub).conversationUlids)
        assertTrue(VerbaReadAll.planFor(VerbaSections.ACTIVITY, hub).isEmpty)
    }

    private val pairHub = VerbaHubState(
        settings = VerbaSettings(userId = 1, nicknames = mapOf("2" to "Sef")),
        conversations = listOf(
            VerbaConversation(
                ulid = ulidA,
                participants = listOf(VerbaParticipant(id = 1, name = "Louis"), VerbaParticipant(id = 2, name = "Sefti")),
                unreadCount = 1,
                lastMessageAt = "2026-12-21T09:00:00Z",
            ),
            VerbaConversation(ulid = ulidB, type = "group", contextType = "Order", unreadCount = 4),
        ),
        coworkers = listOf(VerbaCoworker(id = 2, name = "Sefti"), VerbaCoworker(id = 3, name = "Seftina")),
        desks = VerbaSlackDesks(
            directChannels = listOf(
                VerbaSlackChannel(id = 21, name = "Sefti", otherUserId = 2, unread = 3, directType = "im", lastMessageAt = "2026-12-21T10:00:00Z"),
                VerbaSlackChannel(id = 22, name = "Tom", otherUserId = 5, unread = 2, directType = "im"),
                VerbaSlackChannel(id = 23, name = "Old", isClosed = true, directType = "im"),
                VerbaSlackChannel(id = 24, name = "Old but unread", isClosed = true, unread = 1, directType = "im"),
                VerbaSlackChannel(id = 25, name = "Me", isNotes = true),
                VerbaSlackChannel(id = 26, name = "Archived", isClosed = true, isHidden = true, directType = "im"),
            ),
        ),
    )

    @Test
    fun aColleagueIsOneRowWithBothCountsAndClosedSlackChatsStayOut() {
        val chat = pairHub.conversations.first()

        assertEquals(listOf(22L, 24L), pairHub.separateDirects.map { it.id })
        assertEquals(4, pairHub.badgeOf(chat))
        assertEquals("2026-12-21T10:00:00Z", pairHub.lastActivityOf(chat))
        assertEquals(7, pairHub.unreadVerbs)
        assertEquals(0, pairHub.badgeOf(chat.asMuted(true)))
        val starred = pairHub.copy(settings = pairHub.settings?.copy(starred = listOf("slack-23", "slack-21", "slack-26")))
        assertEquals(listOf(22L, 23L, 24L), starred.separateDirects.map { it.id })
        assertEquals(listOf(3L), VerbaListing.peopleFound(pairHub, "sef", listOf(chat)).map { it.id })
        assertTrue(VerbaListing.matches(chat, "sefti", pairHub))
        assertEquals("Sef", pairHub.nameOf(pairHub.desks.directs.first()))
    }

    @Test
    fun theUnreadNumberTakesAikusCountAndFallsBackOnAnOlderServer() {
        val told = VerbaJson.json.decodeFromString<VerbaConversation>("""{"ulid":"$ulidA","type":"group","name":"Packing","unread_count":9,"has_mention":true,"badge_count":3}""")

        assertEquals(3, told.badge)
        assertEquals(1, told.copy(badgeCount = null).badge)
        assertEquals(0, told.copy(badgeCount = null, hasMention = false).badge)
        assertEquals(9, VerbaConversation(ulid = ulidB, type = "group", unreadCount = 9).badge)
        assertEquals(0, told.asRead().badge)
        assertEquals(0, VerbaSlackChannel(id = 1, unread = 6).badge)
        assertEquals(6, VerbaSlackChannel(id = 1, unread = 6, directType = "mpim").badge)
    }

    @Test
    fun openingAChatClearsBothHalvesAndNothingElse() {
        val read = VerbaReading.readWhole(pairHub, "dm-$ulidA")

        assertEquals(0, read.badgeOf(read.conversations.first()))
        assertFalse(read.isUnread(read.conversations.first()))
        assertEquals(4, read.conversations[1].unreadCount)
        assertEquals(2, read.desks.directChannels[1].unread)
        assertEquals(pairHub, VerbaReading.readWhole(pairHub, null))
    }

    @Test
    fun aReadOnAnotherDeviceClearsOnlyWhatItCoversAndNeverAChatKeptUnread() {
        val cleared = VerbaReading.onOwnReadElsewhere(pairHub, ulidA, "2026-12-21T09:00:00.500000Z", emptySet()) as VerbaOwnRead.Cleared

        assertEquals(0, cleared.hub.conversations.first().unreadCount)
        assertEquals(3, cleared.hub.desks.directChannels.first().unread)
        assertEquals(VerbaOwnRead.Unknown, VerbaReading.onOwnReadElsewhere(pairHub, ulidA, "2026-12-21T08:59:00Z", emptySet()))
        assertEquals(VerbaOwnRead.Unknown, VerbaReading.onOwnReadElsewhere(pairHub, "missing", "2026-12-21T09:00:00Z", emptySet()))
        assertEquals(VerbaOwnRead.KeptUnread, VerbaReading.onOwnReadElsewhere(pairHub, ulidA, "2026-12-21T11:00:00Z", setOf("dm-$ulidA")))
    }

    @Test
    fun aReloadNobodyWatchesDoesNotMarkRead() {
        assertEquals(listOf("mark_read" to "0"), VerbaMessageQuery.of(null, isMarkingRead = false))
        assertEquals(listOf("before_id" to "9"), VerbaMessageQuery.of(9, isMarkingRead = true))
        assertTrue(VerbaMessageQuery.of(null, isMarkingRead = true).isEmpty())
    }

    @Test
    fun namedChatsAndTeamsAreDesksAndPrivateMeansInviteOnly() {
        val hub = VerbaHubState(
            conversations = listOf(
                VerbaConversation(ulid = ulidA, type = "group", name = "Packing"),
                VerbaConversation(ulid = ulidB, type = "group"),
                VerbaConversation(ulid = ulidC, type = "group", team = VerbaTeam()),
                VerbaConversation(ulid = "old", type = "group", team = VerbaTeam(isArchived = true)),
            ),
        )

        assertEquals(listOf(ulidA, ulidC), hub.deskConversations.map { it.ulid })
        assertEquals(listOf(ulidB), hub.verbConversations.map { it.ulid })
        assertTrue(DeskFilter.Private.shows(isPrivate = true))
        assertFalse(DeskFilter.Private.shows(isPrivate = false))
        assertFalse(DeskFilter.Public.shows(isPrivate = true))
        assertTrue(DeskFilter.All.shows(isPrivate = true))
    }

    @Test
    fun onlyTheOpenChatIsInFrontAndItsNotificationGoes() {
        val gone = mutableListOf<String>()
        val front = VerbaFront { gone += it }

        front.open("dm-$ulidA", VerbaPushTags.of(listOf("dm-$ulidA", "slack-21")))
        assertEquals(listOf("staff-$ulidA", "slack-direct-21", "slack-mention-21"), gone)
        front.open("slack-9", emptyList())
        front.close("dm-$ulidA")
        assertEquals("slack-9", front.openChat)
        front.close("slack-9")
        assertNull(front.openChat)
    }

    @Test
    fun aSlackEventIsMatchedToItsChatAndReactionsDoNotReloadTheList() {
        assertTrue(VerbaLive.isAboutSlackChannel("""{"channel_id":9,"kind":"new"}""", 9))
        assertFalse(VerbaLive.isAboutSlackChannel("""{"channel_id":9,"kind":"new"}""", 8))
        assertTrue(VerbaLive.movesUnreadCounts("""{"channel_id":9,"kind":"deleted"}"""))
        assertFalse(VerbaLive.movesUnreadCounts("""{"channel_id":9,"kind":"changed"}"""))
        assertEquals(listOf("private-grp.slack-direct.3", "private-grp.slack.1"), VerbaLive.channelsOf(3, "grp.slack.1", null, "grp.slack.1"))
    }

    @Test
    fun aNewSlackMessageIsCountedOnThePhone() {
        val desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 9), VerbaSlackChannel(id = 8, isMuted = true)))
        fun event(channel: Int, author: Int = 5, nodes: String = "[]", extra: String = "", kind: String = "new") =
            """{"channel_id":$channel,"kind":"$kind","ts":"2.0","message":{"ts":"2.0","author":{"user_id":$author},"nodes":$nodes$extra}}"""
        val forMe = """[{"type":"list","items":[[{"type":"user","id":"U1","user_id":3}]]}]"""
        fun after(data: String, reading: String? = null) = VerbaLive.counted(desks, data, myId = 3, readingKey = reading)?.channels?.map { it.unread to it.mentions }

        assertEquals(listOf(1 to 0, 0 to 0), after(event(9)))
        assertEquals(listOf(1 to 1, 0 to 0), after(event(9, nodes = forMe)))
        assertEquals(listOf(1 to 1, 0 to 0), after(event(9, nodes = """[{"type":"paragraph","children":[{"type":"broadcast","range":"here"}]}]""")))
        assertEquals(listOf(0 to 0, 1 to 0), after(event(8, nodes = forMe)))
        assertEquals(listOf(0 to 0, 0 to 0), after(event(9, author = 3)))
        assertEquals(listOf(0 to 0, 0 to 0), after(event(9), reading = "slack-9"))
        assertEquals(listOf(0 to 0, 0 to 0), after(event(9, extra = ""","thread_ts":"1.0","is_broadcast":false""")))
        val notMine = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 9, countsMentions = false)))
        assertEquals(listOf(1 to 0), VerbaLive.counted(notMine, event(9, nodes = forMe), myId = 3, readingKey = null)?.channels?.map { it.unread to it.mentions })
        assertNull(after(event(7)))
        assertNull(after(event(9, kind = "deleted")))
        assertNull(after("""{"channel_id":9,"kind":"new","message":null}"""))
    }

    @Test
    fun aSlackReadTakesTheNotificationsOfItsChannelsAway() {
        val desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 9)), privateChannels = listOf(VerbaSlackChannel(id = 8)))
        assertEquals(listOf(4L), VerbaLive.slackChannelsRead("""{"channel_ids":[4],"ts":"1.0"}""", desks))
        assertEquals(listOf(9L, 8L), VerbaLive.slackChannelsRead("""{"channel_ids":null,"ts":null}""", desks))
    }

    @Test
    fun onlyNotificationsOfReadChatsGoAfterARefresh() {
        val hub = VerbaHubState(
            signedInUserId = 3,
            conversations = listOf(VerbaConversation(ulid = "READ"), VerbaConversation(ulid = "NEW", unreadCount = 1)),
            desks = VerbaSlackDesks(channels = listOf(VerbaSlackChannel(id = 9), VerbaSlackChannel(id = 8, unread = 1)), directChannels = listOf(VerbaSlackChannel(id = 7))),
        )
        val gone = listOf("staff-READ", "staff-NEW", "staff-UNKNOWN", "staff-call-1", "slack-mention-9", "slack-mention-8", "slack-direct-7", "slack-mention-5").filter { VerbaPushTags.isRead(it, hub) }
        assertEquals(listOf("staff-READ", "slack-mention-9", "slack-direct-7"), gone)
    }

    @Test
    fun aChatWithAnUnreadSlackHalfKeepsItsNotification() {
        val readHere = pairHub.copy(conversations = pairHub.conversations.map { it.asRead() })
        val slackHalf = checkNotNull(readHere.slackDirectOf(readHere.conversations.first()))
        fun withSlack(unread: Int) = readHere.copy(desks = readHere.desks.copy(directChannels = readHere.desks.directChannels.map { if (it.id == slackHalf.id) it.copy(unread = unread) else it }))
        assertFalse(VerbaPushTags.isRead("staff-$ulidA", withSlack(1)))
        assertTrue(VerbaPushTags.isRead("staff-$ulidA", withSlack(0)))
        assertFalse(VerbaPushTags.isRead("staff-$ulidA", pairHub))
    }

    @Test
    fun anOpenThreadIsKnownUntilItCloses() {
        val gone = mutableListOf<String>()
        val front = VerbaFront { gone += it }
        front.openThread(21, "1.0")
        assertEquals("slack-21:1.0", front.openThread)
        assertEquals(listOf("slack-direct-21", "slack-mention-21"), gone)
        front.closeThread(21, "2.0")
        assertEquals("slack-21:1.0", front.openThread)
        front.closeThread(21, "1.0")
        assertNull(front.openThread)
    }

    @Test
    fun theListsOfAnotherDeviceAreRead() {
        val lists = VerbaLive.chatLists("""{"starred":["slack-4"],"categories":[{"id":"a","section":"verbs","name":"PIC","items":["dm-1"]}]}""")
        assertEquals(listOf("slack-4"), lists?.starred)
        assertEquals("PIC", lists?.categories?.single()?.name)
        assertNull(VerbaLive.chatLists("{}"))
    }

    @Test
    fun onlyTheSentWordsLeaveTheBox() {
        val parcel = VerbaDraft(text = "hello").parcel({ "k" })
        assertEquals("", VerbaDraft(text = "hello ").after(parcel).text)
        assertEquals("more", VerbaDraft(text = "hello more").after(parcel).text)
        assertEquals("other", VerbaDraft(text = "other").after(parcel).text)
    }

    @Test
    fun emptyingTheBoxEndsTheMessageSoTheSameWordsGetANewKey() {
        val unanswered = VerbaDraft(text = "hello").let { it.starting(it.parcel({ "first" })) }

        assertEquals("first", unanswered.parcel({ "second" }).key)
        assertEquals("first", unanswered.typed("hello there").typed("hello").parcel({ "second" }).key)
        assertEquals("second", unanswered.typed("").typed("hello").parcel({ "second" }).key)
    }

    @Test
    fun aNameWithoutAnIdTakesTheNicknameOnlyWhenOnePersonHasIt() {
        assertEquals("Sef", pairHub.nameOf(null, "Sefti"))
        assertEquals("Seftina", pairHub.nameOf(null, "Seftina"))
        val twice = pairHub.copy(coworkers = pairHub.coworkers + VerbaCoworker(id = 9, name = "Sefti"))
        assertEquals("Sefti", twice.nameOf(null, "Sefti"))
        assertEquals("Sef", pairHub.callName("2", "Sefti"))
        assertEquals("Guest", pairHub.callName("guest-01", "Guest"))
    }

    @Test
    fun onlyMessagesFromOthersCanBeMarkedUnread() {
        assertTrue(VerbaUnreadRules.canMarkUnread(VerbaMessage(id = 5, userId = 2), myId = 1))
        assertFalse(VerbaUnreadRules.canMarkUnread(VerbaMessage(id = 5, userId = 1), myId = 1))
        assertTrue(VerbaUnreadRules.canMarkUnread(VerbaSlackMessage(id = 1, ts = "1733212800.000100", author = VerbaSlackAuthor(userId = 2)), myId = 1))
        assertFalse(VerbaUnreadRules.canMarkUnread(VerbaSlackMessage(id = 1, ts = "1733212800.000100", author = VerbaSlackAuthor(userId = 1)), myId = 1))
        assertFalse(VerbaUnreadRules.canMarkUnread(VerbaSlackMessage(id = 1, ts = "1733212800.000100", isSystem = true), myId = 1))
    }

    private val desk = VerbaConversation(
        ulid = "01HX",
        type = "group",
        name = "Garden plans",
        participants = listOf(VerbaParticipant(id = 1, name = "Priya"), VerbaParticipant(id = 2, name = "Tom"), VerbaParticipant(id = 3, name = "Ana")),
        canManage = true,
        creatorId = 1,
        membersCanInvite = true,
    )

    @Test
    fun aDeskReadsItsCreatorPhotoAndEvents() {
        val read = VerbaJson.json.decodeFromString<VerbaConversation>(
            """{"ulid":"01HX","type":"group","name":"Garden plans","can_manage":true,"creator_id":1,"members_can_invite":false,"image":{"original":"https://media.test/a.jpg","original_2x":"https://media.test/a2.jpg","avif":"x"},"member_events":[{"user_id":1,"name":"Priya","kind":"kicked","at":"2026-12-20T10:00:00.000000Z","subject_id":2,"subject_name":"Tom"},{"user_id":3,"name":"Ana","kind":"joined","at":"2026-12-19T10:00:00.000000Z"}]}""",
        )
        val older = VerbaJson.json.decodeFromString<VerbaConversation>("""{"ulid":"01HY","creator_id":null,"members_can_invite":null,"image":null,"member_events":[]}""")

        assertTrue(read.canManage)
        assertTrue(read.isNamedDesk)
        assertEquals(1L, read.creatorId)
        assertFalse(VerbaDeskCreatorRules.mayMembersInvite(read))
        assertEquals("https://media.test/a2.jpg", read.image?.url)
        assertEquals("Tom", read.memberEvents.first().subjectName)
        assertNull(read.memberEvents.last().subjectId)
        assertFalse(older.canManage)
        assertFalse(older.isNamedDesk)
        assertNull(older.image)
    }

    @Test
    fun onlyTheCreatorRemovesPeopleAndNeverThemselves() {
        assertTrue(VerbaDeskCreatorRules.canRemove(desk, userId = 2, myId = 1))
        assertFalse(VerbaDeskCreatorRules.canRemove(desk, userId = 1, myId = 1))
        assertFalse(VerbaDeskCreatorRules.canRemove(desk.copy(canManage = false), userId = 3, myId = 2))
    }

    @Test
    fun aChangedDeskKeepsItsUnreadNumberAndLastMessage() {
        val shown = desk.copy(unreadCount = 4, hasMention = true, lastMessage = "See you there", pinnedCount = 2)
        val answer = desk.copy(participants = desk.participants.take(2), membersCanInvite = false, image = VerbaAvatar(original = "https://media.test/a.jpg"))

        val merged = VerbaDeskCreatorRules.withDeskOf(shown, answer)

        assertEquals(listOf(1L, 2L), merged.participants.map { it.id })
        assertEquals(false, merged.membersCanInvite)
        assertEquals("https://media.test/a.jpg", merged.image?.url)
        assertEquals(4, merged.unreadCount)
        assertTrue(merged.hasMention)
        assertEquals("See you there", merged.lastMessage)
        assertEquals(2, merged.pinnedCount)
    }

    @Test
    fun anOpenChatFollowsTheListedDeskAndKeepsItsOwnReceipts() {
        val chat = desk.copy(participants = desk.participants.map { it.copy(lastReadAt = "2026-12-20T10:00:00Z") })
        val withPhoto = desk.copy(image = VerbaAvatar(original = "https://media.test/a.jpg"), memberEvents = listOf(VerbaMemberEvent(userId = 1, kind = "photo_changed")))
        val withoutTom = desk.copy(participants = desk.participants.filterNot { it.id == 2L })

        assertEquals("https://media.test/a.jpg", VerbaDeskCreatorRules.inOpenChat(chat, withPhoto).image?.url)
        assertEquals(1, VerbaDeskCreatorRules.inOpenChat(chat, withPhoto).memberEvents.size)
        assertEquals("2026-12-20T10:00:00Z", VerbaDeskCreatorRules.inOpenChat(chat, withPhoto).participants.first().lastReadAt)
        assertEquals(listOf(1L, 3L), VerbaDeskCreatorRules.inOpenChat(chat, withoutTom).participants.map { it.id })
        assertEquals(chat, VerbaDeskCreatorRules.inOpenChat(chat, null))
    }

    @Test
    fun memberEventsStandAfterTheMessageTheyFollowed() {
        val messages = listOf(
            VerbaMessage(id = 10, createdAt = "2026-12-20T10:00:00.000000Z"),
            VerbaMessage(id = 11, createdAt = "2026-12-20T12:00:00.000000Z"),
        )
        val events = listOf(
            VerbaMemberEvent(userId = 3, kind = "joined", at = "2026-12-20T13:00:00.000000Z"),
            VerbaMemberEvent(userId = 1, kind = "created", at = "2026-12-20T09:00:00.000000Z"),
            VerbaMemberEvent(userId = 1, kind = "invited", at = "2026-12-20T11:00:00.000000Z", subjectId = 3),
            VerbaMemberEvent(userId = 1, kind = "something_new", at = "2026-12-20T11:30:00.000000Z"),
        )

        val placed = VerbaMemberEvents.afterMessages(events, messages, hasOlder = false)
        val withOlderLeft = VerbaMemberEvents.afterMessages(events, messages, hasOlder = true)
        val withoutMessages = VerbaMemberEvents.afterMessages(events, emptyList(), hasOlder = false)

        assertEquals(listOf("created"), placed[null]?.map { it.kind })
        assertEquals(listOf("invited"), placed[10L]?.map { it.kind })
        assertEquals(listOf("joined"), placed[11L]?.map { it.kind })
        assertNull(withOlderLeft[null])
        assertEquals(listOf("created", "invited", "joined"), withoutMessages[null]?.map { it.kind })
        assertEquals(listOf("joined", "invited", "created"), VerbaMemberEvents.newestFirst(events).map { it.kind })
    }

    @Test
    fun memberEventsUseTheNicknameAndTheNameOfSomeoneWhoLeft() {
        val hub = VerbaHubState(coworkers = listOf(VerbaCoworker(id = 2, name = "Tom Reed")))

        assertEquals("Tom Reed", VerbaMemberEvents.nameOf(2, "Tom", hub))
        assertEquals("Ana", VerbaMemberEvents.nameOf(9, "Ana", hub))
        assertNull(VerbaMemberEvents.nameOf(null, null, hub))
        assertEquals("Priya", VerbaDeskCreatorRules.creatorNameOf(desk, desk.creatorId, hub))
        assertNull(VerbaDeskCreatorRules.creatorNameOf(desk, null, hub))
    }

    @Test
    fun aDeskPhotoIsMadeSmallAndUpright() {
        assertEquals(1, VerbaDeskPhotos.sampleSizeFor(900, 600))
        assertEquals(2, VerbaDeskPhotos.sampleSizeFor(3000, 2000))
        assertEquals(4, VerbaDeskPhotos.sampleSizeFor(3000, 4096))
        assertEquals(1f, VerbaDeskPhotos.shrinkScale(800, 600), 0f)
        assertEquals(0.5f, VerbaDeskPhotos.shrinkScale(2048, 100), 0f)
        assertEquals(VerbaPhotoTurn(90f, isMirrored = false), VerbaPhotoTurn.of(6))
        assertEquals(VerbaPhotoTurn(270f, isMirrored = false), VerbaPhotoTurn.of(8))
        assertEquals(VerbaPhotoTurn(180f, isMirrored = true), VerbaPhotoTurn.of(4))
        assertEquals(VerbaPhotoTurn(0f, isMirrored = false), VerbaPhotoTurn.of(1))
    }
}

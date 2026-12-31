package io.aiku.droid.ui.verba

import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.text.AnnotatedString
import androidx.compose.ui.unit.IntSize
import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaApi
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaRange
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.session.SavedVerbaDraft
import io.aiku.droid.data.session.VerbaDraftStore
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ExperimentalCoroutinesApi
import kotlinx.coroutines.test.TestScope
import kotlinx.coroutines.test.UnconfinedTestDispatcher
import kotlinx.coroutines.test.resetMain
import kotlinx.coroutines.test.runTest
import kotlinx.coroutines.test.setMain
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonElement
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test
import java.io.File
import java.time.Instant
import java.time.ZoneId
import java.time.ZonedDateTime

@OptIn(ExperimentalCoroutinesApi::class)
class VerbaChatFeaturesTest {

    private class NewsApi : VerbaApi {
        var lastReadTs = "1002.000100"
        var newest = 1004
        var sentParts = 0
        var sendsTo = "aiku"

        override suspend fun get(token: String, path: String, parameters: List<Pair<String, String>>): GoodsOutResult<String> = when {
            path == "slack/8/messages" -> {
                val messages = (1001..newest).joinToString(",") { """{"id":$it,"ts":"$it.000100","text":"m$it"}""" }
                GoodsOutResult.Loaded("""{"channel":{"id":8,"last_read_ts":"$lastReadTs","write":{"allowed":true}},"data":[$messages]}""")
            }
            path == "conversations" -> GoodsOutResult.Loaded("""{"data":[{"ulid":"$CHAT","type":"dm"}]}""")
            path == "conversations/$CHAT/messages" -> GoodsOutResult.Loaded("""{"data":[]}""")
            path == "conversations/$CHAT/slack-messages" -> GoodsOutResult.Loaded("""{"data":[],"sends_to":"$sendsTo"}""")
            else -> GoodsOutResult.Unreachable
        }

        override suspend fun post(token: String, path: String, body: JsonElement): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun patch(token: String, path: String, body: JsonElement): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun delete(token: String, path: String, body: JsonElement?): GoodsOutResult<String> = GoodsOutResult.Loaded("{}")

        override suspend fun postParts(token: String, path: String, fields: List<Pair<String, String>>, files: List<Pair<String, VerbaUpload>>): GoodsOutResult<String> {
            sentParts += files.size
            return GoodsOutResult.Loaded("""{"data":{"id":5,"user_id":1}}""")
        }

        override suspend fun download(token: String, url: String, target: File): AttachmentDownload = AttachmentDownload.Refused(message = "")

        override suspend fun putPart(token: String, url: String, part: VerbaUpload): String? = null

        override fun readRange(token: String, url: String, start: Long, length: Int): VerbaRange? = null

        override fun urlOf(path: String): String = path
    }

    private class KeptDrafts(var kept: Map<String, SavedVerbaDraft> = emptyMap()) : VerbaDraftStore {
        override fun read(userId: Long): Map<String, SavedVerbaDraft> = kept

        override fun save(userId: Long, drafts: Map<String, SavedVerbaDraft>) {
            kept = drafts
        }

        override fun clear() {
            kept = emptyMap()
        }
    }

    private val main = UnconfinedTestDispatcher()
    private val sessions = FakeSessions()
    private val api = NewsApi()
    private val json = Json { ignoreUnknownKeys = true }

    @Before
    fun setUp() = Dispatchers.setMain(main)

    @After
    fun tearDown() = Dispatchers.resetMain()

    private fun runWithDrafts(store: VerbaDraftStore = KeptDrafts(), work: suspend TestScope.(VerbaDrafts) -> Unit) = runTest(main) { work(VerbaDrafts(store, sessions, backgroundScope)) }

    private fun file(name: String, bytes: Long = 10) = VerbaAttachmentDraft(key = name, upload = VerbaUpload(name, "application/pdf", bytes) { null }, isImage = false)

    @Test
    fun aJumpWaitsThenLoadsThenShows() {
        assertEquals(VerbaJumpStep.Wait, VerbaJumpRules.stepOf(index = 3, isLoading = true, needsOlder = false, pagesAsked = 0, hasAnswered = true))
        assertEquals(VerbaJumpStep.Show, VerbaJumpRules.stepOf(index = 3, isLoading = false, needsOlder = true, pagesAsked = 0, hasAnswered = true))
        assertEquals(VerbaJumpStep.LoadOlder, VerbaJumpRules.stepOf(index = -1, isLoading = false, needsOlder = true, pagesAsked = 39, hasAnswered = true))
        assertEquals(VerbaJumpStep.GiveUp, VerbaJumpRules.stepOf(index = -1, isLoading = false, needsOlder = true, pagesAsked = 40, hasAnswered = true))
        assertEquals(VerbaJumpStep.GiveUp, VerbaJumpRules.stepOf(index = -1, isLoading = false, needsOlder = false, pagesAsked = 0, hasAnswered = true))
        assertEquals(VerbaJumpStep.GiveUp, VerbaJumpRules.stepOf(index = -1, isLoading = false, needsOlder = true, pagesAsked = 1, hasAnswered = false))
    }

    @Test
    fun aLinkToADeskMessageCarriesTheMessageAndItsThread() {
        val base = "https://app.aiku.io/vx/groups/slack/12"
        assertEquals(VerbaLinkTarget.Slack(12), VerbaLinks.targetOf(base))
        assertEquals(VerbaLinkTarget.Slack(12, ts = "1700.000200"), VerbaLinks.targetOf("$base?around=1700.000200"))
        assertEquals(
            VerbaLinkTarget.Slack(12, ts = "1700.000200", threadTs = "1700.000200", replyTs = "1800.000300"),
            VerbaLinks.targetOf("$base?around=1700.000200&thread=1700.000200&reply=1800.000300"),
        )
    }

    @Test
    fun theNewLineStandsAboveTheFirstUnreadMessageOfSomeoneElse() {
        val messages = json.decodeFromString<List<VerbaSlackMessage>>(
            """[{"id":4,"ts":"1004.0","author":{"user_id":2}},{"id":3,"ts":"1003.0","author":{"user_id":2}},{"id":2,"ts":"1002.0","author":{"user_id":1}},{"id":1,"ts":"1001.0","author":{"user_id":2}}]""",
        )
        assertEquals("1003.0", VerbaNewLine.firstNewTs(messages, "1001.0", myId = 1))
        assertNull(VerbaNewLine.firstNewTs(messages, "1004.0", myId = 1))
        assertNull(VerbaNewLine.firstNewTs(messages, null, myId = 1))
    }

    @Test
    fun theNewLineStaysWhereItWasWhileTheDeskIsOpen() = runWithDrafts { drafts ->
        val chat = VerbaSlackChatViewModel(VerbaClient(api, sessions), drafts, 8)
        chat.startWatching()
        assertEquals("1002.000100", chat.state.value.newAfterTs)

        api.lastReadTs = "1004.000100"
        api.newest = 1005
        chat.load()
        assertEquals("1002.000100", chat.state.value.newAfterTs)

        chat.stopWatching()
        chat.startWatching()
        assertEquals("1004.000100", chat.state.value.newAfterTs)
    }

    @Test
    fun aReadDeskHasNoNewLine() = runWithDrafts { drafts ->
        api.lastReadTs = "1004.000100"
        val chat = VerbaSlackChatViewModel(VerbaClient(api, sessions), drafts, 8)
        chat.startWatching()
        api.newest = 1005
        chat.load()
        assertNull(chat.state.value.newAfterTs)
    }

    @Test
    fun theCallBannerShowsALiveCallOfThisChatOnly() {
        val call = VerbaCall(ulid = "c1", conversationUlid = CHAT)
        assertEquals(call, VerbaLiveCallRules.liveIn(listOf(call), CHAT, activeCallUlid = null, myId = 1))
        assertNull(VerbaLiveCallRules.liveIn(listOf(call), "other", activeCallUlid = null, myId = 1))
        assertNull(VerbaLiveCallRules.liveIn(listOf(call), CHAT, activeCallUlid = "c1", myId = 1))
        assertNull(VerbaLiveCallRules.liveIn(listOf(call.copy(endedAt = "2026-12-31T08:00:00Z")), CHAT, activeCallUlid = null, myId = 1))
        assertNull(VerbaLiveCallRules.liveIn(listOf(call.copy(isDirect = true, joinedUserIds = listOf(1), presentUserIds = listOf(2))), CHAT, activeCallUlid = null, myId = 1))
    }

    @Test
    fun aTypedHashOffersTheDesksAndIsSentAsAToken() {
        val channels = listOf(VerbaSlackMentionable("C1", "general"), VerbaSlackMentionable("C2", "it-general"), VerbaSlackMentionable("C3", "sales"))
        assertEquals(listOf("general", "it-general"), VerbaSlackMentions.suggestionsFor("see #gen", emptyList(), channels).map { it.label })
        assertEquals(3, VerbaSlackMentions.suggestionsFor("see #", emptyList(), channels).size)
        assertTrue(VerbaSlackMentions.suggestionsFor("see gen", emptyList(), channels).isEmpty())

        val picked = VerbaSlackMentions.suggestionsFor("see #it", emptyList(), channels).single()
        val draft = VerbaDraft(text = "see #it").mentioning(picked)
        assertEquals("see #it-general ", draft.text)
        assertEquals("see \uE000#C2\uE000", draft.parcel({ "k" }).slackText)
        assertTrue(draft.typed("see it").mentioned.isEmpty())
    }

    @Test
    fun peopleAreStillMentionedWithAnAt() {
        val draft = VerbaDraft(text = "hi @an").mentioning(VerbaSlackMentionable("U1", "ana"))
        assertEquals("hi @ana ", draft.text)
        assertEquals("hi \uE000@U1\uE000", draft.parcel({ "k" }).slackText)
    }

    @Test
    fun aColonAndTwoLettersOfferEmoji() {
        assertEquals("ca", VerbaEmojiNames.queryOf("look :ca"))
        assertNull(VerbaEmojiNames.queryOf("look :c"))
        assertNull(VerbaEmojiNames.queryOf("at 10:30"))
        assertEquals("catjam", VerbaEmojiNames.matching("cat").first().name)
        assertTrue(VerbaEmojiNames.matching("a").isEmpty())
        assertTrue(VerbaEmojiNames.matching("he").size <= VerbaEmojiNames.MAX_SUGGESTIONS)
        assertEquals("look :catjam: ", VerbaEmojiNames.insert("look :ca", ":catjam:"))
    }

    @Test
    fun customEmojiBecomePicturesOnlyWhenTheyStandAlone() {
        assertEquals(listOf("catjam", "cat-roomba"), VerbaCustomEmoji.codesIn("yes :catjam: and :cat-roomba:").map { it.name })
        assertTrue(VerbaCustomEmoji.codesIn("a:catjam: :other: http://x/:catjam:").isEmpty())
        assertEquals("yes :catjam:!", VerbaCustomEmoji.withPictures(AnnotatedString("yes :catjam:!")).text)
        assertEquals("catjam", VerbaCustomEmoji.nameOf(":catjam:"))
        assertNull(VerbaCustomEmoji.nameOf("👍"))
        assertEquals(" :catjam:", VerbaCustomEmoji.spaced(":catjam:", "hi"))
        assertEquals(":catjam:", VerbaCustomEmoji.spaced(":catjam:", "hi "))
        assertEquals("👍", VerbaCustomEmoji.spaced("👍", "hi"))
    }

    @Test
    fun outsideHoursShowsTheTimeThere() {
        val now = Instant.parse("2026-12-31T20:15:00Z")
        val card = VerbaProfileCard(timezone = "Asia/Makassar", isOutsideHours = true)
        assertEquals("04:15", VerbaOutsideHours.timeThere(card, now))
        assertNull(VerbaOutsideHours.timeThere(card.copy(isOutsideHours = false), now))
        assertNull(VerbaOutsideHours.timeThere(card.copy(leaveUntil = "2027-01-04"), now))
        assertNull(VerbaOutsideHours.timeThere(null, now))
    }

    @Test
    fun nextMondayIsNeverToday() {
        val zone = ZoneId.of("Asia/Makassar")
        val monday = ZonedDateTime.of(2027, 1, 4, 8, 0, 0, 0, zone)
        assertEquals(ZonedDateTime.of(2027, 1, 11, 9, 0, 0, 0, zone), VerbaSchedule.nextMondayMorning(monday))
        assertEquals(ZonedDateTime.of(2027, 1, 4, 9, 0, 0, 0, zone), VerbaSchedule.nextMondayMorning(monday.minusDays(4)))
        assertEquals(VerbaSchedule.tomorrowMorning(monday.minusDays(1)), VerbaSchedule.nextMondayMorning(monday.minusDays(1)))
    }

    @Test
    fun aZoomedPhotoStaysOnTheScreen() {
        val viewport = IntSize(1000, 2000)
        assertEquals(Offset(500f, -1000f), VerbaPhotoZoomRules.heldInside(Offset(900f, -5000f), 2f, viewport))
        assertEquals(Offset.Zero, VerbaPhotoZoomRules.heldInside(Offset(40f, 40f), 1f, viewport))
        assertEquals(4f, VerbaPhotoZoomRules.scaleOf(9f))
        assertEquals(1f, VerbaPhotoZoomRules.scaleOf(0.2f))
    }

    @Test
    fun onlyPicturesGoToTheViewer() {
        val message = VerbaMessage(
            id = 1,
            userId = 2,
            attachments = listOf(
                VerbaFile(id = "a", name = "a.jpg", isImage = true, url = "/a"),
                VerbaFile(id = "b", name = "b.pdf", url = "/b"),
                VerbaFile(id = "c", name = "c.jpg", isImage = true, url = "/c"),
            ),
        )
        assertEquals(listOf("a", "c"), VerbaPictures.of(message).map { it.key })
        val names = VerbaPictures.of(message).map(VerbaPictureNames::cachedNameOf)
        assertEquals(2, names.toSet().size)
        assertFalse(VerbaPictureNames.cachedNameOf(VerbaPicture("k", "/k", "../../x y.jpg", file = VerbaFile(id = "k", url = "/k"))).contains('/'))
    }

    @Test
    fun aDraftMarksItsChatAlsoForAThread() = runWithDrafts(KeptDrafts(mapOf("chat-abc" to SavedVerbaDraft("kept", emptyList())))) { drafts ->
        drafts.box("slack-1-170.5").change { it.typed("in a thread") }
        assertTrue(VerbaPlaces.hasDraft(drafts.places.value, VerbaPlaces.conversation("abc")))
        assertTrue(VerbaPlaces.hasDraft(drafts.places.value, VerbaPlaces.slack(1)))
        assertFalse(VerbaPlaces.hasDraft(drafts.places.value, VerbaPlaces.slack(17)))

        drafts.box("chat-abc").change { it.typed("") }
        drafts.box("slack-1-170.5").change { it.typed("  ") }
        assertTrue(drafts.places.value.isEmpty())
    }

    @Test
    fun pickedFilesGoAtOnceOnlyInAChatKeptInVerba() = runWithDrafts { drafts ->
        val chat = VerbaChatViewModel(VerbaClient(api, sessions), drafts, CHAT)
        chat.addAttachments(listOf(file("early.pdf")), isSendingAtOnce = true)
        assertEquals(0, api.sentParts)
        assertEquals(1, chat.box.state.value.attachments.size)
        chat.box.change { it.withoutFile("early.pdf") }

        chat.load()
        chat.addAttachments(listOf(file("a.pdf")))
        assertEquals(0, api.sentParts)

        chat.addAttachments(listOf(file("b.pdf"), file("huge.pdf", 900_000_000)), isSendingAtOnce = true)
        assertEquals(2, api.sentParts)
        assertTrue(chat.box.state.value.attachments.isEmpty())
        assertEquals("huge.pdf", chat.box.state.value.fitted?.tooBig?.name)
    }

    @Test
    fun pickedFilesWaitInAChatThatGoesToSlack() = runWithDrafts { drafts ->
        api.sendsTo = "slack"
        val chat = VerbaChatViewModel(VerbaClient(api, sessions), drafts, CHAT)
        chat.load()
        assertTrue(chat.state.value.goesToSlack(VerbaDraft()))
        chat.addAttachments(listOf(file("a.pdf")), isSendingAtOnce = true)
        assertEquals(0, api.sentParts)
        assertEquals(1, chat.box.state.value.attachments.size)
    }

    @Test
    fun theAccountSettingIsReadAndSaved() {
        assertTrue(json.decodeFromString<VerbaSettings>("""{"verba_send_on_drop":true}""").isSendingPickedFiles)
        assertEquals("""{"verba_send_on_drop":true}""", VerbaSettingsChanges.sendPickedFiles(true).toString())
    }

    @Test
    fun whatCanBeStarred() {
        assertEquals("dm-$CHAT", VerbaStars.keyOf(VerbaConversation(ulid = CHAT)))
        assertNull(VerbaStars.keyOf(VerbaConversation(ulid = CHAT, isAlertsFeed = true)))
        assertEquals("slack-8", VerbaStars.keyOf(VerbaSlackChannelHeader(id = 8), isPersonalNotes = false))
        assertNull(VerbaStars.keyOf(VerbaSlackChannelHeader(id = 8, isDirect = true), isPersonalNotes = false))
        assertNull(VerbaStars.keyOf(VerbaSlackChannelHeader(id = 8), isPersonalNotes = true))
    }

    private companion object {
        const val CHAT = "01JABCDEFGHJKMNPQRSTVWXYZ0"
    }
}

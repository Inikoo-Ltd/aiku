package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaByteRange
import io.aiku.droid.data.api.VerbaChunks
import io.aiku.droid.data.api.VerbaDetachPreview
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSlackAuthor
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.slice
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaSlackDesksTest {

    private val me = 293L

    private fun slack(id: Long, ts: String, sentAt: String, text: String = "Hi", userId: Long = 217) =
        VerbaSlackMessage(id = id, ts = ts, sentAt = sentAt, nodes = JsonObject(mapOf("text" to JsonPrimitive(text))), author = VerbaSlackAuthor(userId = userId, name = "Ana"))

    @Test
    fun `the direct Slack page reads which side a message goes to, the write state and the rows`() {
        val page = VerbaJson.json.decodeFromString<VerbaDirectSlackPage>(
            """
            {"sends_to":"slack","channel":{"id":44,"is_archived":false,"last_read_ts":"1700000000.000100","live":"grp.slack-direct.293",
             "write":{"allowed":true,"reason":null,"stand_in":false,"max_file_bytes":99614720,"max_large_file_bytes":1073741824}},
             "messages":[{"id":9,"ts":"1700000100.000200","sent_at":"2026-12-01T10:00:00Z","author":{"user_id":217,"name":"Ana"},
             "files":[{"id":"F1","name":"voice.m4a","audio_type":"audio/mp4","url":"https://x/voice"}],"voice_listened_by":[293]}],
             "has_more":true}
            """.trimIndent(),
        )
        val state = VerbaDirectSlackRules.stateOf(page, previous = null, isOlderPage = false)

        assertEquals(44L, state.slackRoute)
        assertTrue(state.hasOlder)
        assertEquals(1_073_741_824L, state.maxLargeFileBytes)
        assertEquals("grp.slack-direct.293", state.liveChannel)
        assertEquals(VerbaDirectSlackNote.GoesToSlack, VerbaDirectSlackRules.note(state))

        val message = VerbaDirectSlackRules.asMessage(page.messages.single(), "c1", me)!!
        assertEquals(VerbaDirectSlackRules.localIdOf(9), message.id)
        assertEquals("https://x/voice", message.voice?.url)
        assertEquals(listOf(me), message.voice?.listenedBy)
        assertTrue(message.attachments.isEmpty())
    }

    @Test
    fun `a Slack direct message nobody can write to shows its reason and is never sent through Verba instead`() {
        val page = VerbaDirectSlackPage(sendsTo = "slack", channel = VerbaDirectSlackChannel(id = 5, write = VerbaSlackWrite(allowed = false, reason = "Connect Slack first")))
        val state = VerbaDirectSlackRules.stateOf(page, previous = null, isOlderPage = false)

        assertNull(state.slackRoute)
        assertEquals(VerbaSendRoute.Blocked("Connect Slack first"), VerbaDirectSlackRules.routeOf(state))
        assertEquals(VerbaDirectSlackNote.Reason("Connect Slack first"), VerbaDirectSlackRules.note(state))
        assertNull(VerbaDirectSlackRules.note(VerbaDirectSlackRules.stateOf(VerbaDirectSlackPage(sendsTo = "aiku"), null, false)))
    }

    @Test
    fun `a message goes where aiku says, and nowhere while that is unknown`() {
        assertEquals(VerbaSendRoute.Blocked(null), VerbaDirectSlackRules.routeOf(null))
        assertEquals(VerbaSendRoute.Verba, VerbaDirectSlackRules.routeOf(VerbaDirectSlack(sendsToSlack = false, channelId = 5, canSend = true)))
        assertEquals(VerbaSendRoute.Slack(5), VerbaDirectSlackRules.routeOf(VerbaDirectSlack(sendsToSlack = true, channelId = 5, canSend = true)))
        assertEquals(VerbaSendRoute.Blocked(null), VerbaDirectSlackRules.routeOf(VerbaDirectSlack(sendsToSlack = true)))
    }

    @Test
    fun `a stand in can send even when a reason is given, and a missing channel must be opened first`() {
        assertTrue(VerbaSlackWrite(allowed = true, reason = "Sent as the Aiku bot", isStandIn = true).canSend)
        assertFalse(VerbaSlackWrite(allowed = true, reason = "Not yours").canSend)
        assertTrue(VerbaDirectSlack(sendsToSlack = true).needsOpening)
        assertFalse(VerbaDirectSlack(sendsToSlack = true, channelId = 3).needsOpening)
    }

    @Test
    fun `Slack ids map to negative message ids and back`() {
        val local = VerbaDirectSlackRules.localIdOf(12)
        assertTrue(VerbaDirectSlackRules.isSlackHalf(local))
        assertEquals(12L, VerbaDirectSlackRules.slackIdOf(local))
        assertNull(VerbaDirectSlackRules.slackIdOf(12))
        assertFalse(VerbaDirectSlackRules.isSlackHalf(-5))
    }

    @Test
    fun `Verba and Slack messages are interleaved by time while Verba keeps its id order`() {
        val verba = listOf(
            VerbaMessage(id = 100, createdAt = "2026-12-01T10:00:00Z"),
            VerbaMessage(id = 101, createdAt = "2026-12-01T10:05:00Z"),
            VerbaMessage(id = 102, createdAt = "2026-12-01T10:10:00Z"),
        )
        val slackRows = listOf(
            slack(2, "2.0", "2026-12-01T10:07:00Z"),
            slack(1, "1.0", "2026-12-01T09:00:00Z"),
            slack(3, "3.0", "2026-12-01T11:00:00Z"),
        )
        val ordered = VerbaDirectSlackRules.timeline(verba, slackRows, "c1", me).map { it.id }

        assertEquals(
            listOf(VerbaDirectSlackRules.localIdOf(1), 100L, 101L, VerbaDirectSlackRules.localIdOf(2), 102L, VerbaDirectSlackRules.localIdOf(3)),
            ordered,
        )
        assertEquals(listOf(1L, 2L, 3L), VerbaChatViewModel.merge(listOf(VerbaMessage(id = 3), VerbaMessage(id = 1)), listOf(VerbaMessage(id = 2))).map { it.id })
    }

    @Test
    fun `system and deleted Slack rows stay out, and reactions count others with placeholder ids`() {
        assertNull(VerbaDirectSlackRules.asMessage(slack(1, "1", "2026-12-01T10:00:00Z").copy(isSystem = true), "c", me))
        assertNull(VerbaDirectSlackRules.asMessage(slack(1, "1", "2026-12-01T10:00:00Z").copy(isDeleted = true), "c", me))
        val reacted = slack(1, "1", "2026-12-01T10:00:00Z").copy(reactions = listOf(VerbaSlackReaction(name = "thumbsup", unicode = "👍", count = 3)), myReactions = listOf("thumbsup"))
        val people = VerbaDirectSlackRules.asMessage(reacted, "c", me)!!.reactionsByEmoji["👍"].orEmpty()

        assertEquals(3, people.size)
        assertTrue(me in people)
    }

    @Test
    fun `older pages come from Slack only while Slack's oldest is newer than Verba's`() {
        val slackRows = listOf(slack(1, "1", "2026-12-01T10:00:00Z"))
        val slackHasOlder = VerbaDirectSlack(hasOlder = true)

        assertTrue(VerbaDirectSlackRules.loadsSlackNext(slackHasOlder, slackRows, hasOlderVerba = true, oldestVerbaAt = "2026-12-01T09:00:00Z"))
        assertFalse(VerbaDirectSlackRules.loadsSlackNext(slackHasOlder, slackRows, hasOlderVerba = true, oldestVerbaAt = "2026-12-01T11:00:00Z"))
        assertTrue(VerbaDirectSlackRules.loadsSlackNext(slackHasOlder, slackRows, hasOlderVerba = false, oldestVerbaAt = null))
        assertFalse(VerbaDirectSlackRules.loadsSlackNext(VerbaDirectSlack(hasOlder = false), slackRows, hasOlderVerba = false, oldestVerbaAt = null))
    }

    @Test
    fun `only a Slack message newer than the last read one is marked read`() {
        val rows = listOf(slack(1, "1700000000.000100", "x"), slack(2, "1700000005.000100", "x"))

        assertEquals("1700000005.000100", VerbaDirectSlackRules.newestUnreadTs(VerbaDirectSlack(lastReadTs = "1700000000.000100"), rows))
        assertNull(VerbaDirectSlackRules.newestUnreadTs(VerbaDirectSlack(lastReadTs = "1700000005.000100"), rows))
    }

    @Test
    fun `chosen mentions are sent in the marked form Slack reads and everyone mentions need a confirmation`() {
        val ana = VerbaSlackMentionable(id = "U012ABC", label = "Ana Lopez")
        val here = VerbaSlackMentionable(id = "!here", label = "here")
        val drafted = VerbaSlackMentions.insert("Thanks @an", ana)
        val encoded = VerbaSlackMentions.encode("$drafted and @here please", listOf(ana, here))

        assertEquals("Thanks @Ana Lopez ", drafted)
        assertEquals("Thanks @U012ABC  and !here please", encoded)
        assertTrue(VerbaSlackMentions.needsEveryoneConfirm(encoded, memberCount = 12))
        assertFalse(VerbaSlackMentions.needsEveryoneConfirm(encoded, memberCount = 4))
        assertTrue(VerbaSlackMentions.needsEveryoneConfirm(encoded, memberCount = 0))
        assertFalse(VerbaSlackMentions.needsEveryoneConfirm("@here typed by hand", memberCount = 40))
        assertEquals(listOf(here), VerbaSlackMentions.stillChosen("hello @here", listOf(ana, here)))
    }

    @Test
    fun `mention suggestions match the label or the special name`() {
        val people = listOf(VerbaSlackMentionable("U1", "Ana Lopez"), VerbaSlackMentionable("U2", "Budi"), VerbaSlackMentionable("!channel", "channel"))

        assertEquals(listOf("U1"), VerbaSlackMentions.matches(people, "lop").map { it.id })
        assertEquals(listOf("!channel"), VerbaSlackMentions.matches(people, "chan").map { it.id })
    }

    @Test
    fun `files are split into parts of the given size and the last part takes the rest`() {
        assertEquals(
            listOf(VerbaByteRange(0, 8), VerbaByteRange(8, 8), VerbaByteRange(16, 4)),
            VerbaChunks.ranges(totalBytes = 20, partBytes = 8),
        )
        assertEquals(listOf(VerbaByteRange(0, 8)), VerbaChunks.ranges(8, 8))
        assertTrue(VerbaChunks.ranges(0, 8).isEmpty())
        assertEquals(0.5f, VerbaChunks.progress(10, 20))
    }

    @Test
    fun `a slice reads only its own bytes from the file`() {
        val bytes = ByteArray(20) { it.toByte() }
        val upload = VerbaUpload(name = "clip.mp4", mimeType = "video/mp4", sizeBytes = 20) { bytes.inputStream() }
        val part = upload.slice(VerbaByteRange(8, 8))

        assertEquals(8L, part.sizeBytes)
        assertEquals((8 until 16).map { it.toByte() }, part.open()!!.readBytes().toList())
    }

    @Test
    fun `videos with a known extension go in chunks up to a gigabyte, other files keep their limit`() {
        val big = 500L * 1024 * 1024
        val video = VerbaUpload(name = "clip.MOV", mimeType = "video/quicktime", sizeBytes = big) { null }
        val file = VerbaUpload(name = "plan.pdf", mimeType = "application/pdf", sizeBytes = big) { null }

        assertTrue(video.isChunkedVideo)
        assertFalse(video.isTooBig)
        assertTrue(file.isTooBig)
        assertFalse(VerbaUpload(name = "clip.mov", mimeType = "video/quicktime", sizeBytes = null) { null }.isChunkedVideo)
    }

    @Test
    fun `Slack files above the normal limit go as large files when the workspace allows them`() {
        val mb = 1024L * 1024
        val big = VerbaUpload(name = "film.mp4", mimeType = "video/mp4", sizeBytes = 300 * mb) { null }

        assertTrue(VerbaSlackRules.isTooBig(big, maxFileBytes = 95 * mb))
        assertFalse(VerbaSlackRules.isTooBig(big, maxFileBytes = 95 * mb, maxLargeFileBytes = 1024 * mb))
        assertEquals(95 * mb, VerbaSlackRules.largeAbove(95 * mb, 1024 * mb))
        assertNull(VerbaSlackRules.largeAbove(95 * mb, null))
        assertTrue(VerbaChunks.isLargeSlackFile(300 * mb, 95 * mb))
    }

    @Test
    fun `desk options show only what the person may do`() {
        val desk = VerbaSlackChannelHeader(id = 1, name = "returns", isMine = true, write = VerbaSlackWrite(allowed = true))
        val member = VerbaDeskOptionRules.of(desk, isVerbaAdmin = false, isAttachedToVerba = false)

        assertTrue(member.canChangeTopic && member.canLeave && member.canArchive)
        assertFalse(member.canRename || member.canMoveToVerba)
        assertNull(member.listing)

        val admin = VerbaDeskOptionRules.of(desk.copy(isMine = false, write = VerbaSlackWrite(allowed = false, reason = "No Slack")), isVerbaAdmin = true, isAttachedToVerba = false)
        assertTrue(admin.canChangeTopic && admin.canRename && admin.canMoveToVerba)
        assertFalse(admin.canLeave || admin.canArchive)

        val privateDesk = VerbaDeskOptionRules.of(desk.copy(isPrivate = true, isListed = false), isVerbaAdmin = true, isAttachedToVerba = false)
        assertEquals(false, privateDesk.listing)
        assertFalse(privateDesk.canMoveToVerba)

        assertTrue(VerbaDeskOptionRules.of(desk.copy(isArchived = true), isVerbaAdmin = true, isAttachedToVerba = false).isEmpty)
        assertTrue(VerbaDeskOptionRules.of(desk.copy(isDirect = true), isVerbaAdmin = true, isAttachedToVerba = false).isEmpty)
    }

    @Test
    fun `desk and channel names are written the way Slack takes them`() {
        assertEquals("returns-team", VerbaDeskOptionRules.deskName("  #Returns Team "))
        assertEquals("cafe-equipe", VerbaDeskOptionRules.slackChannelName("Café équipe!"))
    }

    @Test
    fun `the move preview reads its counts and the last failure`() {
        val preview = VerbaJson.json.decodeFromString<VerbaDetachPreview>("""{"counts":{"messages":120,"files":4,"members":7},"detach":{"state":"failed","reason":"Slack timed out"},"ulid":null}""")

        assertEquals(120L, preview.counts?.messages)
        assertEquals("Slack timed out", preview.lastProblem)
        assertFalse(preview.isCopying)
    }

    @Test
    fun `a pinned message is found by loading older pages only while it is older than what is shown`() {
        val shown = listOf(slack(1, "1700000010.0", "x"), slack(2, "1700000020.0", "x"))

        assertTrue(VerbaSlackFocus.needsOlder("1700000001.0", shown, hasOlder = true))
        assertFalse(VerbaSlackFocus.needsOlder("1700000010.0", shown, hasOlder = true))
        assertFalse(VerbaSlackFocus.needsOlder("1700000001.0", shown, hasOlder = false))
    }

    @Test
    fun `a chosen name is only replaced where the whole name stands`() {
        val ana = VerbaSlackMentionable(id = "U1", label = "Ana")
        val anaLopez = VerbaSlackMentionable(id = "U2", label = "Ana Lopez")

        assertEquals("\uE000@U1\uE000, \uE000@U2\uE000 and @Anabel", VerbaSlackMentions.encode("@Ana, @Ana Lopez and @Anabel", listOf(ana, anaLopez)))
    }

    @Test
    fun `everyone is asked about before sending, unless the person already said yes`() {
        val parcel = VerbaParcel(key = "k", text = "@here lunch", mentioned = listOf(VerbaSlackMentionable("!here", "here")))

        assertEquals(VerbaDelivery.AsksEveryone, VerbaSlackLimits(memberCount = 12).objectionTo(parcel))
        assertEquals(VerbaDelivery.AsksEveryone, VerbaSlackLimits().objectionTo(parcel))
        assertNull(VerbaSlackLimits(memberCount = 6).objectionTo(parcel))
        assertNull(VerbaSlackLimits(memberCount = 12).objectionTo(parcel.copy(isNotifyingEveryone = true)))
        assertNull(VerbaSlackLimits(memberCount = 12).objectionTo(parcel.copy(mentioned = emptyList())))
    }

    @Test
    fun `aiku's refusal about notify everyone asks the question, any other gives its reason`() {
        assertEquals(VerbaDelivery.AsksEveryone, VerbaDelivery.of(GoodsOutResult.Invalid("Confirm", mapOf("notify_everyone" to listOf("Confirm")))))
        assertEquals(VerbaDelivery.Refused("Closed"), VerbaDelivery.of(GoodsOutResult.Invalid("Invalid", mapOf("slack" to listOf("Closed")))))
        assertEquals(VerbaDelivery.Refused(null), VerbaDelivery.of(GoodsOutResult.Unreachable))
    }

    @Test
    fun `an edited Slack message shows names and sends back Slack's own codes`() {
        val stored = "Hi <@U1>, see <#C9> &amp; <https://aiku.io|aiku> <!here> *now* <@U7>"
        val box = VerbaSlackEdits.boxOf(stored, mapOf("U1" to "Ana Lopez", "C9" to "returns"))

        assertEquals("Hi @Ana Lopez, see #returns & <https://aiku.io|aiku> @here *now* <@U7>", box.text)
        assertEquals(
            "Hi <@U1>, see <#C9> & <https://aiku.io|aiku> <!here> *now* <@U7> \uE000@U2\uE000",
            VerbaSlackEdits.slackTextOf(box.text + " @Budi", box.codes, listOf(VerbaSlackMentionable("U2", "Budi"))),
        )
    }

    @Test
    fun `a name someone typed by hand never becomes a mention through an edit`() {
        val box = VerbaSlackEdits.boxOf("@Ana wrote to <@U1>", mapOf("U1" to "Ana"))

        assertEquals("@Ana wrote to <@U1>", box.text)
        assertEquals("@Ana wrote to <@U1>", VerbaSlackEdits.slackTextOf(box.text, box.codes, emptyList()))
    }

    @Test
    fun `names for an edit come from the message and the people of the channel`() {
        val message = VerbaJson.json.decodeFromString<VerbaSlackMessage>(
            """{"id":1,"ts":"1.1","nodes":[{"type":"paragraph","children":[{"type":"user","id":"U1","name":"Ana"},{"type":"channel","id":"C9","name":"returns"},{"type":"emoji","name":"wave"}]}]}""",
        )

        assertEquals(mapOf("U1" to "Ana", "C9" to "returns", "U2" to "Budi"), VerbaSlackEdits.namesOf(message, listOf(VerbaSlackMentionable("U2", "Budi"))))
    }

    @Test
    fun `a message that is only a GIF address shows the picture`() {
        fun urlOf(children: String) = VerbaSlackGif.urlOf(VerbaJson.json.parseToJsonElement("""[{"type":"paragraph","children":[$children]}]"""))
        val gif = """{"type":"link","url":"https://static.klipy.com/a/b.gif","text":"https://static.klipy.com/a/b.gif"}"""

        assertEquals("https://static.klipy.com/a/b.gif", urlOf(gif))
        assertNull(urlOf("""$gif,{"type":"text","text":" look"}"""))
        assertNull(urlOf("""{"type":"link","url":"https://example.com/b.gif","text":"b"}"""))
        assertNull(VerbaSlackGif.urlOf(null))
    }

    @Test
    fun `Slack messages that could not be brought over become a gap in a direct chat`() {
        val gap = VerbaJson.json.decodeFromString<VerbaSlackMessage>("""{"id":5,"ts":"1.1","is_gap":true,"nodes":[]}""")

        assertTrue(gap.isGap)
        assertTrue(VerbaDirectSlackRules.asMessage(gap, "c", me)!!.isGap)
        assertFalse(VerbaSlackMessage(id = 1).isGap)
    }

    @Test
    fun `a slack message is forwarded only when it has text or files and is not a voice note`() {
        val message = slack(9, "1700000100.000200", "2026-12-01T10:00:00Z")
        val withFile = message.copy(nodes = null, files = VerbaJson.json.parseToJsonElement("""[{"id":"F1","name":"plan.pdf","url":"https://x/plan"}]"""))
        val voice = message.copy(files = VerbaJson.json.parseToJsonElement("""[{"id":"F2","name":"voice.m4a","audio_type":"audio/mp4","url":"https://x/voice"}]"""))

        assertTrue(VerbaSlackRules.canForward(message))
        assertTrue(VerbaSlackRules.canForward(withFile))
        assertFalse(VerbaSlackRules.canForward(voice))
        assertFalse(VerbaSlackRules.canForward(message.copy(nodes = null)))
        assertFalse(VerbaSlackRules.canForward(message.copy(isDeleted = true)))
        assertFalse(VerbaSlackRules.canForward(message.copy(isSystem = true)))
        assertFalse(VerbaSlackRules.canForward(message.copy(isGap = true)))
        assertFalse(VerbaSlackRules.canForward(message.copy(ts = "")))
    }
}

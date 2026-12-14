package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.data.api.VerbaVoice
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class VerbaMessageChangesTest {

    private val me = 293L
    private val chat = VerbaConversation(ulid = "c", type = "dm")
    private val mine = VerbaMessage(id = 10, userId = me, body = "Hello")

    @Test
    fun `my own text message in an open chat can be edited and deleted`() {
        assertTrue(VerbaMessageChanges.canEdit(mine, me, chat))
        assertTrue(VerbaMessageChanges.canDelete(mine, me, chat))
    }

    @Test
    fun `someone else's message can be neither edited nor deleted`() {
        val theirs = mine.copy(userId = 217)

        assertFalse(VerbaMessageChanges.canEdit(theirs, me, chat))
        assertFalse(VerbaMessageChanges.canDelete(theirs, me, chat))
    }

    @Test
    fun `voice notes, questions, alert notes and calls stay as they are`() {
        listOf(
            mine.copy(voice = VerbaVoice(url = "/vx/voice/1")),
            mine.copy(question = JsonObject(mapOf("id" to JsonPrimitive(1)))),
            mine.copy(isAlertNote = true),
            mine.copy(call = JsonObject(emptyMap())),
        ).forEach { message ->
            assertFalse(VerbaMessageChanges.canEdit(message, me, chat))
            assertFalse(VerbaMessageChanges.canDelete(message, me, chat))
        }
    }

    @Test
    fun `record chats and chats I left allow no changes`() {
        listOf(chat.copy(contextType = "DeliveryNote"), chat.copy(myLeftAt = "2026-12-01T00:00:00Z"), null).forEach { conversation ->
            assertFalse(VerbaMessageChanges.canEdit(mine, me, conversation))
            assertFalse(VerbaMessageChanges.canDelete(mine, me, conversation))
        }
    }

    @Test
    fun `forwarded messages, GIFs and files without text can be deleted but not edited`() {
        listOf(mine.copy(isForwarded = true), mine.copy(gifUrl = "https://gif"), mine.copy(body = null)).forEach { message ->
            assertFalse(VerbaMessageChanges.canEdit(message, me, chat))
            assertTrue(VerbaMessageChanges.canDelete(message, me, chat))
        }
    }

    @Test
    fun `a null question from aiku is read as no question`() {
        val message = VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":10,"user_id":293,"body":"Hello","question":null,"is_alert_note":false}""")

        assertFalse(message.hasQuestion)
        assertTrue(VerbaMessageChanges.canEdit(message, me, chat))
    }

    @Test
    fun `a refusal shows aiku's reason for the field and falls back to the general message`() {
        val refused = GoodsOutResult.Invalid(message = "The given data was invalid.", errors = mapOf("body" to listOf("This message cannot be edited")))

        assertEquals(VerbaChangeOutcome.Refused("This message cannot be edited"), VerbaChatViewModel.changeOutcomeOf(refused, field = "body"))
        assertEquals(VerbaChangeOutcome.Refused("The given data was invalid."), VerbaChatViewModel.changeOutcomeOf(refused, field = "message"))
        assertEquals(VerbaChangeOutcome.Refused(null), VerbaChatViewModel.changeOutcomeOf(GoodsOutResult.Unreachable, field = "message"))
        assertEquals(VerbaChangeOutcome.Done, VerbaChatViewModel.changeOutcomeOf(GoodsOutResult.Loaded(Unit), field = "message"))
    }

    @Test
    fun `seen by splits readers from those it only reached`() {
        val sent = mine.copy(createdAt = "2026-12-14T09:00:00Z")
        val group = chat.copy(
            participants = listOf(
                VerbaParticipant(id = me, name = "Eka"),
                VerbaParticipant(id = 1, name = "Ana", lastReadAt = "2026-12-14T09:05:00Z"),
                VerbaParticipant(id = 2, name = "Bo", lastReadAt = "2026-12-14T08:00:00Z", lastDeliveredAt = "2026-12-14T09:01:00Z"),
                VerbaParticipant(id = 3, name = "Cy", lastReadAt = "2026-12-14T08:00:00Z"),
            ),
        )

        val receipts = VerbaReceipts.of(sent, group, me)

        assertEquals(listOf(1L), receipts.read.map { it.participant.id })
        assertEquals(listOf(2L), receipts.deliveredOnly.map { it.participant.id })
        assertTrue(VerbaReceipts.of(sent.copy(userId = 1), group, me).isEmpty)
    }

    @Test
    fun `an edit keeps the earlier body, newest first`() {
        val first = VerbaEditedVersions.track(listOf(mine), listOf(mine.copy(body = "Hello there", isEdited = true)), emptyMap())
        val second = VerbaEditedVersions.track(listOf(mine.copy(body = "Hello there")), listOf(mine.copy(body = "Hi", isEdited = true)), first)

        assertEquals(listOf("Hello"), first[mine.id])
        assertEquals(listOf("Hello there", "Hello"), second[mine.id])
        assertEquals(emptyMap<Long, List<String>>(), VerbaEditedVersions.track(listOf(mine), listOf(mine), emptyMap()))
    }

    @Test
    fun `quick replies answer thanks and questions until I write more than an acknowledgement`() {
        val question = VerbaMessage(id = 20, userId = 217, body = "Can you check the order?")
        val thanks = question.copy(body = "Thanks a lot")

        assertEquals(VerbaQuickReplies.Kind.Question, VerbaQuickReplies.kindFor(question))
        assertEquals(VerbaQuickReplies.Kind.Thanks, VerbaQuickReplies.kindFor(thanks))
        assertEquals(null, VerbaQuickReplies.kindFor(question.copy(body = "On my way")))
        assertEquals(question, VerbaQuickReplies.lastFromOthers(listOf(mine, question, mine.copy(id = 21, body = "👍")), me))
        assertEquals(null, VerbaQuickReplies.lastFromOthers(listOf(question, mine.copy(id = 21, body = "Done")), me))
    }

    @Test
    fun `mentions suggest people by handle or name and insert the handle`() {
        val ana = VerbaParticipant(id = 1, name = "Ana Lopez", handle = "ana")
        val bob = VerbaParticipant(id = 2, name = "Bob Ray")
        val myself = VerbaParticipant(id = me, name = "Anton")

        assertEquals("an", VerbaMentions.queryOf("hi @an"))
        assertEquals(null, VerbaMentions.queryOf("hi an"))
        assertEquals(listOf(ana), VerbaMentions.matches(listOf(ana, bob, myself), me, "an"))
        assertEquals("Bob", VerbaMentions.handleOf(bob))
        assertEquals("hi @ana ", VerbaMentions.insert("hi @an", ana))
    }

    @Test
    fun `record links find aiku links and ticket and task references`() {
        val web = VerbaRecordLinks.webBaseOf("https://app.aiku.io/app/api/mobile/")

        assertEquals("https://app.aiku.io", web)
        assertEquals(
            listOf("https://app.aiku.io/org/sk/orders/5", "https://app.aiku.io/tickets/INI-469", "https://app.aiku.io/tasks/TASK-12"),
            VerbaRecordLinks.urlsIn("See https://app.aiku.io/org/sk/orders/5, INI-469 and TASK-12 or https://example.com/x", web),
        )
        assertEquals(emptyList<String>(), VerbaRecordLinks.urlsIn("https://app.aiku.io/ and xINI-1", web))
    }

    @Test
    fun `send later times are sent in the account's zone`() {
        val now = java.time.ZonedDateTime.of(2026, 12, 14, 10, 17, 30, 0, java.time.ZoneId.of("Asia/Makassar"))

        assertEquals("2026-12-14 11:17", VerbaSchedule.wireOf(VerbaSchedule.inAnHour(now), now.zone))
        assertEquals("2026-12-15 01:00", VerbaSchedule.wireOf(VerbaSchedule.tomorrowMorning(now), java.time.ZoneId.of("Europe/London")))
        assertEquals("Today 11:17", VerbaSchedule.label(VerbaSchedule.inAnHour(now), now.toLocalDate(), "Today"))
    }

    @Test
    fun `pinned list merges the server's pins with pins seen in the chat`() {
        val pinnedOnServer = VerbaMessage(id = 5, userId = 217, body = "Old", isPinned = true)
        val state = VerbaChatUiState(
            messages = listOf(pinnedOnServer.copy(body = "Old, edited"), mine.copy(isPinned = true), mine.copy(id = 11)),
            pinned = listOf(pinnedOnServer),
        )

        assertEquals(listOf(5L, 10L), state.pinnedShown.map { it.id })
        assertEquals("Old, edited", state.pinnedShown.first().body)
    }

    @Test
    fun `pin and versions fields are read from aiku`() {
        val message = VerbaJson.json.decodeFromString(VerbaMessage.serializer(), """{"id":1,"user_id":2,"is_pinned":true}""")
        val conversation = VerbaJson.json.decodeFromString(VerbaConversation.serializer(), """{"ulid":"c","type":"group","pinned_count":3}""")
        val slack = VerbaJson.json.decodeFromString(
            io.aiku.droid.data.api.VerbaSlackMessage.serializer(),
            """{"id":4,"ts":"1.2","text":"hi","is_edited":true,"is_broadcast":true,"versions_url":"/v"}""",
        )

        assertTrue(message.isPinned)
        assertEquals(3, conversation.pinnedCount)
        assertTrue(slack.isEdited && slack.isBroadcast && slack.versionsUrl == "/v")
    }

    @Test
    fun `any field's first error explains a refusal`() {
        val refused = GoodsOutResult.Invalid("The given data was invalid.", mapOf("send_at" to listOf("Pick a time in the future.")))

        assertEquals(VerbaChangeOutcome.Refused("Pick a time in the future."), VerbaChatViewModel.changeOutcomeOf(refused))
        assertEquals(VerbaChangeOutcome.Done, VerbaChatViewModel.changeOutcomeOf(GoodsOutResult.Loaded(Unit)))
    }
}

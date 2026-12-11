package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMessage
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
}

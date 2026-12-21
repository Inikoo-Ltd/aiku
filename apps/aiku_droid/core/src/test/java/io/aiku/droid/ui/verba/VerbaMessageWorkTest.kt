package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.VerbaApproval
import io.aiku.droid.data.api.VerbaAudience
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaRecordAsk
import io.aiku.droid.data.api.VerbaRecordCards
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaTaskAnswer
import io.aiku.droid.data.api.VerbaTaskDraft
import io.aiku.droid.data.api.VerbaTaskOptions
import io.aiku.droid.data.api.VerbaTasks
import io.aiku.droid.data.api.VerbaTicketAdded
import io.aiku.droid.data.api.VerbaTicketHit
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.jsonPrimitive
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.time.LocalDate

class VerbaMessageWorkTest {

    @Test
    fun `task options are read with departments and priorities`() {
        val options = VerbaJson.json.decodeFromString<VerbaTaskOptions>(
            """
            {"departments":[{"value":"warehouse","label":"Warehouse"},{"value":"crm","label":"Customer services"}],
             "my_departments":["warehouse"],
             "priorities":[{"value":"low","label":"Low"},{"value":"normal","label":"Normal"},{"value":"urgent","label":"Urgent"}],
             "statuses":[{"value":"open","label":"Open"}]}
            """.trimIndent(),
        )

        assertEquals(listOf("warehouse", "crm"), options.departments.map { it.value })
        assertEquals(listOf("warehouse"), options.myDepartments)
        assertEquals("Normal", options.priorities.first { it.value == VerbaTasks.NORMAL_PRIORITY }.label)
    }

    @Test
    fun `a task from a verba message names its message, copies with consent and leaves out what was not chosen`() {
        val body = VerbaTasks.bodyOf(VerbaTaskDraft(subject = "  Count bay 4  ", description = "Asked by Sarah in Verba:\nCount bay 4", assigneeId = 12), VerbaRecordSource.VERBA, 901, isCopyConfirmed = true)

        assertEquals("Count bay 4", body["subject"]?.jsonPrimitive?.content)
        assertEquals("normal", body["priority"]?.jsonPrimitive?.content)
        assertEquals(JsonPrimitive(12L), body["assignee_id"])
        assertEquals(JsonPrimitive(901L), body["source_message_id"])
        assertEquals(JsonPrimitive(true), body["confirm_copy"])
        assertFalse("due_at" in body)
        assertFalse("department" in body)
        assertFalse("source_slack_message_id" in body)
    }

    @Test
    fun `a task from a v desk message names the slack message and its due day and department`() {
        val body = VerbaTasks.bodyOf(
            VerbaTaskDraft(subject = "Check", description = "", priority = "urgent", dueDay = LocalDate.of(2026, 12, 18), department = "warehouse"),
            VerbaRecordSource.SLACK,
            44,
            isCopyConfirmed = false,
        )

        assertEquals(JsonPrimitive(44L), body["source_slack_message_id"])
        assertEquals("2026-12-18", body["due_at"]?.jsonPrimitive?.content)
        assertEquals("warehouse", body["department"]?.jsonPrimitive?.content)
        assertFalse("assignee_id" in body)
        assertFalse("source_message_id" in body)
        assertFalse("confirm_copy" in body)
    }

    @Test
    fun `a private message asks before it is copied, and one whose draft is missing counts as private`() {
        val open = VerbaTicketDraft(subject = "Count bay 4", description = "Count bay 4")
        val missing = VerbaCopyRules.draftOf(null, "My salary is wrong")

        assertFalse(VerbaCopyRules.mustAsk(VerbaCopyRules.draftOf(open, "x"), isConfirmed = false))
        assertFalse(VerbaCopyRules.mustAsk(null, isConfirmed = false))
        assertTrue(VerbaCopyRules.mustAsk(missing, isConfirmed = false))
        assertFalse(VerbaCopyRules.mustAsk(missing, isConfirmed = true))
        assertEquals("", missing.subject)
        assertEquals("My salary is wrong", missing.description)
    }

    @Test
    fun `a ticket starts with the same choices as the web and sends only what was chosen`() {
        val draft = VerbaJson.json.decodeFromString<VerbaTicketDraft>(
            """
            {"subject":"Printer jams","description":"It jams","priorities":[{"value":"normal","label":"normal"}],
             "modules":[{"value":"inventory","label":"inventory"}],"kinds":[{"value":"bug","label":"bug"},{"value":"feature","label":"feature"}],
             "types":[{"value":"help","label":"help"},{"value":"engineer","label":"engineer"}]}
            """.trimIndent(),
        )
        val fields = VerbaTicketForm.of(draft).fields(isCopyConfirmed = false).toMap()

        assertEquals("help", fields["type"])
        assertEquals("bug", fields["kind"])
        assertEquals("normal", fields["priority"])
        assertFalse("module" in fields)
        assertFalse("reference_url" in fields)
        assertFalse("confirm_copy" in fields)
        assertEquals("1", VerbaTicketForm.of(draft).fields(isCopyConfirmed = true).toMap()["confirm_copy"])
        assertFalse("type" in VerbaTicketForm.of(VerbaTicketDraft()).fields(isCopyConfirmed = false).toMap())
    }

    @Test
    fun `a task needs a subject and someone or a department`() {
        assertTrue(VerbaTaskDraft(subject = "Count", description = "", assigneeId = 3).isReady)
        assertTrue(VerbaTaskDraft(subject = "Count", description = "", department = "warehouse").isReady)
        assertFalse(VerbaTaskDraft(subject = "Count", description = "").isReady)
        assertFalse(VerbaTaskDraft(subject = "  ", description = "", assigneeId = 3).isReady)
    }

    @Test
    fun `the task description starts with who asked and stays within aiku's limit`() {
        assertEquals("Asked by Sarah in Verba:\nHello", VerbaTasks.descriptionOf("Asked by Sarah in Verba:", "Hello"))
        assertEquals(VerbaTasks.DESCRIPTION_MAX, VerbaTasks.descriptionOf("Asked:", "x".repeat(6000)).length)
    }

    @Test
    fun `the created task's reference is read wrapped or bare`() {
        assertEquals("TASK-12", VerbaJson.json.decodeFromString<VerbaTaskAnswer>("""{"data":{"id":3,"reference":"TASK-12","subject":"Count"}}""").shownReference)
        assertEquals("TASK-13", VerbaJson.json.decodeFromString<VerbaTaskAnswer>("""{"reference":"TASK-13"}""").shownReference)
        assertEquals("", VerbaJson.json.decodeFromString<VerbaTaskAnswer>("""{}""").shownReference)
    }

    @Test
    fun `ticket search hits show their reference and status`() {
        val hits = VerbaJson.json.decodeFromString<List<VerbaTicketHit>>(
            """
            [{"id":5,"reference":"HELP-120","subject":"Printer jams","status_label":"In progress","status_icon":"fal fa-spinner","type_icon":null},
             {"id":6,"reference":"CUS-9","subject":"Late parcel","status_label":""}]
            """.trimIndent(),
        )

        assertEquals("HELP-120 · In progress", hits[0].heading)
        assertEquals("CUS-9", hits[1].heading)
        assertEquals("Late parcel", hits[1].subject)
    }

    @Test
    fun `adding to a ticket answers with the ticket and how many messages went in`() {
        val added = VerbaJson.json.decodeFromString<VerbaTicketAdded>("""{"reference":"HELP-120","added":3}""")

        assertEquals("HELP-120", added.reference)
        assertEquals(3, added.added)
    }

    @Test
    fun `an approval request is read from the message and its decision settles it`() {
        val message = VerbaJson.json.decodeFromString<VerbaMessage>(
            """{"id":70,"user_id":1,"body":"May I?","approval":{"ulid":"01JAPPROVAL","status":"pending","tool":"staff-task-write-tool","details":"subject: Count bay 4"}}""",
        )
        val approval = message.approval!!

        assertTrue(approval.isPending)
        assertEquals("staff-task-write-tool", approval.tool)
        assertEquals("subject: Count bay 4", approval.details)
        assertEquals(VerbaApproval.APPROVED, VerbaAikuNotes.decided(approval, isApproved = true).status)
        assertNull(VerbaAikuNotes.decided(approval, isApproved = false).details)
        assertEquals(VerbaApproval.DECLINED, VerbaAikuNotes.decided(approval, isApproved = false).status)
    }

    @Test
    fun `an approval answer that is not approved or declined ran out of time`() {
        assertEquals(VerbaApproval.APPROVED, VerbaApproval.decidedStatusOf("approved"))
        assertEquals(VerbaApproval.DECLINED, VerbaApproval.decidedStatusOf("declined"))
        assertEquals(VerbaApproval.EXPIRED, VerbaApproval.decidedStatusOf("pending"))
        assertEquals(VerbaApproval.EXPIRED, VerbaApproval.decidedStatusOf(null))
        assertFalse(VerbaJson.json.decodeFromString<VerbaApproval>("""{"ulid":"01J","status":"expired","tool":"x","details":null}""").isPending)
    }

    @Test
    fun `a question shows what aiku is doing with it`() {
        fun noteOf(question: String) = VerbaAikuNotes.of(VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":1,"body":"?","question":$question}"""))

        assertEquals(VerbaAikuStatus.Working, noteOf("""{"route":"api","status":"working","is_private":false,"is_shared":false,"asker":"Sarah"}""")?.status)
        assertEquals(VerbaAikuStatus.WaitingForAiku, noteOf("""{"route":"api","status":"waiting","asker":"Sarah"}""")?.status)
        assertEquals(VerbaAikuStatus.WaitingForAssistant("Sarah"), noteOf("""{"route":"own_assistant","status":"waiting","asker":"Sarah"}""")?.status)
        assertEquals(VerbaAikuStatus.AnsweredPrivately("Sarah"), noteOf("""{"route":"own_assistant","status":"answered","is_private":true,"is_shared":false,"asker":"Sarah"}""")?.status)
        assertNull(noteOf("""{"route":"own_assistant","status":"answered","is_private":true,"is_shared":true,"asker":"Sarah"}"""))
        assertNull(noteOf("""{"route":"api","status":"failed","asker":"Sarah"}"""))
        assertNull(noteOf("null"))
    }

    @Test
    fun `an answer from someone's assistant names them and can be shared where they asked`() {
        val answer = VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":2,"body":"It is in bay 4","assistant":{"of":"Sarah","share":"01JQUESTION"}}""")
        val plain = VerbaJson.json.decodeFromString<VerbaMessage>("""{"id":3,"body":"Hello","assistant":{"of":null,"share":null}}""")

        val note = VerbaAikuNotes.of(answer)!!
        assertTrue(note.isFromAssistant)
        assertEquals("Sarah", note.ownerName)
        assertEquals("01JQUESTION", note.shareUlid)
        assertEquals(VerbaAikuNote(isFromAssistant = true, ownerName = null, status = null, shareUlid = null), VerbaAikuNotes.of(plain))
        assertNull(VerbaAikuNotes.of(VerbaMessage(id = 4, body = "Hi")))
    }

    @Test
    fun `an order card offers to ask the warehouse and customer services`() {
        val cards = VerbaJson.json.decodeFromString<VerbaRecordCards>(
            """
            {"cards":{"https://aiku.test/orders/5":{"kind":"order","title":"AR24811","url":"https://aiku.test/orders/5",
              "actions":[{"key":"ask","audience":"warehouse","context_type":"Order","context_id":5},
                         {"key":"ask","audience":"crm","context_type":"Order","context_id":5},
                         {"key":"claim","reference":"TASK-3"},
                         {"key":"ask","audience":"crm"}]},
             "https://aiku.test/customers/9":{"kind":"customer","title":"Ana"}}}
            """.trimIndent(),
        ).cards

        val asks = cards.getValue("https://aiku.test/orders/5").asks
        assertEquals(listOf(VerbaRecordAsk(VerbaAudience.WAREHOUSE, "Order", 5), VerbaRecordAsk(VerbaAudience.CRM, "Order", 5)), asks)
        assertTrue(asks.first().isWarehouse)
        assertFalse(asks.last().isWarehouse)
        assertTrue(cards.getValue("https://aiku.test/customers/9").asks.isEmpty())
    }

    @Test
    fun `the people for a task leave me out, match the search and sort by name`() {
        val people = listOf(VerbaCoworker(id = 7, name = "Eka"), VerbaCoworker(id = 3, name = "zoe"), VerbaCoworker(id = 2, name = "Anna"), VerbaCoworker(id = 4, name = ""))

        val hub = VerbaHubState(coworkers = people)

        assertEquals(listOf(2L, 3L), VerbaTaskPeople.candidates(hub, myId = 7, query = "").map { it.id })
        assertEquals(listOf(3L), VerbaTaskPeople.candidates(hub, myId = 7, query = " ZO ").map { it.id })

        val withNickname = hub.copy(settings = VerbaSettings(nicknames = mapOf("3" to "Abby")))
        assertEquals(listOf(3L, 2L), VerbaTaskPeople.candidates(withNickname, myId = 7, query = "").map { it.id })
        assertEquals(listOf(3L), VerbaTaskPeople.candidates(withNickname, myId = 7, query = "abb").map { it.id })
        assertEquals(listOf(3L), VerbaTaskPeople.candidates(withNickname, myId = 7, query = "zoe").map { it.id })
    }

    @Test
    fun `deleted and system v desk messages cannot become tasks or tickets`() {
        assertTrue(VerbaSlackRules.canTurnIntoWork(VerbaSlackMessage(id = 1, ts = "1.1")))
        assertFalse(VerbaSlackRules.canTurnIntoWork(VerbaSlackMessage(id = 1, ts = "1.1", isDeleted = true)))
        assertFalse(VerbaSlackRules.canTurnIntoWork(VerbaSlackMessage(id = 1, ts = "1.1", isSystem = true)))
    }
}

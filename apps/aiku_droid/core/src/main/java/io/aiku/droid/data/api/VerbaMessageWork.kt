package io.aiku.droid.data.api

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.time.LocalDate

@Serializable
data class VerbaTaskOption(val value: String = "", val label: String = "")

@Serializable
data class VerbaTaskOptions(
    val departments: List<VerbaTaskOption> = emptyList(),
    @SerialName("my_departments") val myDepartments: List<String> = emptyList(),
    val priorities: List<VerbaTaskOption> = emptyList(),
)

data class VerbaTaskDraft(
    val subject: String,
    val description: String,
    val priority: String = VerbaTasks.NORMAL_PRIORITY,
    val dueDay: LocalDate? = null,
    val assigneeId: Long? = null,
    val department: String? = null,
) {
    val isReady: Boolean get() = subject.isNotBlank() && (assigneeId != null || !department.isNullOrBlank())
}

@Serializable
data class VerbaReferenced(val reference: String? = null)

@Serializable
data class VerbaTaskAnswer(val data: VerbaReferenced? = null, val reference: String? = null) {
    val shownReference: String get() = data?.reference ?: reference.orEmpty()
}

object VerbaTasks {
    const val NORMAL_PRIORITY = "normal"
    const val SUBJECT_MAX = 255
    const val DESCRIPTION_MAX = 5000

    fun descriptionOf(askedBy: String, text: String): String = "$askedBy\n$text".take(DESCRIPTION_MAX)

    fun bodyOf(draft: VerbaTaskDraft, source: String, messageId: Long, isCopyConfirmed: Boolean): JsonObject = buildJsonObject {
        put("subject", draft.subject.trim().take(SUBJECT_MAX))
        put("description", draft.description.take(DESCRIPTION_MAX))
        put("priority", draft.priority)
        draft.dueDay?.let { put("due_at", it.toString()) }
        draft.assigneeId?.let { put("assignee_id", it) }
        draft.department?.takeIf { it.isNotBlank() }?.let { put("department", it) }
        put(if (source == VerbaRecordSource.SLACK) "source_slack_message_id" else "source_message_id", messageId)
        if (isCopyConfirmed) {
            put("confirm_copy", true)
        }
    }
}

@Serializable
data class VerbaTicketHit(
    val id: Long = 0,
    val reference: String = "",
    val subject: String = "",
    @SerialName("status_label") val statusLabel: String = "",
) {
    val heading: String get() = listOf(reference, statusLabel).filter { it.isNotBlank() }.joinToString(" · ")
}

@Serializable
data class VerbaTicketAdded(val reference: String = "", val added: Int = 0)

@Serializable
data class VerbaApprovalDecision(val status: String? = null)

@Serializable
data class VerbaAnswerShared(val shared: Boolean = false)

suspend fun VerbaClient.taskOptions(): GoodsOutResult<VerbaTaskOptions> = getAs("tasks/options")

suspend fun VerbaClient.createTask(draft: VerbaTaskDraft, source: String, messageId: Long, isCopyConfirmed: Boolean): GoodsOutResult<String> =
    postAs<VerbaTaskAnswer>("tasks", VerbaTasks.bodyOf(draft, source, messageId, isCopyConfirmed)).map { it.shownReference }

suspend fun VerbaClient.searchTickets(search: String): GoodsOutResult<List<VerbaTicketHit>> =
    getAs<List<VerbaTicketHit>>("tickets/search", listOf("search" to search)).map { hits -> hits.filter { it.reference.isNotBlank() } }

suspend fun VerbaClient.addToTicket(source: String, messageId: Long, reference: String, isWholeThread: Boolean, isCopyConfirmed: Boolean): GoodsOutResult<VerbaTicketAdded> =
    postAs("message-records/$source/$messageId/ticket-comment", buildJsonObject {
        put("ticket", reference)
        put("whole_thread", isWholeThread)
        if (isCopyConfirmed) {
            put("confirm_copy", true)
        }
    })

suspend fun VerbaClient.decideApproval(ulid: String, isApproved: Boolean): GoodsOutResult<String> =
    postAs<VerbaApprovalDecision>("approvals/$ulid", buildJsonObject { put("approve", isApproved) }).map { VerbaApproval.decidedStatusOf(it.status) }

suspend fun VerbaClient.shareAnswer(questionUlid: String): GoodsOutResult<Boolean> =
    postAs<VerbaAnswerShared>("questions/$questionUlid/share").map { it.shared }

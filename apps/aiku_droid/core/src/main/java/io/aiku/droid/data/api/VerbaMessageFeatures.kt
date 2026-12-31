package io.aiku.droid.data.api

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@Serializable
data class VerbaPinAnswer(
    @SerialName("message_id") val messageId: Long = 0,
    @SerialName("is_pinned") val isPinned: Boolean = false,
    @SerialName("pinned_count") val pinnedCount: Int = 0,
)

@Serializable
data class VerbaPolishAnswer(val status: String = "", val text: String = "") {
    val isPolished: Boolean get() = status == "polished" && text.isNotBlank()
    val isKept: Boolean get() = status == "kept"
}

@Serializable
data class VerbaScheduleTarget(val kind: String = "verba", val id: Long = 0, val name: String = "")

@Serializable
data class VerbaScheduledMessage(
    val id: Long,
    val state: String = "pending",
    val text: String = "",
    @SerialName("send_at") val sendAt: String = "",
    @SerialName("send_at_local") val sendAtLocal: String = "",
    val timezone: String? = null,
    @SerialName("failure_reason") val failureReason: String? = null,
    @SerialName("has_mentions") val hasMentions: Boolean = false,
    val target: VerbaScheduleTarget = VerbaScheduleTarget(),
) {
    val isFailed: Boolean get() = state == "failed"
}

@Serializable
data class VerbaScheduledList(val data: List<VerbaScheduledMessage> = emptyList())

@Serializable
data class VerbaScheduledEnvelope(val data: VerbaScheduledMessage)

sealed interface VerbaSchedulePlace {
    val path: String

    data class Conversation(val ulid: String) : VerbaSchedulePlace {
        override val path: String get() = "conversations/$ulid/scheduled"
    }

    data class Slack(val channelId: Long) : VerbaSchedulePlace {
        override val path: String get() = "slack/$channelId/scheduled"
    }
}

@Serializable
data class VerbaSlackThread(
    val parent: VerbaSlackMessage? = null,
    val replies: List<VerbaSlackMessage> = emptyList(),
    @SerialName("next_cursor") val nextCursor: String? = null,
)

@Serializable
data class VerbaSlackVersion(
    val id: Long,
    @SerialName("replaced_at") val replacedAt: String? = null,
    val nodes: JsonElement? = null,
) {
    val text: String get() = VerbaJson.textOf(nodes).trim()
}

@Serializable
data class VerbaSlackVersions(val versions: List<VerbaSlackVersion> = emptyList())

@Serializable
data class VerbaRecordAmount(val value: Double = 0.0, val currency: String? = null)

@Serializable
data class VerbaRecordFigure(val label: String = "", val value: Double? = null)

@Serializable
data class VerbaRecordAction(
    val key: String = "",
    val audience: String? = null,
    @SerialName("context_type") val contextType: String? = null,
    @SerialName("context_id") val contextId: Long? = null,
)

data class VerbaRecordAsk(val audience: String, val contextType: String, val contextId: Long) {
    val isWarehouse: Boolean get() = audience == VerbaAudience.WAREHOUSE
}

object VerbaAudience {
    const val WAREHOUSE = "warehouse"
    const val CRM = "crm"
}

@Serializable
data class VerbaRecordCard(
    val kind: String = "",
    val title: String? = null,
    val subtitle: String? = null,
    val context: String? = null,
    val status: String? = null,
    val amount: VerbaRecordAmount? = null,
    val date: String? = null,
    val figures: List<VerbaRecordFigure> = emptyList(),
    val url: String = "",
    val actions: List<VerbaRecordAction> = emptyList(),
) {
    val asks: List<VerbaRecordAsk>
        get() = actions.mapNotNull { action ->
            val audience = action.audience?.takeIf { it.isNotBlank() }
            val contextType = action.contextType?.takeIf { it.isNotBlank() }
            val contextId = action.contextId
            if (action.key == ASK && audience != null && contextType != null && contextId != null) VerbaRecordAsk(audience, contextType, contextId) else null
        }

    companion object {
        const val ASK = "ask"
    }
}

@Serializable
data class VerbaRecordCards(val cards: Map<String, VerbaRecordCard> = emptyMap())

@Serializable
data class VerbaRecordChip(
    val reference: String = "",
    @SerialName("status_label") val statusLabel: String? = null,
    val subject: String? = null,
    val url: String? = null,
    @SerialName("is_ticket") val isTicket: Boolean = false,
)

@Serializable
data class VerbaRecordLinks(val links: Map<String, List<VerbaRecordChip>> = emptyMap())

object VerbaRecordSource {
    const val VERBA = "verba"
    const val SLACK = "slack"
}

suspend fun VerbaClient.pinMessage(messageId: Long, isPinned: Boolean): GoodsOutResult<VerbaPinAnswer> =
    postAs("messages/$messageId/pin", buildJsonObject { put("pinned", isPinned) })

suspend fun VerbaClient.acknowledgeAlert(alertId: Long): GoodsOutResult<VerbaAlert> = postAs("alerts/$alertId/acknowledge")

suspend fun VerbaClient.resolveAlert(alertId: Long): GoodsOutResult<VerbaAlert> = postAs("alerts/$alertId/resolve")

suspend fun VerbaClient.pins(ulid: String): GoodsOutResult<List<VerbaMessage>> =
    getAs<VerbaMessages>("conversations/$ulid/pins").map { it.data }

suspend fun VerbaClient.polish(text: String): GoodsOutResult<VerbaPolishAnswer> =
    postAs("polish", buildJsonObject {
        put("text", text)
        put("channel", "verba")
    })

suspend fun VerbaClient.scheduled(): GoodsOutResult<List<VerbaScheduledMessage>> =
    getAs<VerbaScheduledList>("scheduled").map { it.data }

suspend fun VerbaClient.schedule(
    place: VerbaSchedulePlace,
    text: String,
    sendAt: String,
    idempotencyKey: String,
    parentId: Long? = null,
    threadTs: String? = null,
    isAlsoToChannel: Boolean = false,
    isNotifyingEveryone: Boolean = false,
): GoodsOutResult<VerbaScheduledMessage> =
    postAs<VerbaScheduledEnvelope>(place.path, buildJsonObject {
        put("text", text)
        put("send_at", sendAt)
        put("idempotency_key", idempotencyKey)
        parentId?.let { put("parent_id", it) }
        threadTs?.let {
            put("thread_ts", it)
            put("also_to_channel", isAlsoToChannel)
        }
        if (isNotifyingEveryone) {
            put("notify_everyone", true)
        }
    }).map { it.data }

suspend fun VerbaClient.reschedule(scheduleId: Long, sendAt: String, text: String? = null): GoodsOutResult<VerbaScheduledMessage> =
    patchAs<VerbaScheduledEnvelope>("scheduled/$scheduleId", buildJsonObject {
        put("send_at", sendAt)
        text?.let { put("text", it) }
    }).map { it.data }

suspend fun VerbaClient.cancelScheduled(scheduleId: Long): GoodsOutResult<Unit> = remove("scheduled/$scheduleId")

suspend fun VerbaClient.sendScheduledNow(scheduleId: Long): GoodsOutResult<Unit> = send("scheduled/$scheduleId/send")

suspend fun VerbaClient.slackThread(channelId: Long, ts: String, cursor: String? = null): GoodsOutResult<VerbaSlackThread> =
    getAs("slack/$channelId/thread", listOfNotNull("ts" to ts, cursor?.let { "cursor" to it }))

suspend fun VerbaClient.slackVersions(channelId: Long, ts: String): GoodsOutResult<List<VerbaSlackVersion>> =
    getAs<VerbaSlackVersions>("slack/$channelId/versions", listOf("ts" to ts)).map { it.versions }

suspend fun VerbaClient.recordCards(urls: List<String>): GoodsOutResult<Map<String, VerbaRecordCard>> =
    postAs<VerbaRecordCards>("record-cards", buildJsonObject { put("urls", JsonArray(urls.map { JsonPrimitive(it) })) }).map { it.cards }

suspend fun VerbaClient.recordLinks(source: String, messageIds: List<Long>): GoodsOutResult<Map<Long, List<VerbaRecordChip>>> =
    postAs<VerbaRecordLinks>("message-records/$source/links", buildJsonObject { put("ids", JsonArray(messageIds.map { JsonPrimitive(it) })) })
        .map { answer -> answer.links.mapNotNull { (id, chips) -> id.toLongOrNull()?.let { it to chips } }.toMap() }

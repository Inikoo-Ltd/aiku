package io.aiku.droid.data.api

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@Serializable
data class VerbaMarkedUnread(
    @SerialName("unread_count") val unreadCount: Int = 0,
    @SerialName("has_mention") val hasMention: Boolean? = null,
    @SerialName("unread_mentions") val unreadMentions: Int = 0,
) {
    val isMentioned: Boolean get() = hasMention ?: (unreadMentions > 0)
}

@Serializable
data class VerbaUnreadCounts(
    val unread: Int = 0,
    @SerialName("call_summaries") val callSummaries: Int = 0,
    @SerialName("missed_calls") val missedCalls: Int = 0,
)

suspend fun VerbaClient.markUnread(ulid: String, fromMessageId: Long? = null): GoodsOutResult<VerbaMarkedUnread> =
    postAs("conversations/$ulid/unread", buildJsonObject { fromMessageId?.let { put("message_id", it) } })

suspend fun VerbaClient.markSlackUnread(channelId: Long, fromTs: String? = null): GoodsOutResult<VerbaMarkedUnread> =
    postAs("slack/$channelId/unread", buildJsonObject { fromTs?.let { put("ts", it) } })

suspend fun VerbaClient.markSlackChannelRead(channelId: Long): GoodsOutResult<Unit> = send("slack/$channelId/read")

suspend fun VerbaClient.markAllSlackRead(): GoodsOutResult<Unit> = send("slack-read-all")

suspend fun VerbaClient.unreadCounts(): GoodsOutResult<VerbaUnreadCounts> = getAs("activity/unread")

suspend fun VerbaClient.updateCategories(categories: List<VerbaChatCategory>): GoodsOutResult<VerbaSettings> =
    updateSettings(buildJsonObject { put("chat_categories", VerbaCategoryJson.of(categories)) })

object VerbaCategoryJson {
    fun of(categories: List<VerbaChatCategory>): JsonArray = JsonArray(
        categories.map { category ->
            JsonObject(
                mapOf(
                    "id" to JsonPrimitive(category.id),
                    "section" to JsonPrimitive(category.section),
                    "name" to JsonPrimitive(category.name),
                    "items" to JsonArray(category.items.map { JsonPrimitive(it) }),
                ),
            )
        },
    )
}

package io.aiku.droid.data.api

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@Serializable
data class VerbaListing(@SerialName("is_listed") val isListed: Boolean = false)

@Serializable
data class VerbaAttachedSlack(@SerialName("slack_channel_id") val slackChannelId: Long)

@Serializable
data class VerbaDetachCounts(val messages: Long = 0, val files: Long = 0, val members: Long = 0)

@Serializable
data class VerbaDetachState(val state: String? = null, val reason: String? = null)

@Serializable
data class VerbaDetachPreview(val counts: VerbaDetachCounts? = null, val detach: VerbaDetachState? = null, val ulid: String? = null) {
    val isCopying: Boolean get() = detach?.state == COPYING
    val lastProblem: String? get() = detach?.reason?.takeIf { detach.state == FAILED }

    companion object {
        const val COPYING = "copying"
        const val FAILED = "failed"
    }
}

@Serializable
data class VerbaDetached(val ulid: String)

@Serializable
data class VerbaCreatedPrivateDesk(val id: Long, val url: String? = null)

object VerbaDeskOperation {
    const val LEAVE = "leave"
    const val RENAME = "rename"
    const val TOPIC = "topic"
    const val ARCHIVE = "archive"
}

suspend fun VerbaClient.slackPins(channelId: Long): GoodsOutResult<List<VerbaSlackMessage>> = getAs("slack/$channelId/pins")

suspend fun VerbaClient.changeSlackDesk(channelId: Long, operation: String, name: String? = null, text: String? = null): GoodsOutResult<Unit> =
    patchAs<JsonElement>("slack/$channelId/channel", buildJsonObject {
        put("operation", operation)
        name?.let { put("name", it) }
        if (operation == VerbaDeskOperation.TOPIC) {
            put("text", text?.takeIf { it.isNotBlank() })
        }
    }).map { }

suspend fun VerbaClient.setDeskListed(channelId: Long, isListed: Boolean): GoodsOutResult<Boolean> =
    patchAs<VerbaListing>("groups/slack/$channelId/listing", buildJsonObject { put("is_listed", isListed) }).map { it.isListed }

suspend fun VerbaClient.createPrivateDesk(name: String, userIds: List<Long>): GoodsOutResult<VerbaCreatedPrivateDesk> =
    postAs("groups/slack", buildJsonObject {
        put("name", name)
        put("user_ids", JsonArray(userIds.map { JsonPrimitive(it) }))
    })

suspend fun VerbaClient.attachToSlack(ulid: String, name: String): GoodsOutResult<Long> =
    postAs<VerbaAttachedSlack>("conversations/$ulid/slack-channel", buildJsonObject { put("name", name) }).map { it.slackChannelId }

suspend fun VerbaClient.detachPreview(channelId: Long): GoodsOutResult<VerbaDetachPreview> = getAs("slack/$channelId/detach")

suspend fun VerbaClient.detachFromSlack(channelId: Long): GoodsOutResult<String> = postAs<VerbaDetached>("slack/$channelId/detach").map { it.ulid }

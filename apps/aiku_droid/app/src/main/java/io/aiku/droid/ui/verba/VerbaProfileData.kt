package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.data.api.VerbaPresenceStatus
import io.aiku.droid.data.api.VerbaWallpaper
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.time.Instant
import java.time.YearMonth
import java.time.ZoneId

@Serializable
data class VerbaOrganisation(val code: String = "", val name: String = "")

@Serializable
data class VerbaProfileCard(
    val id: Long = 0,
    val name: String = "",
    @SerialName("is_me") val isMe: Boolean = false,
    val avatar: VerbaAvatar? = null,
    val organisations: List<VerbaOrganisation> = emptyList(),
    val timezone: String? = null,
    @SerialName("last_active_at") val lastActiveAt: Long? = null,
    @SerialName("slack_active") val isSlackActive: Boolean = false,
    val status: VerbaPresenceStatus? = null,
    @SerialName("leave_until") val leaveUntil: String? = null,
) {
    fun isOnline(nowEpochSeconds: Long): Boolean =
        isSlackActive || (lastActiveAt != null && nowEpochSeconds - lastActiveAt < ACTIVE_WINDOW_SECONDS)

    fun zone(): ZoneId? = timezone?.let { runCatching { ZoneId.of(it) }.getOrNull() }

    companion object {
        const val ACTIVE_WINDOW_SECONDS = 15 * 60L
    }
}

@Serializable
data class VerbaProfileCardEnvelope(val data: VerbaProfileCard)

@Serializable
data class VerbaSharedMedia(
    val name: String = "",
    val thumbnail: VerbaAvatar? = null,
    val image: VerbaAvatar? = null,
    @SerialName("gif_url") val gifUrl: String? = null,
) {
    val thumbnailUrl: String? get() = thumbnail?.url ?: image?.url ?: gifUrl
    val fullUrl: String? get() = image?.url ?: gifUrl ?: thumbnail?.url
}

@Serializable
data class VerbaSharedLink(val url: String = "", val text: String? = null)

@Serializable
data class VerbaSharedItem(
    val key: String = "",
    val kind: String = "",
    @SerialName("sent_at") val sentAt: String? = null,
    @SerialName("shared_by") val sharedBy: String? = null,
    val file: VerbaFile? = null,
    val media: VerbaSharedMedia? = null,
    val link: VerbaSharedLink? = null,
) {
    val isMedia: Boolean get() = kind == KIND_MEDIA || (kind == KIND_FILE && file?.isImage == true)
    val isFile: Boolean get() = kind == KIND_FILE && file?.isImage != true
    val isLink: Boolean get() = kind == KIND_LINK

    companion object {
        const val KIND_MEDIA = "media"
        const val KIND_FILE = "file"
        const val KIND_LINK = "link"
    }
}

@Serializable
data class VerbaSharedPage(
    val items: List<VerbaSharedItem> = emptyList(),
    @SerialName("next_cursor") val nextCursor: JsonElement? = null,
) {
    val cursor: String? get() = (nextCursor as? JsonPrimitive)?.takeIf { it !is JsonNull }?.content
}

@Serializable
data class VerbaChatStats(val messages: Int = 0, val people: Int = 0)

@Serializable
data class VerbaWallpaperSaved(val wallpaper: VerbaWallpaper? = null, @SerialName("is_set") val isSet: Boolean = false)

data class VerbaSharedGroup(val month: YearMonth?, val items: List<VerbaSharedItem>)

object VerbaShared {
    fun groupByMonth(items: List<VerbaSharedItem>, zone: ZoneId = ZoneId.systemDefault()): List<VerbaSharedGroup> =
        items.groupBy { item -> VerbaTime.instantOf(item.sentAt)?.atZone(zone)?.let { YearMonth.from(it) } }
            .map { (month, grouped) -> VerbaSharedGroup(month, grouped) }
            .sortedByDescending { it.month ?: YearMonth.of(1970, 1) }

    fun chatUlidOf(url: String): String? = CHAT_LINK.find(url)?.groupValues?.get(1)

    fun lastSeenSeconds(card: VerbaProfileCard, now: Instant): Long? = card.lastActiveAt?.let { now.epochSecond - it }

    private val CHAT_LINK = Regex("/vx/(?:ops/|groups/)?c/([0-9A-Za-z]{26})")
}

suspend fun VerbaClient.profileCard(userId: Long): GoodsOutResult<VerbaProfileCard> =
    getAs<VerbaProfileCardEnvelope>("people/$userId").map { it.data }

suspend fun VerbaClient.setNickname(userId: Long, nickname: String?): GoodsOutResult<Unit> =
    send("people/$userId/nickname", buildJsonObject { put("nickname", nickname) })

suspend fun VerbaClient.saveChatWallpaper(conversationUlid: String?, slackChannelId: Long?, pattern: String?, colour: String?): GoodsOutResult<VerbaWallpaperSaved> =
    postAs("wallpaper", buildJsonObject {
        conversationUlid?.let { put("conversation_ulid", it) }
        slackChannelId?.let { put("slack_channel_id", it) }
        put("pattern", pattern)
        put("colour", colour)
    })

suspend fun VerbaClient.sharedInChat(conversationUlid: String?, slackChannelId: Long?, kind: String = "all", cursor: String? = null): GoodsOutResult<VerbaSharedPage> {
    val path = if (slackChannelId != null) "slack/$slackChannelId/files-links" else "conversations/$conversationUlid/files-links"
    return getAs(path, listOfNotNull("kind" to kind, cursor?.let { "cursor" to it }))
}

suspend fun VerbaClient.weekStats(conversationUlid: String?, slackChannelId: Long?): GoodsOutResult<VerbaChatStats> {
    val path = if (slackChannelId != null) "slack/$slackChannelId/stats" else "conversations/$conversationUlid/stats"
    return getAs(path, listOf("range" to "7d"))
}

package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.data.api.VerbaPresenceStatus
import io.aiku.droid.data.api.VerbaWallpaper
import java.util.Locale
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
data class VerbaWorkplace(
    val name: String? = null,
    val locality: String? = null,
    val area: String? = null,
    @SerialName("country_code") val countryCode: String? = null,
) {
    val title: String? get() = name?.takeIf { it.isNotBlank() } ?: locality?.takeIf { it.isNotBlank() }

    fun address(locale: Locale = Locale.getDefault()): String? =
        listOf(locality.takeIf { it != title }, area, countryIn(locale)).filterNot { it.isNullOrBlank() }.distinct().joinToString(", ").ifEmpty { null }

    private fun countryIn(locale: Locale): String? =
        countryCode?.takeIf { it.isNotBlank() }?.let { code -> runCatching { Locale.Builder().setRegion(code).build().getDisplayCountry(locale) }.getOrNull() }
}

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
    @SerialName("quiet_until") val quietUntil: String? = null,
    @SerialName("is_outside_hours") val isOutsideHours: Boolean = false,
    val workplace: VerbaWorkplace? = null,
) {
    fun zone(): ZoneId? = timezone?.let { runCatching { ZoneId.of(it) }.getOrNull() }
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
data class VerbaWallpaperSaved(val wallpaper: VerbaWallpaper? = null, @SerialName("is_set") val isSet: Boolean = false)

data class VerbaSharedGroup(val month: YearMonth?, val items: List<VerbaSharedItem>)

object VerbaShared {
    fun groupByMonth(items: List<VerbaSharedItem>, zone: ZoneId = ZoneId.systemDefault(), isOldestFirst: Boolean = false): List<VerbaSharedGroup> =
        items.groupBy { item -> VerbaTime.instantOf(item.sentAt)?.atZone(zone)?.let { YearMonth.from(it) } }
            .map { (month, grouped) -> VerbaSharedGroup(month, grouped) }
            .sortedByDescending { it.month ?: YearMonth.of(1970, 1) }
            .let { groups -> if (isOldestFirst) groups.reversed() else groups }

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

suspend fun VerbaClient.sharedInChat(
    conversationUlid: String?,
    slackChannelId: Long?,
    kind: String = "all",
    cursor: String? = null,
    words: String = "",
    isOldestFirst: Boolean = false,
): GoodsOutResult<VerbaSharedPage> {
    val path = if (slackChannelId != null) "slack/$slackChannelId/files-links" else "conversations/$conversationUlid/files-links"
    return getAs(
        path,
        listOfNotNull(
            "kind" to kind,
            if (isOldestFirst) "sort" to "oldest" else null,
            words.takeIf { it.isNotEmpty() }?.let { "q" to it },
            cursor?.let { "cursor" to it },
        ),
    )
}

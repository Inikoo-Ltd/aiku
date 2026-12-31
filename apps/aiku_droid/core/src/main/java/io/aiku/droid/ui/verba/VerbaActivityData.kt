package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@Serializable
data class VerbaActivityItem(
    val key: String,
    val kind: String = "",
    val replies: Int = 0,
    val at: String? = null,
    @SerialName("is_unread") val isUnread: Boolean = false,
    @SerialName("read_key") val readKey: String? = null,
    @SerialName("user_id") val userId: Long? = null,
    val who: String = "",
    val avatar: VerbaAvatar? = null,
    val where: String? = null,
    val text: String? = null,
    val url: String? = null,
) {
    val isSummary: Boolean get() = kind == KIND_SUMMARY

    companion object {
        const val KIND_SUMMARY = "summary"
        const val KIND_MENTION = "mention"
        const val KIND_DIRECT = "dm"
        const val KIND_THREAD = "thread"
    }
}

@Serializable
data class VerbaActivityPage(
    val items: List<VerbaActivityItem> = emptyList(),
    @SerialName("next_before") val nextBefore: String? = null,
)

enum class VerbaActivityFilter(val key: String) { All("all"), Directs("dms"), Mentions("mentions"), Threads("threads") }

suspend fun VerbaClient.activity(filter: VerbaActivityFilter, before: String? = null): GoodsOutResult<VerbaActivityPage> =
    getAs("activity/items", listOfNotNull("kind" to filter.key, before?.let { "before" to it }))

suspend fun VerbaClient.markActivityRead(readKey: String): GoodsOutResult<Unit> = send("activity/read", buildJsonObject { put("key", readKey) })

suspend fun VerbaClient.markAllActivitySeen(): GoodsOutResult<Unit> = send("activity/seen")

fun List<VerbaActivityItem>.markedRead(key: String): List<VerbaActivityItem> = map { if (it.key == key) it.copy(isUnread = false) else it }

fun List<VerbaActivityItem>.allRead(): List<VerbaActivityItem> = map { it.copy(isUnread = false) }

fun mergeActivity(current: List<VerbaActivityItem>, incoming: List<VerbaActivityItem>): List<VerbaActivityItem> =
    (current + incoming).distinctBy { it.key }

object VerbaActivityRules {
    fun includes(item: VerbaActivityItem, words: String, onlyUnread: Boolean, shownName: String = item.who): Boolean {
        if (onlyUnread && !item.isUnread) {
            return false
        }
        val wanted = words.trim()
        return wanted.isEmpty() || listOfNotNull(shownName, item.who, item.where, item.text).any { it.contains(wanted, ignoreCase = true) }
    }
}

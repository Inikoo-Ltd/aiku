package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaClient
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put

@Serializable
data class VerbaStory(
    val id: Long,
    val category: String = "other",
    val importance: Int = 0,
    val headline: String? = null,
    val blurb: String? = null,
    val author: String? = null,
    val avatar: VerbaAvatar? = null,
    val where: String? = null,
    val image: JsonElement? = null,
    val url: String? = null,
    @SerialName("happened_at") val happenedAt: String? = null,
) {
    val imageUrl: String?
        get() = when (val value = image) {
            is JsonPrimitive -> value.takeIf { it.isString }?.content
            is JsonObject -> (value["original"] as? JsonPrimitive)?.content
            else -> null
        }

    val isCelebration: Boolean get() = category == CELEBRATION

    companion object {
        const val CELEBRATION = "celebration"
    }
}

@Serializable
data class VerbaHomePerson(
    @SerialName("conversation_ulid") val conversationUlid: String,
    @SerialName("user_id") val userId: Long,
    val name: String = "",
    val avatar: VerbaAvatar? = null,
)

@Serializable
data class VerbaHome(
    val stories: List<VerbaStory> = emptyList(),
    val people: List<VerbaHomePerson> = emptyList(),
    val starred: List<VerbaHomePerson> = emptyList(),
) {
    val highlights: List<VerbaStory> get() = stories.filterNot { it.isCelebration }
    val celebrations: List<VerbaStory> get() = stories.filter { it.isCelebration }
    val categories: List<String> get() = highlights.map { it.category }.distinct()
    val starredAndRecent: List<VerbaHomePerson> get() = (starred + people).distinctBy { it.userId }
}

@Serializable
data class VerbaCreatedChannel(val id: Long, val url: String? = null, val warning: String? = null)

sealed interface VerbaLinkTarget {
    data class Chat(val ulid: String, val messageId: Long? = null) : VerbaLinkTarget
    data class Slack(val channelId: Long, val ts: String? = null, val threadTs: String? = null, val replyTs: String? = null) : VerbaLinkTarget
    data class CallSummary(val callUlid: String) : VerbaLinkTarget
    data class Meeting(val code: String) : VerbaLinkTarget
}

data class VerbaTextLink(val start: Int, val end: Int, val url: String)

object VerbaLinks {
    private val chat = Regex("/vx/(?:ops/|groups/)?c/([0-9A-Za-z]{26})")
    private val slack = Regex("/vx/(?:groups/slack|d/slack|slack)/(\\d+)")
    private val message = Regex("[?&]message=(\\d+)")
    private val around = Regex("[?&]around=(\\d+\\.\\d+)")
    private val thread = Regex("[?&]thread=(\\d+\\.\\d+)")
    private val reply = Regex("[?&]reply=(\\d+\\.\\d+)")
    private val summary = Regex("[?&]summary=([0-9A-Za-z]{26})")
    private val meeting = Regex("^https?://[^/?#]+/meet/([A-Za-z0-9]{24})(?:[/?#]|$)", RegexOption.IGNORE_CASE)
    private val pastedMeeting = Regex("/meet/([A-Za-z0-9]{24})(?![A-Za-z0-9])", RegexOption.IGNORE_CASE)
    private val meetingCode = Regex("[A-Za-z0-9]{24}")
    private val textUrl = Regex("""https?://[^\s<>"'`|]+""", RegexOption.IGNORE_CASE)
    private val trailing = Regex("""[.,;:!?)\]}>*_~]+$""")

    fun linksIn(text: String): List<VerbaTextLink> =
        textUrl.findAll(text).map { match ->
            val url = match.value.replace(trailing, "")
            VerbaTextLink(start = match.range.first, end = match.range.first + url.length, url = url)
        }.filter { it.end > it.start }.toList()

    fun meetingCodeIn(pasted: String): String? =
        pastedMeeting.find(pasted)?.groupValues?.get(1) ?: pasted.trim().takeIf(meetingCode::matches)

    fun targetOf(url: String?): VerbaLinkTarget? {
        url ?: return null
        meeting.find(url)?.let { return VerbaLinkTarget.Meeting(it.groupValues[1]) }
        summary.find(url)?.let { return VerbaLinkTarget.CallSummary(it.groupValues[1]) }
        chat.find(url)?.let { match ->
            return VerbaLinkTarget.Chat(ulid = match.groupValues[1], messageId = message.find(url)?.groupValues?.get(1)?.toLongOrNull())
        }
        slack.find(url)?.let { match ->
            return VerbaLinkTarget.Slack(channelId = match.groupValues[1].toLong(), ts = around.valueIn(url), threadTs = thread.valueIn(url), replyTs = reply.valueIn(url))
        }
        return null
    }

    private fun Regex.valueIn(url: String): String? = find(url)?.groupValues?.get(1)
}

suspend fun VerbaClient.home(): GoodsOutResult<VerbaHome> = getAs("home")

suspend fun VerbaClient.createPublicDesk(name: String, description: String?): GoodsOutResult<VerbaCreatedChannel> =
    postAs("slack-channels", buildJsonObject {
        put("name", name)
        description?.takeIf { it.isNotBlank() }?.let { put("description", it) }
    })

fun celebratedPerson(story: VerbaStory, people: List<Pair<Long, String>>): Long? {
    val text = listOfNotNull(story.headline, story.blurb).joinToString(" ")
    return people.firstOrNull { (_, name) -> name.isNotBlank() && text.contains(name, ignoreCase = true) }?.first
        ?: people.firstOrNull { (_, name) -> name.isNotBlank() && text.contains(name.substringBefore(' '), ignoreCase = true) && name.substringBefore(' ').length > 2 }?.first
}

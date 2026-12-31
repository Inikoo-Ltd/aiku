package io.aiku.droid.ui.verba

import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import java.time.LocalDate

@Serializable
data class VerbaMessageHit(
    @SerialName("message_id") val messageId: Long,
    @SerialName("conversation_ulid") val conversationUlid: String? = null,
    val where: String = "",
    @SerialName("is_ops") val isOps: Boolean = false,
    @SerialName("is_direct") val isDirect: Boolean = false,
    @SerialName("user_id") val userId: Long? = null,
    val author: String? = null,
    @SerialName("sent_at") val sentAt: String? = null,
    val text: String = "",
)

@Serializable
data class VerbaMessageHits(
    val items: List<VerbaMessageHit> = emptyList(),
    @SerialName("has_more") val hasMore: Boolean = false,
)

@Serializable
data class VerbaSlackPerson(
    @SerialName("slack_id") val slackId: String,
    val name: String = "",
    @SerialName("user_id") val userId: Long? = null,
)

suspend fun VerbaClient.searchMessages(parameters: List<Pair<String, String>>): GoodsOutResult<VerbaMessageHits> = getAs("search", parameters)

suspend fun VerbaClient.searchConversation(ulid: String, words: String): GoodsOutResult<VerbaMessageHits> = getAs("conversations/$ulid/search", listOf("q" to words))

suspend fun VerbaClient.searchSlack(parameters: List<Pair<String, String>>): GoodsOutResult<VerbaSearchPage> = getAs("slack-search", parameters)

suspend fun VerbaClient.slackPeople(): GoodsOutResult<List<VerbaSlackPerson>> = getAs("slack-search/people")

sealed interface VerbaSearchPlace {
    val title: String

    data class Chat(val ulid: String, override val title: String) : VerbaSearchPlace

    data class Desk(val channelId: Long, override val title: String) : VerbaSearchPlace
}

data class VerbaSearchPerson(val userId: Long, val name: String, val isMe: Boolean = false)

data class VerbaSearchFilter(
    val place: VerbaSearchPlace? = null,
    val person: VerbaSearchPerson? = null,
    val after: LocalDate? = null,
    val before: LocalDate? = null,
    val hasFile: Boolean = false,
    val mentions: VerbaSearchPerson? = null,
    val hasLink: Boolean = false,
) {
    val isFromMe: Boolean get() = person?.isMe == true

    val mentionsMe: Boolean get() = mentions?.isMe == true

    val searchesVerbaOnly: Boolean get() = isFromMe || mentions != null || hasLink

    val hasAnyChoice: Boolean get() = place != null || narrowsBeyondPlace

    val narrowsBeyondPlace: Boolean get() = person != null || after != null || before != null || hasFile || mentions != null || hasLink
}

data class VerbaSearchPlan(
    val verbaParameters: List<Pair<String, String>>? = null,
    val inChatUlid: String? = null,
    val slackParameters: List<Pair<String, String>>? = null,
) {
    val isEmpty: Boolean get() = verbaParameters == null && inChatUlid == null && slackParameters == null
}

object VerbaSearchRules {
    const val MIN_WORDS = 3

    fun isTooShort(words: String): Boolean = words.isNotEmpty() && words.length < MIN_WORDS

    fun plan(query: String, filter: VerbaSearchFilter, personSlackId: String?): VerbaSearchPlan {
        val words = query.trim()
        if (isTooShort(words) || (words.isEmpty() && !filter.hasAnyChoice)) {
            return VerbaSearchPlan()
        }
        val hasWords = words.isNotEmpty()
        val chat = filter.place as? VerbaSearchPlace.Chat
        val desk = filter.place as? VerbaSearchPlace.Desk
        val inChatUlid = chat?.ulid?.takeIf { hasWords && !filter.narrowsBeyondPlace }
        val searchesVerba = inChatUlid == null && desk == null
        val searchesSlack = hasWords && chat == null && !filter.searchesVerbaOnly && (filter.person == null || personSlackId != null)
        return VerbaSearchPlan(
            verbaParameters = if (searchesVerba) verbaParameters(words, filter) else null,
            inChatUlid = inChatUlid,
            slackParameters = if (searchesSlack) slackParameters(words, filter, personSlackId) else null,
        )
    }

    fun verbaParameters(words: String, filter: VerbaSearchFilter): List<Pair<String, String>> = buildList {
        if (words.isNotEmpty()) {
            add("q" to words)
        }
        filter.person?.let { add("from" to it.userId.toString()) }
        filter.mentions?.let { add("mentions" to it.userId.toString()) }
        (filter.place as? VerbaSearchPlace.Chat)?.let { add("conversation" to it.ulid) }
        filter.after?.let { add("after" to it.toString()) }
        filter.before?.let { add("before" to it.toString()) }
        if (filter.hasFile) {
            add("has_file" to "1")
        }
        if (filter.hasLink) {
            add("has_link" to "1")
        }
    }

    fun slackParameters(words: String, filter: VerbaSearchFilter, personSlackId: String?, cursor: String? = null): List<Pair<String, String>> = buildList {
        add("q" to words)
        (filter.place as? VerbaSearchPlace.Desk)?.let { add("channel" to it.channelId.toString()) }
        personSlackId?.let { add("person" to it) }
        filter.after?.let { add("from" to it.toString()) }
        filter.before?.let { add("to" to it.toString()) }
        if (filter.hasFile) {
            add("has_file" to "1")
        }
        cursor?.let { add("cursor" to it) }
    }

    fun filterFor(route: VerbaSearchRoute): VerbaSearchFilter {
        val title = route.title.orEmpty()
        return when {
            route.conversationUlid != null -> VerbaSearchFilter(place = VerbaSearchPlace.Chat(ulid = route.conversationUlid, title = title))
            route.slackChannelId != null -> VerbaSearchFilter(place = VerbaSearchPlace.Desk(channelId = route.slackChannelId, title = title))
            else -> VerbaSearchFilter()
        }
    }

    fun placed(hits: List<VerbaMessageHit>, place: VerbaSearchPlace?): List<VerbaMessageHit> {
        val chat = place as? VerbaSearchPlace.Chat ?: return hits
        return hits.map { hit -> if (hit.conversationUlid == null) hit.copy(conversationUlid = chat.ulid, where = chat.title) else hit }
    }

    fun slackIdsByUserId(people: List<VerbaSlackPerson>): Map<Long, String> =
        people.mapNotNull { person -> person.userId?.let { it to person.slackId } }.distinctBy { it.first }.toMap()

    fun wordRanges(text: String, query: String): List<IntRange> =
        query.split(Regex("\\s+")).filter { it.length >= 2 }.distinct().flatMap { word ->
            generateSequence(text.indexOf(word, ignoreCase = true).takeIf { it >= 0 }) { start ->
                text.indexOf(word, startIndex = start + word.length, ignoreCase = true).takeIf { it >= 0 }
            }.map { start -> start until start + word.length }.toList()
        }.sortedBy { it.first }

    fun merged(verbaHits: List<VerbaMessageHit>, deskHits: List<VerbaSearchHit>): List<VerbaFoundMessage> =
        (verbaHits.map { VerbaFoundMessage.InVerba(it) } + deskHits.map { VerbaFoundMessage.InDesk(it) })
            .sortedByDescending { VerbaTime.instantOf(it.sentAt)?.toEpochMilli() ?: Long.MIN_VALUE }

    fun titleOf(hit: VerbaMessageHit, hub: VerbaHubState): String {
        val conversation = hub.conversations.firstOrNull { it.ulid == hit.conversationUlid } ?: return if (hit.isDirect) hub.nameOf(null, hit.where) else hit.where
        val others = conversation.participants.filter { it.id != hub.myId }.map { hub.nameOf(it.id, it.name) }
        return when {
            conversation.isDirect && !conversation.isOps && others.isNotEmpty() -> others.first()
            conversation.isUnnamedGroup -> VerbaPeopleRules.groupTitle(others)
            else -> hit.where
        }
    }

    fun placeOf(hit: VerbaMessageHit, myId: Long): VerbaHitPlace = when {
        hit.isOps -> VerbaHitPlace.Named(hit.where)
        hit.isDirect && hit.userId == myId -> VerbaHitPlace.VerbsWith(hit.where)
        hit.isDirect -> VerbaHitPlace.VerbsWithYou
        else -> VerbaHitPlace.Named(hit.where)
    }
}

sealed interface VerbaHitPlace {
    data class Named(val title: String) : VerbaHitPlace

    data class VerbsWith(val name: String) : VerbaHitPlace

    data object VerbsWithYou : VerbaHitPlace
}

sealed interface VerbaFoundMessage {
    val key: String
    val sentAt: String?

    data class InVerba(val hit: VerbaMessageHit) : VerbaFoundMessage {
        override val key: String get() = "verba-${hit.messageId}"
        override val sentAt: String? get() = hit.sentAt
    }

    data class InDesk(val hit: VerbaSearchHit) : VerbaFoundMessage {
        override val key: String get() = "desk-${hit.id}"
        override val sentAt: String? get() = hit.sentAt
    }
}

object VerbaChatFocus {
    fun needsOlder(focusMessageId: Long, oldestLoadedId: Long?, hasOlder: Boolean): Boolean =
        hasOlder && oldestLoadedId != null && oldestLoadedId > focusMessageId
}

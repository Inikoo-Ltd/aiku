package io.aiku.droid.data.cache

import io.aiku.droid.data.api.VerbaAvatar
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.api.VerbaSlackMessage
import kotlinx.serialization.KSerializer
import kotlinx.serialization.Serializable

class VerbaSavedPlace<T>(val key: String, val serializer: KSerializer<T>, val orderOf: (T) -> Long?)

object VerbaSavedPlaces {
    private const val DESK_PREFIX = "slack:"
    private const val FRACTION_DIGITS = 6

    fun conversation(ulid: String): VerbaSavedPlace<VerbaMessage> =
        VerbaSavedPlace(ulid, VerbaMessage.serializer()) { message -> message.id.takeIf { it > 0L } }

    fun desk(channelId: Long): VerbaSavedPlace<VerbaSlackMessage> =
        VerbaSavedPlace(DESK_PREFIX + channelId, VerbaSlackMessage.serializer()) { message -> slackOrderOf(message.ts) }

    fun channelIdOf(key: String): Long? = if (key.startsWith(DESK_PREFIX)) key.removePrefix(DESK_PREFIX).toLongOrNull() else null

    fun slackOrderOf(ts: String): Long? = if (ts.isBlank()) null else (ts.substringBefore('.') + ts.substringAfter('.', "").take(FRACTION_DIGITS).padEnd(FRACTION_DIGITS, '0')).toLongOrNull()
}

@Serializable
data class VerbaSavedLists(
    val settings: VerbaSettings? = null,
    val conversations: List<VerbaConversation> = emptyList(),
    val avatars: Map<String, VerbaAvatar?> = emptyMap(),
    val desks: VerbaSlackDesks = VerbaSlackDesks(),
    val coworkers: List<VerbaCoworker> = emptyList(),
)

interface VerbaSavedChats {
    suspend fun <T> read(place: VerbaSavedPlace<T>): List<T>

    fun <T> keep(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean)

    fun <T> keepSoon(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean)

    fun <T> arrived(place: VerbaSavedPlace<T>, message: T)

    fun removeMessage(ulid: String, messageId: Long)

    fun removeSlackMessage(channelId: Long, ts: String)

    fun changesOf(key: String): Int

    fun isFollowing(key: String): Boolean

    fun stopFollowing(key: String)

    fun stopFollowingAll()

    fun markOpened(key: String)

    fun forget(key: String)

    fun forgetUnlisted(conversations: List<VerbaConversation>)

    fun forgetUnlisted(desks: VerbaSlackDesks)

    suspend fun readLists(): VerbaSavedLists?

    fun keepLists(lists: VerbaSavedLists)
}

object NoVerbaSavedChats : VerbaSavedChats {
    override suspend fun <T> read(place: VerbaSavedPlace<T>): List<T> = emptyList()
    override fun <T> keep(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean) = Unit
    override fun <T> keepSoon(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean) = Unit
    override fun <T> arrived(place: VerbaSavedPlace<T>, message: T) = Unit
    override fun removeMessage(ulid: String, messageId: Long) = Unit
    override fun removeSlackMessage(channelId: Long, ts: String) = Unit
    override fun changesOf(key: String): Int = 0
    override fun isFollowing(key: String): Boolean = false
    override fun stopFollowing(key: String) = Unit
    override fun stopFollowingAll() = Unit
    override fun markOpened(key: String) = Unit
    override fun forget(key: String) = Unit
    override fun forgetUnlisted(conversations: List<VerbaConversation>) = Unit
    override fun forgetUnlisted(desks: VerbaSlackDesks) = Unit
    override suspend fun readLists(): VerbaSavedLists? = null
    override fun keepLists(lists: VerbaSavedLists) = Unit
}

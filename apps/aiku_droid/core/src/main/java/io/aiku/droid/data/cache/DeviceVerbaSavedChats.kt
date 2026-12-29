package io.aiku.droid.data.cache

import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.api.VerbaSlackDesks
import io.aiku.droid.data.session.SealedKeyCipher
import io.aiku.droid.data.session.SessionRepository
import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import kotlinx.serialization.KSerializer
import java.time.Duration
import java.time.Instant
import java.time.LocalDateTime
import java.time.OffsetDateTime
import java.time.ZoneId
import java.util.concurrent.ConcurrentHashMap

class DeviceVerbaSavedChats(
    private val store: VerbaMessageStore,
    private val cipher: SealedKeyCipher,
    private val sessions: SessionRepository,
    private val scope: CoroutineScope,
    private val clock: () -> Instant = Instant::now,
    private val ioDispatcher: CoroutineDispatcher = Dispatchers.IO,
) : VerbaSavedChats {

    private val turns = Mutex()
    private val waitingWrites = mutableMapOf<String, Job>()
    private val followedFrom = ConcurrentHashMap<String, Long>()
    private val changes = ConcurrentHashMap<String, Int>()

    @Volatile
    private var lastCleanUp: Instant? = null

    fun start() {
        scope.launch {
            sessions.session.map { it?.userId }.distinctUntilChanged().collect { userId ->
                waitingWrites.values.forEach(Job::cancel)
                waitingWrites.clear()
                followedFrom.clear()
                turns.withLock {
                    withContext(ioDispatcher) {
                        if (userId == null) {
                            runCatching { store.erase() }
                            runCatching { cipher.forgetKey() }
                        } else {
                            runCatching { store.deleteOtherUsers(userId) }
                        }
                    }
                }
            }
        }
    }

    override suspend fun <T> read(place: VerbaSavedPlace<T>): List<T> = inTurn(emptyList()) { userId ->
        cleanUpIfDue()
        val rows = store.newest(userId, place.key, KEPT_PER_CHAT)
        val messages = rows.mapNotNull { opened(it.sealed, place.serializer) }
        if (messages.size < rows.size) {
            store.forgetChat(userId, place.key)
            followedFrom.remove(place.key)
            emptyList()
        } else {
            messages
        }
    }

    override fun <T> keep(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean) {
        waitingWrites.remove(place.key)?.cancel()
        scope.launch { write(place, messages, isWholeChat) }
    }

    override fun <T> keepSoon(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean) {
        waitingWrites[place.key]?.cancel()
        waitingWrites[place.key] = scope.launch {
            delay(KEEP_AFTER_MILLIS)
            write(place, messages, isWholeChat)
        }
    }

    private suspend fun <T> write(place: VerbaSavedPlace<T>, messages: List<T>, isWholeChat: Boolean) = inTurn(Unit) { userId ->
        val ordered = messages.mapNotNull { message -> place.orderOf(message)?.let { it to message } }.sortedBy { it.first }
        val oldest = ordered.firstOrNull()?.first
        when {
            oldest != null -> {
                val joinsStored = !isWholeChat && store.holds(userId, place.key, oldest)
                val rows = ordered.takeLast(KEPT_PER_CHAT).map { (order, message) -> StoredVerbaMessage(order, sealed(message, place.serializer)) }
                store.write(userId, place.key, if (joinsStored) oldest..Long.MAX_VALUE else EVERYTHING, rows, clock().toEpochMilli(), KEPT_PER_CHAT)
                followedFrom[place.key] = oldest
            }
            isWholeChat -> {
                store.forgetChat(userId, place.key)
                followedFrom[place.key] = 0L
            }
        }
    }

    override fun <T> arrived(place: VerbaSavedPlace<T>, message: T) {
        val order = place.orderOf(message) ?: return
        noteChange(place.key)
        inBackground { userId ->
            val isFollowed = followedFrom[place.key]?.let { order >= it } == true
            if (isFollowed || store.holds(userId, place.key, order)) {
                store.write(userId, place.key, order..order, listOf(StoredVerbaMessage(order, sealed(message, place.serializer))), clock().toEpochMilli(), KEPT_PER_CHAT)
            }
        }
    }

    override fun removeMessage(ulid: String, messageId: Long) {
        val place = VerbaSavedPlaces.conversation(ulid)
        noteChange(ulid)
        inBackground { userId ->
            val quoting = store.newest(userId, ulid, KEPT_PER_CHAT)
                .mapNotNull { opened(it.sealed, place.serializer) }
                .filter { it.replyTo?.id == messageId && it.id != messageId }
                .map { StoredVerbaMessage(it.id, sealed(it.copy(replyTo = null), place.serializer)) }
            store.write(userId, ulid, messageId..messageId, quoting, clock().toEpochMilli(), KEPT_PER_CHAT)
        }
    }

    override fun removeSlackMessage(channelId: Long, ts: String) {
        val key = VerbaSavedPlaces.desk(channelId).key
        val order = VerbaSavedPlaces.slackOrderOf(ts) ?: return
        noteChange(key)
        inBackground { userId -> store.write(userId, key, order..order, emptyList(), clock().toEpochMilli(), KEPT_PER_CHAT) }
    }

    override fun changesOf(key: String): Int = changes[key] ?: 0

    override fun isFollowing(key: String): Boolean = followedFrom.containsKey(key)

    override fun stopFollowing(key: String) {
        followedFrom.remove(key)
    }

    override fun stopFollowingAll() = followedFrom.clear()

    override fun markOpened(key: String) = inBackground { userId -> store.markOpened(userId, key, clock().toEpochMilli()) }

    override fun forget(key: String) {
        waitingWrites.remove(key)?.cancel()
        noteChange(key)
        inBackground { userId ->
            followedFrom.remove(key)
            store.forgetChat(userId, key)
        }
    }

    override fun forgetUnlisted(conversations: List<VerbaConversation>) {
        val left = conversations.filter { it.myLeftAt != null }.map { it.ulid }.toSet()
        val mine = conversations.map { it.ulid }.toSet() - left
        val reachesBackTo = if (conversations.size >= LISTED_CHATS_LIMIT) conversations.mapNotNull { instantOf(it.lastMessageAt) }.minOrNull() else null
        inBackground { userId ->
            store.chats(userId)
                .filter { chat -> VerbaSavedPlaces.channelIdOf(chat) == null && chat !in mine }
                .filter { chat -> chat in left || reachesBackTo == null || isNewerThan(userId, chat, reachesBackTo) }
                .forEach { chat -> dropStored(userId, chat) }
        }
    }

    override fun forgetUnlisted(desks: VerbaSlackDesks) {
        val readable = (desks.channels + desks.privateChannels + desks.directChannels).map { it.id }.toSet()
        inBackground { userId ->
            store.chats(userId)
                .filter { chat -> VerbaSavedPlaces.channelIdOf(chat)?.let { it !in readable } == true }
                .forEach { chat -> dropStored(userId, chat) }
        }
    }

    override suspend fun readLists(): VerbaSavedLists? = inTurn(null) { userId ->
        store.list(userId, LISTS)?.let { opened(it, VerbaSavedLists.serializer()) }
    }

    override fun keepLists(lists: VerbaSavedLists) = inBackground { userId -> store.saveList(userId, LISTS, sealed(lists, VerbaSavedLists.serializer())) }

    private fun dropStored(userId: Long, chat: String) {
        followedFrom.remove(chat)
        store.forgetChat(userId, chat)
    }

    private fun isNewerThan(userId: Long, chat: String, moment: Instant): Boolean {
        val newest = store.newest(userId, chat, 1).firstOrNull() ?: return true
        val message = opened(newest.sealed, VerbaSavedPlaces.conversation(chat).serializer) ?: return true
        return instantOf(message.createdAt)?.let { it > moment } == true
    }

    private fun noteChange(key: String) {
        changes.merge(key, 1, Int::plus)
    }

    private fun inBackground(work: (userId: Long) -> Unit) {
        scope.launch { inTurn(Unit, work) }
    }

    private suspend fun <T> inTurn(otherwise: T, work: (userId: Long) -> T): T {
        val userId = sessions.session.value?.userId ?: return otherwise
        return turns.withLock {
            withContext(ioDispatcher) {
                if (sessions.session.value?.userId == userId) runCatching { work(userId) }.getOrDefault(otherwise) else otherwise
            }
        }
    }

    private fun cleanUpIfDue() {
        val now = clock()
        val previous = lastCleanUp
        if (previous != null && now < previous + CLEAN_UP_INTERVAL) {
            return
        }
        lastCleanUp = now
        store.forgetOpenedBefore((now - KEEP_UNOPENED_FOR).toEpochMilli())
    }

    private fun <T> sealed(value: T, serializer: KSerializer<T>): ByteArray =
        cipher.encrypt(VerbaJson.json.encodeToString(serializer, value).toByteArray(Charsets.UTF_8))

    private fun <T> opened(sealed: ByteArray, serializer: KSerializer<T>): T? =
        runCatching { VerbaJson.json.decodeFromString(serializer, cipher.decrypt(sealed).toString(Charsets.UTF_8)) }.getOrNull()

    private fun instantOf(moment: String?): Instant? = moment?.let {
        runCatching { OffsetDateTime.parse(it).toInstant() }.getOrNull()
            ?: runCatching { LocalDateTime.parse(it.replace(' ', 'T')).atZone(ZoneId.systemDefault()).toInstant() }.getOrNull()
    }

    companion object {
        const val KEPT_PER_CHAT = 200
        const val LISTED_CHATS_LIMIT = 100
        const val KEEP_AFTER_MILLIS = 600L
        private const val LISTS = "hub"
        private val EVERYTHING = Long.MIN_VALUE..Long.MAX_VALUE
        private val KEEP_UNOPENED_FOR: Duration = Duration.ofDays(60)
        private val CLEAN_UP_INTERVAL: Duration = Duration.ofDays(1)
    }
}

package io.aiku.droid.data.cache

import io.aiku.droid.data.session.SealedKeyCipher
import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.ui.inventory.FakeSessions
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import java.time.Instant

class InMemoryVerbaMessageStore : VerbaMessageStore {
    val messages = sortedMapOf<Triple<Long, String, Long>, ByteArray>(compareBy({ it.first }, { it.second }, { it.third }))
    val openedAt = mutableMapOf<Pair<Long, String>, Long>()
    val lists = mutableMapOf<Pair<Long, String>, ByteArray>()
    var savedKey: ByteArray? = null

    fun ordersOf(chat: String, userId: Long = SIGNED_IN_USER): List<Long> = messages.keys.filter { it.first == userId && it.second == chat }.map { it.third }

    override fun newest(userId: Long, chat: String, limit: Int): List<StoredVerbaMessage> =
        messages.entries.filter { it.key.first == userId && it.key.second == chat }.takeLast(limit).map { StoredVerbaMessage(it.key.third, it.value) }

    override fun holds(userId: Long, chat: String, order: Long): Boolean = Triple(userId, chat, order) in messages

    override fun write(userId: Long, chat: String, forgets: LongRange, rows: List<StoredVerbaMessage>, writtenAt: Long, kept: Int) {
        messages.keys.removeAll { it.first == userId && it.second == chat && it.third in forgets }
        rows.forEach { messages[Triple(userId, chat, it.order)] = it.sealed }
        ordersOf(chat, userId).dropLast(kept).forEach { messages.remove(Triple(userId, chat, it)) }
        openedAt.putIfAbsent(userId to chat, writtenAt)
    }

    override fun chats(userId: Long): List<String> = messages.keys.filter { it.first == userId }.map { it.second }.distinct()

    override fun markOpened(userId: Long, chat: String, openedAt: Long) {
        this.openedAt[userId to chat] = openedAt
    }

    override fun forgetChat(userId: Long, chat: String) {
        messages.keys.removeAll { it.first == userId && it.second == chat }
        openedAt.remove(userId to chat)
    }

    override fun forgetOpenedBefore(openedAt: Long) {
        this.openedAt.filterValues { it < openedAt }.keys.toList().forEach { (userId, chat) -> forgetChat(userId, chat) }
    }

    override fun list(userId: Long, name: String): ByteArray? = lists[userId to name]

    override fun saveList(userId: Long, name: String, sealed: ByteArray) {
        lists[userId to name] = sealed
    }

    override fun sealedKey(): ByteArray? = savedKey

    override fun saveSealedKey(sealed: ByteArray) {
        savedKey = sealed
    }

    override fun deleteOtherUsers(userId: Long) {
        messages.keys.removeAll { it.first != userId }
        openedAt.keys.removeAll { it.first != userId }
        lists.keys.removeAll { it.first != userId }
    }

    override fun erase() {
        messages.clear()
        openedAt.clear()
        lists.clear()
        savedKey = null
    }
}

fun testSavedChats(
    store: InMemoryVerbaMessageStore,
    scope: CoroutineScope,
    sessions: SessionRepository = FakeSessions(),
    clock: () -> Instant = TestClock(),
    onKeyDeleted: () -> Unit = {},
): DeviceVerbaSavedChats = DeviceVerbaSavedChats(
    store = store,
    cipher = SealedKeyCipher(XorCipher(), store::sealedKey, store::saveSealedKey, onKeyDeleted),
    sessions = sessions,
    scope = scope,
    clock = clock,
    ioDispatcher = Dispatchers.Unconfined,
)

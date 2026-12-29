package io.aiku.droid.data.cache

class StoredVerbaMessage(val order: Long, val sealed: ByteArray)

interface VerbaMessageStore {
    fun newest(userId: Long, chat: String, limit: Int): List<StoredVerbaMessage>

    fun holds(userId: Long, chat: String, order: Long): Boolean

    fun write(userId: Long, chat: String, forgets: LongRange, rows: List<StoredVerbaMessage>, writtenAt: Long, kept: Int)

    fun chats(userId: Long): List<String>

    fun markOpened(userId: Long, chat: String, openedAt: Long)

    fun forgetChat(userId: Long, chat: String)

    fun forgetOpenedBefore(openedAt: Long)

    fun list(userId: Long, name: String): ByteArray?

    fun saveList(userId: Long, name: String, sealed: ByteArray)

    fun sealedKey(): ByteArray?

    fun saveSealedKey(sealed: ByteArray)

    fun deleteOtherUsers(userId: Long)

    fun erase()
}

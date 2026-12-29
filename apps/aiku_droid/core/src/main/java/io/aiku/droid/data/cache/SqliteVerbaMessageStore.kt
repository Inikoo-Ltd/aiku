package io.aiku.droid.data.cache

import android.content.ContentValues
import android.content.Context
import android.database.SQLException
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper

class SqliteVerbaMessageStore(private val context: Context) :
    SQLiteOpenHelper(context, DATABASE_NAME, null, DATABASE_VERSION),
    VerbaMessageStore {

    override fun onCreate(db: SQLiteDatabase) {
        TABLES.forEach(db::execSQL)
    }

    override fun onUpgrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) = onCreate(db)

    override fun onDowngrade(db: SQLiteDatabase, oldVersion: Int, newVersion: Int) = Unit

    override fun newest(userId: Long, chat: String, limit: Int): List<StoredVerbaMessage> = guarded {
        readableDatabase.query(MESSAGES, arrayOf(POSITION, SEALED), CHAT_SELECTION, chatArgs(userId, chat), null, null, "$POSITION DESC", limit.toString()).use { cursor ->
            buildList {
                while (cursor.moveToNext()) {
                    add(StoredVerbaMessage(order = cursor.getLong(0), sealed = cursor.getBlob(1)))
                }
            }.asReversed()
        }
    }.orEmpty()

    override fun holds(userId: Long, chat: String, order: Long): Boolean = guarded {
        readableDatabase.query(MESSAGES, arrayOf(POSITION), "$CHAT_SELECTION AND $POSITION = ?", chatArgs(userId, chat) + order.toString(), null, null, null).use { it.moveToFirst() }
    } ?: false

    override fun write(userId: Long, chat: String, forgets: LongRange, rows: List<StoredVerbaMessage>, writtenAt: Long, kept: Int) {
        guarded {
            inTransaction { database ->
                database.delete(MESSAGES, "$CHAT_SELECTION AND $POSITION BETWEEN ? AND ?", chatArgs(userId, chat) + forgets.first.toString() + forgets.last.toString())
                rows.forEach { row ->
                    val values = ContentValues().apply {
                        put(USER_ID, userId)
                        put(CHAT, chat)
                        put(POSITION, row.order)
                        put(SEALED, row.sealed)
                    }
                    database.insertWithOnConflict(MESSAGES, null, values, SQLiteDatabase.CONFLICT_REPLACE)
                }
                database.execSQL(
                    "DELETE FROM $MESSAGES WHERE $CHAT_SELECTION AND $POSITION NOT IN " +
                        "(SELECT $POSITION FROM $MESSAGES WHERE $CHAT_SELECTION ORDER BY $POSITION DESC LIMIT $kept)",
                    arrayOf<Any>(userId, chat, userId, chat),
                )
                database.insertWithOnConflict(CHATS, null, openedValues(userId, chat, writtenAt), SQLiteDatabase.CONFLICT_IGNORE)
            }
        }
    }

    override fun chats(userId: Long): List<String> = guarded {
        readableDatabase.query(true, MESSAGES, arrayOf(CHAT), "$USER_ID = ?", arrayOf(userId.toString()), null, null, null, null).use { cursor ->
            buildList {
                while (cursor.moveToNext()) {
                    add(cursor.getString(0))
                }
            }
        }
    }.orEmpty()

    override fun markOpened(userId: Long, chat: String, openedAt: Long) {
        guarded { writableDatabase.insertWithOnConflict(CHATS, null, openedValues(userId, chat, openedAt), SQLiteDatabase.CONFLICT_REPLACE) }
    }

    override fun forgetChat(userId: Long, chat: String) {
        guarded {
            inTransaction { database ->
                database.delete(MESSAGES, CHAT_SELECTION, chatArgs(userId, chat))
                database.delete(CHATS, CHAT_SELECTION, chatArgs(userId, chat))
            }
        }
    }

    override fun forgetOpenedBefore(openedAt: Long) {
        guarded {
            inTransaction { database ->
                database.delete(CHATS, "$OPENED_AT < ?", arrayOf(openedAt.toString()))
                database.execSQL(
                    "DELETE FROM $MESSAGES WHERE NOT EXISTS " +
                        "(SELECT 1 FROM $CHATS WHERE $CHATS.$USER_ID = $MESSAGES.$USER_ID AND $CHATS.$CHAT = $MESSAGES.$CHAT)",
                )
            }
        }
    }

    override fun list(userId: Long, name: String): ByteArray? = guarded {
        readableDatabase.query(LISTS, arrayOf(SEALED), "$USER_ID = ? AND $NAME = ?", arrayOf(userId.toString(), name), null, null, null).use { cursor ->
            if (cursor.moveToFirst()) cursor.getBlob(0) else null
        }
    }

    override fun saveList(userId: Long, name: String, sealed: ByteArray) {
        guarded {
            val values = ContentValues().apply {
                put(USER_ID, userId)
                put(NAME, name)
                put(SEALED, sealed)
            }
            writableDatabase.insertWithOnConflict(LISTS, null, values, SQLiteDatabase.CONFLICT_REPLACE)
        }
    }

    override fun sealedKey(): ByteArray? = readableDatabase.query(KEYS, arrayOf(SEALED), null, null, null, null, null).use { cursor ->
        if (cursor.moveToFirst()) cursor.getBlob(0) else null
    }

    override fun saveSealedKey(sealed: ByteArray) {
        val values = ContentValues().apply {
            put(KEY_ID, ONLY_KEY)
            put(SEALED, sealed)
        }
        writableDatabase.insertWithOnConflict(KEYS, null, values, SQLiteDatabase.CONFLICT_REPLACE)
    }

    override fun deleteOtherUsers(userId: Long) {
        guarded {
            inTransaction { database ->
                listOf(MESSAGES, CHATS, LISTS).forEach { table -> database.delete(table, "$USER_ID != ?", arrayOf(userId.toString())) }
            }
        }
    }

    override fun erase() {
        close()
        context.deleteDatabase(DATABASE_NAME)
    }

    private inline fun inTransaction(work: (SQLiteDatabase) -> Unit) {
        val database = writableDatabase
        database.beginTransaction()
        try {
            work(database)
            database.setTransactionSuccessful()
        } finally {
            database.endTransaction()
        }
    }

    private inline fun <T> guarded(block: () -> T): T? = try {
        block()
    } catch (exception: SQLException) {
        null
    }

    private fun chatArgs(userId: Long, chat: String): Array<String> = arrayOf(userId.toString(), chat)

    private fun openedValues(userId: Long, chat: String, openedAt: Long): ContentValues = ContentValues().apply {
        put(USER_ID, userId)
        put(CHAT, chat)
        put(OPENED_AT, openedAt)
    }

    private companion object {
        const val DATABASE_NAME = "aiku_verba_messages.db"
        const val DATABASE_VERSION = 1
        const val MESSAGES = "messages"
        const val CHATS = "chats"
        const val LISTS = "lists"
        const val KEYS = "keys"
        const val USER_ID = "user_id"
        const val CHAT = "chat"
        const val POSITION = "position"
        const val SEALED = "sealed"
        const val OPENED_AT = "opened_at"
        const val NAME = "name"
        const val KEY_ID = "id"
        const val ONLY_KEY = 1
        const val CHAT_SELECTION = "$USER_ID = ? AND $CHAT = ?"

        val TABLES = listOf(
            "CREATE TABLE IF NOT EXISTS $MESSAGES ($USER_ID INTEGER NOT NULL, $CHAT TEXT NOT NULL, $POSITION INTEGER NOT NULL, $SEALED BLOB NOT NULL, " +
                "PRIMARY KEY ($USER_ID, $CHAT, $POSITION))",
            "CREATE TABLE IF NOT EXISTS $CHATS ($USER_ID INTEGER NOT NULL, $CHAT TEXT NOT NULL, $OPENED_AT INTEGER NOT NULL, PRIMARY KEY ($USER_ID, $CHAT))",
            "CREATE TABLE IF NOT EXISTS $LISTS ($USER_ID INTEGER NOT NULL, $NAME TEXT NOT NULL, $SEALED BLOB NOT NULL, PRIMARY KEY ($USER_ID, $NAME))",
            "CREATE TABLE IF NOT EXISTS $KEYS ($KEY_ID INTEGER PRIMARY KEY, $SEALED BLOB NOT NULL)",
        )
    }
}

package io.aiku.droid.data.session

import android.content.SharedPreferences
import androidx.core.content.edit
import io.aiku.droid.data.api.VerbaSlackMentionable
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import java.util.Base64

@Serializable
data class SavedVerbaDraft(val text: String, val mentioned: List<VerbaSlackMentionable> = emptyList())

interface VerbaDraftStore {
    fun read(userId: Long): Map<String, SavedVerbaDraft>

    fun save(userId: Long, drafts: Map<String, SavedVerbaDraft>)

    fun clear()
}

@Serializable
private data class StoredVerbaDrafts(
    val userId: Long,
    val drafts: Map<String, SavedVerbaDraft> = emptyMap(),
)

class DeviceVerbaDraftStore(
    private val preferences: SharedPreferences,
    private val cipher: ByteCipher,
) : VerbaDraftStore {

    private val json = Json { ignoreUnknownKeys = true }

    override fun read(userId: Long): Map<String, SavedVerbaDraft> {
        val encoded = preferences.getString(DRAFTS_KEY, null) ?: return emptyMap()

        val stored = runCatching {
            val decrypted = cipher.decrypt(Base64.getDecoder().decode(encoded))
            json.decodeFromString<StoredVerbaDrafts>(decrypted.toString(Charsets.UTF_8))
        }.getOrNull()

        if (stored == null || stored.userId != userId) {
            clear()
            return emptyMap()
        }
        return stored.drafts
    }

    override fun save(userId: Long, drafts: Map<String, SavedVerbaDraft>) {
        if (drafts.isEmpty()) {
            clear()
            return
        }
        val plain = json.encodeToString(StoredVerbaDrafts(userId, drafts)).toByteArray(Charsets.UTF_8)
        val encrypted = runCatching { cipher.encrypt(plain) }.getOrElse {
            clear()
            return
        }
        preferences.edit { putString(DRAFTS_KEY, Base64.getEncoder().encodeToString(encrypted)) }
    }

    override fun clear() {
        preferences.edit { remove(DRAFTS_KEY) }
    }

    private companion object {
        const val DRAFTS_KEY = "verba_drafts"
    }
}

package io.aiku.droid.data.notes

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull
import java.nio.ByteBuffer
import java.security.MessageDigest
import java.security.SecureRandom
import java.text.Normalizer
import java.util.Base64
import java.util.UUID
import javax.crypto.Cipher
import javax.crypto.Mac
import javax.crypto.SecretKeyFactory
import javax.crypto.spec.GCMParameterSpec
import javax.crypto.spec.PBEKeySpec
import javax.crypto.spec.SecretKeySpec

@Serializable
data class LockedKey(
    @SerialName("key_id") val keyId: String,
    val revision: Int = 1,
    val format: Int,
    val iterations: Int,
    val salt: String,
    @SerialName("passphrase_nonce") val passphraseNonce: String,
    @SerialName("passphrase_wrapped_key") val passphraseWrappedKey: String,
    @SerialName("recovery_nonce") val recoveryNonce: String,
    @SerialName("recovery_wrapped_key") val recoveryWrappedKey: String,
)

data class PassphraseLock(val iterations: Int, val salt: String, val nonce: String, val wrappedKey: String)

sealed interface StoredNote {
    val id: String
    val version: Int
    val updatedAt: String?
}

@Serializable
data class PlainNote(
    override val id: String,
    override val version: Int,
    val content: String,
    @SerialName("updated_at") override val updatedAt: String? = null,
) : StoredNote

@Serializable
data class SealedNote(
    override val id: String,
    @SerialName("key_id") val keyId: String,
    override val version: Int,
    val nonce: String,
    val ciphertext: String,
    @SerialName("updated_at") override val updatedAt: String? = null,
) : StoredNote

class NewKey(val locked: LockedKey, val dataKey: ByteArray, val recoveryKey: String, val writeProof: String)

sealed interface NoteSecret {
    data class Passphrase(val value: String) : NoteSecret {
        override fun toString() = "Passphrase"
    }

    data class Recovery(val value: String) : NoteSecret {
        override fun toString() = "Recovery"
    }

    data object OnThisPhone : NoteSecret
}

class WrongSecret : Exception("The secret is not right.")

class UnsupportedKey : Exception("This key cannot be used.")

class UnreadableNote : Exception("This note cannot be opened.")

val JsonObject.noteTitle: String get() = (this["title"] as? JsonPrimitive)?.contentOrNull.orEmpty()

val JsonObject.noteText: String get() = (this["text"] as? JsonPrimitive)?.contentOrNull.orEmpty()

val JsonObject.isSecretNote: Boolean get() = (this["secret"] as? JsonPrimitive)?.booleanOrNull == true

fun JsonObject.edited(title: String = noteTitle, text: String = noteText, secret: Boolean = isSecretNote): JsonObject =
    JsonObject(this + mapOf("title" to JsonPrimitive(title), "text" to JsonPrimitive(text), "secret" to JsonPrimitive(secret)))

fun newNote(text: String = ""): JsonObject = JsonObject(emptyMap()).edited(title = "", text = text, secret = false)

object NoteCrypto {
    const val FORMAT = 1
    const val FEWEST_ITERATIONS = 600_000
    const val MOST_ITERATIONS = 10_000_000
    const val PASSPHRASE_WORDS = 7

    private const val TAG_BITS = 128
    private const val RECOVERY_LETTERS = "0123456789ABCDEFGHJKMNPQRSTVWXYZ"
    private const val ID_LETTERS = "0123456789abcdefghjkmnpqrstvwxyz"
    private val whiteSpace = Regex("[\\u0009-\\u000D\\u0020\\u0085\\u00A0\\u1680\\u2000-\\u200A\\u2028\\u2029\\u202F\\u205F\\u3000]+")
    private val random = SecureRandom()

    fun toBase64(bytes: ByteArray): String = Base64.getEncoder().encodeToString(bytes)

    fun fromBase64(text: String): ByteArray = Base64.getDecoder().decode(text)

    private fun randomBytes(length: Int) = ByteArray(length).also(random::nextBytes)

    fun cleanPassphrase(passphrase: String): String =
        Normalizer.normalize(passphrase, Normalizer.Form.NFKC).replace(whiteSpace, " ").removePrefix(" ").removeSuffix(" ")

    private fun keyFromPassphrase(passphrase: String, salt: ByteArray, iterations: Int): ByteArray {
        if (iterations !in FEWEST_ITERATIONS..MOST_ITERATIONS) {
            throw UnsupportedKey()
        }
        val spec = PBEKeySpec(cleanPassphrase(passphrase).toCharArray(), salt, iterations, 256)
        return try {
            SecretKeyFactory.getInstance("PBKDF2WithHmacSHA256").generateSecret(spec).encoded
        } finally {
            spec.clearPassword()
        }
    }

    private fun cipher(mode: Int, key: ByteArray, nonce: ByteArray, label: String): Cipher =
        Cipher.getInstance("AES/GCM/NoPadding").apply {
            init(mode, SecretKeySpec(key, "AES"), GCMParameterSpec(TAG_BITS, nonce))
            updateAAD(label.toByteArray(Charsets.UTF_8))
        }

    private fun seal(key: ByteArray, plain: ByteArray, label: String): Pair<String, String> {
        val nonce = randomBytes(12)
        return toBase64(nonce) to toBase64(cipher(Cipher.ENCRYPT_MODE, key, nonce, label).doFinal(plain))
    }

    private fun unseal(key: ByteArray, nonce: String, sealed: String, label: String): ByteArray =
        cipher(Cipher.DECRYPT_MODE, key, fromBase64(nonce), label).doFinal(fromBase64(sealed))

    private fun keyLabel(lock: String, keyId: String, userId: Long) = "verba-notes|$FORMAT|key|$lock|${keyId.lowercase()}|$userId"

    private fun noteLabel(keyId: String, noteId: String, userId: Long, version: Int) =
        "verba-notes|$FORMAT|note|${keyId.lowercase()}|${noteId.lowercase()}|$userId|$version"

    private fun sha256(bytes: ByteArray) = MessageDigest.getInstance("SHA-256").digest(bytes)

    fun writeRecoveryKey(secret: ByteArray): String {
        var bits = (secret + sha256(secret)[0]).joinToString("") { (it.toInt() and 0xFF).toString(2).padStart(8, '0') }
        bits = bits.padEnd((bits.length + 4) / 5 * 5, '0')
        return bits.chunked(5).map { RECOVERY_LETTERS[it.toInt(2)] }.joinToString("").chunked(4).joinToString("-")
    }

    fun readRecoveryKey(text: String): ByteArray {
        val letters = text.uppercase().replace('O', '0').replace('I', '1').replace('L', '1').filter { it in '0'..'9' || it in 'A'..'Z' }
        if (letters.length != 53 || letters.any { it !in RECOVERY_LETTERS }) {
            throw WrongSecret()
        }
        val bits = letters.map { RECOVERY_LETTERS.indexOf(it).toString(2).padStart(5, '0') }.joinToString("")
        val bytes = bits.take(264).chunked(8).map { it.toInt(2).toByte() }.toByteArray()
        val secret = bytes.copyOf(32)
        if (sha256(secret)[0] != bytes[32]) {
            throw WrongSecret()
        }
        return secret
    }

    fun lockWithPassphrase(dataKey: ByteArray, passphrase: String, keyId: String, userId: Long): PassphraseLock {
        val salt = randomBytes(16)
        val (nonce, wrapped) = seal(keyFromPassphrase(passphrase, salt, FEWEST_ITERATIONS), dataKey, keyLabel("passphrase", keyId, userId))
        return PassphraseLock(FEWEST_ITERATIONS, toBase64(salt), nonce, wrapped)
    }

    fun makeKey(passphrase: String, userId: Long): NewKey {
        val keyId = UUID.randomUUID().toString()
        val dataKey = randomBytes(32)
        val recoverySecret = randomBytes(32)
        val (recoveryNonce, recoveryWrapped) = seal(recoverySecret, dataKey, keyLabel("recovery", keyId, userId))
        val lock = lockWithPassphrase(dataKey, passphrase, keyId, userId)
        val locked = LockedKey(
            keyId = keyId,
            format = FORMAT,
            iterations = lock.iterations,
            salt = lock.salt,
            passphraseNonce = lock.nonce,
            passphraseWrappedKey = lock.wrappedKey,
            recoveryNonce = recoveryNonce,
            recoveryWrappedKey = recoveryWrapped,
        )
        return NewKey(locked, dataKey, writeRecoveryKey(recoverySecret), writeProof(dataKey, keyId, userId)).also { recoverySecret.fill(0) }
    }

    fun writeProof(dataKey: ByteArray, keyId: String, userId: Long): String {
        val mac = Mac.getInstance("HmacSHA256").apply { init(SecretKeySpec(dataKey, "HmacSHA256")) }
        return toBase64(mac.doFinal("verba-notes|$FORMAT|write|${keyId.lowercase()}|$userId".toByteArray(Charsets.UTF_8)))
    }

    fun openKey(locked: LockedKey, secret: NoteSecret, userId: Long): ByteArray {
        if (locked.format != FORMAT) {
            throw UnsupportedKey()
        }
        return when (secret) {
            is NoteSecret.Passphrase -> {
                val lock = keyFromPassphrase(secret.value, fromBase64(locked.salt), locked.iterations)
                unwrap(lock, locked.passphraseNonce, locked.passphraseWrappedKey, keyLabel("passphrase", locked.keyId, userId))
            }
            is NoteSecret.Recovery ->
                unwrap(readRecoveryKey(secret.value), locked.recoveryNonce, locked.recoveryWrappedKey, keyLabel("recovery", locked.keyId, userId))
            NoteSecret.OnThisPhone -> throw WrongSecret()
        }
    }

    private fun unwrap(lock: ByteArray, nonce: String, wrapped: String, label: String): ByteArray =
        try {
            unseal(lock, nonce, wrapped, label)
        } catch (exception: Exception) {
            throw WrongSecret()
        } finally {
            lock.fill(0)
        }

    fun sealNote(dataKey: ByteArray, note: JsonObject, keyId: String, noteId: String, userId: Long, version: Int): SealedNote {
        val (nonce, ciphertext) = seal(dataKey, note.toString().toByteArray(Charsets.UTF_8), noteLabel(keyId, noteId, userId, version))
        return SealedNote(noteId.lowercase(), keyId.lowercase(), version, nonce, ciphertext)
    }

    fun openNote(dataKey: ByteArray, sealed: SealedNote, userId: Long): JsonObject =
        try {
            val plain = unseal(dataKey, sealed.nonce, sealed.ciphertext, noteLabel(sealed.keyId, sealed.id, userId, sealed.version))
            val note = Json.parseToJsonElement(plain.toString(Charsets.UTF_8)) as JsonObject
            note.edited()
        } catch (exception: Exception) {
            throw UnreadableNote()
        }

    fun newNoteId(now: Long = System.currentTimeMillis()): String {
        var time = now
        var head = ""
        repeat(10) {
            head = ID_LETTERS[(time % 32).toInt()] + head
            time /= 32
        }
        return head + randomBytes(16).joinToString("") { ID_LETTERS[(it.toInt() and 31)].toString() }
    }

    fun backupWords(dataKey: ByteArray, keyId: String, userId: Long, revision: Int, words: List<String>): String {
        val mac = Mac.getInstance("HmacSHA256").apply { init(SecretKeySpec(dataKey, "HmacSHA256")) }
        val bytes = ByteBuffer.wrap(mac.doFinal("verba-notes|$FORMAT|words|${keyId.lowercase()}|$userId|$revision".toByteArray(Charsets.UTF_8)))
        return List(PASSPHRASE_WORDS) { words[(bytes.int.toUInt() % words.size.toUInt()).toInt()] }.joinToString(" ")
    }

    fun randomWords(words: List<String>, count: Int = PASSPHRASE_WORDS): String = List(count) { words[random.nextInt(words.size)] }.joinToString(" ")
}

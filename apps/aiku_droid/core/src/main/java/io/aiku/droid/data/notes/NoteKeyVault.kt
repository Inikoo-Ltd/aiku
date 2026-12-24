package io.aiku.droid.data.notes

import android.app.KeyguardManager
import android.content.Context
import android.content.SharedPreferences
import android.os.Build
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import androidx.core.content.edit
import java.security.KeyStore
import java.security.ProviderException
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

interface NoteKeyVault {
    fun knownKeyId(userId: Long): String?

    fun remember(userId: Long, keyId: String)

    fun forgetKnown(userId: Long)

    fun canKeep(): Boolean

    fun holds(userId: Long, keyId: String): Boolean

    fun keeping(): Cipher?

    fun keep(userId: Long, keyId: String, dataKey: ByteArray, confirmed: Cipher): Boolean

    fun opening(userId: Long, keyId: String): Cipher?

    fun open(confirmed: Cipher): ByteArray?

    fun drop()
}

class DeviceNoteKeyVault(private val context: Context) : NoteKeyVault {

    private val preferences: SharedPreferences by lazy { context.getSharedPreferences("aiku_verba_notes", Context.MODE_PRIVATE) }

    override fun knownKeyId(userId: Long): String? = preferences.getString("known_$userId", null)

    override fun remember(userId: Long, keyId: String) = preferences.edit { putString("known_$userId", keyId) }

    override fun forgetKnown(userId: Long) = preferences.edit { remove("known_$userId") }

    override fun canKeep(): Boolean =
        Build.VERSION.SDK_INT >= Build.VERSION_CODES.P && context.getSystemService(KeyguardManager::class.java)?.isDeviceSecure == true

    override fun holds(userId: Long, keyId: String): Boolean =
        canKeep() && preferences.getLong(USER, -1) == userId && preferences.getString(KEY_ID, null) == keyId

    override fun keeping(): Cipher? {
        if (!canKeep()) {
            return null
        }
        drop()
        return runCatching { Cipher.getInstance(TRANSFORMATION).apply { init(Cipher.ENCRYPT_MODE, newKey()) } }.getOrNull()
    }

    override fun keep(userId: Long, keyId: String, dataKey: ByteArray, confirmed: Cipher): Boolean =
        runCatching {
            val wrapped = confirmed.doFinal(dataKey)
            preferences.edit {
                putLong(USER, userId)
                putString(KEY_ID, keyId)
                putString(NONCE, NoteCrypto.toBase64(confirmed.iv))
                putString(WRAPPED, NoteCrypto.toBase64(wrapped))
            }
        }.isSuccess

    override fun opening(userId: Long, keyId: String): Cipher? {
        if (!holds(userId, keyId)) {
            return null
        }
        return try {
            val key = existingKey() ?: return null.also { drop() }
            val nonce = NoteCrypto.fromBase64(preferences.getString(NONCE, null).orEmpty())
            Cipher.getInstance(TRANSFORMATION).apply { init(Cipher.DECRYPT_MODE, key, GCMParameterSpec(128, nonce)) }
        } catch (exception: Exception) {
            drop()
            null
        }
    }

    override fun open(confirmed: Cipher): ByteArray? =
        runCatching { confirmed.doFinal(NoteCrypto.fromBase64(preferences.getString(WRAPPED, null).orEmpty())) }.getOrNull()

    override fun drop() {
        preferences.edit {
            remove(USER)
            remove(KEY_ID)
            remove(NONCE)
            remove(WRAPPED)
        }
        runCatching { keyStore().deleteEntry(ALIAS) }
    }

    private fun keyStore() = KeyStore.getInstance(KEYSTORE).apply { load(null) }

    private fun existingKey(): SecretKey? = keyStore().getKey(ALIAS, null) as? SecretKey

    private fun newKey(): SecretKey {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            try {
                return generate(isStrongBox = true)
            } catch (exception: ProviderException) {
                runCatching { keyStore().deleteEntry(ALIAS) }
            }
        }
        return generate(isStrongBox = false)
    }

    private fun generate(isStrongBox: Boolean): SecretKey {
        val spec = KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .setUserAuthenticationRequired(true)
            .setInvalidatedByBiometricEnrollment(true)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.R) {
            spec.setUserAuthenticationParameters(0, KeyProperties.AUTH_BIOMETRIC_STRONG or KeyProperties.AUTH_DEVICE_CREDENTIAL)
        }
        if (isStrongBox && Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            spec.setIsStrongBoxBacked(true)
        }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, KEYSTORE).apply { init(spec.build()) }.generateKey()
    }

    private companion object {
        const val KEYSTORE = "AndroidKeyStore"
        const val ALIAS = "aiku_verba_notes_key"
        const val TRANSFORMATION = "AES/GCM/NoPadding"
        const val USER = "wrapped_user"
        const val KEY_ID = "wrapped_key_id"
        const val NONCE = "wrapped_nonce"
        const val WRAPPED = "wrapped_key"
    }
}

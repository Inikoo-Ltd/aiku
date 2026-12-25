package io.aiku.droid.data.notes

import android.annotation.SuppressLint
import android.app.KeyguardManager
import android.content.Context
import android.content.SharedPreferences
import android.os.Build
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyPermanentlyInvalidatedException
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

    fun canBeTheOnlyPlace(): Boolean

    fun holds(userId: Long, keyId: String): Boolean

    fun keeping(userId: Long, keyId: String): Cipher?

    fun keep(userId: Long, keyId: String, dataKey: ByteArray, confirmed: Cipher, isTheOnlyPlace: Boolean): Boolean

    fun opening(userId: Long, keyId: String): Cipher?

    fun open(userId: Long, keyId: String, confirmed: Cipher): ByteArray?

    fun drop(userId: Long, keyId: String)

    fun isTheOnlyPlace(userId: Long, keyId: String): Boolean

    fun isAlsoElsewhere(userId: Long, keyId: String)
}

class DeviceNoteKeyVault(private val context: Context) : NoteKeyVault {

    private val preferences: SharedPreferences by lazy { context.getSharedPreferences("aiku_verba_notes", Context.MODE_PRIVATE) }

    override fun knownKeyId(userId: Long): String? = preferences.getString("known_$userId", null)

    override fun remember(userId: Long, keyId: String) = preferences.edit { putString("known_$userId", keyId) }

    override fun forgetKnown(userId: Long) = preferences.edit { remove("known_$userId") }

    override fun canKeep(): Boolean =
        Build.VERSION.SDK_INT >= Build.VERSION_CODES.P && context.getSystemService(KeyguardManager::class.java)?.isDeviceSecure == true

    override fun canBeTheOnlyPlace(): Boolean = Build.VERSION.SDK_INT >= Build.VERSION_CODES.R && canKeep()

    override fun holds(userId: Long, keyId: String): Boolean = canKeep() && preferences.contains(nameOf(WRAPPED, userId, keyId))

    override fun keeping(userId: Long, keyId: String): Cipher? {
        if (!canKeep() || holds(userId, keyId)) {
            return null
        }
        return runCatching { Cipher.getInstance(TRANSFORMATION).apply { init(Cipher.ENCRYPT_MODE, newKey(nameOf(ALIAS, userId, keyId))) } }.getOrNull()
    }

    @SuppressLint("ApplySharedPref")
    override fun keep(userId: Long, keyId: String, dataKey: ByteArray, confirmed: Cipher, isTheOnlyPlace: Boolean): Boolean =
        runCatching {
            val wrapped = confirmed.doFinal(dataKey)
            preferences.edit()
                .putString(nameOf(NONCE, userId, keyId), NoteCrypto.toBase64(confirmed.iv))
                .putString(nameOf(WRAPPED, userId, keyId), NoteCrypto.toBase64(wrapped))
                .putBoolean(nameOf(ONLY_HERE, userId, keyId), isTheOnlyPlace)
                .commit()
        }.getOrDefault(false)

    override fun opening(userId: Long, keyId: String): Cipher? {
        if (!holds(userId, keyId)) {
            return null
        }
        return try {
            val key = keyStore().getKey(nameOf(ALIAS, userId, keyId), null) as? SecretKey
            if (key == null) {
                drop(userId, keyId)
                return null
            }
            val nonce = NoteCrypto.fromBase64(preferences.getString(nameOf(NONCE, userId, keyId), null).orEmpty())
            Cipher.getInstance(TRANSFORMATION).apply { init(Cipher.DECRYPT_MODE, key, GCMParameterSpec(128, nonce)) }
        } catch (exception: KeyPermanentlyInvalidatedException) {
            drop(userId, keyId)
            null
        } catch (exception: Exception) {
            null
        }
    }

    override fun open(userId: Long, keyId: String, confirmed: Cipher): ByteArray? =
        runCatching { confirmed.doFinal(NoteCrypto.fromBase64(preferences.getString(nameOf(WRAPPED, userId, keyId), null).orEmpty())) }.getOrNull()

    override fun drop(userId: Long, keyId: String) {
        preferences.edit {
            remove(nameOf(NONCE, userId, keyId))
            remove(nameOf(WRAPPED, userId, keyId))
            remove(nameOf(ONLY_HERE, userId, keyId))
        }
        runCatching { keyStore().deleteEntry(nameOf(ALIAS, userId, keyId)) }
    }

    override fun isTheOnlyPlace(userId: Long, keyId: String): Boolean = preferences.getBoolean(nameOf(ONLY_HERE, userId, keyId), false)

    override fun isAlsoElsewhere(userId: Long, keyId: String) = preferences.edit { remove(nameOf(ONLY_HERE, userId, keyId)) }

    private fun nameOf(name: String, userId: Long, keyId: String) = "${name}_${userId}_$keyId"

    private fun keyStore() = KeyStore.getInstance(KEYSTORE).apply { load(null) }

    private fun newKey(alias: String): SecretKey {
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
            try {
                return generate(alias, isStrongBox = true)
            } catch (exception: ProviderException) {
                runCatching { keyStore().deleteEntry(alias) }
            }
        }
        return generate(alias, isStrongBox = false)
    }

    private fun generate(alias: String, isStrongBox: Boolean): SecretKey {
        val spec = KeyGenParameterSpec.Builder(alias, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
            .setBlockModes(KeyProperties.BLOCK_MODE_GCM)
            .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE)
            .setKeySize(256)
            .setUserAuthenticationRequired(true)
            .setInvalidatedByBiometricEnrollment(Build.VERSION.SDK_INT < Build.VERSION_CODES.R)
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
        const val ONLY_HERE = "only_here"
        const val NONCE = "wrapped_nonce"
        const val WRAPPED = "wrapped_key"
    }
}

package io.aiku.droid.data.session

import javax.crypto.AEADBadTagException
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec
import javax.crypto.spec.SecretKeySpec

class SealedKeyCipher(
    private val keyCipher: ByteCipher,
    private val readSealedKey: () -> ByteArray?,
    private val saveSealedKey: (ByteArray) -> Unit,
    private val deleteKeyCipher: () -> Unit = {},
) : ByteCipher {

    private var openedKey: SecretKey? = null

    override fun encrypt(plainBytes: ByteArray): ByteArray {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.ENCRYPT_MODE, secretKey())
        return cipher.iv + cipher.doFinal(plainBytes)
    }

    override fun decrypt(encryptedBytes: ByteArray): ByteArray {
        val cipher = Cipher.getInstance(TRANSFORMATION)
        cipher.init(Cipher.DECRYPT_MODE, secretKey(), GCMParameterSpec(TAG_LENGTH_BITS, encryptedBytes, 0, IV_LENGTH_BYTES))
        return cipher.doFinal(encryptedBytes, IV_LENGTH_BYTES, encryptedBytes.size - IV_LENGTH_BYTES)
    }

    @Synchronized
    fun forgetKey() {
        openedKey = null
        deleteKeyCipher()
    }

    @Synchronized
    private fun secretKey(): SecretKey = openedKey ?: (savedKey() ?: newKey()).also { openedKey = it }

    private fun savedKey(): SecretKey? {
        val sealed = readSealedKey() ?: return null
        return try {
            SecretKeySpec(keyCipher.decrypt(sealed), ALGORITHM)
        } catch (exception: AEADBadTagException) {
            null
        }
    }

    private fun newKey(): SecretKey {
        val key = KeyGenerator.getInstance(ALGORITHM).apply { init(KEY_SIZE_BITS) }.generateKey()
        saveSealedKey(keyCipher.encrypt(key.encoded))
        return key
    }

    private companion object {
        const val ALGORITHM = "AES"
        const val TRANSFORMATION = "AES/GCM/NoPadding"
        const val IV_LENGTH_BYTES = 12
        const val TAG_LENGTH_BITS = 128
        const val KEY_SIZE_BITS = 256
    }
}

/*
 * Author Louis Perez
 * Created on 30-12-2026-17h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

package io.aiku.droid.data.session

import android.annotation.SuppressLint
import android.content.Context
import android.provider.Settings
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import okhttp3.Interceptor
import okhttp3.Response
import java.security.MessageDigest

private const val HTTP_UNAUTHORISED = 401
private const val MAX_PEEKED_BYTES = 16L * 1024
private const val PASSWORD_CHANGED = "password_changed"
private const val PHONE_ID_PREFIX = "aiku-phone:"

object SignedOutReasons {
    private val mutableIsPasswordChanged = MutableStateFlow(false)

    val isPasswordChanged: StateFlow<Boolean> = mutableIsPasswordChanged.asStateFlow()

    fun record(refusedBody: String) {
        mutableIsPasswordChanged.value = signedOutCodeOf(refusedBody) == PASSWORD_CHANGED
    }
}

/**
 * Tells aiku which phone asks, with an id that the staff apps on one phone share, and remembers why aiku no longer
 * accepts a sign-in.
 */
class SignInInterceptor(private val phoneId: String?, private val apiHost: String) : Interceptor {

    override fun intercept(chain: Interceptor.Chain): Response {
        val request = chain.request()
        if (!request.url.host.equals(apiHost, ignoreCase = true)) {
            return chain.proceed(request)
        }
        val response = chain.proceed(request.newBuilder().apply { phoneId?.let { header(PHONE_HEADER, it) } }.build())
        if (response.code == HTTP_UNAUTHORISED) {
            SignedOutReasons.record(response.peekBody(MAX_PEEKED_BYTES).string())
        }
        return response
    }

    companion object {
        const val PHONE_HEADER = "X-Aiku-Phone"
    }
}

@SuppressLint("HardwareIds")
fun phoneIdOf(context: Context): String? = hashedPhoneId(Settings.Secure.getString(context.contentResolver, Settings.Secure.ANDROID_ID))

internal fun hashedPhoneId(androidId: String?): String? = androidId?.takeIf { it.isNotBlank() }?.let { id ->
    MessageDigest.getInstance("SHA-256").digest((PHONE_ID_PREFIX + id).toByteArray()).joinToString("") { "%02x".format(it) }
}

internal fun signedOutCodeOf(body: String): String? = runCatching {
    Json.parseToJsonElement(body).jsonObject["code"]?.jsonPrimitive?.contentOrNull
}.getOrNull()

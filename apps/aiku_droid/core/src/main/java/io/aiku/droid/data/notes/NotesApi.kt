package io.aiku.droid.data.notes

import io.aiku.droid.data.api.OkHttpMobileApi
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.Request
import okhttp3.RequestBody.Companion.toRequestBody

data class NotesAnswer(val status: Int, val body: String)

fun interface NotesApi {
    suspend fun call(token: String, method: String, path: String, body: String?, proof: String?): NotesAnswer?
}

class OkHttpNotesApi(private val http: OkHttpMobileApi) : NotesApi {

    override suspend fun call(token: String, method: String, path: String, body: String?, proof: String?): NotesAnswer? {
        val url = "${http.mobileApiUrl}/verba/notes" + if (path.isEmpty()) "" else "/$path"
        val request = Request.Builder()
            .url(url)
            .method(method, body?.toRequestBody("application/json; charset=utf-8".toMediaType()))
            .header("Authorization", "Bearer $token")
            .apply { if (proof != null) header("X-Notes-Proof", proof) }
            .build()
        return http.execute(request)?.let { (status, answer) -> NotesAnswer(status, answer) }
    }
}

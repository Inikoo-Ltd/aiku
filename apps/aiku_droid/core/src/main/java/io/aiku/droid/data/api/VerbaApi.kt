package io.aiku.droid.data.api

import io.aiku.droid.data.session.SessionRepository
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import okio.BufferedSink
import okio.source
import java.io.File
import java.io.IOException

interface VerbaApi {
    suspend fun get(token: String, path: String, parameters: List<Pair<String, String>> = emptyList()): GoodsOutResult<String>

    suspend fun getInBackground(token: String, path: String): GoodsOutResult<String> = get(token, path)

    suspend fun post(token: String, path: String, body: JsonElement = JsonObject(emptyMap())): GoodsOutResult<String>

    suspend fun patch(token: String, path: String, body: JsonElement): GoodsOutResult<String>

    suspend fun delete(token: String, path: String, body: JsonElement? = null): GoodsOutResult<String>

    suspend fun postParts(token: String, path: String, fields: List<Pair<String, String>>, files: List<Pair<String, VerbaUpload>>): GoodsOutResult<String>

    suspend fun download(token: String, url: String, target: File): AttachmentDownload

    suspend fun putPart(token: String, url: String, part: VerbaUpload): String?

    fun readRange(token: String, url: String, start: Long, length: Int): VerbaRange?

    fun urlOf(path: String): String
}

class VerbaRange(val bytes: ByteArray, val totalBytes: Long) {
    companion object {
        fun totalOf(contentRange: String?): Long? = contentRange?.substringAfterLast('/')?.trim()?.toLongOrNull()
    }
}

class VerbaUploadBody(private val upload: VerbaUpload) : RequestBody() {
    override fun contentType() = upload.mimeType.toMediaTypeOrNull()

    override fun contentLength(): Long = upload.sizeBytes ?: -1L

    override fun writeTo(sink: BufferedSink) {
        val stream = try {
            upload.open()
        } catch (exception: SecurityException) {
            throw IOException("${upload.name} could not be read", exception)
        } ?: throw IOException("${upload.name} could not be read")
        stream.source().use { source -> sink.writeAll(source) }
    }
}

private const val BACKGROUND_REQUEST_HEADER = "X-Background-Request"
private const val HTTP_OK = 200
private const val HTTP_PARTIAL = 206
private const val STORAGE_TIMEOUT_SECONDS = 600L

class OkHttpVerbaApi(private val http: OkHttpMobileApi) : VerbaApi {

    private val verbaUrl = "${http.mobileApiUrl}/verba"

    override fun urlOf(path: String): String = "$verbaUrl/${path.trimStart('/')}"

    override suspend fun get(token: String, path: String, parameters: List<Pair<String, String>>): GoodsOutResult<String> =
        answer(http.execute(http.get(http.urlWith(urlOf(path), parameters), token)))

    override suspend fun getInBackground(token: String, path: String): GoodsOutResult<String> =
        answer(http.execute(http.get(urlOf(path), token).newBuilder().header(BACKGROUND_REQUEST_HEADER, "1").build()))

    override suspend fun post(token: String, path: String, body: JsonElement): GoodsOutResult<String> =
        answer(http.execute(http.post(urlOf(path), body.toString(), token)))

    override suspend fun patch(token: String, path: String, body: JsonElement): GoodsOutResult<String> =
        answer(http.execute(http.patch(urlOf(path), body.toString(), token)))

    override suspend fun delete(token: String, path: String, body: JsonElement?): GoodsOutResult<String> {
        val payload = body?.toString()?.toRequestBody("application/json".toMediaTypeOrNull())
        val request = Request.Builder().url(urlOf(path)).delete(payload).header("Authorization", "Bearer $token").build()
        return answer(http.execute(request))
    }

    override suspend fun postParts(token: String, path: String, fields: List<Pair<String, String>>, files: List<Pair<String, VerbaUpload>>): GoodsOutResult<String> {
        val body = MultipartBody.Builder()
            .setType(MultipartBody.FORM)
            .apply { fields.forEach { (name, value) -> addFormDataPart(name, value) } }
            .apply { files.forEach { (field, file) -> addFormDataPart(field, file.name, VerbaUploadBody(file)) } }
            .build()
        val request = Request.Builder().url(urlOf(path)).post(body).header("Authorization", "Bearer $token").build()
        return answer(http.execute(request, http.uploadClient))
    }

    private val storageClient by lazy {
        http.uploadClient.newBuilder()
            .apply { interceptors().clear() }
            .readTimeout(STORAGE_TIMEOUT_SECONDS, java.util.concurrent.TimeUnit.SECONDS)
            .writeTimeout(STORAGE_TIMEOUT_SECONDS, java.util.concurrent.TimeUnit.SECONDS)
            .build()
    }

    override suspend fun putPart(token: String, url: String, part: VerbaUpload): String? = kotlinx.coroutines.withContext(kotlinx.coroutines.Dispatchers.IO) {
        val request = Request.Builder().url(url).put(VerbaUploadBody(part.copy(mimeType = ""))).build()
        try {
            storageClient.newCall(request).execute().use { response -> response.header("ETag")?.takeIf { response.isSuccessful } }
        } catch (exception: IOException) {
            null
        } catch (exception: IllegalArgumentException) {
            null
        }
    }

    override fun readRange(token: String, url: String, start: Long, length: Int): VerbaRange? {
        val mobileUrl = VerbaResponses.mobilePathOf(url)?.let { urlOf(it) } ?: url
        val request = http.get(mobileUrl, token).newBuilder().header("Range", "bytes=$start-${start + length - 1}").build()
        return try {
            http.streamClient.newCall(request).execute().use { response ->
                when (response.code) {
                    HTTP_PARTIAL -> VerbaRange(bytes = response.body.bytes(), totalBytes = VerbaRange.totalOf(response.header("Content-Range")) ?: -1L)
                    HTTP_OK -> response.body.source().let { source ->
                        source.skip(start)
                        VerbaRange(bytes = source.readByteArray(minOf(length.toLong(), (response.body.contentLength() - start).coerceAtLeast(0L))), totalBytes = response.body.contentLength())
                    }
                    else -> null
                }
            }
        } catch (exception: IOException) {
            null
        }
    }

    override suspend fun download(token: String, url: String, target: File): AttachmentDownload {
        val mobileUrl = VerbaResponses.mobilePathOf(url)?.let { urlOf(it) } ?: url
        return http.downloadTo(http.get(mobileUrl, token), target)
    }

    private fun answer(response: Pair<Int, String>?): GoodsOutResult<String> {
        val (statusCode, body) = response ?: return GoodsOutResult.Unreachable
        return if (statusCode in 200..299) GoodsOutResult.Loaded(body) else VerbaResponses.failure(statusCode, body)
    }
}

class VerbaClient(val api: VerbaApi, private val sessions: SessionRepository) {

    val token: String? get() = sessions.session.value?.token

    fun signInAgain() = sessions.end()

    suspend inline fun <reified T> getAs(path: String, parameters: List<Pair<String, String>> = emptyList()): GoodsOutResult<T> =
        withToken { api.get(it, path, parameters) }.decode()

    suspend inline fun <reified T> getInBackgroundAs(path: String): GoodsOutResult<T> =
        withToken { api.getInBackground(it, path) }.decode()

    suspend inline fun <reified T> postAs(path: String, body: JsonElement = JsonObject(emptyMap())): GoodsOutResult<T> =
        withToken { api.post(it, path, body) }.decode()

    suspend inline fun <reified T> patchAs(path: String, body: JsonElement): GoodsOutResult<T> =
        withToken { api.patch(it, path, body) }.decode()

    suspend fun send(path: String, body: JsonElement = JsonObject(emptyMap())): GoodsOutResult<Unit> =
        withToken { api.post(it, path, body) }.map { }

    suspend fun remove(path: String): GoodsOutResult<Unit> = withToken { api.delete(it, path) }.map { }

    suspend inline fun <reified T> removeAs(path: String, body: JsonElement? = null): GoodsOutResult<T> =
        withToken { api.delete(it, path, body) }.decode()

    suspend inline fun <reified T> postPartsAs(path: String, fields: List<Pair<String, String>>, files: List<Pair<String, VerbaUpload>>): GoodsOutResult<T> =
        withToken { api.postParts(it, path, fields, files) }.decode()

    suspend fun download(url: String, target: File): AttachmentDownload =
        token?.let { api.download(it, url, target) } ?: AttachmentDownload.Refused(message = "")

    fun videoSource(url: String): VerbaVideoSource? =
        token?.let { signedIn -> VerbaVideoSource(VerbaRangeReader { start, length -> api.readRange(signedIn, url, start, length) }) }

    suspend fun withToken(call: suspend (String) -> GoodsOutResult<String>): GoodsOutResult<String> =
        token?.let { call(it) } ?: GoodsOutResult.SessionExpired

    inline fun <reified T> GoodsOutResult<String>.decode(): GoodsOutResult<T> = when (this) {
        is GoodsOutResult.Loaded -> runCatching { VerbaJson.json.decodeFromString<T>(value) }
            .fold(onSuccess = { decoded -> GoodsOutResult.Loaded(decoded) }, onFailure = { GoodsOutResult.ServerError(DECODE_FAILED) })
        is GoodsOutResult.SessionExpired -> this
        is GoodsOutResult.Forbidden -> this
        is GoodsOutResult.NotFound -> this
        is GoodsOutResult.Invalid -> this
        is GoodsOutResult.Unreachable -> this
        is GoodsOutResult.ServerError -> this
    }

    fun <A, B> GoodsOutResult<A>.map(transform: (A) -> B): GoodsOutResult<B> = when (this) {
        is GoodsOutResult.Loaded -> GoodsOutResult.Loaded(transform(value))
        is GoodsOutResult.SessionExpired -> this
        is GoodsOutResult.Forbidden -> this
        is GoodsOutResult.NotFound -> this
        is GoodsOutResult.Invalid -> this
        is GoodsOutResult.Unreachable -> this
        is GoodsOutResult.ServerError -> this
    }
}

suspend fun VerbaClient.settings(): GoodsOutResult<VerbaSettings> =
    getAs<VerbaSettingsEnvelope>("settings").map { it.data }

suspend fun VerbaClient.updateSettings(changes: JsonObject): GoodsOutResult<VerbaSettings> =
    patchAs<VerbaSettingsEnvelope>("settings", changes).map { it.data }

suspend fun VerbaClient.conversations(): GoodsOutResult<VerbaConversationList> = getAs("conversations")

suspend fun VerbaClient.slackDesks(): GoodsOutResult<VerbaSlackDesks> =
    getAs<VerbaSlackDesksEnvelope>("slack-desks").map { it.data }

suspend fun VerbaClient.coworkers(query: String? = null): GoodsOutResult<List<VerbaCoworker>> =
    getAs<VerbaCoworkers>("coworkers", listOfNotNull(query?.takeIf { it.isNotBlank() }?.let { "q" to it })).map { it.data }

suspend fun VerbaClient.messages(ulid: String, isMarkingRead: Boolean, beforeId: Long? = null): GoodsOutResult<List<VerbaMessage>> =
    getAs<VerbaMessages>("conversations/$ulid/messages", VerbaMessageQuery.of(beforeId, isMarkingRead)).map { it.data }

object VerbaMessageQuery {
    fun of(beforeId: Long?, isMarkingRead: Boolean): List<Pair<String, String>> =
        listOfNotNull(beforeId?.let { "before_id" to it.toString() }, if (isMarkingRead) null else "mark_read" to "0")
}

suspend fun VerbaClient.sendMessage(ulid: String, outgoing: VerbaOutgoing, onProgress: (Float) -> Unit = {}): GoodsOutResult<VerbaMessage> {
    val (chunked, direct) = outgoing.attachments.partition { it.isChunkedVideo }
    val chunkedBytes = chunked.sumOf { it.sizeBytes ?: 0L }
    var sentBefore = 0L
    val uploaded = mutableListOf<Pair<String, String>>()
    for (video in chunked) {
        when (val result = uploadVideoInChunks(ulid, video) { sent -> onProgress(VerbaChunks.progress(sentBefore + sent, chunkedBytes)) }) {
            is GoodsOutResult.Loaded -> uploaded += result.value to video.name
            else -> return result.map { error("unreachable") }
        }
        sentBefore += video.sizeBytes ?: 0L
    }
    val fields = buildList {
        add("idempotency_key" to outgoing.idempotencyKey)
        outgoing.body?.takeIf { it.isNotBlank() }?.let { add("body" to it) }
        outgoing.parentId?.let { add("parent_id" to it.toString()) }
        outgoing.voiceSeconds?.let { add("voice_duration" to it.toString()) }
        uploaded.forEachIndexed { index, (uploadId, name) ->
            add("uploaded_videos[$index][upload_id]" to uploadId)
            add("uploaded_videos[$index][name]" to name)
        }
    }
    val files = buildList {
        direct.forEach { add("attachments[]" to it) }
        outgoing.voice?.let { add("voice" to it) }
    }
    return postPartsAs<VerbaMessageEnvelope>("conversations/$ulid/messages", fields, files).map { it.data }
}

suspend fun VerbaClient.markRead(ulid: String): GoodsOutResult<Unit> = send("conversations/$ulid/read")

suspend fun VerbaClient.markDelivered(): GoodsOutResult<Unit> = send("delivered")

suspend fun VerbaClient.typing(ulid: String): GoodsOutResult<Unit> = send("conversations/$ulid/typing")

suspend fun VerbaClient.react(messageId: Long, emoji: String): GoodsOutResult<Unit> =
    send("messages/$messageId/reactions", buildJsonObject { put("emoji", emoji) })

suspend fun VerbaClient.editMessage(messageId: Long, body: String): GoodsOutResult<VerbaMessage> =
    patchAs<VerbaMessageEnvelope>("messages/$messageId", buildJsonObject { put("body", body) }).map { it.data }

suspend fun VerbaClient.deleteMessage(messageId: Long): GoodsOutResult<Unit> = remove("messages/$messageId")

suspend fun VerbaClient.forward(messageId: Long, conversationUlid: String, idempotencyKey: String): GoodsOutResult<Unit> =
    send("messages/$messageId/forward", buildJsonObject {
        put("conversation", conversationUlid)
        put("idempotency_key", idempotencyKey)
    })

suspend fun VerbaClient.forwardSlack(channelId: Long, ts: String, conversationUlid: String, idempotencyKey: String): GoodsOutResult<VerbaSlackForward> =
    postAs("slack/$channelId/forward", buildJsonObject {
        put("ts", ts)
        put("conversation", conversationUlid)
        put("idempotency_key", idempotencyKey)
    })

suspend fun VerbaClient.startDirect(userId: Long): GoodsOutResult<VerbaConversation> = startConversation(listOf(userId))

suspend fun VerbaClient.startConversation(userIds: List<Long>): GoodsOutResult<VerbaConversation> =
    postAs<VerbaConversationEnvelope>("conversations", buildJsonObject { put("user_ids", kotlinx.serialization.json.JsonArray(userIds.map { kotlinx.serialization.json.JsonPrimitive(it) })) }).map { it.data }

suspend fun VerbaClient.toggleTeam(userId: Long): GoodsOutResult<Boolean> =
    postAs<VerbaTeamToggle>("team/toggle", buildJsonObject { put("user_id", userId) }).map { it.isInTeam }

suspend fun VerbaClient.openContext(contextType: String, contextId: Long, audience: String = VerbaAudience.CRM): GoodsOutResult<VerbaConversation> =
    postAs<VerbaConversationEnvelope>("context", buildJsonObject {
        put("context_type", contextType)
        put("context_id", contextId)
        put("audience", audience)
    }).map { it.data }

suspend fun VerbaClient.slackMessages(channelId: Long, cursor: String? = null): GoodsOutResult<VerbaSlackMessages> =
    getAs("slack/$channelId/messages", listOfNotNull(cursor?.let { "cursor" to it }))

suspend fun VerbaClient.sendSlackMessage(
    channelId: Long,
    text: String,
    idempotencyKey: String,
    threadTs: String? = null,
    isAlsoToChannel: Boolean = false,
    isNotifyingEveryone: Boolean = false,
): GoodsOutResult<Unit> =
    send("slack/$channelId/messages", buildJsonObject {
        put("text", text)
        put("idempotency_key", idempotencyKey)
        if (isNotifyingEveryone) {
            put("notify_everyone", true)
        }
        threadTs?.let {
            put("thread_ts", it)
            put("also_to_channel", isAlsoToChannel)
        }
    })

suspend fun VerbaClient.markSlackRead(channelId: Long, ts: String): GoodsOutResult<Unit> =
    send("slack/$channelId/read", buildJsonObject { put("ts", ts) })

suspend fun VerbaClient.toggleStar(settings: VerbaSettings, key: String): GoodsOutResult<VerbaSettings> {
    val starred = if (settings.isStarred(key)) settings.starred - key else settings.starred + key
    return updateSettings(buildJsonObject { put("desk_starred", kotlinx.serialization.json.JsonArray(starred.map { kotlinx.serialization.json.JsonPrimitive(it) })) })
}

@kotlinx.serialization.Serializable
data class VerbaConversationEnvelope(val data: VerbaConversation)

@kotlinx.serialization.Serializable
data class VerbaTeamToggle(@kotlinx.serialization.SerialName("in_team") val isInTeam: Boolean = false)

const val DECODE_FAILED = 200

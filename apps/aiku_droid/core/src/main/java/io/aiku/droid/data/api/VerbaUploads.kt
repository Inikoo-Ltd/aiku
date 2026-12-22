package io.aiku.droid.data.api

import kotlinx.coroutines.delay
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.io.InputStream
import java.util.UUID

data class VerbaByteRange(val start: Long, val length: Long) {
    val end: Long get() = start + length
}

object VerbaChunks {
    const val VIDEO_CHUNK_BYTES = 8L * 1024L * 1024L
    const val CHUNKED_VIDEO_MAX_BYTES = 1024L * 1024L * 1024L
    const val LARGE_FILE_WAIT_MILLIS = 35L * 60L * 1000L
    const val LARGE_FILE_POLL_MILLIS = 2_000L
    const val RELAYING = "relaying"
    const val DONE = "done"

    fun ranges(totalBytes: Long, partBytes: Long): List<VerbaByteRange> {
        if (totalBytes <= 0L || partBytes <= 0L) {
            return emptyList()
        }
        return (0L until totalBytes step partBytes).map { start -> VerbaByteRange(start, minOf(partBytes, totalBytes - start)) }
    }

    fun progress(sentBytes: Long, totalBytes: Long): Float =
        if (totalBytes <= 0L) 0f else (sentBytes.toFloat() / totalBytes).coerceIn(0f, 1f)

    fun isLargeSlackFile(sizeBytes: Long?, maxFileBytes: Long): Boolean = (sizeBytes ?: 0L) > maxFileBytes
}

class VerbaSliceStream(private val source: InputStream, private val range: VerbaByteRange) : InputStream() {
    private var remaining = range.length
    private var hasSkipped = false

    private fun skipToStart() {
        if (hasSkipped) {
            return
        }
        hasSkipped = true
        var left = range.start
        while (left > 0) {
            val skipped = source.skip(left)
            if (skipped > 0) {
                left -= skipped
            } else if (source.read() < 0) {
                remaining = 0
                return
            } else {
                left -= 1
            }
        }
    }

    override fun read(): Int {
        skipToStart()
        if (remaining <= 0) {
            return -1
        }
        val byte = source.read()
        if (byte >= 0) {
            remaining -= 1
        }
        return byte
    }

    override fun read(buffer: ByteArray, offset: Int, length: Int): Int {
        skipToStart()
        if (remaining <= 0) {
            return -1
        }
        val count = source.read(buffer, offset, minOf(length.toLong(), remaining).toInt())
        if (count > 0) {
            remaining -= count
        }
        return count
    }

    override fun close() = source.close()
}

fun VerbaUpload.slice(range: VerbaByteRange): VerbaUpload =
    VerbaUpload(name = name, mimeType = mimeType, sizeBytes = range.length) { open()?.let { VerbaSliceStream(it, range) } }

@Serializable
data class VerbaLargeUpload(val upload: String, @SerialName("part_bytes") val partBytes: Long, val urls: List<String> = emptyList())

@Serializable
data class VerbaLargeUploadState(val state: String = "", @SerialName("file_id") val fileId: String? = null, val error: String? = null)

suspend fun VerbaClient.uploadVideoInChunks(ulid: String, video: VerbaUpload, onSent: (Long) -> Unit): GoodsOutResult<String> {
    val size = video.sizeBytes ?: return GoodsOutResult.ServerError(DECODE_FAILED)
    val uploadId = video.uploadId
    for (range in VerbaChunks.ranges(size, VerbaChunks.VIDEO_CHUNK_BYTES)) {
        val result = postPartsAs<JsonElement>(
            "conversations/$ulid/video-chunks",
            listOf("upload_id" to uploadId, "offset" to range.start.toString()),
            listOf("chunk" to video.slice(range)),
        )
        if (result !is GoodsOutResult.Loaded) {
            return result.map { uploadId }
        }
        onSent(range.end)
    }
    video.forgetUploadId()
    return GoodsOutResult.Loaded(uploadId)
}

suspend fun VerbaClient.uploadLargeSlackFile(channelId: Long, file: VerbaUpload, onSent: (Long) -> Unit, now: () -> Long = System::currentTimeMillis): GoodsOutResult<String> {
    val size = file.sizeBytes ?: return GoodsOutResult.ServerError(DECODE_FAILED)
    val started = postAs<VerbaLargeUpload>("slack/$channelId/large-files", buildJsonObject {
        put("name", file.name)
        put("size", size)
        put("mime_type", file.mimeType)
    })
    if (started !is GoodsOutResult.Loaded) {
        return started.map { "" }
    }
    val plan = started.value
    val ranges = VerbaChunks.ranges(size, plan.partBytes)
    if (ranges.size != plan.urls.size) {
        return GoodsOutResult.Unreachable
    }
    val signedIn = token ?: return GoodsOutResult.SessionExpired
    val parts = mutableListOf<Pair<Int, String>>()
    ranges.zip(plan.urls).forEachIndexed { index, (range, url) ->
        val etag = api.putPart(signedIn, url, file.slice(range)) ?: return GoodsOutResult.Unreachable
        parts += (index + 1) to etag
        onSent(range.end)
    }
    var state = postAs<VerbaLargeUploadState>("slack/$channelId/large-files/${plan.upload}/complete", buildJsonObject {
        put("parts", JsonArray(parts.map { (part, etag) -> buildJsonObject { put("part", part); put("etag", etag) } }))
    })
    val giveUpAt = now() + VerbaChunks.LARGE_FILE_WAIT_MILLIS
    while (state is GoodsOutResult.Loaded && state.value.state == VerbaChunks.RELAYING) {
        if (now() > giveUpAt) {
            return GoodsOutResult.Invalid("")
        }
        delay(VerbaChunks.LARGE_FILE_POLL_MILLIS)
        val asked = getAs<VerbaLargeUploadState>("slack/$channelId/large-files/${plan.upload}")
        if (asked !is GoodsOutResult.Unreachable && asked !is GoodsOutResult.ServerError) {
            state = asked
        }
    }
    return when (state) {
        is GoodsOutResult.Loaded -> state.value.fileId?.takeIf { state.value.state == VerbaChunks.DONE }?.let { GoodsOutResult.Loaded(it) }
            ?: GoodsOutResult.Invalid(state.value.error.orEmpty())
        else -> state.map { "" }
    }
}

fun verbaFileIdsBody(fileIds: List<String>, text: String?, threadTs: String?, idempotencyKey: String, isNotifyingEveryone: Boolean = false) = buildJsonObject {
    put("file_ids", JsonArray(fileIds.map { JsonPrimitive(it) }))
    put("idempotency_key", idempotencyKey)
    text?.takeIf { it.isNotBlank() }?.let { put("text", it) }
    threadTs?.let { put("thread_ts", it) }
    if (isNotifyingEveryone) {
        put("notify_everyone", true)
    }
}

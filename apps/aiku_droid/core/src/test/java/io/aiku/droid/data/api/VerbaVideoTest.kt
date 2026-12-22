package io.aiku.droid.data.api

import org.junit.Assert.assertArrayEquals
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test
import java.io.ByteArrayInputStream
import java.io.IOException

class VerbaVideoTest {

    private fun upload(name: String, mimeType: String, sizeBytes: Long?) = VerbaUpload(name = name, mimeType = mimeType, sizeBytes = sizeBytes) { ByteArrayInputStream(ByteArray(0)) }

    @Test
    fun `a video goes in parts up to 1 GB, one aiku cannot take in parts up to 100 MB and any other file up to 25 MB`() {
        assertFalse(upload("pallet.mp4", "video/mp4", VerbaChunks.CHUNKED_VIDEO_MAX_BYTES).isTooBig)
        assertTrue(upload("pallet.mp4", "video/mp4", VerbaChunks.CHUNKED_VIDEO_MAX_BYTES + 1).isTooBig)
        assertFalse(upload("pallet", "video/mp4", VerbaUpload.VIDEO_MAX_BYTES).isTooBig)
        assertTrue(upload("pallet", "video/mp4", VerbaUpload.VIDEO_MAX_BYTES + 1).isTooBig)
        assertTrue(upload("bay.mov", "application/octet-stream", 60L * 1024 * 1024).isVideo)
        assertTrue(upload("quote.pdf", "application/pdf", 26L * 1024 * 1024).isTooBig)
        assertFalse(upload("quote.pdf", "application/pdf", null).isTooBig)
    }

    @Test
    fun `a video keeps its upload id while parts are missing and gets a new one once every part arrived`() {
        val video = upload("pallet.mp4", "video/mp4", 20L * 1024 * 1024)
        val interrupted = video.uploadId

        assertEquals(interrupted, video.uploadId)

        video.forgetUploadId()

        assertFalse(interrupted == video.uploadId)
        assertEquals(video.uploadId, video.uploadId)
    }

    @Test
    fun `a download is kept only when every byte arrived, so a cut one is never played as whole`() {
        val folder = java.nio.file.Files.createTempDirectory("verba-download").toFile()
        val target = java.io.File(folder, "recording.m4a")
        val partial = CompleteDownloads.partialOf(target)

        partial.writeBytes(ByteArray(10))
        assertFalse(CompleteDownloads.keepIfComplete(partial, target, expectedBytes = 25))
        assertFalse(target.exists())
        assertFalse(partial.exists())

        partial.writeBytes(ByteArray(25))
        assertTrue(CompleteDownloads.keepIfComplete(partial, target, expectedBytes = 25))
        assertEquals(25L, target.length())
        assertFalse(partial.exists())

        assertTrue(CompleteDownloads.isComplete(expectedBytes = -1, writtenBytes = 5))
        assertTrue(CompleteDownloads.isComplete(expectedBytes = -1, writtenBytes = 0))
        assertFalse(CompleteDownloads.isComplete(expectedBytes = 25, writtenBytes = 0))
        assertTrue(CompleteDownloads.isComplete(expectedBytes = 0, writtenBytes = 0))
        folder.deleteRecursively()
    }

    @Test
    fun `the total size is read from the content range aiku answers with`() {
        assertEquals(73473235L, VerbaRange.totalOf("bytes 0-524287/73473235"))
        assertNull(VerbaRange.totalOf("bytes 0-524287/*"))
        assertNull(VerbaRange.totalOf(null))
    }

    @Test
    fun `the player reads a video in blocks, asks aiku once per block and stops at the end`() {
        val video = ByteArray(VerbaRangeReader.BLOCK_BYTES + 100) { index -> (index % 251).toByte() }
        val asked = mutableListOf<Long>()
        val reader = VerbaRangeReader { start, length ->
            asked += start
            val end = minOf(video.size.toLong(), start + length).toInt()
            VerbaRange(bytes = video.copyOfRange(start.toInt(), end), totalBytes = video.size.toLong())
        }

        assertEquals(video.size.toLong(), reader.totalBytes())
        val buffer = ByteArray(200)
        val near = VerbaRangeReader.BLOCK_BYTES - 50L
        assertEquals(50, reader.readAt(near, buffer, 0, 200))
        assertArrayEquals(video.copyOfRange(near.toInt(), near.toInt() + 50), buffer.copyOfRange(0, 50))
        assertEquals(100, reader.readAt(VerbaRangeReader.BLOCK_BYTES.toLong(), buffer, 0, 200))
        assertEquals(VerbaRangeReader.END_OF_STREAM, reader.readAt(video.size.toLong(), buffer, 0, 200))
        reader.readAt(10, buffer, 0, 10)
        assertEquals(listOf(0L, VerbaRangeReader.BLOCK_BYTES.toLong()), asked)
    }

    @Test(expected = IOException::class)
    fun `a block aiku cannot send fails the read instead of looking like the end of the video`() {
        VerbaRangeReader { _, _ -> null }.readAt(0, ByteArray(10), 0, 10)
    }
}

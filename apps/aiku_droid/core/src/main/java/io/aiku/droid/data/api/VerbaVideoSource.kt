package io.aiku.droid.data.api

import android.media.MediaDataSource
import java.io.IOException

class VerbaVideoSource(private val reader: VerbaRangeReader) : MediaDataSource() {
    override fun readAt(position: Long, buffer: ByteArray, offset: Int, size: Int): Int = reader.readAt(position, buffer, offset, size)

    override fun getSize(): Long = reader.totalBytes()

    override fun close() = reader.forget()
}

class VerbaRangeReader(private val readRange: (start: Long, length: Int) -> VerbaRange?) {

    private val blocks = object : LinkedHashMap<Long, ByteArray>(MAX_BLOCKS, LOAD_FACTOR, true) {
        override fun removeEldestEntry(eldest: MutableMap.MutableEntry<Long, ByteArray>?): Boolean = size > MAX_BLOCKS
    }

    @Volatile
    private var knownTotalBytes: Long = UNKNOWN_SIZE

    fun readAt(position: Long, buffer: ByteArray, offset: Int, size: Int): Int {
        if (size <= 0) {
            return 0
        }
        if (knownTotalBytes != UNKNOWN_SIZE && position >= knownTotalBytes) {
            return END_OF_STREAM
        }
        val blockIndex = position / BLOCK_BYTES
        val block = blockAt(blockIndex)
        val offsetInBlock = (position - blockIndex * BLOCK_BYTES).toInt()
        if (offsetInBlock >= block.size) {
            return END_OF_STREAM
        }
        val count = minOf(size, block.size - offsetInBlock)
        System.arraycopy(block, offsetInBlock, buffer, offset, count)
        return count
    }

    fun totalBytes(): Long {
        if (knownTotalBytes == UNKNOWN_SIZE) {
            blockAt(0)
        }
        return knownTotalBytes
    }

    fun forget() {
        synchronized(blocks) { blocks.clear() }
    }

    private fun blockAt(index: Long): ByteArray {
        synchronized(blocks) { blocks[index] }?.let { return it }
        val range = readRange(index * BLOCK_BYTES, BLOCK_BYTES) ?: throw IOException("Video range $index could not be read")
        if (range.totalBytes >= 0) {
            knownTotalBytes = range.totalBytes
        }
        synchronized(blocks) { blocks[index] = range.bytes }
        return range.bytes
    }

    companion object {
        const val BLOCK_BYTES = 512 * 1024
        const val END_OF_STREAM = -1
        private const val MAX_BLOCKS = 24
        private const val LOAD_FACTOR = 0.75f
        private const val UNKNOWN_SIZE = -1L
    }
}

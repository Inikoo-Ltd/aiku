package io.aiku.droid.ui.verba

import android.graphics.Bitmap
import android.graphics.Canvas
import android.graphics.Matrix
import android.graphics.Paint
import android.os.Handler
import android.os.HandlerThread
import com.google.mlkit.vision.common.InputImage
import com.google.mlkit.vision.segmentation.Segmentation
import com.google.mlkit.vision.segmentation.SegmentationMask
import com.google.mlkit.vision.segmentation.Segmenter
import com.google.mlkit.vision.segmentation.selfie.SelfieSegmenterOptions
import io.livekit.android.room.track.video.NoDropVideoProcessor
import livekit.org.webrtc.JavaI420Buffer
import livekit.org.webrtc.VideoFrame
import livekit.org.webrtc.VideoSink
import java.nio.ByteBuffer
import java.util.concurrent.Executor
import java.util.concurrent.atomic.AtomicBoolean
import kotlin.math.max

sealed interface VerbaBackgroundLook {
    data object None : VerbaBackgroundLook
    data object Blur : VerbaBackgroundLook
    class Image(val bitmap: Bitmap) : VerbaBackgroundLook
}

class VerbaBackgroundProcessor : NoDropVideoProcessor() {
    private val thread = HandlerThread("VerbaBackground").apply { start() }
    private val handler = Handler(thread.looper)
    private val onWorker = Executor { handler.post(it) }
    private val isBusy = AtomicBoolean(false)
    private val segmenter: Segmenter = Segmentation.getClient(
        SelfieSegmenterOptions.Builder()
            .setDetectorMode(SelfieSegmenterOptions.STREAM_MODE)
            .enableRawSizeMask()
            .build(),
    )

    @Volatile
    var look: VerbaBackgroundLook = VerbaBackgroundLook.None

    @Volatile
    private var sink: VideoSink? = null

    @Volatile
    private var isReleased = false

    private var isSegmenting = false
    private var segmentInput = ByteArray(0)
    private var maskAlpha = IntArray(0)
    private var maskWidth = 0
    private var maskHeight = 0
    private var layout: VerbaBackgroundLayout? = null
    private var picture: VerbaBackgroundPicture? = null
    private var planes = VerbaFramePlanes(0, 0)

    override fun setSink(sink: VideoSink?) {
        this.sink = sink
    }

    override fun onCapturerStarted(success: Boolean) = Unit

    override fun onCapturerStopped() = Unit

    override fun onFrameCaptured(frame: VideoFrame) {
        val target = sink ?: return
        if (isReleased) {
            return
        }
        if (look == VerbaBackgroundLook.None) {
            target.onFrame(frame)
            return
        }
        if (!isBusy.compareAndSet(false, true)) {
            return
        }
        frame.retain()
        val isPosted = handler.post {
            try {
                render(frame, target)
            } finally {
                frame.release()
                isBusy.set(false)
            }
        }
        if (!isPosted) {
            frame.release()
            isBusy.set(false)
        }
    }

    fun dispose() {
        isReleased = true
        handler.post {
            segmenter.close()
            thread.quitSafely()
        }
    }

    private fun render(frame: VideoFrame, target: VideoSink) {
        val chosen = look
        if (chosen == VerbaBackgroundLook.None || isReleased) {
            return
        }
        val source = smallI420Of(frame.buffer) ?: return
        try {
            val width = source.width
            val height = source.height
            val rotation = VerbaBackgroundMath.normalRotation(frame.rotation)
            if (planes.width != width || planes.height != height) {
                planes = VerbaFramePlanes(width, height)
            }
            planes.read(source)
            segment(width, height, rotation)
            val current = layoutFor(width, height, rotation)
            when (chosen) {
                VerbaBackgroundLook.Blur -> composeBlur(current)
                is VerbaBackgroundLook.Image -> composePicture(current, pictureFor(chosen.bitmap, current))
                VerbaBackgroundLook.None -> Unit
            }
            val output = JavaI420Buffer.allocate(width, height)
            planes.write(output)
            val composed = VideoFrame(output, frame.rotation, frame.timestampNs)
            target.onFrame(composed)
            composed.release()
        } finally {
            source.release()
        }
    }

    private fun smallI420Of(buffer: VideoFrame.Buffer): VideoFrame.I420Buffer? {
        val width = VerbaBackgroundMath.processingWidth(buffer.width, buffer.height)
        val height = VerbaBackgroundMath.processingHeight(buffer.width, buffer.height)
        if (width == buffer.width && height == buffer.height) {
            return buffer.toI420()
        }
        val scaled = buffer.cropAndScale(0, 0, buffer.width, buffer.height, width, height)
        return try {
            scaled.toI420()
        } finally {
            scaled.release()
        }
    }

    private fun layoutFor(width: Int, height: Int, rotation: Int): VerbaBackgroundLayout {
        val known = layout
        if (known != null && known.matches(width, height, rotation, maskWidth, maskHeight)) {
            return known
        }
        return VerbaBackgroundLayout(width, height, rotation, maskWidth, maskHeight).also { layout = it }
    }

    private fun composeBlur(current: VerbaBackgroundLayout) {
        val width = current.width
        val height = current.height
        val alphas = maskAlpha
        val hasMask = current.lumaMask.isNotEmpty()
        val luma = planes.luma
        val lumaBlur = VerbaBlurPlane.of(luma, width, height, LUMA_BLUR_FACTOR)
        val lumaColumns = current.blurColumns(lumaBlur.width)
        val lumaRows = current.blurRows(lumaBlur.height)
        for (y in 0 until height) {
            val row = y * width
            for (x in 0 until width) {
                val index = row + x
                val alpha = if (hasMask) alphas[current.lumaMask[index]] else 0
                if (alpha < 255) {
                    val back = lumaBlur.sample(lumaColumns, lumaRows, x, y)
                    luma[index] = VerbaBackgroundMath.blend(luma[index].toInt() and 0xFF, back, alpha).toByte()
                }
            }
        }
        val chromaWidth = current.chromaWidth
        val chromaHeight = current.chromaHeight
        val chromaU = planes.chromaU
        val chromaV = planes.chromaV
        val blurU = VerbaBlurPlane.of(chromaU, chromaWidth, chromaHeight, CHROMA_BLUR_FACTOR)
        val blurV = VerbaBlurPlane.of(chromaV, chromaWidth, chromaHeight, CHROMA_BLUR_FACTOR)
        val chromaColumns = current.chromaBlurColumns(blurU.width)
        val chromaRows = current.chromaBlurRows(blurU.height)
        for (y in 0 until chromaHeight) {
            val row = y * chromaWidth
            for (x in 0 until chromaWidth) {
                val index = row + x
                val alpha = if (hasMask) alphas[current.chromaMask[index]] else 0
                if (alpha < 255) {
                    chromaU[index] = VerbaBackgroundMath.blend(chromaU[index].toInt() and 0xFF, blurU.sample(chromaColumns, chromaRows, x, y), alpha).toByte()
                    chromaV[index] = VerbaBackgroundMath.blend(chromaV[index].toInt() and 0xFF, blurV.sample(chromaColumns, chromaRows, x, y), alpha).toByte()
                }
            }
        }
    }

    private fun composePicture(current: VerbaBackgroundLayout, background: VerbaBackgroundPicture) {
        val alphas = maskAlpha
        val hasMask = current.lumaMask.isNotEmpty()
        val luma = planes.luma
        for (index in luma.indices) {
            val alpha = if (hasMask) alphas[current.lumaMask[index]] else 0
            if (alpha < 255) {
                luma[index] = VerbaBackgroundMath.blend(luma[index].toInt() and 0xFF, background.luma[current.lumaUpright[index]].toInt() and 0xFF, alpha).toByte()
            }
        }
        val chromaU = planes.chromaU
        val chromaV = planes.chromaV
        for (index in chromaU.indices) {
            val alpha = if (hasMask) alphas[current.chromaMask[index]] else 0
            if (alpha < 255) {
                val uprightIndex = current.chromaUpright[index]
                chromaU[index] = VerbaBackgroundMath.blend(chromaU[index].toInt() and 0xFF, background.chromaU[uprightIndex].toInt() and 0xFF, alpha).toByte()
                chromaV[index] = VerbaBackgroundMath.blend(chromaV[index].toInt() and 0xFF, background.chromaV[uprightIndex].toInt() and 0xFF, alpha).toByte()
            }
        }
    }

    private fun pictureFor(bitmap: Bitmap, current: VerbaBackgroundLayout): VerbaBackgroundPicture {
        val known = picture
        if (known != null && known.source === bitmap && known.width == current.uprightWidth && known.height == current.uprightHeight) {
            return known
        }
        return VerbaBackgroundPicture.of(bitmap, current.uprightWidth, current.uprightHeight).also { picture = it }
    }

    private fun segment(width: Int, height: Int, rotation: Int) {
        if (isSegmenting || width % 2 != 0 || height % 2 != 0) {
            return
        }
        val lumaSize = width * height
        if (segmentInput.size != lumaSize + lumaSize / 2) {
            segmentInput = ByteArray(lumaSize + lumaSize / 2)
        }
        val input = segmentInput
        System.arraycopy(planes.luma, 0, input, 0, lumaSize)
        val chromaU = planes.chromaU
        val chromaV = planes.chromaV
        for (index in chromaU.indices) {
            input[lumaSize + index * 2] = chromaV[index]
            input[lumaSize + index * 2 + 1] = chromaU[index]
        }
        isSegmenting = true
        runCatching {
            segmenter.process(InputImage.fromByteArray(input, width, height, rotation, InputImage.IMAGE_FORMAT_NV21))
                .addOnSuccessListener(onWorker) { keepMask(it) }
                .addOnCompleteListener(onWorker) { isSegmenting = false }
        }.onFailure { isSegmenting = false }
    }

    private fun keepMask(result: SegmentationMask) {
        val confidences = FloatArray(result.width * result.height)
        val buffer = result.buffer.duplicate().order(result.buffer.order())
        buffer.rewind()
        buffer.asFloatBuffer().get(confidences)
        maskAlpha = IntArray(confidences.size) { VerbaBackgroundMath.alphaOf(confidences[it]) }
        maskWidth = result.width
        maskHeight = result.height
    }

    private companion object {
        const val LUMA_BLUR_FACTOR = 16
        const val CHROMA_BLUR_FACTOR = 8
    }
}

class VerbaFramePlanes(val width: Int, val height: Int) {
    private val chromaWidth = (width + 1) / 2
    private val chromaHeight = (height + 1) / 2
    val luma = ByteArray(width * height)
    val chromaU = ByteArray(chromaWidth * chromaHeight)
    val chromaV = ByteArray(chromaWidth * chromaHeight)

    fun read(source: VideoFrame.I420Buffer) {
        copyIn(source.dataY, source.strideY, luma, width, height)
        copyIn(source.dataU, source.strideU, chromaU, chromaWidth, chromaHeight)
        copyIn(source.dataV, source.strideV, chromaV, chromaWidth, chromaHeight)
    }

    fun write(output: JavaI420Buffer) {
        copyOut(luma, width, height, output.dataY, output.strideY)
        copyOut(chromaU, chromaWidth, chromaHeight, output.dataU, output.strideU)
        copyOut(chromaV, chromaWidth, chromaHeight, output.dataV, output.strideV)
    }

    private fun copyIn(plane: ByteBuffer, stride: Int, target: ByteArray, rowWidth: Int, rows: Int) {
        val reader = plane.duplicate()
        for (row in 0 until rows) {
            reader.position(row * stride)
            reader.get(target, row * rowWidth, rowWidth)
        }
    }

    private fun copyOut(source: ByteArray, rowWidth: Int, rows: Int, plane: ByteBuffer, stride: Int) {
        val writer = plane.duplicate()
        for (row in 0 until rows) {
            writer.position(row * stride)
            writer.put(source, row * rowWidth, rowWidth)
        }
    }
}

class VerbaBackgroundLayout(
    val width: Int,
    val height: Int,
    val rotation: Int,
    val maskWidth: Int,
    val maskHeight: Int,
) {
    val uprightWidth = VerbaBackgroundMath.uprightWidth(width, height, rotation)
    val uprightHeight = VerbaBackgroundMath.uprightHeight(width, height, rotation)
    val chromaWidth = (width + 1) / 2
    val chromaHeight = (height + 1) / 2
    val lumaUpright = IntArray(width * height)
    val chromaUpright = IntArray(chromaWidth * chromaHeight)
    val lumaMask = if (maskWidth > 0 && maskHeight > 0) IntArray(width * height) else IntArray(0)
    val chromaMask = if (maskWidth > 0 && maskHeight > 0) IntArray(chromaWidth * chromaHeight) else IntArray(0)

    init {
        val uprightChromaWidth = (uprightWidth + 1) / 2
        for (y in 0 until height) {
            for (x in 0 until width) {
                val uprightX = VerbaBackgroundMath.uprightX(x, y, width, height, rotation)
                val uprightY = VerbaBackgroundMath.uprightY(x, y, width, height, rotation)
                val index = y * width + x
                lumaUpright[index] = uprightY * uprightWidth + uprightX
                if (lumaMask.isNotEmpty()) {
                    lumaMask[index] = maskIndexOf(uprightX, uprightY)
                }
                if (x % 2 == 0 && y % 2 == 0) {
                    val chromaIndex = (y / 2) * chromaWidth + x / 2
                    chromaUpright[chromaIndex] = (uprightY / 2) * uprightChromaWidth + uprightX / 2
                    if (chromaMask.isNotEmpty()) {
                        chromaMask[chromaIndex] = maskIndexOf(uprightX, uprightY)
                    }
                }
            }
        }
    }

    private val blurAxes = HashMap<Long, VerbaBlurAxis>()

    fun blurColumns(smallWidth: Int): VerbaBlurAxis = axis(0, width, smallWidth)

    fun blurRows(smallHeight: Int): VerbaBlurAxis = axis(1, height, smallHeight)

    fun chromaBlurColumns(smallWidth: Int): VerbaBlurAxis = axis(2, chromaWidth, smallWidth)

    fun chromaBlurRows(smallHeight: Int): VerbaBlurAxis = axis(3, chromaHeight, smallHeight)

    private fun axis(kind: Int, size: Int, smallSize: Int): VerbaBlurAxis =
        blurAxes.getOrPut(kind.toLong() shl 32 or smallSize.toLong()) { VerbaBlurAxis(size, smallSize) }

    fun matches(width: Int, height: Int, rotation: Int, maskWidth: Int, maskHeight: Int): Boolean =
        this.width == width && this.height == height && this.rotation == rotation && this.maskWidth == maskWidth && this.maskHeight == maskHeight

    private fun maskIndexOf(uprightX: Int, uprightY: Int): Int =
        VerbaBackgroundMath.scaled(uprightY, uprightHeight, maskHeight) * maskWidth + VerbaBackgroundMath.scaled(uprightX, uprightWidth, maskWidth)
}

class VerbaBackgroundPicture(
    val source: Bitmap,
    val width: Int,
    val height: Int,
    val luma: ByteArray,
    val chromaU: ByteArray,
    val chromaV: ByteArray,
) {
    companion object {
        fun of(source: Bitmap, width: Int, height: Int): VerbaBackgroundPicture {
            val fitted = Bitmap.createBitmap(width, height, Bitmap.Config.ARGB_8888)
            val scale = max(width.toFloat() / source.width, height.toFloat() / source.height)
            val matrix = Matrix().apply {
                postScale(scale, scale)
                postTranslate((width - source.width * scale) / 2f, (height - source.height * scale) / 2f)
            }
            Canvas(fitted).drawBitmap(source, matrix, Paint(Paint.FILTER_BITMAP_FLAG))
            val pixels = IntArray(width * height)
            fitted.getPixels(pixels, 0, width, 0, 0, width, height)
            fitted.recycle()
            val chromaWidth = (width + 1) / 2
            val chromaHeight = (height + 1) / 2
            val luma = ByteArray(width * height)
            val chromaU = ByteArray(chromaWidth * chromaHeight)
            val chromaV = ByteArray(chromaWidth * chromaHeight)
            for (index in pixels.indices) {
                val pixel = pixels[index]
                luma[index] = VerbaBackgroundMath.lumaOf(pixel shr 16 and 0xFF, pixel shr 8 and 0xFF, pixel and 0xFF).toByte()
            }
            for (y in 0 until chromaHeight) {
                for (x in 0 until chromaWidth) {
                    val pixel = pixels[(y * 2).coerceAtMost(height - 1) * width + (x * 2).coerceAtMost(width - 1)]
                    val red = pixel shr 16 and 0xFF
                    val green = pixel shr 8 and 0xFF
                    val blue = pixel and 0xFF
                    chromaU[y * chromaWidth + x] = VerbaBackgroundMath.chromaUOf(red, green, blue).toByte()
                    chromaV[y * chromaWidth + x] = VerbaBackgroundMath.chromaVOf(red, green, blue).toByte()
                }
            }
            return VerbaBackgroundPicture(source, width, height, luma, chromaU, chromaV)
        }
    }
}

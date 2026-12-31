package io.aiku.droid.ui.verba

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.util.LruCache
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.produceState
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.ui.components.LocalOfflineIndicator
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File

private val attachmentImages = object : LruCache<String, Bitmap>(ATTACHMENT_CACHE_KILOBYTES) {
    override fun sizeOf(key: String, value: Bitmap): Int = value.byteCount / BYTES_IN_KILOBYTE
}

@Composable
fun rememberVerbaAttachmentImage(file: VerbaFile): ImageBitmap? {
    val client = LocalVerbaClient.current
    val cacheDir = LocalContext.current.cacheDir
    val isOnline by LocalOfflineIndicator.current.isOnline.collectAsStateWithLifecycle()
    val image by produceState(initialValue = attachmentImages.get(file.url)?.asImageBitmap(), file.url, isOnline) {
        if (value != null) {
            return@produceState
        }
        val target = File(File(cacheDir, ATTACHMENT_FOLDER), file.id.replace(UNSAFE_NAME, "_"))
        val bitmap = when {
            target.exists() -> decodeVerbaPicture(target)
            client.download(file.url, target) is AttachmentDownload.Saved -> decodeVerbaPicture(target)
            else -> null
        }
        bitmap?.let { attachmentImages.put(file.url, it) }
        value = bitmap?.asImageBitmap()
    }
    return image
}

internal suspend fun decodeVerbaPicture(file: File, shortestEdge: Int = MAX_EDGE_PIXELS): Bitmap? = withContext(Dispatchers.IO) {
    val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
    BitmapFactory.decodeFile(file.path, bounds)
    var sample = 1
    while (bounds.outWidth / (sample * 2) >= shortestEdge && bounds.outHeight / (sample * 2) >= shortestEdge) {
        sample *= 2
    }
    BitmapFactory.decodeFile(file.path, BitmapFactory.Options().apply { inSampleSize = sample })?.let { picture ->
        picture.turned(file.inputStream().use(VerbaPhotoTurn::storedIn))
    }
}

internal fun clearVerbaAttachmentImages() = attachmentImages.evictAll()

internal const val ATTACHMENT_FOLDER = "verba-images"
private const val MAX_EDGE_PIXELS = 480
private const val BYTES_IN_KILOBYTE = 1024
private const val ATTACHMENT_CACHE_KILOBYTES = 16 * 1024
private val UNSAFE_NAME = Regex("[^A-Za-z0-9._-]")

package io.aiku.droid.ui.verba

import android.content.ClipData
import android.content.ClipboardManager
import android.content.ContentValues
import android.content.Context
import android.graphics.Bitmap
import android.os.Build
import android.provider.MediaStore
import androidx.annotation.RequiresApi
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.core.content.FileProvider
import io.aiku.droid.R
import io.aiku.droid.data.api.AttachmentDownload
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaFile
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.images.ImageSource
import io.aiku.droid.ui.components.DOWNLOADS_CACHE_DIRECTORY
import io.aiku.droid.ui.components.LocalImageSource
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.mimeTypeOf
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.io.IOException

data class VerbaPicture(val key: String, val url: String, val name: String = "", val size: Long? = null, val file: VerbaFile? = null)

object VerbaPictures {
    fun of(file: VerbaFile): VerbaPicture = VerbaPicture(key = file.id.ifBlank { file.url }, url = file.url, name = file.name, size = file.size, file = file)

    fun of(message: VerbaMessage): List<VerbaPicture> =
        listOfNotNull(message.image?.url?.let { VerbaPicture(key = it, url = it) }) + message.attachments.filter { it.isImage && it.url.isNotBlank() }.map(::of)

    fun of(message: VerbaSlackMessage): List<VerbaPicture> =
        if (message.isDeleted) emptyList() else message.fileList.mapNotNull { it.asFile() }.filter { it.isImage && it.url.isNotBlank() }.map(::of)

    fun of(item: VerbaSharedItem): VerbaPicture? =
        item.file?.takeIf { it.isImage && it.url.isNotBlank() }?.let(::of) ?: item.media?.takeIf { it.gifUrl == null }?.fullUrl?.let { VerbaPicture(key = it, url = it, name = item.media.name) }
}

class VerbaPictureFiles(private val context: Context, private val client: VerbaClient, private val images: ImageSource?) {

    suspend fun fileOf(picture: VerbaPicture): File? {
        val target = File(File(File(context.cacheDir, DOWNLOADS_CACHE_DIRECTORY), PICTURE_FOLDER), VerbaPictureNames.cachedNameOf(picture))
        if (target.exists()) {
            return target
        }
        if (picture.file != null) {
            return target.takeIf { client.download(picture.url, target) is AttachmentDownload.Saved }
        }
        return images?.load(picture.url)?.let { bitmap -> withContext(Dispatchers.IO) { bitmap.writtenTo(target) } }
    }

    suspend fun copy(picture: VerbaPicture): Boolean {
        val file = fileOf(picture) ?: return false
        return runCatching {
            val uri = FileProvider.getUriForFile(context, context.packageName + ".attachments", file)
            context.getSystemService(ClipboardManager::class.java).setPrimaryClip(ClipData.newUri(context.contentResolver, picture.name.ifBlank { file.name }, uri))
        }.isSuccess
    }

    @RequiresApi(Build.VERSION_CODES.Q)
    suspend fun save(picture: VerbaPicture): Boolean {
        val file = fileOf(picture) ?: return false
        return withContext(Dispatchers.IO) {
            val shownName = picture.name.ifBlank { file.name }
            val details = ContentValues().apply {
                put(MediaStore.Downloads.DISPLAY_NAME, shownName)
                put(MediaStore.Downloads.MIME_TYPE, picture.file?.mime ?: mimeTypeOf(shownName) ?: mimeTypeOf(file.name) ?: "image/*")
            }
            val resolver = context.contentResolver
            val uri = resolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, details) ?: return@withContext false
            val isWritten = try {
                resolver.openOutputStream(uri)?.use { output -> file.inputStream().use { it.copyTo(output) } } != null
            } catch (exception: IOException) {
                false
            }
            if (!isWritten) {
                resolver.delete(uri, null, null)
            }
            isWritten
        }
    }

    private fun Bitmap.writtenTo(target: File): File? = try {
        target.parentFile?.mkdirs()
        target.outputStream().use { compress(Bitmap.CompressFormat.PNG, PNG_QUALITY, it) }
        target
    } catch (exception: IOException) {
        target.delete()
        null
    }

    private companion object {
        const val PICTURE_FOLDER = "verba-pictures"
        const val PNG_QUALITY = 100
    }
}

object VerbaPictureNames {
    private const val LONGEST_NAME = 60
    private val unsafe = Regex("[^A-Za-z0-9._-]")

    fun cachedNameOf(picture: VerbaPicture): String {
        val mark = Integer.toHexString(picture.key.hashCode()) + Integer.toHexString(picture.url.hashCode())
        val name = if (picture.file == null) "picture.png" else picture.name.replace(unsafe, "_").takeLast(LONGEST_NAME).ifBlank { "picture.jpg" }
        return "$mark-$name"
    }
}

@Composable
fun rememberVerbaPictureFiles(): VerbaPictureFiles {
    val context = LocalContext.current
    val client = LocalVerbaClient.current
    val images = LocalImageSource.current
    return remember(context, client, images) { VerbaPictureFiles(context, client, images) }
}

@Composable
fun VerbaCopyImageAction(pictures: List<VerbaPicture>, onDone: () -> Unit) {
    val picture = pictures.singleOrNull() ?: return
    val files = rememberVerbaPictureFiles()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    var isCopying by remember { mutableStateOf(false) }
    VerbaSheetAction(
        icon = R.drawable.ic_ui_photo,
        label = stringResource(R.string.verba_copy_image),
        onClick = {
            if (!isCopying) {
                isCopying = true
                scope.launch {
                    val isCopied = files.copy(picture)
                    toasts.show(resources.getString(if (isCopied) R.string.verba_image_copied else R.string.verba_image_copy_failed), if (isCopied) ToastKind.Success else ToastKind.Error)
                    onDone()
                }
            }
        },
    )
}

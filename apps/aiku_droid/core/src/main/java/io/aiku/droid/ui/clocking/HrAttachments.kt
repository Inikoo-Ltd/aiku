package io.aiku.droid.ui.clocking

import android.Manifest
import android.content.ActivityNotFoundException
import android.content.ContentResolver
import android.content.pm.PackageManager
import android.net.Uri
import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.listSaver
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.core.content.ContextCompat
import androidx.core.net.toUri
import io.aiku.droid.R
import io.aiku.droid.data.api.HrAttachment
import io.aiku.droid.data.api.UploadFile
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ControlShape
import io.aiku.droid.ui.components.mimeTypeOf
import io.aiku.droid.ui.components.newPhotoUri
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.theme.LocalAikuColors
import java.io.FileNotFoundException

internal const val HR_MAX_ATTACHMENTS = 3
private const val MAX_ATTACHMENT_BYTES = 5L * 1024 * 1024
private const val FALLBACK_FILE_NAME = "attachment"
private const val FALLBACK_MIME_TYPE = "application/octet-stream"
private const val SAVED_ATTACHMENT_FIELDS = 4
private val AllowedAttachmentTypes = listOf("application/pdf", "image/jpeg", "image/png")

@Immutable
internal data class PickedAttachment(val uri: Uri, val name: String, val mimeType: String, val sizeBytes: Long?)

@Immutable
internal data class AttachmentLimits(
    val maxFiles: Int,
    val maxBytes: Long,
    val mimeTypes: List<String>,
    val hint: String,
    val tooManyMessage: String,
    val tooBigMessage: String,
)

@Immutable
internal data class PhotoCameraTexts(val takePhoto: String, val unavailable: String)

internal val PickedAttachmentsSaver = listSaver<List<PickedAttachment>, String>(
    save = { files -> files.flatMap { listOf(it.uri.toString(), it.name, it.mimeType, it.sizeBytes?.toString().orEmpty()) } },
    restore = { saved ->
        saved.chunked(SAVED_ATTACHMENT_FIELDS) { (uri, name, mimeType, size) ->
            PickedAttachment(uri = uri.toUri(), name = name, mimeType = mimeType, sizeBytes = size.toLongOrNull())
        }
    },
)

@Composable
private fun hrAttachmentLimits(): AttachmentLimits = AttachmentLimits(
    maxFiles = HR_MAX_ATTACHMENTS,
    maxBytes = MAX_ATTACHMENT_BYTES,
    mimeTypes = AllowedAttachmentTypes,
    hint = stringResource(R.string.clocking_attachments_hint),
    tooManyMessage = stringResource(R.string.clocking_attachments_too_many),
    tooBigMessage = stringResource(R.string.clocking_attachments_too_big),
)

@Composable
private fun rememberPhotoCamera(onTaken: (Uri) -> Unit, onUnavailable: () -> Unit): () -> Unit {
    val context = LocalContext.current
    var pendingPhoto by rememberSaveable { mutableStateOf<String?>(null) }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { isTaken ->
        val photo = pendingPhoto
        pendingPhoto = null
        if (isTaken && photo != null) {
            onTaken(photo.toUri())
        }
    }
    val openCamera: () -> Unit = {
        val photo = context.newPhotoUri()
        pendingPhoto = photo.toString()
        try {
            camera.launch(photo)
        } catch (exception: ActivityNotFoundException) {
            pendingPhoto = null
            onUnavailable()
        }
    }
    val permission = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { isGranted ->
        if (isGranted) openCamera() else onUnavailable()
    }

    return {
        if (ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED) {
            openCamera()
        } else {
            permission.launch(Manifest.permission.CAMERA)
        }
    }
}

internal fun List<PickedAttachment>.toUploadFiles(contentResolver: ContentResolver): List<UploadFile> = map { picked ->
    UploadFile(
        name = picked.name,
        mimeType = picked.mimeType,
        source = picked.uri.toString(),
        readBytes = { contentResolver.openInputStream(picked.uri)?.use { it.readBytes() } ?: throw FileNotFoundException(picked.name) },
    )
}

private fun describeAttachment(contentResolver: ContentResolver, uri: Uri): PickedAttachment {
    var name: String? = null
    var size: Long? = null
    runCatching {
        contentResolver.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME, OpenableColumns.SIZE), null, null, null)?.use { cursor ->
            if (cursor.moveToFirst()) {
                val nameColumn = cursor.getColumnIndexOrThrow(OpenableColumns.DISPLAY_NAME)
                val sizeColumn = cursor.getColumnIndexOrThrow(OpenableColumns.SIZE)
                name = cursor.getString(nameColumn)
                size = if (cursor.isNull(sizeColumn)) null else cursor.getLong(sizeColumn)
            }
        }
    }
    val fileName = name?.takeIf { it.isNotBlank() } ?: uri.lastPathSegment ?: FALLBACK_FILE_NAME
    val mimeType = contentResolver.getType(uri) ?: mimeTypeOf(fileName) ?: FALLBACK_MIME_TYPE
    return PickedAttachment(uri = uri, name = fileName, mimeType = mimeType, sizeBytes = size)
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
internal fun HrAttachmentList(attachments: List<HrAttachment>, source: AttachmentSource, modifier: Modifier = Modifier) {
    val opener = rememberFileOpener()

    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp), modifier = modifier.fillMaxWidth()) {
        attachments.forEach { attachment ->
            val key = attachment.id.toString()
            val name = attachment.name.ifBlank { FALLBACK_FILE_NAME }
            HrAttachmentChip(
                name = name,
                isOpening = opener.openingKey == key,
                onClick = { opener.open(key = key, folder = key, fileName = name, download = { target -> source.download(attachment, target) }) },
            )
        }
    }
}

@Composable
private fun HrAttachmentChip(name: String, isOpening: Boolean, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val openLabel = stringResource(R.string.clocking_attachment_open, name)

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .widthIn(max = 280.dp)
            .heightIn(min = 44.dp)
            .clip(ControlShape)
            .background(colors.surfaceMuted)
            .border(1.dp, colors.border, ControlShape)
            .clickable(role = Role.Button, onClickLabel = openLabel, onClick = onClick)
            .padding(horizontal = 10.dp),
    ) {
        if (isOpening) {
            CircularProgressIndicator(color = colors.link, strokeWidth = 2.dp, modifier = Modifier.size(16.dp))
        } else {
            Icon(painter = painterResource(R.drawable.ic_ui_document), contentDescription = null, tint = colors.link, modifier = Modifier.size(16.dp))
        }
        Text(text = name, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.link, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
internal fun HrAttachmentPicker(
    label: String,
    addLabel: String,
    files: List<PickedAttachment>,
    onFilesChange: (List<PickedAttachment>) -> Unit,
    modifier: Modifier = Modifier,
    error: String? = null,
    limits: AttachmentLimits = hrAttachmentLimits(),
    camera: PhotoCameraTexts? = null,
) {
    val context = LocalContext.current
    var pickProblem by remember { mutableStateOf<String?>(null) }
    val addPicked: (List<Uri>) -> Unit = { uris ->
        val picked = uris.map { describeAttachment(context.contentResolver, it) }.filterNot { new -> files.any { it.uri == new.uri } }
        val smallEnough = picked.filter { (it.sizeBytes ?: 0L) <= limits.maxBytes }
        val room = (limits.maxFiles - files.size).coerceAtLeast(0)
        pickProblem = when {
            smallEnough.size < picked.size -> limits.tooBigMessage
            smallEnough.size > room -> limits.tooManyMessage
            else -> null
        }
        onFilesChange(files + smallEnough.take(room))
    }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments(), addPicked)
    val takePhoto = rememberPhotoCamera(onTaken = { addPicked(listOf(it)) }, onUnavailable = { pickProblem = camera?.unavailable })
    val hasCamera = remember(context) { context.packageManager.hasSystemFeature(PackageManager.FEATURE_CAMERA_ANY) }

    Column(modifier = modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        HrFieldLabel(text = label)
        files.forEach { file ->
            HrPickedFileRow(
                file = file,
                onRemove = {
                    pickProblem = null
                    onFilesChange(files - file)
                },
            )
        }
        if (files.size < limits.maxFiles) {
            if (camera != null && hasCamera) {
                AikuButton(
                    text = camera.takePhoto,
                    onClick = takePhoto,
                    style = ButtonStyle.Soft,
                    icon = R.drawable.ic_ui_camera,
                    height = 44.dp,
                    modifier = Modifier.fillMaxWidth(),
                )
            }
            AikuButton(
                text = addLabel,
                onClick = { launcher.launch(limits.mimeTypes.toTypedArray()) },
                style = ButtonStyle.Soft,
                icon = R.drawable.ic_ui_plus,
                height = 44.dp,
                modifier = Modifier.fillMaxWidth(),
            )
        }
        HrFieldHelper(text = limits.hint)
        (error ?: pickProblem)?.let { HrFieldError(message = it) }
    }
}

@Composable
private fun HrPickedFileRow(file: PickedAttachment, onRemove: () -> Unit) {
    val colors = LocalAikuColors.current
    val removeLabel = stringResource(R.string.clocking_attachments_remove, file.name)

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(ControlShape)
            .background(colors.surfaceMuted)
            .border(1.dp, colors.border, ControlShape)
            .padding(start = 12.dp),
    ) {
        Icon(painter = painterResource(R.drawable.ic_ui_document), contentDescription = null, tint = colors.textTertiary, modifier = Modifier.size(18.dp))
        Text(
            text = file.name,
            fontSize = 14.sp,
            color = colors.text,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f),
        )
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(44.dp)
                .clickable(role = Role.Button, onClickLabel = removeLabel, onClick = onRemove)
                .semantics { contentDescription = removeLabel },
        ) {
            Icon(painter = painterResource(R.drawable.ic_ui_close), contentDescription = null, tint = colors.danger, modifier = Modifier.size(18.dp))
        }
    }
}

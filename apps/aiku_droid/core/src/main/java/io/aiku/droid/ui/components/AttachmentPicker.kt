package io.aiku.droid.ui.components

import android.content.ContentResolver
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
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Immutable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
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
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.UploadFile
import io.aiku.droid.ui.theme.LocalAikuColors
import java.io.FileNotFoundException

const val MAX_ATTACHMENTS = 3
const val FALLBACK_ATTACHMENT_NAME = "attachment"
private const val MAX_ATTACHMENT_BYTES = 5L * 1024 * 1024
private const val FALLBACK_MIME_TYPE = "application/octet-stream"
private val AllowedAttachmentTypes = arrayOf("application/pdf", "image/jpeg", "image/png")

@Immutable
data class PickedAttachment(val uri: Uri, val name: String, val mimeType: String, val sizeBytes: Long?)

fun List<PickedAttachment>.toUploadFiles(contentResolver: ContentResolver): List<UploadFile> = map { picked ->
    UploadFile(
        name = picked.name,
        mimeType = picked.mimeType,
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
    val fileName = name?.takeIf { it.isNotBlank() } ?: uri.lastPathSegment ?: FALLBACK_ATTACHMENT_NAME
    val mimeType = contentResolver.getType(uri) ?: mimeTypeOf(fileName) ?: FALLBACK_MIME_TYPE
    return PickedAttachment(uri = uri, name = fileName, mimeType = mimeType, sizeBytes = size)
}

@Composable
fun AttachmentPicker(
    label: String,
    addLabel: String,
    files: List<PickedAttachment>,
    onFilesChange: (List<PickedAttachment>) -> Unit,
    modifier: Modifier = Modifier,
    error: String? = null,
) {
    val context = LocalContext.current
    var pickProblem by remember { mutableStateOf<String?>(null) }
    val tooManyMessage = stringResource(R.string.attachments_too_many)
    val tooBigMessage = stringResource(R.string.attachments_too_big)
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        val picked = uris.map { describeAttachment(context.contentResolver, it) }.filterNot { new -> files.any { it.uri == new.uri } }
        val smallEnough = picked.filter { (it.sizeBytes ?: 0L) <= MAX_ATTACHMENT_BYTES }
        val room = (MAX_ATTACHMENTS - files.size).coerceAtLeast(0)
        pickProblem = when {
            smallEnough.size < picked.size -> tooBigMessage
            smallEnough.size > room -> tooManyMessage
            else -> null
        }
        onFilesChange(files + smallEnough.take(room))
    }

    Column(modifier = modifier.fillMaxWidth(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        FormFieldLabel(text = label)
        files.forEach { file ->
            PickedFileRow(
                file = file,
                onRemove = {
                    pickProblem = null
                    onFilesChange(files - file)
                },
            )
        }
        if (files.size < MAX_ATTACHMENTS) {
            AikuButton(
                text = addLabel,
                onClick = { launcher.launch(AllowedAttachmentTypes) },
                style = ButtonStyle.Soft,
                icon = R.drawable.ic_ui_plus,
                height = 44.dp,
                modifier = Modifier.fillMaxWidth(),
            )
        }
        FormFieldHelper(text = stringResource(R.string.attachments_hint))
        (error ?: pickProblem)?.let { FormFieldError(message = it) }
    }
}

@Composable
private fun PickedFileRow(file: PickedAttachment, onRemove: () -> Unit) {
    val colors = LocalAikuColors.current
    val removeLabel = stringResource(R.string.attachments_remove, file.name)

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

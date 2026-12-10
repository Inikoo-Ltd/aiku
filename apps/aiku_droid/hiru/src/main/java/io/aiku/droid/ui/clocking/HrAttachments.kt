package io.aiku.droid.ui.clocking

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
import io.aiku.droid.R
import io.aiku.droid.data.api.HrAttachment
import io.aiku.droid.data.api.UploadFile
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ControlShape
import io.aiku.droid.ui.components.mimeTypeOf
import io.aiku.droid.ui.components.rememberFileOpener
import io.aiku.droid.ui.theme.LocalAikuColors
import java.io.FileNotFoundException
import io.aiku.droid.ui.components.FALLBACK_ATTACHMENT_NAME

@OptIn(ExperimentalLayoutApi::class)
@Composable
internal fun HrAttachmentList(attachments: List<HrAttachment>, source: AttachmentSource, modifier: Modifier = Modifier) {
    val opener = rememberFileOpener()

    FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp), modifier = modifier.fillMaxWidth()) {
        attachments.forEach { attachment ->
            val key = attachment.id.toString()
            val name = attachment.name.ifBlank { FALLBACK_ATTACHMENT_NAME }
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

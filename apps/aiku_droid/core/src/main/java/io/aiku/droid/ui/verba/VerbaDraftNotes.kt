package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaDraftNotes(draft: VerbaDraft, box: VerbaDraftBox, onRetry: (VerbaParcel) -> Unit) {
    if (draft.attachments.isNotEmpty()) {
        AttachmentChips(files = draft.attachments, onRemove = { key -> box.change { it.withoutFile(key) } })
    }
    draft.problem?.let { problem -> ProblemLine(text = problem.ifBlank { stringResource(R.string.verba_chat_send_failed) }) }
    draft.fitted?.tooBig?.let { tooBig -> ProblemLine(text = stringResource(R.string.verba_attachment_too_big, tooBig.name, tooBig.limitMegabytes)) }
    draft.fitted?.takeIf { it.leftOutCount > 0 }?.let { fitted -> ProblemLine(text = stringResource(R.string.verba_files_left_out, fitted.maxFiles, fitted.leftOutCount)) }
    draft.unsent.forEach { parcel ->
        UnsentRow(parcel = parcel, isEnabled = !draft.isSending, onRetry = { onRetry(parcel) }, onDiscard = { box.change { it.discarding(parcel) } })
    }
    when {
        draft.sending == VerbaParcelKind.Voice -> QuietLine(text = stringResource(R.string.verba_slack_voice_sending))
        draft.sending == VerbaParcelKind.Message && draft.attachments.isNotEmpty() -> VerbaSendingLine(progress = draft.progress)
    }
}

@Composable
private fun AttachmentChips(files: List<VerbaAttachmentDraft>, onRemove: (String) -> Unit) {
    val colors = LocalAikuColors.current
    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 12.dp, vertical = 6.dp)) {
        files.forEach { file ->
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.clip(RoundedCornerShape(8.dp)).background(colors.surfaceMuted).padding(start = 8.dp)) {
                Text(text = file.upload.name, fontSize = 12.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.widthIn(max = 140.dp))
                HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_remove_attachment), onClick = { onRemove(file.key) })
            }
        }
    }
}

@Composable
private fun UnsentRow(parcel: VerbaParcel, isEnabled: Boolean, onRetry: () -> Unit, onDiscard: () -> Unit) {
    val colors = LocalAikuColors.current
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 4.dp)) {
        Text(
            text = stringResource(if (parcel.kind == VerbaParcelKind.Gif) R.string.verba_unsent_gif else R.string.verba_unsent_voice),
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = colors.danger,
            modifier = Modifier.weight(1f),
        )
        Text(
            text = stringResource(R.string.states_try_again),
            fontSize = 12.sp,
            fontWeight = FontWeight.SemiBold,
            color = if (isEnabled) colors.link else colors.textTertiary,
            modifier = Modifier.clip(RoundedCornerShape(6.dp)).clickable(role = Role.Button, enabled = isEnabled, onClick = onRetry).heightIn(min = 40.dp).padding(horizontal = 8.dp, vertical = 12.dp),
        )
        HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_remove_attachment), onClick = onDiscard)
    }
}

@Composable
private fun ProblemLine(text: String) {
    Text(text = text, fontSize = 12.sp, color = LocalAikuColors.current.danger, modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
}

@Composable
private fun QuietLine(text: String) {
    Text(text = text, fontSize = 12.sp, color = LocalAikuColors.current.textSecondary, modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
}

@Composable
fun rememberPolishToast(): (VerbaPolishOutcome) -> Unit {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    return remember(toasts, resources) {
        { outcome ->
            when (outcome) {
                VerbaPolishOutcome.Kept -> toasts.show(resources.getString(R.string.verba_polish_kept), ToastKind.Info)
                is VerbaPolishOutcome.Failed -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_polish_failed), ToastKind.Error)
                VerbaPolishOutcome.Done -> Unit
            }
        }
    }
}

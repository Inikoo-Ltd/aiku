package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors

object VerbaMessageChanges {

    fun canPin(message: VerbaMessage, conversation: VerbaConversation?): Boolean =
        message.id > 0 &&
            !message.isCallEntry &&
            conversation != null &&
            conversation.myLeftAt == null

    fun canDelete(message: VerbaMessage, myId: Long, conversation: VerbaConversation?): Boolean =
        message.userId == myId &&
            message.id > 0 &&
            !message.isCallEntry &&
            message.voice == null &&
            !message.hasQuestion &&
            !message.isAlertNote &&
            conversation != null &&
            conversation.contextType == null &&
            conversation.myLeftAt == null

    fun canEdit(message: VerbaMessage, myId: Long, conversation: VerbaConversation?): Boolean =
        canDelete(message, myId, conversation) &&
            !message.body.isNullOrBlank() &&
            message.gifUrl == null &&
            !message.isForwarded
}

@Composable
fun VerbaEditMessageSheet(message: VerbaMessage, onSave: (String, (VerbaChangeOutcome) -> Unit) -> Unit, onDismiss: () -> Unit) {
    VerbaEditTextSheet(original = message.body.orEmpty(), key = message.id, onSave = onSave, onDismiss = onDismiss)
}

@Composable
fun VerbaEditTextSheet(
    original: String,
    key: Any,
    onSave: (String, (VerbaChangeOutcome) -> Unit) -> Unit,
    onDismiss: () -> Unit,
    maxLength: Int? = null,
    limit: VerbaTextLimit = VerbaTextLimit.Verba,
    title: String = stringResource(R.string.verba_action_edit),
    savedMessage: String? = null,
    allowsBlank: Boolean = false,
) {
    val colors = LocalAikuColors.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    var draft by remember(key) { mutableStateOf(original) }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }

    AikuBottomSheet(
        title = title,
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_edit_save),
                enabled = (allowsBlank || draft.isNotBlank()) && !limit.isTooLong(draft) && draft.trim() != original.trim(),
                isLoading = isSaving,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    isSaving = true
                    problem = null
                    onSave(draft) { outcome ->
                        isSaving = false
                        when (outcome) {
                            VerbaChangeOutcome.Done -> {
                                toasts.show(savedMessage ?: resources.getString(R.string.verba_edit_saved), ToastKind.Success)
                                onDismiss()
                            }
                            is VerbaChangeOutcome.Refused -> problem = outcome.reason ?: resources.getString(R.string.verba_edit_failed)
                        }
                    }
                },
            )
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            PlainTextField(
                value = draft,
                onValueChange = {
                    draft = if (maxLength == null) it else it.take(maxLength)
                    problem = null
                },
                isMultiLine = true,
                minHeight = 120.dp,
            )
            VerbaTextLimitLine(text = draft, limit = limit)
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

@Composable
fun VerbaDeleteMessageDialog(onDelete: ((VerbaChangeOutcome) -> Unit) -> Unit, onDismiss: () -> Unit) {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    var isDeleting by remember { mutableStateOf(false) }

    ConfirmDialog(
        title = stringResource(R.string.verba_action_delete),
        body = stringResource(R.string.verba_delete_question),
        confirmLabel = stringResource(R.string.verba_delete_confirm),
        confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_ui_trash),
        onConfirm = {
            if (isDeleting) {
                return@ConfirmDialog
            }
            isDeleting = true
            onDelete { outcome ->
                isDeleting = false
                when (outcome) {
                    VerbaChangeOutcome.Done -> toasts.show(resources.getString(R.string.verba_deleted), ToastKind.Success)
                    is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_delete_failed), ToastKind.Error)
                }
                onDismiss()
            }
        },
        onDismiss = onDismiss,
    )
}

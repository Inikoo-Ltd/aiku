package io.aiku.droid.ui.verba

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaReferenced
import io.aiku.droid.data.api.VerbaTaskOption
import io.aiku.droid.data.api.VerbaTasks
import io.aiku.droid.ui.clocking.HrPickerField
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ChoiceRow
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

data class VerbaTicketForm(
    val subject: String = "",
    val description: String = "",
    val page: String = "",
    val type: String? = null,
    val priority: String = VerbaTasks.NORMAL_PRIORITY,
    val kind: String? = null,
    val module: String? = null,
    val isMutedForMe: Boolean = false,
) {
    fun fields(isCopyConfirmed: Boolean): List<Pair<String, String>> = listOfNotNull(
        "subject" to subject.trim(),
        "description" to description,
        page.trim().takeIf { it.isNotEmpty() }?.let { "reference_url" to it },
        "priority" to priority,
        type?.let { "type" to it },
        kind?.let { "kind" to it },
        module?.let { "module" to it },
        "reporter_muted" to if (isMutedForMe) "1" else "0",
        ("confirm_copy" to "1").takeIf { isCopyConfirmed },
    )

    companion object {
        const val SUBJECT_MAX = 255
        const val PAGE_MAX = 2_048
        const val FILES_MAX = 5

        fun of(draft: VerbaTicketDraft): VerbaTicketForm = VerbaTicketForm(
            subject = draft.subject.take(SUBJECT_MAX),
            description = draft.description,
            type = draft.types.firstOrNull()?.value,
            kind = draft.kinds.firstOrNull()?.value,
        )
    }
}

private enum class VerbaTicketChoice { Type, Priority, Kind, Module }

suspend fun VerbaClient.raiseTicket(source: String, messageId: Long, form: VerbaTicketForm, files: List<VerbaAttachmentDraft>, isCopyConfirmed: Boolean): GoodsOutResult<String> =
    postPartsAs<VerbaReferenced>("message-records/$source/$messageId/ticket", form.fields(isCopyConfirmed), files.map { "images[]" to it.upload }).map { it.reference.orEmpty() }

@Composable
fun VerbaTicketSheet(origin: VerbaMessageOrigin, onDismiss: () -> Unit, onDone: () -> Unit) {
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var draft by remember { mutableStateOf<VerbaTicketDraft?>(null) }
    var isCopyConfirmed by remember { mutableStateOf(false) }
    var form by remember { mutableStateOf(VerbaTicketForm()) }
    var files by remember { mutableStateOf(emptyList<VerbaAttachmentDraft>()) }
    var choosing by remember { mutableStateOf<VerbaTicketChoice?>(null) }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    val pickFiles = rememberVerbaFilePicker { picked ->
        val all = (files + picked).distinctBy { it.key }
        files = all.take(VerbaTicketForm.FILES_MAX)
        problem = (all.size - files.size).takeIf { it > 0 }?.let { resources.getString(R.string.verba_files_left_out, VerbaTicketForm.FILES_MAX, it) }
    }

    LaunchedEffect(origin) {
        val loaded = VerbaCopyRules.draftOf((client.ticketDraft(origin.source, origin.messageId) as? GoodsOutResult.Loaded)?.value, origin.text)
        form = VerbaTicketForm.of(loaded)
        draft = loaded
    }

    if (VerbaCopyRules.mustAsk(draft, isCopyConfirmed)) {
        VerbaCopyQuestion(title = stringResource(R.string.verba_ticket_title), note = stringResource(R.string.verba_ticket_copy_note), onConfirm = { isCopyConfirmed = true }, onDismiss = onDismiss)
        return
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_ticket_title),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_ticket_create),
                enabled = draft != null && form.subject.isNotBlank(),
                isLoading = isSaving,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    isSaving = true
                    problem = null
                    scope.launch {
                        val result = client.raiseTicket(origin.source, origin.messageId, form, files, isCopyConfirmed)
                        if (result is GoodsOutResult.Loaded) {
                            toasts.show(resources.getString(R.string.verba_ticket_created), ToastKind.Success)
                            onDismiss()
                            onDone()
                        } else {
                            problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_ticket_failed)
                        }
                        isSaving = false
                    }
                },
            )
        },
    ) {
        val shown = draft
        if (shown == null) {
            Text(text = stringResource(R.string.verba_ticket_loading), color = colors.textSecondary, fontSize = 14.sp)
            return@AikuBottomSheet
        }
        when (choosing) {
            VerbaTicketChoice.Type -> TicketOptions(shown.types, form.type) { form = form.copy(type = it); choosing = null }
            VerbaTicketChoice.Priority -> TicketOptions(shown.priorities, form.priority) { form = form.copy(priority = it ?: form.priority); choosing = null }
            VerbaTicketChoice.Kind -> TicketOptions(shown.kinds, form.kind) { form = form.copy(kind = it); choosing = null }
            VerbaTicketChoice.Module -> TicketOptions(shown.modules, form.module, none = stringResource(R.string.verba_task_none)) { form = form.copy(module = it); choosing = null }
            null -> Unit
        }
        if (choosing != null) {
            return@AikuBottomSheet
        }
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(text = stringResource(R.string.verba_ticket_subject), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = form.subject, onValueChange = { form = form.copy(subject = it.take(VerbaTicketForm.SUBJECT_MAX)) })
            Text(text = stringResource(R.string.verba_ticket_description), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = form.description, onValueChange = { form = form.copy(description = it) }, isMultiLine = true, minHeight = 120.dp)
            files.forEach { file ->
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
                    Text(text = file.upload.name, fontSize = 14.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_remove_attachment), onClick = { files = files - file })
                }
            }
            if (files.size < VerbaTicketForm.FILES_MAX) {
                VerbaSheetAction(icon = R.drawable.ic_ui_plus, label = stringResource(R.string.verba_chat_add), onClick = pickFiles)
            }
            Text(text = stringResource(R.string.verba_ticket_page), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = form.page, onValueChange = { form = form.copy(page = it.take(VerbaTicketForm.PAGE_MAX)) }, placeholder = "https://")
            TicketField(R.string.verba_ticket_type, shown.types, form.type) { choosing = VerbaTicketChoice.Type }
            TicketField(R.string.verba_task_priority, shown.priorities, form.priority) { choosing = VerbaTicketChoice.Priority }
            TicketField(R.string.verba_ticket_kind, shown.kinds, form.kind) { choosing = VerbaTicketChoice.Kind }
            if (shown.kinds.isNotEmpty()) {
                TicketField(R.string.verba_ticket_module, shown.modules, form.module) { choosing = VerbaTicketChoice.Module }
            }
            ToggleRow(label = stringResource(R.string.verba_ticket_mute), checked = form.isMutedForMe, onCheckedChange = { form = form.copy(isMutedForMe = it) })
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

@Composable
private fun TicketField(label: Int, options: List<VerbaTaskOption>, value: String?, onClick: () -> Unit) {
    if (options.isEmpty()) {
        return
    }
    HrPickerField(
        label = stringResource(label),
        value = options.firstOrNull { it.value == value }?.label?.let(::capitalised),
        placeholder = if (label == R.string.verba_ticket_module) stringResource(R.string.verba_ticket_module_hint) else "",
        icon = R.drawable.ic_ui_chevron_down,
        onClick = onClick,
    )
}

@Composable
private fun TicketOptions(options: List<VerbaTaskOption>, value: String?, none: String? = null, onPick: (String?) -> Unit) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.selectableGroup()) {
        none?.let { ChoiceRow(title = it, selected = value == null, onClick = { onPick(null) }) }
        options.forEach { option -> ChoiceRow(title = capitalised(option.label), selected = option.value == value, onClick = { onPick(option.value) }) }
    }
}

private fun capitalised(label: String): String = label.replaceFirstChar { it.uppercase() }

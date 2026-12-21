package io.aiku.droid.ui.verba

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.Stable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackReactionChoice
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.deleteSlack
import io.aiku.droid.data.api.editSlack
import io.aiku.droid.data.api.pinSlack
import io.aiku.droid.data.api.reactSlack
import io.aiku.droid.data.api.remindSlack
import io.aiku.droid.data.api.sendSlackFiles
import io.aiku.droid.data.api.slackVersions
import io.aiku.droid.data.api.transcribeVoice
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.mimeTypeOf
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.LocalDateTime
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaVoice

object VerbaSlackRules {
    const val FILE_MAX_BYTES = 95L * 1024L * 1024L
    const val MAX_FILES = 5

    fun isMine(message: VerbaSlackMessage, myId: Long): Boolean = myId > 0 && message.author.userId == myId

    fun canDelete(message: VerbaSlackMessage, myId: Long): Boolean = !message.isDeleted && !message.isSystem && isMine(message, myId)

    fun canEdit(message: VerbaSlackMessage, myId: Long): Boolean = canDelete(message, myId) && message.text.isNotBlank()

    fun canPin(message: VerbaSlackMessage, canWrite: Boolean): Boolean = canWrite && !message.isDeleted && !message.isSystem

    fun canTurnIntoWork(message: VerbaSlackMessage): Boolean = message.id > 0 && !message.isDeleted && !message.isSystem

    fun isAdding(message: VerbaSlackMessage, reaction: VerbaSlackReaction): Boolean = reaction.name !in message.myReactions

    fun fileLimit(maxFileBytes: Long?): Long = maxFileBytes?.takeIf { it > 0 } ?: FILE_MAX_BYTES

    fun sendLimit(maxFileBytes: Long?, maxLargeFileBytes: Long?): Long = maxLargeFileBytes?.takeIf { it > 0 } ?: fileLimit(maxFileBytes)

    fun isTooBig(upload: VerbaUpload, maxFileBytes: Long?, maxLargeFileBytes: Long? = null): Boolean = (upload.sizeBytes ?: 0L) > sendLimit(maxFileBytes, maxLargeFileBytes)

    fun largeAbove(maxFileBytes: Long?, maxLargeFileBytes: Long?): Long? = maxLargeFileBytes?.takeIf { it > 0 }?.let { fileLimit(maxFileBytes) }

    fun voiceNoteOf(recording: VerbaUpload, now: LocalDateTime): VerbaUpload =
        recording.copy(name = "voice-note-${now.format(java.time.format.DateTimeFormatter.ofPattern("yyyyMMdd-HHmmss"))}.m4a", mimeType = VerbaVoiceFormat.MIME_TYPE)
}

class VerbaSlackWriter(private val client: VerbaClient, private val channelId: Long, private val scope: CoroutineScope, private val onChanged: () -> Unit) {

    fun react(message: VerbaSlackMessage, choice: VerbaSlackReactionChoice, isAdding: Boolean, onDone: (VerbaChangeOutcome) -> Unit = {}) =
        change(onDone) { client.reactSlack(channelId, message.ts, choice, isAdding) }

    fun togglePin(message: VerbaSlackMessage, onDone: (VerbaChangeOutcome) -> Unit) = change(onDone) { client.pinSlack(channelId, message.ts, !message.isPinned) }

    fun edit(message: VerbaSlackMessage, text: String, onDone: (VerbaChangeOutcome) -> Unit) = change(onDone) { client.editSlack(channelId, message.ts, text.trim()) }

    fun delete(message: VerbaSlackMessage, onDone: (VerbaChangeOutcome) -> Unit) = change(onDone) { client.deleteSlack(channelId, message.ts) }

    suspend fun remind(message: VerbaSlackMessage, moment: LocalDateTime) = client.remindSlack(channelId, message.ts, moment)

    suspend fun versions(message: VerbaSlackMessage): List<VerbaVersionLine>? =
        (client.slackVersions(channelId, message.ts) as? GoodsOutResult.Loaded)?.value?.map { VerbaVersionLine(it.text, it.replacedAt) }

    private fun change(onDone: (VerbaChangeOutcome) -> Unit, call: suspend () -> GoodsOutResult<*>) {
        scope.launch {
            val result = call()
            if (result is GoodsOutResult.Loaded) {
                onChanged()
            }
            onDone(VerbaChatViewModel.changeOutcomeOf(result))
        }
    }
}

data class VerbaSlackOutboxState(
    val attachments: List<VerbaAttachmentDraft> = emptyList(),
    val tooBig: VerbaUpload? = null,
    val isSendingFiles: Boolean = false,
    val isSendingVoice: Boolean = false,
    val problem: String? = null,
    val progress: Float? = null,
) {
    val isBusy: Boolean get() = isSendingFiles || isSendingVoice
}

class VerbaSlackOutbox(
    private val client: VerbaClient,
    private val channelId: Long,
    private val threadTs: String?,
    private val scope: CoroutineScope,
    private val onSent: () -> Unit,
) {
    private val mutableState = MutableStateFlow(VerbaSlackOutboxState())
    val state: StateFlow<VerbaSlackOutboxState> = mutableState.asStateFlow()
    var maxFileBytes: Long? = null
    var maxLargeFileBytes: Long? = null

    fun attach(drafts: List<VerbaAttachmentDraft>) {
        val (fitting, tooBig) = drafts.partition { !VerbaSlackRules.isTooBig(it.upload, maxFileBytes, maxLargeFileBytes) }
        mutableState.update {
            it.copy(
                attachments = (it.attachments + fitting).distinctBy { file -> file.key }.take(VerbaSlackRules.MAX_FILES),
                tooBig = tooBig.firstOrNull()?.upload,
                problem = null,
            )
        }
    }

    fun remove(key: String) {
        mutableState.update { it.copy(attachments = it.attachments.filterNot { file -> file.key == key }, tooBig = null) }
    }

    fun sendFiles(text: String, isNotifyingEveryone: Boolean = false, isAlsoClearing: () -> Unit) {
        val current = mutableState.value
        if (current.attachments.isEmpty() || current.isBusy) {
            return
        }
        mutableState.update { it.copy(isSendingFiles = true, problem = null, tooBig = null, progress = null) }
        scope.launch {
            val result = client.sendSlackFiles(
                channelId,
                current.attachments.map { it.upload },
                text.trim(),
                threadTs,
                largeAbove = VerbaSlackRules.largeAbove(maxFileBytes, maxLargeFileBytes),
                isNotifyingEveryone = isNotifyingEveryone,
                onProgress = { fraction -> mutableState.update { it.copy(progress = fraction) } },
            )
            if (result is GoodsOutResult.Loaded) {
                mutableState.update { it.copy(isSendingFiles = false, attachments = emptyList(), progress = null) }
                isAlsoClearing()
                onSent()
            } else {
                mutableState.update { it.copy(isSendingFiles = false, problem = problemOf(result), progress = null) }
            }
        }
    }

    fun sendVoice(recording: VerbaUpload) {
        if (mutableState.value.isBusy) {
            return
        }
        val voice = VerbaSlackRules.voiceNoteOf(recording, LocalDateTime.now())
        mutableState.update { it.copy(isSendingVoice = true, problem = null) }
        scope.launch {
            val transcript = (client.transcribeVoice(voice) as? GoodsOutResult.Loaded)?.value.orEmpty()
            val result = client.sendSlackFiles(channelId, listOf(voice), transcript, threadTs)
            mutableState.update { it.copy(isSendingVoice = false, problem = if (result is GoodsOutResult.Loaded) null else problemOf(result)) }
            if (result is GoodsOutResult.Loaded) {
                onSent()
            }
        }
    }

    private fun problemOf(result: GoodsOutResult<*>): String = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason.orEmpty()
}

@Composable
fun rememberVerbaFilePicker(onPicked: (List<VerbaAttachmentDraft>) -> Unit): () -> Unit {
    val context = LocalContext.current
    val picker = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        onPicked(
            uris.take(VerbaSlackRules.MAX_FILES).map { uri ->
                val name = context.displayNameOf(uri)
                val mime = context.contentResolver.getType(uri) ?: mimeTypeOf(name) ?: "application/octet-stream"
                VerbaAttachmentDraft(key = uri.toString(), upload = VerbaUpload(name = name, mimeType = mime, sizeBytes = context.sizeOf(uri)) { context.contentResolver.openInputStream(uri) }, isImage = mime.startsWith("image/"))
            },
        )
    }
    return remember(picker) { { picker.launch(arrayOf("*/*")) } }
}

@Composable
fun VerbaSlackOutboxNotes(outbox: VerbaSlackOutboxState, maxFileBytes: Long?, onRemove: (String) -> Unit, maxLargeFileBytes: Long? = null) {
    val colors = LocalAikuColors.current
    if (outbox.attachments.isNotEmpty()) {
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 12.dp, vertical = 6.dp)) {
            outbox.attachments.forEach { file ->
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.clip(RoundedCornerShape(8.dp)).background(colors.surfaceMuted).padding(start = 8.dp)) {
                    Text(text = file.upload.name, fontSize = 12.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.widthIn(max = 140.dp))
                    HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_remove_attachment), onClick = { onRemove(file.key) })
                }
            }
        }
    }
    outbox.tooBig?.let { upload ->
        Text(
            text = stringResource(R.string.verba_attachment_too_big, upload.name, VerbaSlackRules.sendLimit(maxFileBytes, maxLargeFileBytes) / (1024L * 1024L)),
            fontSize = 12.sp,
            color = colors.danger,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp),
        )
    }
    outbox.problem?.let { problem ->
        Text(text = problem.ifBlank { stringResource(R.string.verba_chat_send_failed) }, fontSize = 12.sp, color = colors.danger, modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
    }
    when {
        outbox.isSendingVoice -> Text(text = stringResource(R.string.verba_slack_voice_sending), fontSize = 12.sp, color = colors.textSecondary, modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
        outbox.isSendingFiles -> VerbaSendingLine(progress = outbox.progress)
    }
}

@Stable
class VerbaSlackSheets {
    var actionsFor by mutableStateOf<VerbaSlackMessage?>(null)
    var versionsFor by mutableStateOf<VerbaSlackMessage?>(null)
    var editFor by mutableStateOf<VerbaSlackMessage?>(null)
    var deleteFor by mutableStateOf<VerbaSlackMessage?>(null)
}

@Composable
fun VerbaSlackMessageSheets(
    sheets: VerbaSlackSheets,
    writer: VerbaSlackWriter,
    myId: Long,
    canWrite: Boolean,
    onReplyInThread: ((VerbaSlackMessage) -> Unit)?,
    onMarkUnread: ((VerbaSlackMessage) -> Unit)? = null,
) {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val showOutcome = { done: Int, failed: Int ->
        { outcome: VerbaChangeOutcome ->
            when (outcome) {
                VerbaChangeOutcome.Done -> toasts.show(resources.getString(done), ToastKind.Success)
                is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(failed), ToastKind.Error)
            }
        }
    }
    val failedOnly = { outcome: VerbaChangeOutcome ->
        if (outcome is VerbaChangeOutcome.Refused) {
            toasts.show(outcome.reason ?: resources.getString(R.string.verba_slack_react_failed), ToastKind.Error)
        }
    }
    sheets.actionsFor?.let { message ->
        VerbaSlackMessageActionsSheet(
            message = message,
            onReact = { emoji -> writer.react(message, VerbaSlackReactionChoice.Emoji(emoji), isAdding = true, onDone = failedOnly) },
            onReplyInThread = onReplyInThread?.let { open -> { open(message) } },
            onEditedVersions = if (message.versionsUrl != null || message.isEdited) { { sheets.versionsFor = message } } else null,
            onTogglePin = if (VerbaSlackRules.canPin(message, canWrite)) {
                { writer.togglePin(message, showOutcome(if (message.isPinned) R.string.verba_unpinned else R.string.verba_pinned, R.string.verba_pin_failed)) }
            } else null,
            onEdit = if (VerbaSlackRules.canEdit(message, myId)) { { sheets.editFor = message } } else null,
            onDelete = if (VerbaSlackRules.canDelete(message, myId)) { { sheets.deleteFor = message } } else null,
            remind = { moment -> writer.remind(message, moment) },
            onDismiss = { sheets.actionsFor = null },
            onMarkUnread = onMarkUnread?.takeIf { VerbaUnreadRules.canMarkUnread(message, myId) }?.let { mark -> { mark(message) } },
        )
    }
    sheets.versionsFor?.let { message ->
        VerbaEditedVersionsSheet(current = message.text, load = { writer.versions(message) }, onDismiss = { sheets.versionsFor = null })
    }
    sheets.editFor?.let { message ->
        VerbaEditTextSheet(original = message.text, key = message.id, limit = VerbaTextLimit.Slack, onSave = { text, onDone -> writer.edit(message, text, onDone) }, onDismiss = { sheets.editFor = null })
    }
    sheets.deleteFor?.let { message ->
        VerbaDeleteMessageDialog(onDelete = { onDone -> writer.delete(message, onDone) }, onDismiss = { sheets.deleteFor = null })
    }
}

@Composable
fun VerbaSlackMessageActionsSheet(
    message: VerbaSlackMessage,
    onReact: (String) -> Unit,
    onReplyInThread: (() -> Unit)?,
    onEditedVersions: (() -> Unit)?,
    onTogglePin: (() -> Unit)?,
    onEdit: (() -> Unit)?,
    onDelete: (() -> Unit)?,
    remind: suspend (LocalDateTime) -> GoodsOutResult<VerbaReminderAnswer>,
    onDismiss: () -> Unit,
    onMarkUnread: (() -> Unit)? = null,
) {
    val colors = LocalAikuColors.current
    val clipboard = LocalClipboard.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val close = { action: () -> Unit -> { action(); onDismiss() } }
    var isPickingReaction by remember { mutableStateOf(false) }

    AikuBottomSheet(title = message.text.take(80).ifBlank { stringResource(R.string.verba_message_actions) }, onDismiss = onDismiss) {
        if (isPickingReaction) {
            VerbaReactionPicker(onPick = { emoji -> close { onReact(emoji) }() })
            return@AikuBottomSheet
        }
        Row(horizontalArrangement = Arrangement.SpaceEvenly, verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(vertical = 8.dp)) {
            VERBA_QUICK_REACTIONS.forEach { emoji ->
                Text(text = emoji, fontSize = 26.sp, modifier = Modifier.clip(CircleShape).clickable(role = Role.Button, onClick = close { onReact(emoji) }).padding(8.dp))
            }
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(44.dp)
                    .clip(CircleShape)
                    .background(colors.surfaceMuted)
                    .clickable(role = Role.Button, onClickLabel = stringResource(R.string.verba_reaction_more)) { isPickingReaction = true },
            ) {
                Icon(painter = painterResource(R.drawable.ic_verba_smile), contentDescription = stringResource(R.string.verba_reaction_more), tint = colors.textSecondary, modifier = Modifier.size(22.dp))
            }
        }
        RowDivider()
        onReplyInThread?.let { VerbaSheetAction(icon = R.drawable.ic_ui_chat, label = stringResource(R.string.verba_action_reply_thread), onClick = close(it)) }
        if (message.text.isNotBlank()) {
            VerbaSheetAction(
                icon = R.drawable.ic_verba_copy,
                label = stringResource(R.string.verba_action_copy),
                onClick = close {
                    scope.launch {
                        clipboard.setClipEntry(androidx.compose.ui.platform.ClipEntry(android.content.ClipData.newPlainText("verba", message.text)))
                        toasts.show(resources.getString(R.string.verba_copied), ToastKind.Info)
                    }
                },
            )
        }
        onMarkUnread?.let { VerbaSheetAction(icon = R.drawable.ic_ui_mail, label = stringResource(R.string.verba_mark_unread), onClick = close(it)) }
        onTogglePin?.let { VerbaSheetAction(icon = R.drawable.ic_verba_pin, label = stringResource(if (message.isPinned) R.string.verba_action_unpin else R.string.verba_action_pin), onClick = close(it)) }
        if (VerbaSlackRules.canTurnIntoWork(message)) {
            VerbaMessageWorkActions(origin = VerbaMessageOrigin(VerbaRecordSource.SLACK, message.id, message.text), onDone = onDismiss)
        }
        VerbaRemindActions(remind = remind, onDone = onDismiss)
        onEditedVersions?.let { VerbaSheetAction(icon = R.drawable.ic_fa_history, label = stringResource(R.string.verba_versions_title), onClick = close(it)) }
        onEdit?.let { VerbaSheetAction(icon = R.drawable.ic_ui_edit, label = stringResource(R.string.verba_action_edit), onClick = close(it)) }
        onDelete?.let { VerbaSheetAction(icon = R.drawable.ic_ui_trash, label = stringResource(R.string.verba_action_delete), onClick = close(it), tint = colors.danger) }
        Spacer(modifier = Modifier.padding(bottom = 8.dp))
    }
}

@Composable
fun VerbaSlackFiles(message: VerbaSlackMessage) {
    val listed = message.fileList
    val voiceFile = listed.firstOrNull { it.audioType != null && it.url != null }
    val files = listed.filterNot { it === voiceFile }.mapNotNull { it.asFile() }
    if (files.isEmpty() && voiceFile == null) {
        return
    }
    val colors = LocalAikuColors.current
    Column(verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.padding(top = 2.dp)) {
        voiceFile?.url?.let { url ->
            VerbaVoicePlayer(
                message = VerbaMessage(id = VerbaDirectSlackRules.localIdOf(message.id), userId = message.author.userId ?: 0L),
                voice = VerbaVoice(url = url, listenedBy = message.voiceListenedBy),
                textColour = colors.text,
            )
        }
        files.filter { it.isImage }.takeIf { it.isNotEmpty() }?.let { VerbaAttachmentImages(files = it) }
        files.filterNot { it.isImage }.forEach { VerbaFileChip(file = it, textColour = colors.text) }
    }
}

@Composable
fun VerbaSendingLine(progress: Float?) {
    val text = progress?.takeIf { it > 0f }?.let { stringResource(R.string.verba_attachment_sending_progress, (it * PERCENT).toInt()) }
        ?: stringResource(R.string.verba_attachment_sending)
    Text(text = text, fontSize = 12.sp, color = LocalAikuColors.current.textSecondary, modifier = Modifier.padding(horizontal = 16.dp, vertical = 4.dp))
}

private const val PERCENT = 100

package io.aiku.droid.ui.verba

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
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
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackReaction
import io.aiku.droid.data.api.VerbaSlackReactionChoice
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.deleteSlack
import io.aiku.droid.data.api.editSlack
import io.aiku.droid.data.api.forwardSlack
import io.aiku.droid.data.api.pinSlack
import io.aiku.droid.data.api.ownSlackText
import io.aiku.droid.data.api.reactSlack
import io.aiku.droid.data.api.remindSlack
import io.aiku.droid.data.api.slackVersions
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.mimeTypeOf
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch
import java.time.LocalDateTime
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaVoice

object VerbaSlackRules {
    const val FILE_MAX_BYTES = 95L * 1024L * 1024L

    fun isMine(message: VerbaSlackMessage, myId: Long): Boolean = myId > 0 && message.author.userId == myId

    fun canDelete(message: VerbaSlackMessage, myId: Long): Boolean = !message.isDeleted && !message.isSystem && isMine(message, myId)

    fun canEdit(message: VerbaSlackMessage, myId: Long): Boolean = canDelete(message, myId) && message.text.isNotBlank() && !message.isGap

    fun canPin(message: VerbaSlackMessage, canWrite: Boolean): Boolean = canWrite && !message.isDeleted && !message.isSystem

    fun canTurnIntoWork(message: VerbaSlackMessage): Boolean = message.id > 0 && !message.isDeleted && !message.isSystem

    fun canForward(message: VerbaSlackMessage): Boolean {
        val files = message.fileList
        return message.id > 0 && message.ts.isNotBlank() && !message.isDeleted && !message.isSystem && !message.isGap &&
            files.none { it.audioType != null } && (message.text.isNotBlank() || files.isNotEmpty())
    }

    fun isAdding(message: VerbaSlackMessage, reaction: VerbaSlackReaction): Boolean = reaction.name !in message.myReactions

    fun fileLimit(maxFileBytes: Long?): Long = maxFileBytes?.takeIf { it > 0 } ?: FILE_MAX_BYTES

    fun sendLimit(maxFileBytes: Long?, maxLargeFileBytes: Long?): Long = maxLargeFileBytes?.takeIf { it > 0 } ?: fileLimit(maxFileBytes)

    fun isTooBig(upload: VerbaUpload, maxFileBytes: Long?, maxLargeFileBytes: Long? = null): Boolean = (upload.sizeBytes ?: 0L) > sendLimit(maxFileBytes, maxLargeFileBytes)

    fun largeAbove(maxFileBytes: Long?, maxLargeFileBytes: Long?): Long? = maxLargeFileBytes?.takeIf { it > 0 }?.let { fileLimit(maxFileBytes) }

    fun voiceNoteOf(recording: VerbaUpload, now: LocalDateTime): VerbaUpload =
        recording.copy(name = "voice-message-${now.format(java.time.format.DateTimeFormatter.ofPattern("yyyy-MM-dd-HHmmss"))}.${VerbaVoiceFormat.EXTENSION}", mimeType = VerbaVoiceFormat.MIME_TYPE)
}

class VerbaSlackWriter(private val client: VerbaClient, private val channelId: Long, private val scope: CoroutineScope, private val onChanged: () -> Unit) {

    fun react(message: VerbaSlackMessage, choice: VerbaSlackReactionChoice, isAdding: Boolean, onDone: (VerbaChangeOutcome) -> Unit = {}) =
        change(onDone) { client.reactSlack(channelId, message.ts, choice, isAdding) }

    fun togglePin(message: VerbaSlackMessage, onDone: (VerbaChangeOutcome) -> Unit) = change(onDone) { client.pinSlack(channelId, message.ts, !message.isPinned) }

    fun edit(message: VerbaSlackMessage, text: String, isNotifyingEveryone: Boolean, onDone: (VerbaDelivery) -> Unit) {
        scope.launch {
            val result = client.editSlack(channelId, message.ts, text.trim(), isNotifyingEveryone)
            if (result is GoodsOutResult.Loaded) {
                onChanged()
            }
            onDone(VerbaDelivery.of(result))
        }
    }

    fun delete(message: VerbaSlackMessage, onDone: (VerbaChangeOutcome) -> Unit) = change(onDone) { client.deleteSlack(channelId, message.ts) }

    fun forward(message: VerbaSlackMessage, conversationUlid: String, keys: VerbaForwardKeys, onDone: (VerbaChangeOutcome) -> Unit) {
        val key = keys.keyFor(conversationUlid)
        scope.launch {
            val result = client.forwardSlack(channelId, message.ts, conversationUlid, key)
            keys.settle(conversationUlid, result)
            onDone(VerbaChatViewModel.changeOutcomeOf(result))
        }
    }

    suspend fun ownText(message: VerbaSlackMessage): GoodsOutResult<String> = client.ownSlackText(channelId, message.ts)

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

@Composable
fun rememberVerbaFilePicker(onPicked: (List<VerbaAttachmentDraft>) -> Unit): () -> Unit {
    val context = LocalContext.current.applicationContext
    val picker = rememberLauncherForActivityResult(ActivityResultContracts.OpenMultipleDocuments()) { uris ->
        onPicked(
            uris.map { uri ->
                val name = context.displayNameOf(uri)
                val mime = context.contentResolver.getType(uri) ?: mimeTypeOf(name) ?: "application/octet-stream"
                VerbaAttachmentDraft(key = uri.toString(), upload = VerbaUpload(name = name, mimeType = mime, sizeBytes = context.sizeOf(uri)) { context.contentResolver.openInputStream(uri) }, isImage = mime.startsWith("image/"))
            },
        )
    }
    return remember(picker) { { picker.launch(arrayOf("*/*")) } }
}

@Stable
class VerbaSlackSheets {
    var actionsFor by mutableStateOf<VerbaSlackMessage?>(null)
    var versionsFor by mutableStateOf<VerbaSlackMessage?>(null)
    var editFor by mutableStateOf<VerbaSlackMessage?>(null)
    var deleteFor by mutableStateOf<VerbaSlackMessage?>(null)
    var forwardFor by mutableStateOf<VerbaSlackMessage?>(null)
}

@Composable
fun VerbaSlackMessageSheets(
    sheets: VerbaSlackSheets,
    writer: VerbaSlackWriter,
    myId: Long,
    write: VerbaSlackWrite?,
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
            onReact = { emoji -> writer.react(message, VerbaCustomEmoji.nameOf(emoji)?.let { VerbaSlackReactionChoice.Named(it) } ?: VerbaSlackReactionChoice.Emoji(emoji), isAdding = true, onDone = failedOnly) },
            onReplyInThread = onReplyInThread?.let { open -> { open(message) } },
            onForward = if (VerbaSlackRules.canForward(message)) { { sheets.forwardFor = message } } else null,
            onEditedVersions = if (message.versionsUrl != null || message.isEdited) { { sheets.versionsFor = message } } else null,
            onTogglePin = if (VerbaSlackRules.canPin(message, canWrite = write == null || write.allowed)) {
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
        VerbaSlackEditSheet(message = message, write = write, writer = writer, onDismiss = { sheets.editFor = null })
    }
    sheets.deleteFor?.let { message ->
        VerbaDeleteMessageDialog(onDelete = { onDone -> writer.delete(message, onDone) }, onDismiss = { sheets.deleteFor = null })
    }
    sheets.forwardFor?.let { message ->
        val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
        VerbaForwardSheet(
            hub = hub,
            myId = hub.settings?.userId?.takeIf { it > 0 } ?: myId,
            onPick = { target, keys, onDone -> writer.forward(message, target.ulid, keys, onDone) },
            onDismiss = { sheets.forwardFor = null },
        )
    }
}

@Composable
fun VerbaSlackMessageActionsSheet(
    message: VerbaSlackMessage,
    onReact: (String) -> Unit,
    onReplyInThread: (() -> Unit)?,
    onForward: (() -> Unit)?,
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
        onForward?.let { VerbaSheetAction(icon = R.drawable.ic_verba_forward, label = stringResource(R.string.verba_action_forward), onClick = close(it)) }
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
        VerbaCopyImageAction(pictures = VerbaPictures.of(message), onDone = onDismiss)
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

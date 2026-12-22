package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaDeskOperation
import io.aiku.droid.data.api.VerbaDetachPreview
import io.aiku.droid.data.api.VerbaSlackChannelHeader
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.data.api.VerbaSlackMessage
import io.aiku.droid.data.api.VerbaSlackWrite
import io.aiku.droid.data.api.attachToSlack
import io.aiku.droid.data.api.changeSlackDesk
import io.aiku.droid.data.api.detachFromSlack
import io.aiku.droid.data.api.detachPreview
import io.aiku.droid.data.api.inviteToSlackDesk
import io.aiku.droid.data.api.joinSlackDesk
import io.aiku.droid.data.api.pinSlack
import io.aiku.droid.data.api.setDeskListed
import io.aiku.droid.data.api.slackPins
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.CheckboxRow
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import java.text.Normalizer

data class VerbaDeskOptions(
    val canAddPeople: Boolean = false,
    val canChangeTopic: Boolean = false,
    val canRename: Boolean = false,
    val canLeave: Boolean = false,
    val canArchive: Boolean = false,
    val canJoin: Boolean = false,
    val listing: Boolean? = null,
    val canMoveToVerba: Boolean = false,
) {
    val isEmpty: Boolean get() = this == VerbaDeskOptions()
}

object VerbaDeskOptionRules {
    const val NAME_MAX_LENGTH = 80
    const val TOPIC_MAX_LENGTH = 250

    fun of(header: VerbaSlackChannelHeader, isVerbaAdmin: Boolean, isAttachedToVerba: Boolean): VerbaDeskOptions {
        if (header.isDirect) {
            return VerbaDeskOptions()
        }
        val allowed = header.options
        if (allowed != null) {
            return VerbaDeskOptions(
                canAddPeople = allowed.canAddPeople,
                canChangeTopic = allowed.canChangeTopic,
                canRename = allowed.canRename,
                canLeave = allowed.canLeave,
                canArchive = allowed.canArchive,
                canJoin = allowed.canJoin,
                listing = header.isListed?.takeIf { header.isPrivate && !header.isArchived },
                canMoveToVerba = allowed.canMoveToVerba,
            )
        }
        if (header.isArchived) {
            return VerbaDeskOptions()
        }
        val hasOwnWrite = header.write.allowed && header.write.reason == null
        val isMember = header.isMine == true
        return VerbaDeskOptions(
            canAddPeople = hasOwnWrite,
            canChangeTopic = header.write.canSend || isVerbaAdmin,
            canRename = isVerbaAdmin,
            canLeave = isMember && hasOwnWrite,
            canArchive = isMember && hasOwnWrite,
            listing = header.isListed?.takeIf { header.isPrivate },
            canMoveToVerba = isVerbaAdmin && !header.isPrivate && !isAttachedToVerba,
        )
    }

    fun addable(write: VerbaSlackWrite): List<VerbaSlackMentionable> {
        val people = write.people.filterNot { it.id.startsWith("!") || it.label.isBlank() }
        return people.filter { it.outside }.ifEmpty { people }
    }

    fun deskName(text: String): String =
        text.trim().lowercase().replace("#", "").split(Regex("\\s+")).filter { it.isNotEmpty() }.joinToString("-").take(NAME_MAX_LENGTH)

    fun slackChannelName(text: String): String {
        val plain = Normalizer.normalize(text, Normalizer.Form.NFD).replace(Regex("\\p{M}+"), "").lowercase()
        return plain.replace(Regex("[^a-z0-9_-]+"), "-").trim('-').take(NAME_MAX_LENGTH)
    }
}

private enum class VerbaDeskText(val operation: String) {
    Topic(VerbaDeskOperation.TOPIC),
    Description(VerbaDeskOperation.DESCRIPTION),
}

@Composable
private fun VerbaAddSlackPeopleSheet(header: VerbaSlackChannelHeader, onAdded: () -> Unit, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val client = LocalVerbaClient.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var query by remember { mutableStateOf("") }
    var chosen by remember { mutableStateOf(emptySet<String>()) }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    val people = VerbaDeskOptionRules.addable(header.write)
        .filter { it.id in chosen || hub.isCalled(null, it.label, query) }
        .sortedWith(compareByDescending<VerbaSlackMentionable> { it.id in chosen }.thenBy { hub.nameOf(null, it.label).lowercase() })
    AikuBottomSheet(
        title = stringResource(R.string.verba_add_people),
        onDismiss = onDismiss,
        pinnedTop = { SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_find_coworker)) },
        footer = {
            AikuButton(
                text = if (chosen.isEmpty()) stringResource(R.string.verba_add_people) else stringResource(R.string.verba_add_people_count, chosen.size),
                enabled = chosen.isNotEmpty(),
                isLoading = isSaving,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    isSaving = true
                    problem = null
                    scope.launch {
                        val result = client.inviteToSlackDesk(header.id, chosen.toList())
                        isSaving = false
                        onAdded()
                        if (result is GoodsOutResult.Loaded) {
                            onDismiss()
                        } else {
                            problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_add_people_failed)
                        }
                    }
                },
            )
        },
    ) {
        problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        if (people.isEmpty()) {
            Text(text = stringResource(R.string.verba_add_people_none), fontSize = 14.sp, color = colors.textSecondary, modifier = Modifier.padding(vertical = 12.dp))
        }
        people.take(MAX_PEOPLE_SHOWN).forEach { person ->
            CheckboxRow(
                label = hub.nameOf(null, person.label),
                checked = person.id in chosen,
                onCheckedChange = { isChecked -> chosen = if (isChecked) chosen + person.id else chosen - person.id },
            )
        }
    }
}

private const val MAX_PEOPLE_SHOWN = 60

@Composable
fun VerbaDeskOptionsCard(header: VerbaSlackChannelHeader, isVerbaAdmin: Boolean, isAttachedToVerba: Boolean, onChanged: () -> Unit, onGone: () -> Unit) {
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val options = VerbaDeskOptionRules.of(header, isVerbaAdmin, isAttachedToVerba)
    var isAddingPeople by remember { mutableStateOf(false) }
    var textOpen by remember { mutableStateOf<VerbaDeskText?>(null) }
    var isRenameOpen by remember { mutableStateOf(false) }
    var isArchiveAsked by remember { mutableStateOf(false) }
    var isMoveOpen by remember { mutableStateOf(false) }
    var listing by remember(header.isListed) { mutableStateOf(options.listing) }
    var isChangingListing by remember { mutableStateOf(false) }
    if (options.isEmpty) {
        return
    }
    val refuse = { result: GoodsOutResult<*> ->
        toasts.show((VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
    }
    val shape = RoundedCornerShape(12.dp)
    Column(modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape).padding(horizontal = 14.dp, vertical = 4.dp)) {
        if (options.canJoin) {
            VerbaSheetAction(
                icon = R.drawable.ic_verba_person_add,
                label = stringResource(R.string.verba_join),
                onClick = {
                    scope.launch {
                        val result = client.joinSlackDesk(header.id)
                        if (result is GoodsOutResult.Loaded) {
                            onChanged()
                        } else {
                            refuse(result)
                        }
                    }
                },
            )
        }
        if (options.canAddPeople) {
            VerbaSheetAction(icon = R.drawable.ic_verba_person_add, label = stringResource(R.string.verba_add_people), onClick = { isAddingPeople = true })
        }
        if (options.canChangeTopic) {
            VerbaSheetAction(icon = R.drawable.ic_ui_chat, label = stringResource(R.string.verba_desk_change_topic), onClick = { textOpen = VerbaDeskText.Topic })
            VerbaSheetAction(icon = R.drawable.ic_ui_edit, label = stringResource(R.string.verba_desk_change_description), onClick = { textOpen = VerbaDeskText.Description })
        }
        if (options.canRename) {
            VerbaSheetAction(icon = R.drawable.ic_ui_edit, label = stringResource(R.string.verba_desk_rename), onClick = { isRenameOpen = true })
        }
        listing?.let { isListed ->
            VerbaSheetAction(
                icon = if (isListed) R.drawable.ic_eye_off else R.drawable.ic_eye,
                label = stringResource(if (isListed) R.string.verba_desk_hide_name else R.string.verba_desk_show_name),
                onClick = {
                    if (isChangingListing) {
                        return@VerbaSheetAction
                    }
                    isChangingListing = true
                    listing = !isListed
                    scope.launch {
                        val result = client.setDeskListed(header.id, !isListed)
                        isChangingListing = false
                        if (result is GoodsOutResult.Loaded) {
                            listing = result.value
                            toasts.show(resources.getString(if (result.value) R.string.verba_desk_listed_toast else R.string.verba_desk_unlisted_toast), ToastKind.Success)
                        } else {
                            listing = isListed
                            refuse(result)
                        }
                    }
                },
            )
            Text(
                text = stringResource(if (isListed) R.string.verba_desk_listed_note else R.string.verba_desk_unlisted_note),
                fontSize = 12.sp,
                color = colors.textSecondary,
                modifier = Modifier.padding(start = 36.dp, bottom = 6.dp),
            )
        }
        if (options.canMoveToVerba) {
            VerbaSheetAction(icon = R.drawable.ic_fa_arrow_from_left, label = stringResource(R.string.verba_move_to_verba), onClick = { isMoveOpen = true })
        }
        if (options.canLeave) {
            VerbaSheetAction(
                icon = R.drawable.ic_fa_sign_out,
                label = stringResource(R.string.verba_desk_leave),
                onClick = {
                    scope.launch {
                        val result = client.changeSlackDesk(header.id, VerbaDeskOperation.LEAVE)
                        if (result is GoodsOutResult.Loaded) {
                            toasts.show(resources.getString(R.string.verba_desk_left, header.name.orEmpty()), ToastKind.Info, resources.getString(R.string.verba_undo)) {
                                scope.launch { client.joinSlackDesk(header.id) }
                            }
                            onGone()
                        } else {
                            refuse(result)
                        }
                    }
                },
            )
        }
        if (options.canArchive) {
            VerbaSheetAction(icon = R.drawable.ic_verba_archive, label = stringResource(R.string.verba_archive), tint = colors.danger, onClick = { isArchiveAsked = true })
        }
    }

    if (isAddingPeople) {
        VerbaAddSlackPeopleSheet(header = header, onAdded = onChanged, onDismiss = { isAddingPeople = false })
    }
    textOpen?.let { field ->
        val isTopic = field == VerbaDeskText.Topic
        VerbaEditTextSheet(
            original = (if (isTopic) header.topic else header.purpose).orEmpty(),
            key = "${field.operation}-${header.id}",
            title = stringResource(if (isTopic) R.string.verba_desk_topic else R.string.verba_ticket_description),
            savedMessage = stringResource(if (isTopic) R.string.verba_desk_topic_changed else R.string.verba_desk_description_changed),
            allowsBlank = true,
            maxLength = VerbaDeskOptionRules.TOPIC_MAX_LENGTH,
            onSave = { text, onDone ->
                scope.launch {
                    val result = client.changeSlackDesk(header.id, field.operation, text = text.trim())
                    if (result is GoodsOutResult.Loaded) {
                        onChanged()
                    }
                    onDone(VerbaChatViewModel.changeOutcomeOf(result, field = "text"))
                }
            },
            onDismiss = { textOpen = null },
        )
    }
    if (isRenameOpen) {
        VerbaEditTextSheet(
            original = header.name.orEmpty(),
            key = "rename-${header.id}",
            title = stringResource(R.string.verba_desk_rename),
            maxLength = VerbaDeskOptionRules.NAME_MAX_LENGTH,
            onSave = { text, onDone ->
                val name = VerbaDeskOptionRules.deskName(text)
                scope.launch {
                    val result = client.changeSlackDesk(header.id, VerbaDeskOperation.RENAME, name = name)
                    if (result is GoodsOutResult.Loaded) {
                        toasts.show(resources.getString(R.string.verba_desk_renamed, name), ToastKind.Success)
                        onChanged()
                        isRenameOpen = false
                    } else {
                        onDone(VerbaChatViewModel.changeOutcomeOf(result, field = "name"))
                    }
                }
            },
            onDismiss = { isRenameOpen = false },
        )
    }
    if (isArchiveAsked) {
        ConfirmDialog(
            title = stringResource(R.string.verba_desk_archive_question, header.name.orEmpty()),
            body = stringResource(R.string.verba_desk_archive_body),
            confirmLabel = stringResource(R.string.verba_archive),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_verba_archive),
            onConfirm = {
                isArchiveAsked = false
                scope.launch {
                    val result = client.changeSlackDesk(header.id, VerbaDeskOperation.ARCHIVE)
                    if (result is GoodsOutResult.Loaded) {
                        toasts.show(resources.getString(R.string.verba_desk_archived, header.name.orEmpty()), ToastKind.Info)
                        onChanged()
                    } else {
                        refuse(result)
                    }
                }
            },
            onDismiss = { isArchiveAsked = false },
        )
    }
    if (isMoveOpen) {
        VerbaMoveToVerbaSheet(channelId = header.id, name = header.name.orEmpty(), onDismiss = { isMoveOpen = false })
    }
}

@Composable
fun VerbaMoveToVerbaSheet(channelId: Long, name: String, onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val colors = LocalAikuColors.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    var preview by remember { mutableStateOf<VerbaDetachPreview?>(null) }
    var problem by remember { mutableStateOf<String?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    var hasStarted by remember { mutableStateOf(false) }
    LaunchedEffect(channelId) {
        when (val result = client.detachPreview(channelId)) {
            is GoodsOutResult.Loaded -> {
                preview = result.value
                hasStarted = result.value.isCopying
            }
            else -> problem = resources.getString(R.string.verba_move_failed)
        }
    }
    val counts = preview?.counts
    AikuBottomSheet(
        title = stringResource(R.string.verba_move_question, name),
        onDismiss = onDismiss,
        footer = {
            if (!hasStarted) {
                AikuButton(
                    text = stringResource(R.string.verba_move_to_verba),
                    icon = R.drawable.ic_fa_arrow_from_left,
                    enabled = counts != null,
                    isLoading = isBusy,
                    modifier = Modifier.fillMaxWidth(),
                    onClick = {
                        isBusy = true
                        problem = null
                        scope.launch {
                            val result = client.detachFromSlack(channelId)
                            isBusy = false
                            if (result is GoodsOutResult.Loaded) {
                                hasStarted = true
                            } else {
                                problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed)
                            }
                        }
                    },
                )
            }
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(bottom = 8.dp)) {
            val note = @Composable { text: String -> Text(text = text, fontSize = 13.sp, color = colors.textSecondary) }
            when {
                hasStarted -> note(stringResource(R.string.verba_move_copying))
                counts != null -> {
                    note(stringResource(R.string.verba_move_counts, counts.messages.toInt(), counts.files.toInt(), counts.members.toInt()))
                    note(stringResource(R.string.verba_move_note))
                    preview?.lastProblem?.let { Text(text = stringResource(R.string.verba_move_last_problem, it), fontSize = 12.sp, color = colors.danger) }
                }
                problem == null -> note(stringResource(R.string.verba_move_counting))
            }
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

@Composable
fun VerbaAttachSlackSheet(conversation: VerbaConversation, title: String, onAttached: () -> Unit, onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val colors = LocalAikuColors.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    var name by remember { mutableStateOf(VerbaDeskOptionRules.slackChannelName(title)) }
    var problem by remember { mutableStateOf<String?>(null) }
    var isBusy by remember { mutableStateOf(false) }
    AikuBottomSheet(
        title = stringResource(R.string.verba_connect_slack_question, title),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_connect_slack),
                icon = R.drawable.ic_verba_link,
                enabled = name.isNotEmpty(),
                isLoading = isBusy,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    isBusy = true
                    problem = null
                    scope.launch {
                        val result = client.attachToSlack(conversation.ulid, VerbaDeskOptionRules.slackChannelName(name))
                        isBusy = false
                        if (result is GoodsOutResult.Loaded) {
                            toasts.show(resources.getString(R.string.verba_connected_slack), ToastKind.Success)
                            onAttached()
                            onDismiss()
                        } else {
                            problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed)
                        }
                    }
                },
            )
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(bottom = 8.dp)) {
            Text(
                text = stringResource(if (conversation.isOpen) R.string.verba_connect_slack_public else R.string.verba_connect_slack_private),
                fontSize = 13.sp,
                color = colors.textSecondary,
            )
            Text(text = stringResource(R.string.verba_connect_slack_note), fontSize = 13.sp, color = colors.textSecondary)
            Text(text = stringResource(R.string.verba_connect_slack_name), fontSize = 13.sp, color = colors.text)
            PlainTextField(
                value = name,
                onValueChange = {
                    name = it.lowercase().replace(Regex("[^\\p{Ll}\\p{Lo}\\p{N}_-]+"), "-").take(VerbaDeskOptionRules.NAME_MAX_LENGTH)
                    problem = null
                },
                placeholder = stringResource(R.string.verba_connect_slack_name),
            )
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

@Composable
fun VerbaSlackPinnedSheet(channelId: Long, canWrite: Boolean, onOpen: (VerbaSlackMessage) -> Unit, onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val staff = LocalStaff.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: staff.userId
    var pinned by remember { mutableStateOf<List<VerbaSlackMessage>?>(null) }
    var hasProblem by remember { mutableStateOf(false) }
    LaunchedEffect(channelId) {
        when (val result = client.slackPins(channelId)) {
            is GoodsOutResult.Loaded -> pinned = result.value
            else -> hasProblem = true
        }
    }
    val shown = pinned.orEmpty()
    val rows = shown.mapNotNull { slack -> VerbaDirectSlackRules.asMessage(slack.copy(isPinned = true), "", myId)?.let { it to slack } }
    VerbaPinnedSheet(
        pinned = rows.map { it.first },
        isLoading = pinned == null && !hasProblem,
        hasProblem = hasProblem,
        hub = hub,
        onOpen = { message -> rows.firstOrNull { it.first.id == message.id }?.let { onOpen(it.second) } },
        onUnpin = if (canWrite) {
            { message ->
                rows.firstOrNull { it.first.id == message.id }?.second?.let { slack ->
                    pinned = pinned?.filterNot { it.id == slack.id }
                    scope.launch {
                        val result = client.pinSlack(channelId, slack.ts, false)
                        if (result is GoodsOutResult.Loaded) {
                            toasts.show(resources.getString(R.string.verba_unpinned), ToastKind.Success)
                        } else {
                            pinned = shown
                            toasts.show(resources.getString(R.string.verba_pin_failed), ToastKind.Error)
                        }
                    }
                }
            }
        } else {
            null
        },
        onDismiss = onDismiss,
    )
}

object VerbaSlackFocus {
    fun needsOlder(focusTs: String, messages: List<VerbaSlackMessage>, hasOlder: Boolean): Boolean {
        if (!hasOlder || messages.any { it.ts == focusTs }) {
            return false
        }
        val oldest = messages.minOfOrNull { it.ts.toDoubleOrNull() ?: Double.MAX_VALUE } ?: return false
        val target = focusTs.toDoubleOrNull() ?: return false
        return oldest > target
    }
}

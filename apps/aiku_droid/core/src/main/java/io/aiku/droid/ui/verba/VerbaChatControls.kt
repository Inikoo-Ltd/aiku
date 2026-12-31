package io.aiku.droid.ui.verba

import android.content.res.Resources
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaOpenChannel
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.data.api.VerbaSlackChannel
import io.aiku.droid.data.api.VerbaSlackDirectoryDesk
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.addMembers
import io.aiku.droid.data.api.archive
import io.aiku.droid.data.api.archiveSlackDirect
import io.aiku.droid.data.api.askToJoinSlackDesk
import io.aiku.droid.data.api.joinOpenChannel
import io.aiku.droid.data.api.joinSlackDesk
import io.aiku.droid.data.api.leaveGroup
import io.aiku.droid.data.api.leaveSlackGroup
import io.aiku.droid.data.api.markRead
import io.aiku.droid.data.api.markSlackChannelRead
import io.aiku.droid.data.api.markSlackUnread
import io.aiku.droid.data.api.markUnread
import io.aiku.droid.data.api.openChannels
import io.aiku.droid.data.api.removeDeskPhoto
import io.aiku.droid.data.api.removeMember
import io.aiku.droid.data.api.setDeskPhoto
import io.aiku.droid.data.api.setMembersCanInvite
import io.aiku.droid.data.api.setMuted
import io.aiku.droid.data.api.setOpenToEveryone
import io.aiku.droid.data.api.setWatching
import io.aiku.droid.data.api.slackDirectory
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.CheckboxRow
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastState
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaChatRoute
import io.aiku.droid.ui.navigation.VerbaSlackChatRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.launch

object VerbaGroupRules {
    fun isGroup(conversation: VerbaConversation): Boolean = !conversation.isDirect && !conversation.isOps && conversation.team == null

    fun canLeave(conversation: VerbaConversation): Boolean = conversation.canLeave?.let { it && conversation.myLeftAt == null } ?: canLeaveBefore(conversation)

    fun canArchive(conversation: VerbaConversation): Boolean = conversation.team == null && !conversation.isAlertsFeed

    fun leaveNoteOf(conversation: VerbaConversation): Int = when {
        conversation.contextType in RECORDS_THAT_OPEN_THEIR_CHAT -> R.string.verba_leave_note_record
        conversation.isOps -> R.string.verba_leave_note
        conversation.isUnnamedGroup -> R.string.verba_leave_note_group
        conversation.isOpen || conversation.team != null -> R.string.verba_leave_note_open
        else -> R.string.verba_leave_note_invite
    }

    fun sectionOf(conversation: VerbaConversation): String = when {
        conversation.isOps -> VerbaSections.OPS
        conversation.isUnnamedGroup -> VerbaSections.VERBS
        else -> VerbaSections.DESKS
    }

    private val RECORDS_THAT_OPEN_THEIR_CHAT = setOf("Order", "DeliveryNote", "PickingSession", "ReturnDeliveryNote")

    private fun canLeaveBefore(conversation: VerbaConversation): Boolean = isGroup(conversation) && !conversation.isAlertsFeed && conversation.myLeftAt == null && (conversation.isOpen || conversation.canInvite)

    fun canWatch(conversation: VerbaConversation): Boolean = conversation.myLeftAt == null && !conversation.isDirect

    fun invitable(conversation: VerbaConversation, coworkers: List<io.aiku.droid.data.api.VerbaCoworker>, myId: Long): List<io.aiku.droid.data.api.VerbaCoworker> {
        val inside = conversation.participants.map { it.id }.toSet()
        return coworkers.filter { it.id != myId && it.id !in inside }
    }

    fun matches(name: String, topic: String?, query: String): Boolean {
        val wanted = query.trim().removePrefix("#")
        return wanted.isBlank() || name.contains(wanted, ignoreCase = true) || topic?.contains(wanted, ignoreCase = true) == true
    }
}

class VerbaConversationControls(
    private val client: VerbaClient,
    private val hub: VerbaHubController,
    private val toasts: ToastState,
    private val resources: Resources,
    private val scope: CoroutineScope,
) {
    fun toggleMute(conversation: VerbaConversation) {
        scope.launch {
            when (val result = client.setMuted(conversation.ulid, !conversation.isMuted)) {
                is GoodsOutResult.Loaded -> {
                    hub.replaceConversation(conversation.asMuted(result.value))
                    if (conversation.isSlackAttached) {
                        hub.refreshDesks()
                    }
                    toasts.show(resources.getString(if (result.value) R.string.verba_muted_toast else R.string.verba_unmuted_toast), ToastKind.Info)
                }
                else -> refuse(result, R.string.verba_change_failed)
            }
        }
    }

    fun toggleDeskMute(channelId: Long, isMuted: Boolean) {
        hub.setDeskMuted(channelId, !isMuted) { outcome ->
            when (outcome) {
                VerbaChangeOutcome.Done -> toasts.show(resources.getString(if (isMuted) R.string.verba_unmuted_toast else R.string.verba_muted_toast), ToastKind.Info)
                is VerbaChangeOutcome.Refused -> toasts.show(outcome.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
            }
        }
    }

    fun toggleWatch(conversation: VerbaConversation) {
        scope.launch {
            when (val result = client.setWatching(conversation.ulid, !conversation.isWatching)) {
                is GoodsOutResult.Loaded -> {
                    hub.replaceConversation(conversation.copy(isWatching = result.value))
                    toasts.show(resources.getString(if (result.value) R.string.verba_watching_toast else R.string.verba_unwatched_toast), ToastKind.Info)
                }
                else -> refuse(result, R.string.verba_change_failed)
            }
        }
    }

    fun archive(conversation: VerbaConversation, onDone: () -> Unit = {}) {
        scope.launch {
            val result = client.archive(conversation.ulid)
            if (result is GoodsOutResult.Loaded) {
                hub.dropConversation(conversation.ulid)
                hub.refreshDesks()
                toasts.show(resources.getString(R.string.verba_archived_toast), ToastKind.Info)
                onDone()
            } else {
                refuse(result, R.string.verba_archive_failed)
            }
        }
    }

    fun archive(channel: VerbaSlackChannel) {
        scope.launch {
            val result = client.archiveSlackDirect(channel.id)
            if (result is GoodsOutResult.Loaded) {
                hub.updateSlackChannel(channel.id) { it.asRead().copy(isHidden = true) }
                toasts.show(resources.getString(R.string.verba_archived_toast), ToastKind.Info)
            } else {
                refuse(result, R.string.verba_archive_failed)
            }
        }
    }

    fun leave(conversation: VerbaConversation, onDone: () -> Unit) {
        scope.launch {
            val result = client.leaveGroup(conversation.ulid)
            if (result is GoodsOutResult.Loaded) {
                hub.dropConversation(conversation.ulid)
                toasts.show(resources.getString(R.string.verba_left_group), ToastKind.Info)
                onDone()
            } else {
                refuse(result, R.string.verba_leave_failed)
            }
        }
    }

    fun leave(channel: VerbaSlackChannel, onDone: () -> Unit = {}) {
        scope.launch {
            val result = client.leaveSlackGroup(channel.id)
            if (result is GoodsOutResult.Loaded) {
                hub.updateSlackChannel(channel.id) { it.asRead().copy(isHidden = true) }
                hub.refreshDesks()
                toasts.show(resources.getString(R.string.verba_left_group), ToastKind.Info)
                onDone()
            } else {
                refuse(result, R.string.verba_leave_failed)
            }
        }
    }

    fun setOpen(conversation: VerbaConversation, isOpen: Boolean) {
        hub.replaceConversation(conversation.copy(isOpen = isOpen))
        scope.launch {
            when (val result = client.setOpenToEveryone(conversation.ulid, isOpen)) {
                is GoodsOutResult.Loaded -> hub.replaceConversation(result.value)
                else -> {
                    hub.replaceConversation(conversation)
                    refuse(result, R.string.verba_change_failed)
                }
            }
        }
    }

    fun removeMember(conversation: VerbaConversation, userId: Long, onDone: () -> Unit) = changeDesk(conversation, onDone) { client.removeMember(conversation.ulid, userId) }

    fun setMembersCanInvite(conversation: VerbaConversation, isAllowed: Boolean, onDone: () -> Unit) =
        changeDesk(conversation, onDone) { client.setMembersCanInvite(conversation.ulid, isAllowed) }

    fun setDeskPhoto(conversation: VerbaConversation, prepare: suspend () -> VerbaUpload?, onDone: () -> Unit) = changeDesk(conversation, onDone) {
        val photo = prepare()
        if (photo == null) {
            toasts.show(resources.getString(R.string.verba_desk_photo_failed), ToastKind.Error)
        }
        photo?.let { client.setDeskPhoto(conversation.ulid, it) }
    }

    fun removeDeskPhoto(conversation: VerbaConversation, onDone: () -> Unit) = changeDesk(conversation, onDone) { client.removeDeskPhoto(conversation.ulid) }

    private fun changeDesk(conversation: VerbaConversation, onDone: () -> Unit, change: suspend () -> GoodsOutResult<VerbaConversation>?) {
        scope.launch {
            when (val result = change()) {
                null -> Unit
                is GoodsOutResult.Loaded -> {
                    val shown = hub.state.value.conversations.firstOrNull { it.ulid == conversation.ulid } ?: conversation
                    hub.replaceConversation(VerbaDeskCreatorRules.withDeskOf(shown, result.value))
                }
                else -> refuse(result, R.string.verba_change_failed)
            }
            onDone()
        }
    }

    fun addPeople(conversation: VerbaConversation, userIds: List<Long>, onDone: (Boolean) -> Unit) {
        scope.launch {
            when (val result = client.addMembers(conversation.ulid, userIds)) {
                is GoodsOutResult.Loaded -> {
                    hub.replaceConversation(result.value.data)
                    toasts.show(resources.getString(R.string.verba_people_added), ToastKind.Success)
                    result.value.notInvited?.let { toasts.show(it, ToastKind.Info) }
                    onDone(true)
                }
                else -> {
                    refuse(result, R.string.verba_add_people_failed)
                    onDone(false)
                }
            }
        }
    }

    fun markRead(conversation: VerbaConversation) {
        val slack = hub.state.value.slackDirectOf(conversation)?.takeIf { it.isUnread }
        if (conversation.isUnread || slack == null) {
            markVerbaRead(conversation)
        }
        slack?.let(::markRead)
    }

    private fun markVerbaRead(conversation: VerbaConversation) {
        hub.releaseUnread(conversation.starKey)
        hub.replaceConversation(conversation.asRead())
        scope.launch {
            val result = client.markRead(conversation.ulid)
            if (result is GoodsOutResult.Loaded) {
                hub.refreshCounts()
            } else {
                hub.replaceConversation(conversation)
                refuse(result, R.string.verba_change_failed)
            }
        }
    }

    fun markUnread(conversation: VerbaConversation) {
        val slack = hub.state.value.slackDirectOf(conversation)
        val newestInSlack = VerbaReading.newestHalfOf(conversation, slack)
        if (newestInSlack != null) {
            markUnread(newestInSlack)
            return
        }
        hub.keepUnread(conversation.starKey)
        hub.replaceConversation(conversation.asUnread(maxOf(1, conversation.unreadCount), conversation.hasMention))
        scope.launch {
            when (val result = client.markUnread(conversation.ulid)) {
                is GoodsOutResult.Loaded -> {
                    hub.replaceConversation(conversation.asUnread(result.value.unreadCount, result.value.isMentioned))
                    if (result.value.unreadCount == 0 && slack != null) {
                        markUnread(slack)
                    }
                }
                else -> {
                    hub.releaseUnread(conversation.starKey)
                    hub.replaceConversation(conversation)
                    refuse(result, R.string.verba_change_failed)
                }
            }
        }
    }

    fun markRead(channel: VerbaSlackChannel) {
        hub.releaseUnread(channel.starKey)
        hub.updateSlackChannel(channel.id) { it.asRead() }
        scope.launch {
            val result = client.markSlackChannelRead(channel.id)
            if (result is GoodsOutResult.Loaded) {
                hub.refreshCounts()
            } else {
                hub.updateSlackChannel(channel.id) { it.copy(unread = channel.unread, mentions = channel.mentions) }
                refuse(result, R.string.verba_change_failed)
            }
        }
    }

    fun markUnread(channel: VerbaSlackChannel) {
        hub.keepUnread(channel.starKey)
        hub.updateSlackChannel(channel.id) { it.copy(unread = maxOf(1, channel.unread)) }
        scope.launch {
            when (val result = client.markSlackUnread(channel.id)) {
                is GoodsOutResult.Loaded -> hub.updateSlackChannel(channel.id) { it.copy(unread = result.value.unreadCount, mentions = result.value.unreadMentions) }
                else -> {
                    hub.releaseUnread(channel.starKey)
                    hub.updateSlackChannel(channel.id) { it.copy(unread = channel.unread, mentions = channel.mentions) }
                    refuse(result, R.string.verba_change_failed)
                }
            }
        }
    }

    private fun refuse(result: GoodsOutResult<*>, fallback: Int) {
        val reason = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason
        toasts.show(reason ?: resources.getString(fallback), ToastKind.Error)
    }
}

@Composable
fun rememberConversationControls(): VerbaConversationControls {
    val client = LocalVerbaClient.current
    val hub = LocalVerbaHub.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    return remember(client, hub, toasts, resources, scope) { VerbaConversationControls(client, hub, toasts, resources, scope) }
}

@Composable
fun VerbaConversationRowSheet(
    conversation: VerbaConversation,
    title: String,
    controls: VerbaConversationControls,
    onDismiss: () -> Unit,
    isUnread: Boolean,
    onMoveToCategory: (() -> Unit)? = null,
) {
    val close = { action: () -> Unit -> { action(); onDismiss() } }
    var isLeaving by remember { mutableStateOf(false) }
    if (isLeaving) {
        ConfirmDialog(
            title = stringResource(R.string.verba_leave_title, title),
            body = stringResource(VerbaGroupRules.leaveNoteOf(conversation)),
            confirmLabel = stringResource(R.string.verba_desk_leave),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_fa_sign_out),
            onConfirm = close { controls.leave(conversation) {} },
            onDismiss = onDismiss,
        )
        return
    }
    AikuBottomSheet(title = title, onDismiss = onDismiss) {
        VerbaStarAction(starKey = VerbaStars.keyOf(conversation), onDone = onDismiss)
        VerbaReadStateAction(
            isUnread = isUnread,
            onMarkRead = close { controls.markRead(conversation) },
            onMarkUnread = close { controls.markUnread(conversation) },
        )
        onMoveToCategory?.let { move -> VerbaSheetAction(icon = R.drawable.ic_verba_folder, label = stringResource(R.string.verba_chat_category_move), onClick = close(move)) }
        VerbaMuteAction(isMuted = conversation.isMuted, onClick = close { controls.toggleMute(conversation) })
        if (VerbaGroupRules.canWatch(conversation)) {
            VerbaSheetAction(
                icon = if (conversation.isWatching) R.drawable.ic_eye_off else R.drawable.ic_eye,
                label = stringResource(if (conversation.isWatching) R.string.verba_unwatch else R.string.verba_watch),
                onClick = close { controls.toggleWatch(conversation) },
            )
        }
        if (VerbaGroupRules.canArchive(conversation)) {
            VerbaSheetAction(icon = R.drawable.ic_verba_archive, label = stringResource(R.string.verba_archive), onClick = close { controls.archive(conversation) })
        }
        if (VerbaGroupRules.canLeave(conversation)) {
            VerbaSheetAction(icon = R.drawable.ic_fa_sign_out, label = stringResource(R.string.verba_desk_leave), onClick = { isLeaving = true })
        }
        Spacer(modifier = Modifier.padding(bottom = 8.dp))
    }
}

@Composable
fun VerbaSlackChannelRowSheet(
    channel: VerbaSlackChannel,
    title: String,
    controls: VerbaConversationControls,
    onDismiss: () -> Unit,
    isMuted: Boolean = false,
    isQuiet: Boolean = false,
    onMoveToCategory: (() -> Unit)? = null,
) {
    val close = { action: () -> Unit -> { action(); onDismiss() } }
    var isLeaving by remember { mutableStateOf(false) }
    if (isLeaving) {
        ConfirmDialog(
            title = stringResource(R.string.verba_leave_title, title),
            body = stringResource(R.string.verba_leave_note_slack),
            confirmLabel = stringResource(R.string.verba_desk_leave),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_fa_sign_out),
            onConfirm = close { controls.leave(channel) },
            onDismiss = onDismiss,
        )
        return
    }
    AikuBottomSheet(title = title, onDismiss = onDismiss) {
        VerbaStarAction(starKey = VerbaStars.keyOf(channel), onDone = onDismiss)
        if (!isQuiet) {
            VerbaReadStateAction(
                isUnread = channel.isUnread,
                onMarkRead = close { controls.markRead(channel) },
                onMarkUnread = close { controls.markUnread(channel) },
            )
        }
        onMoveToCategory?.let { move -> VerbaSheetAction(icon = R.drawable.ic_verba_folder, label = stringResource(R.string.verba_chat_category_move), onClick = close(move)) }
        if (VerbaDeskMutes.canMute(channel)) {
            VerbaMuteAction(isMuted = isMuted, onClick = close { controls.toggleDeskMute(channel.id, isMuted) })
        }
        if (channel.directType != null && !channel.isNotes) {
            VerbaSheetAction(icon = R.drawable.ic_verba_archive, label = stringResource(R.string.verba_archive), onClick = close { controls.archive(channel) })
        }
        if (channel.canLeaveGroup) {
            VerbaSheetAction(icon = R.drawable.ic_fa_sign_out, label = stringResource(R.string.verba_desk_leave), onClick = { isLeaving = true })
        }
        Spacer(modifier = Modifier.padding(bottom = 8.dp))
    }
}

@Composable
fun VerbaReadStateAction(isUnread: Boolean, onMarkRead: () -> Unit, onMarkUnread: () -> Unit) {
    if (isUnread) {
        VerbaSheetAction(icon = R.drawable.ic_verba_mail_open, label = stringResource(R.string.verba_mark_read), onClick = onMarkRead)
    } else {
        VerbaSheetAction(icon = R.drawable.ic_ui_mail, label = stringResource(R.string.verba_mark_unread), onClick = onMarkUnread)
    }
}

@Composable
fun VerbaMuteAction(isMuted: Boolean, onClick: () -> Unit) {
    VerbaSheetAction(
        icon = if (isMuted) R.drawable.ic_ui_bell else R.drawable.ic_verba_bell_off,
        label = stringResource(if (isMuted) R.string.verba_unmute else R.string.verba_mute),
        onClick = onClick,
    )
}

@Composable
fun VerbaAddPeopleSheet(conversation: VerbaConversation, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val controls = rememberConversationControls()
    val myId = hub.settings?.userId ?: 0L
    var query by remember { mutableStateOf("") }
    val chosen = remember { mutableStateListOf<Long>() }
    var isSaving by remember { mutableStateOf(false) }
    val people = VerbaGroupRules.invitable(conversation, hub.coworkers, myId)
        .filter { hub.isCalled(it.id, it.name, query) }
        .sortedBy { hub.nameOf(it.id, it.name) }

    AikuBottomSheet(
        title = stringResource(R.string.verba_add_people),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = if (chosen.isEmpty()) stringResource(R.string.verba_add_people) else stringResource(R.string.verba_add_people_count, chosen.size),
                enabled = chosen.isNotEmpty(),
                isLoading = isSaving,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    isSaving = true
                    controls.addPeople(conversation, chosen.toList()) { isAdded ->
                        isSaving = false
                        if (isAdded) {
                            onDismiss()
                        }
                    }
                },
            )
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_find_coworker))
            if (people.isEmpty()) {
                Text(text = stringResource(R.string.verba_add_people_none), fontSize = 14.sp, color = LocalAikuColors.current.textSecondary, modifier = Modifier.padding(vertical = 12.dp))
            }
            people.take(MAX_PEOPLE_SHOWN).forEach { person ->
                val id = person.id
                CheckboxRow(
                    label = hub.nameOf(id, person.name),
                    checked = id in chosen,
                    onCheckedChange = { isChecked -> if (isChecked) chosen.add(id) else chosen.remove(id) },
                )
            }
        }
    }
}

private const val MAX_PEOPLE_SHOWN = 60

private sealed interface BrowseLoad {
    data object Loading : BrowseLoad
    data class Failed(val problem: GoodsOutProblem) : BrowseLoad
    data class Loaded(val desks: List<VerbaSlackDirectoryDesk>, val groups: List<VerbaOpenChannel>) : BrowseLoad
}

@Composable
fun VerbaBrowseDesksSheet(onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var load by remember { mutableStateOf<BrowseLoad>(BrowseLoad.Loading) }
    var query by remember { mutableStateOf("") }
    var workingOn by remember { mutableStateOf<String?>(null) }
    val asked = remember { mutableStateListOf<Long>() }

    var attempt by remember { mutableIntStateOf(0) }
    LaunchedEffect(attempt) {
        load = BrowseLoad.Loading
        val desks = client.slackDirectory()
        val groups = client.openChannels()
        val problem = listOf(desks, groups).firstOrNull { it !is GoodsOutResult.Loaded && it !is GoodsOutResult.Forbidden }?.problem()
        val hasNothing = desks !is GoodsOutResult.Loaded && groups !is GoodsOutResult.Loaded
        if (problem != null) {
            toasts.show(resources.getString(R.string.verba_browse_failed), ToastKind.Error)
        }
        load = if (problem != null && hasNothing) BrowseLoad.Failed(problem) else BrowseLoad.Loaded((desks as? GoodsOutResult.Loaded)?.value.orEmpty(), (groups as? GoodsOutResult.Loaded)?.value.orEmpty())
    }
    val refuse = { result: GoodsOutResult<*> ->
        val reason = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason
        toasts.show(reason ?: resources.getString(R.string.verba_join_failed), ToastKind.Error)
    }

    AikuBottomSheet(title = stringResource(R.string.verba_browse_desks), onDismiss = onDismiss) {
        Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
            SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_browse_search))
            (load as? BrowseLoad.Failed)?.let { failed ->
                GoodsOutLoadProblem(problem = failed.problem, title = stringResource(R.string.verba_browse_failed), onRetry = { attempt += 1 })
                return@Column
            }
            val loaded = load as? BrowseLoad.Loaded
            if (loaded == null) {
                Text(text = stringResource(R.string.verba_pinned_loading), fontSize = 14.sp, color = colors.textSecondary, modifier = Modifier.padding(vertical = 12.dp))
                return@Column
            }
            val desks = loaded.desks.filter { VerbaGroupRules.matches(it.name.orEmpty(), it.topic, query) }
            val groups = loaded.groups.filter { VerbaGroupRules.matches(it.name.orEmpty(), it.purpose, query) }
            val listed = hub.desks.listedChannels.filter { VerbaGroupRules.matches(it.name.orEmpty(), null, query) }
            if (desks.isEmpty() && groups.isEmpty() && listed.isEmpty()) {
                Text(text = stringResource(R.string.verba_browse_none), fontSize = 14.sp, color = colors.textSecondary, modifier = Modifier.padding(vertical = 12.dp))
            }
            if (groups.isNotEmpty()) {
                GroupLabel(text = stringResource(R.string.verba_browse_groups))
                groups.forEachIndexed { index, group ->
                    if (index > 0) {
                        RowDivider()
                    }
                    BrowseRow(
                        title = group.name.orEmpty(),
                        line = browseLine(if (group.isTeam) stringResource(R.string.verba_browse_team) else group.purpose, group.memberCount),
                        action = stringResource(R.string.verba_join),
                        isWorking = workingOn == group.ulid,
                        isPrimary = true,
                        onClick = {
                            workingOn = group.ulid
                            scope.launch {
                                val result = client.joinOpenChannel(group.ulid)
                                workingOn = null
                                if (result is GoodsOutResult.Loaded) {
                                    hubController.replaceConversation(result.value)
                                    onDismiss()
                                    navigator.open(VerbaChatRoute(ulid = group.ulid, title = group.name.orEmpty()))
                                } else {
                                    refuse(result)
                                }
                            }
                        },
                    )
                }
            }
            if (desks.isNotEmpty()) {
                GroupLabel(text = stringResource(R.string.verba_browse_desks_label))
                desks.forEachIndexed { index, desk ->
                    if (index > 0) {
                        RowDivider()
                    }
                    val title = "#${desk.name.orEmpty()}"
                    BrowseRow(
                        title = title,
                        line = browseLine(desk.topic, desk.memberCount),
                        action = stringResource(if (desk.isMine) R.string.verba_open else R.string.verba_join),
                        isWorking = workingOn == "slack-${desk.id}",
                        isPrimary = !desk.isMine,
                        onClick = {
                            if (desk.isMine) {
                                onDismiss()
                                navigator.open(VerbaSlackChatRoute(channelId = desk.id, title = title))
                                return@BrowseRow
                            }
                            workingOn = "slack-${desk.id}"
                            scope.launch {
                                val result = client.joinSlackDesk(desk.id)
                                workingOn = null
                                if (result is GoodsOutResult.Loaded) {
                                    hubController.refresh()
                                    onDismiss()
                                    navigator.open(VerbaSlackChatRoute(channelId = desk.id, title = title))
                                } else {
                                    refuse(result)
                                }
                            }
                        },
                    )
                }
            }
            if (listed.isNotEmpty()) {
                GroupLabel(text = stringResource(R.string.verba_browse_ask_label))
                listed.forEachIndexed { index, desk ->
                    if (index > 0) {
                        RowDivider()
                    }
                    val hasAsked = desk.requested || desk.id in asked
                    BrowseRow(
                        title = desk.name.orEmpty(),
                        line = browseLine(null, desk.memberCount),
                        action = stringResource(if (hasAsked) R.string.verba_asked else R.string.verba_ask_to_join),
                        isWorking = workingOn == "listed-${desk.id}",
                        isPrimary = false,
                        isEnabled = !hasAsked,
                        onClick = {
                            workingOn = "listed-${desk.id}"
                            scope.launch {
                                val result = client.askToJoinSlackDesk(desk.id)
                                workingOn = null
                                if (result is GoodsOutResult.Loaded) {
                                    asked.add(desk.id)
                                    toasts.show(resources.getString(R.string.verba_asked_toast), ToastKind.Success)
                                } else {
                                    refuse(result)
                                }
                            }
                        },
                    )
                }
            }
            Spacer(modifier = Modifier.padding(bottom = 8.dp))
        }
    }
}

@Composable
private fun browseLine(topic: String?, memberCount: Int): String {
    val members = pluralStringResource(R.plurals.verba_chat_members, memberCount, memberCount)
    return topic?.takeIf { it.isNotBlank() }?.let { "$it · $members" } ?: members
}

@Composable
private fun BrowseRow(title: String, line: String, action: String, isWorking: Boolean, isPrimary: Boolean, onClick: () -> Unit, isEnabled: Boolean = true) {
    val colors = LocalAikuColors.current
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp)) {
        Column(modifier = Modifier.weight(1f)) {
            Text(text = title, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(text = line, fontSize = 13.sp, color = colors.textSecondary, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        AikuButton(text = action, onClick = onClick, style = if (isPrimary) ButtonStyle.Primary else ButtonStyle.Outline, enabled = isEnabled, isLoading = isWorking, height = 36.dp)
    }
}

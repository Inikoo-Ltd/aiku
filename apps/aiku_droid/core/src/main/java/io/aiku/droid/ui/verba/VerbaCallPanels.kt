package io.aiku.droid.ui.verba

import android.content.ClipData
import android.os.SystemClock
import androidx.annotation.DrawableRes
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.gestures.awaitEachGesture
import androidx.compose.foundation.gestures.awaitFirstDown
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.withFrameMillis
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.input.pointer.positionChange
import androidx.compose.ui.platform.LocalClipboard
import androidx.compose.ui.platform.ClipEntry
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.buildAnnotatedString
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.CheckboxRow
import io.aiku.droid.ui.components.ChoiceRow
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.ControlShape
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RadioRow
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.components.animateFocusProgress
import io.aiku.droid.ui.components.focusHalo
import io.aiku.droid.ui.components.rememberNavFocusIndication
import io.aiku.droid.ui.theme.AikuColors
import io.aiku.droid.ui.theme.LocalAikuColors
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.ui.navigation.LocalStaff
import kotlinx.coroutines.launch

fun AikuColors.markColours(): List<Color> = listOf(danger, orange, warn, lime, success, link, navAccent, softInk)

@Composable
fun CallPill(
    @DrawableRes icon: Int,
    label: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    badge: Int = 0,
    isActive: Boolean = false,
) {
    val colors = LocalAikuColors.current
    val description = if (badge > 0) stringResource(R.string.verba_call_pill_unread, label, badge) else label
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(6.dp),
        modifier = modifier
            .heightIn(min = 36.dp)
            .clip(RoundedCornerShape(18.dp))
            .background(if (isActive) colors.onNav else colors.navActive)
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = rememberNavFocusIndication(cornerRadius = 18.dp),
                role = Role.Button,
                onClick = onClick,
            )
            .semantics { contentDescription = description }
            .padding(horizontal = 12.dp, vertical = 6.dp),
    ) {
        val tint = if (isActive) colors.nav else colors.onNav
        Icon(painter = painterResource(icon), contentDescription = null, tint = tint, modifier = Modifier.size(18.dp))
        Text(text = label, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = tint, maxLines = 1)
        if (badge > 0) {
            Box(contentAlignment = Alignment.Center, modifier = Modifier.heightIn(min = 18.dp).widthIn(min = 18.dp).clip(CircleShape).background(colors.danger).padding(horizontal = 5.dp)) {
                Text(text = if (badge > MAX_BADGE) "$MAX_BADGE+" else badge.toString(), fontSize = 11.sp, fontWeight = FontWeight.Bold, color = colors.onDangerStrong)
            }
        }
    }
}

@Composable
fun CallBanner(text: String, modifier: Modifier = Modifier, dot: Color? = null, actions: @Composable () -> Unit = {}) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(10.dp))
            .background(colors.navActive)
            .padding(horizontal = 12.dp, vertical = 6.dp),
    ) {
        if (dot != null) {
            Box(modifier = Modifier.size(10.dp).clip(CircleShape).background(dot))
        }
        Text(text = text, fontSize = 13.sp, lineHeight = 17.sp, color = colors.onNav, modifier = Modifier.weight(1f))
        actions()
    }
}

@Composable
fun CallBannerAction(label: String, onClick: () -> Unit, tint: Color = LocalAikuColors.current.onNav) {
    Text(
        text = label,
        fontSize = 13.sp,
        fontWeight = FontWeight.Bold,
        color = tint,
        modifier = Modifier
            .clip(RoundedCornerShape(8.dp))
            .clickable(
                interactionSource = remember { MutableInteractionSource() },
                indication = rememberNavFocusIndication(cornerRadius = 8.dp),
                role = Role.Button,
                onClick = onClick,
            )
            .padding(horizontal = 8.dp, vertical = 6.dp),
    )
}

@Composable
fun CallBanners(state: VerbaCallUiState, call: VerbaCallEngine) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val current = state.call
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    Column(verticalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth().padding(top = 8.dp)) {
        if (state.isReconnecting) {
            CallBanner(text = stringResource(R.string.verba_call_reconnecting), dot = colors.warn)
        }
        state.recordingBy?.let { by ->
            CallBanner(text = stringResource(R.string.verba_call_recording_banner, hub.nameOf(null, by)), dot = colors.danger) {
                if (current?.canRecord == true) {
                    CallBannerAction(label = stringResource(R.string.verba_call_stop), onClick = {
                        scope.launch {
                            if (!call.setRecording(isOn = false)) {
                                toasts.show(resources.getString(R.string.verba_call_recording_failed), ToastKind.Error)
                            }
                        }
                    })
                }
            }
        }
        current?.guestsWaiting.orEmpty().forEach { guest ->
            CallBanner(text = stringResource(R.string.verba_call_guest_waiting, guest.name)) {
                CallBannerAction(label = stringResource(R.string.verba_call_deny), onClick = { call.decideGuest(guest.ulid, VerbaGuestDecision.Deny) })
                CallBannerAction(label = stringResource(R.string.verba_call_admit), onClick = { call.decideGuest(guest.ulid, VerbaGuestDecision.Admit) })
            }
        }
        val ringing = current?.pendingInvites().orEmpty().filter { it.isRinging }.mapNotNull { invite -> invite.name?.takeIf(String::isNotBlank)?.let { hub.nameOf(invite.userId, it) } }
        if (ringing.isNotEmpty()) {
            CallBanner(text = stringResource(R.string.verba_call_ringing_people, ringing.joinToString(", ")))
        }
    }
}

@Composable
fun MeetingChatSheet(state: VerbaCallUiState, call: VerbaCallEngine, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val linkOpener = rememberWebOpener()
    var draft by remember { mutableStateOf("") }
    var isSending by remember { mutableStateOf(false) }
    val you = stringResource(R.string.verba_call_you)
    val guest = stringResource(R.string.verba_call_guest)
    DisposableEffect(Unit) {
        call.setChatOpen(true)
        onDispose { call.setChatOpen(false) }
    }
    val send = {
        if (!isSending && draft.isNotBlank()) {
            isSending = true
            scope.launch {
                when (call.sendChat(draft)) {
                    VerbaChatSend.Sent -> draft = ""
                    VerbaChatSend.TooFast -> toasts.show(resources.getString(R.string.verba_call_chat_too_fast), ToastKind.Error)
                    VerbaChatSend.NotSent -> toasts.show(resources.getString(R.string.verba_call_chat_not_sent), ToastKind.Error)
                }
                isSending = false
            }
        }
    }
    AikuBottomSheet(
        title = stringResource(R.string.verba_call_chat_title),
        onDismiss = onDismiss,
        footer = {
            Row(verticalAlignment = Alignment.Bottom, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                CallTextField(value = draft, onValueChange = { draft = it.take(VerbaMeetingChat.MAX_LENGTH) }, placeholder = stringResource(R.string.verba_call_chat_placeholder), maxLines = 4, modifier = Modifier.weight(1f))
                AikuButton(
                    text = stringResource(R.string.verba_call_chat_send),
                    onClick = send,
                    enabled = draft.isNotBlank(),
                    isLoading = isSending,
                )
            }
        },
    ) {
        if (state.chat.isEmpty()) {
            Text(
                text = stringResource(R.string.verba_call_chat_empty),
                fontSize = 13.sp,
                lineHeight = 18.sp,
                color = colors.textTertiary,
                modifier = Modifier.padding(horizontal = 16.dp, vertical = 16.dp),
            )
        }
        val palette = colors.markColours()
        val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
        state.chat.forEachIndexed { index, line ->
            val continues = VerbaMeetingChat.continuesPrevious(state.chat, index)
            Column(modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp).padding(top = if (continues) 2.dp else 10.dp)) {
                if (!continues) {
                    val name = when {
                        line.isMine -> you
                        line.isGuest -> "${line.name.ifBlank { guest }} · $guest"
                        else -> hub.callName(line.identity, line.name)
                    }
                    Text(
                        text = name,
                        fontSize = 12.sp,
                        fontWeight = FontWeight.Bold,
                        color = if (line.isMine) colors.textSecondary else palette[VerbaCallData.colourIndex(line.identity, palette.size)],
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                }
                Text(
                    text = buildAnnotatedString {
                        append(line.text)
                        addVerbaLinks(line.text, colors.link, linkOpener)
                    },
                    fontSize = 15.sp,
                    lineHeight = 20.sp,
                    color = colors.text,
                )
            }
        }
        Spacer(modifier = Modifier.height(12.dp))
    }
}

@Composable
fun CallTextField(value: String, onValueChange: (String) -> Unit, placeholder: String, maxLines: Int, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val interactionSource = remember { MutableInteractionSource() }
    val isFocused by interactionSource.collectIsFocusedAsState()
    val focusProgress = animateFocusProgress(isFocused)
    BasicTextField(
        value = value,
        onValueChange = onValueChange,
        maxLines = maxLines,
        singleLine = maxLines == 1,
        textStyle = TextStyle(fontSize = 15.sp, color = colors.text),
        cursorBrush = SolidColor(colors.focus),
        interactionSource = interactionSource,
        decorationBox = { field ->
            Box(contentAlignment = Alignment.CenterStart) {
                if (value.isEmpty()) {
                    Text(text = placeholder, fontSize = 15.sp, color = colors.textQuaternary)
                }
                field()
            }
        },
        modifier = modifier
            .heightIn(min = 48.dp)
            .focusHalo(progress = focusProgress, color = colors.focus, cornerRadius = 8.dp)
            .clip(ControlShape)
            .background(colors.surface)
            .border(1.dp, lerp(colors.border, colors.focus, focusProgress), ControlShape)
            .padding(horizontal = 12.dp, vertical = 13.dp),
    )
}

@Composable
fun CallPeopleSheet(state: VerbaCallUiState, call: VerbaCallEngine, onAddPeople: () -> Unit, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val you = stringResource(R.string.verba_call_you)
    val guestLabel = stringResource(R.string.verba_call_guest)
    val hostLabel = stringResource(R.string.verba_call_host)
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val current = state.call
    val mayManage = VerbaHostRules.mayManageMeeting(current, call.myId)
    var busyIdentity by remember { mutableStateOf<String?>(null) }
    var removeFor by remember { mutableStateOf<Pair<String, String>?>(null) }
    val act = { action: VerbaHostAction ->
        if (busyIdentity == null) {
            busyIdentity = action.identity
            scope.launch {
                val outcome = call.actAsHost(action)
                if (outcome is VerbaChangeOutcome.Refused) {
                    toasts.show(outcome.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
                }
                busyIdentity = null
            }
        }
    }
    AikuBottomSheet(title = stringResource(R.string.verba_call_people), onDismiss = onDismiss) {
        VerbaSheetAction(icon = R.drawable.ic_verba_person_add, label = stringResource(R.string.verba_call_add_people), onClick = onAddPeople)
        current?.guestsWaiting.orEmpty().takeIf { it.isNotEmpty() }?.let { waiting ->
            SheetHeading(stringResource(R.string.verba_call_waiting_title))
            waiting.forEach { guest ->
                PersonLine(name = guest.name, detail = guestLabel) {
                    SheetLink(label = stringResource(R.string.verba_call_deny), tint = colors.danger, onClick = { call.decideGuest(guest.ulid, VerbaGuestDecision.Deny) })
                    SheetLink(label = stringResource(R.string.verba_call_admit), onClick = { call.decideGuest(guest.ulid, VerbaGuestDecision.Admit) })
                }
            }
        }
        SheetHeading(stringResource(R.string.verba_call_in_call_title, state.people.size))
        state.people.forEachIndexed { index, person ->
            if (index > 0) {
                RowDivider()
            }
            val guestUlid = current?.guestsIn?.firstOrNull { "guest-${it.ulid}" == person.identity }?.ulid
            val name = if (person.isLocal) you else hub.callName(person.identity, person.name)
            val hostActions = VerbaHostRules.actionsFor(current, call.myId, person)
            PersonLine(
                name = name,
                detail = listOfNotNull(
                    hostLabel.takeIf { VerbaHostRules.isHostIdentity(current, person.identity) },
                    guestLabel.takeIf { person.isGuest },
                    person.signal?.let { stringResource(signalLabelOf(it)) },
                ).joinToString(" · "),
            ) {
                if (!person.isMicrophoneOn) {
                    Icon(painter = painterResource(R.drawable.ic_verba_mic_off), contentDescription = stringResource(R.string.verba_call_muted), tint = colors.textTertiary, modifier = Modifier.size(18.dp))
                }
                if (guestUlid != null && mayManage && hostActions.isEmpty) {
                    SheetLink(label = stringResource(R.string.verba_call_remove), tint = colors.danger, onClick = { call.decideGuest(guestUlid, VerbaGuestDecision.Remove) })
                }
            }
            if (!hostActions.isEmpty && busyIdentity != person.identity) {
                FlowRow(modifier = Modifier.fillMaxWidth().padding(start = 60.dp, end = 8.dp, bottom = 4.dp)) {
                    if (hostActions.canMute) {
                        SheetLink(label = stringResource(R.string.verba_call_mute), onClick = { act(VerbaHostAction.Mute(person.identity)) })
                    }
                    if (hostActions.canStopScreenShare) {
                        SheetLink(label = stringResource(R.string.verba_call_stop_share), onClick = { act(VerbaHostAction.ScreenShare(person.identity, isAllowed = false)) })
                    }
                    if (hostActions.canAllowScreenShare) {
                        SheetLink(label = stringResource(R.string.verba_call_allow_share), onClick = { act(VerbaHostAction.ScreenShare(person.identity, isAllowed = true)) })
                    }
                    person.identity.toLongOrNull()?.takeIf { hostActions.canMakeHost }?.let { userId ->
                        SheetLink(label = stringResource(R.string.verba_call_make_host), onClick = { act(VerbaHostAction.MakeHost(person.identity, userId)) })
                    }
                    if (hostActions.canRemove) {
                        SheetLink(label = stringResource(R.string.verba_call_remove_from_meeting), tint = colors.danger, onClick = { removeFor = person.identity to name })
                    }
                }
            }
        }
        current?.pendingInvites().orEmpty().takeIf { it.isNotEmpty() }?.let { invites ->
            SheetHeading(stringResource(R.string.verba_call_invited_title))
            invites.forEach { invite ->
                PersonLine(name = hub.nameOf(invite.userId, invite.name.orEmpty()), detail = stringResource(inviteLabelOf(invite))) {
                    if (!invite.isRinging) {
                        SheetLink(label = stringResource(R.string.verba_call_ring_again), onClick = {
                            scope.launch {
                                if (!call.invite(listOf(invite.userId))) {
                                    toasts.show(resources.getString(R.string.verba_call_add_failed), ToastKind.Error)
                                }
                            }
                        })
                    }
                }
            }
        }
        Spacer(modifier = Modifier.height(12.dp))
    }
    removeFor?.let { (identity, name) ->
        ConfirmDialog(
            title = stringResource(R.string.verba_call_remove_from_meeting),
            body = stringResource(R.string.verba_call_remove_confirm, name),
            confirmLabel = stringResource(R.string.verba_call_remove),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_ui_trash),
            onConfirm = {
                removeFor = null
                act(VerbaHostAction.Remove(identity))
            },
            onDismiss = { removeFor = null },
        )
    }
}

@Composable
fun AddCallPeopleSheet(state: VerbaCallUiState, call: VerbaCallEngine, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val scope = rememberCoroutineScope()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val myId = hub.settings?.userId ?: LocalStaff.current.userId
    val present = state.call?.presentUserIds.orEmpty().toSet() + state.call?.pendingInvites().orEmpty().filter { it.isRinging }.map { it.userId }
    var query by remember { mutableStateOf("") }
    var chosen by remember { mutableStateOf(emptySet<Long>()) }
    var isSending by remember { mutableStateOf(false) }
    AikuBottomSheet(
        title = stringResource(R.string.verba_call_add_people),
        onDismiss = onDismiss,
        pinnedTop = { SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_call_add_people_search), modifier = Modifier.fillMaxWidth()) },
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_call_ring_count, chosen.size),
                onClick = {
                    isSending = true
                    scope.launch {
                        if (call.invite(chosen.toList())) {
                            onDismiss()
                        } else {
                            toasts.show(resources.getString(R.string.verba_call_add_failed), ToastKind.Error)
                        }
                        isSending = false
                    }
                },
                icon = R.drawable.ic_ui_phone,
                enabled = chosen.isNotEmpty(),
                isLoading = isSending,
                modifier = Modifier.fillMaxWidth(),
            )
        },
    ) {
        CoworkerChecklist(hub = hub, query = query, exclude = present + myId, chosen = chosen, onChosen = { chosen = it })
    }
}

@Composable
fun CoworkerChecklist(hub: VerbaHubState, query: String, exclude: Set<Long>, chosen: Set<Long>, onChosen: (Set<Long>) -> Unit) {
    val people = hub.coworkers
        .filter { it.id !in exclude }
        .filter { hub.isCalled(it.id, it.name, query) }
        .sortedBy { hub.nameOf(it.id, it.name).lowercase() }
        .take(MAX_PEOPLE)
    Column(modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp)) {
        people.forEach { person ->
            CheckboxRow(
                label = hub.nameOf(person.id, person.name),
                checked = person.id in chosen,
                onCheckedChange = { isChecked -> onChosen(if (isChecked) chosen + person.id else chosen - person.id) },
            )
        }
    }
}

@Composable
fun RecordCallSheet(call: VerbaCallEngine, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    var keepMonths by remember { mutableIntStateOf(0) }
    var isStarting by remember { mutableStateOf(false) }
    AikuBottomSheet(
        title = stringResource(R.string.verba_call_record_title),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_call_start_recording),
                onClick = {
                    isStarting = true
                    scope.launch {
                        if (call.setRecording(isOn = true, keepAudioMonths = keepMonths)) {
                            onDismiss()
                        } else {
                            toasts.show(resources.getString(R.string.verba_call_recording_failed), ToastKind.Error)
                        }
                        isStarting = false
                    }
                },
                style = ButtonStyle.DangerStrong,
                isLoading = isStarting,
                modifier = Modifier.fillMaxWidth(),
            )
        },
    ) {
        Text(
            text = stringResource(R.string.verba_call_record_note),
            fontSize = 13.sp,
            lineHeight = 18.sp,
            color = colors.textSecondary,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp),
        )
        SheetHeading(stringResource(R.string.verba_call_keep_audio))
        Column(modifier = Modifier.padding(horizontal = 12.dp)) {
            VerbaRecordings.KEEP_AUDIO_MONTHS.forEach { months ->
                RadioRow(label = stringResource(keepAudioLabelOf(months)), selected = keepMonths == months, onClick = { keepMonths = months })
            }
        }
        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
fun DataModeSheet(state: VerbaCallUiState, call: VerbaCallEngine, onDismiss: () -> Unit) {
    AikuBottomSheet(title = stringResource(R.string.verba_call_data_use), onDismiss = onDismiss) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
            VerbaDataMode.entries.forEach { mode ->
                ChoiceRow(
                    title = stringResource(dataModeLabelOf(mode)),
                    subtitle = stringResource(dataModeNoteOf(mode)),
                    selected = state.dataMode == mode,
                    onClick = { call.chooseDataMode(mode) },
                )
            }
        }
        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
fun MicrophoneSheet(state: VerbaCallUiState, call: VerbaCallEngine, onDismiss: () -> Unit) {
    val cleaning = state.microphoneCleaning
    AikuBottomSheet(title = stringResource(R.string.verba_call_microphone), onDismiss = onDismiss) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
            ToggleRow(label = stringResource(R.string.verba_call_noise_removal), checked = cleaning.isNoiseRemoved, onCheckedChange = { call.chooseMicrophoneCleaning(cleaning.copy(isNoiseRemoved = it)) })
            ToggleRow(label = stringResource(R.string.verba_call_echo_removal), checked = cleaning.isEchoRemoved, onCheckedChange = { call.chooseMicrophoneCleaning(cleaning.copy(isEchoRemoved = it)) })
            ToggleRow(label = stringResource(R.string.verba_call_automatic_volume), checked = cleaning.isVolumeAutomatic, onCheckedChange = { call.chooseMicrophoneCleaning(cleaning.copy(isVolumeAutomatic = it)) })
        }
        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
fun MeetingLinkAction(call: VerbaCallEngine, onDone: () -> Unit) {
    val clipboard = LocalClipboard.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    VerbaSheetAction(icon = R.drawable.ic_verba_link, label = stringResource(R.string.verba_call_copy_link), onClick = {
        scope.launch {
            val url = call.meetingLink()
            if (url == null) {
                toasts.show(resources.getString(R.string.verba_call_link_failed), ToastKind.Error)
            } else {
                clipboard.setClipEntry(ClipEntry(ClipData.newPlainText("meeting", url)))
                toasts.show(resources.getString(R.string.verba_call_link_copied), ToastKind.Success)
            }
            onDone()
        }
    })
}

@Composable
fun SheetHeading(text: String) {
    val colors = LocalAikuColors.current
    Text(
        text = text,
        fontSize = 12.sp,
        fontWeight = FontWeight.Bold,
        color = colors.textTertiary,
        modifier = Modifier.padding(start = 16.dp, end = 16.dp, top = 16.dp, bottom = 4.dp),
    )
}

@Composable
private fun PersonLine(name: String, detail: String, actions: @Composable () -> Unit) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().heightIn(min = 56.dp).padding(horizontal = 16.dp, vertical = 6.dp),
    ) {
        VerbaAvatar(name = name, url = null, size = 36.dp)
        Column(modifier = Modifier.weight(1f)) {
            Text(text = name, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            if (detail.isNotEmpty()) {
                Text(text = detail, fontSize = 12.sp, color = colors.textTertiary, maxLines = 1, overflow = TextOverflow.Ellipsis)
            }
        }
        actions()
    }
}

@Composable
private fun SheetLink(label: String, onClick: () -> Unit, tint: Color = LocalAikuColors.current.link) {
    Text(
        text = label,
        fontSize = 14.sp,
        fontWeight = FontWeight.SemiBold,
        color = tint,
        modifier = Modifier
            .clip(RoundedCornerShape(8.dp))
            .clickable(role = Role.Button, onClick = onClick)
            .padding(horizontal = 8.dp, vertical = 8.dp),
    )
}

@Composable
fun MarksLayer(state: VerbaCallUiState, call: VerbaCallEngine, isDrawing: Boolean, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val palette = colors.markColours()
    val measurer = rememberTextMeasurer()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    var now by remember { mutableLongStateOf(SystemClock.uptimeMillis()) }
    LaunchedEffect(state.marksVersion) {
        do {
            withFrameMillis { }
            now = SystemClock.uptimeMillis()
        } while (call.marks.prune(now))
    }
    val drawing = if (isDrawing && state.canDraw) {
        Modifier.pointerInput(state.markedScreen) {
            awaitEachGesture {
                val down = awaitFirstDown()
                val width = size.width.toFloat().coerceAtLeast(1f)
                val height = size.height.toFloat().coerceAtLeast(1f)
                fun unit(offset: Offset) = (offset.x / width).coerceIn(0f, 1f) to (offset.y / height).coerceIn(0f, 1f)
                down.consume()
                unit(down.position).let { (x, y) -> call.strokePoint(x, y) }
                do {
                    val event = awaitPointerEvent()
                    val change = event.changes.firstOrNull { it.id == down.id } ?: break
                    if (change.positionChange() != Offset.Zero) {
                        change.consume()
                        unit(change.position).let { (x, y) -> call.strokePoint(x, y) }
                    }
                } while (change.pressed)
                call.strokeEnd()
            }
        }
    } else {
        Modifier
    }
    Canvas(modifier = modifier.fillMaxSize().then(drawing)) {
        val tick = now
        val strokeWidth = 3.dp.toPx()
        call.marks.people.values.forEach { person ->
            val colour = palette[person.colourIndex % palette.size]
            person.strokes.values.forEach { stroke ->
                val alpha = call.marks.strokeAlpha(stroke, tick)
                val points = stroke.points
                if (points.size >= 2 && alpha > 0f) {
                    val path = Path().apply {
                        moveTo(points[0] * size.width, points[1] * size.height)
                        var index = 2
                        while (index + 1 < points.size) {
                            lineTo(points[index] * size.width, points[index + 1] * size.height)
                            index += 2
                        }
                    }
                    drawPath(path, colour.copy(alpha = alpha), style = Stroke(width = strokeWidth, cap = StrokeCap.Round, join = StrokeJoin.Round))
                    if (points.size == 2) {
                        drawCircle(colour.copy(alpha = alpha), radius = strokeWidth, center = Offset(points[0] * size.width, points[1] * size.height))
                    }
                }
            }
            person.pointer?.let { (x, y, at) ->
                val alpha = call.marks.pointerAlpha(at, tick)
                if (alpha > 0f) {
                    val centre = Offset(x * size.width, y * size.height)
                    drawCircle(colour.copy(alpha = alpha), radius = 6.dp.toPx(), center = centre)
                    if (person.name.isNotBlank()) {
                        val label = measurer.measure(hub.nameOf(null, person.name), TextStyle(fontSize = 11.sp, fontWeight = FontWeight.Bold, color = colors.onNav.copy(alpha = alpha)))
                        val topLeft = Offset(
                            (centre.x + 8.dp.toPx()).coerceAtMost(size.width - label.size.width - 4.dp.toPx()).coerceAtLeast(0f),
                            (centre.y + 8.dp.toPx()).coerceAtMost(size.height - label.size.height - 2.dp.toPx()).coerceAtLeast(0f),
                        )
                        drawRoundRect(
                            colour.copy(alpha = alpha * 0.9f),
                            topLeft = topLeft - Offset(4.dp.toPx(), 2.dp.toPx()),
                            size = androidx.compose.ui.geometry.Size(label.size.width + 8.dp.toPx(), label.size.height + 4.dp.toPx()),
                            cornerRadius = androidx.compose.ui.geometry.CornerRadius(4.dp.toPx()),
                        )
                        drawText(label, topLeft = topLeft)
                    }
                }
            }
        }
    }
}

@Composable
fun DrawingTools(state: VerbaCallUiState, call: VerbaCallEngine, isDrawing: Boolean, onDrawing: (Boolean) -> Unit, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val sharer = state.sharedScreen?.let { hub.callName(it.identity, it.name) }?.ifBlank { null } ?: stringResource(R.string.verba_call_someone)
    if (!state.canDraw) {
        if (state.isSharerDrawingOff) {
            Text(
                text = stringResource(R.string.verba_call_drawing_off, sharer),
                fontSize = 12.sp,
                color = colors.onNav,
                modifier = modifier.clip(RoundedCornerShape(8.dp)).background(colors.nav.copy(alpha = 0.7f)).padding(horizontal = 8.dp, vertical = 4.dp),
            )
        }
        return
    }
    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = modifier) {
        if (isDrawing) {
            CallPill(icon = R.drawable.ic_ui_trash, label = stringResource(R.string.verba_call_clear_marks), onClick = call::clearMyMarks)
        }
        CallPill(
            icon = R.drawable.ic_ui_edit,
            label = stringResource(if (isDrawing) R.string.verba_call_done_drawing else R.string.verba_call_draw),
            onClick = { onDrawing(!isDrawing) },
            isActive = isDrawing,
        )
    }
}

fun signalLabelOf(signal: VerbaSignal): Int = when (signal) {
    VerbaSignal.Excellent -> R.string.verba_call_signal_excellent
    VerbaSignal.Good -> R.string.verba_call_signal_good
    VerbaSignal.Weak -> R.string.verba_call_signal_weak
    VerbaSignal.Lost -> R.string.verba_call_signal_lost
}

private fun inviteLabelOf(invite: VerbaCallInvite): Int = when (invite.state) {
    VerbaCallInvite.STATE_RINGING -> R.string.verba_call_invite_ringing
    VerbaCallInvite.STATE_DECLINED -> R.string.verba_call_invite_declined
    else -> R.string.verba_call_invite_missed
}

private fun keepAudioLabelOf(months: Int): Int = when (months) {
    1 -> R.string.verba_call_keep_audio_1
    3 -> R.string.verba_call_keep_audio_3
    6 -> R.string.verba_call_keep_audio_6
    12 -> R.string.verba_call_keep_audio_12
    else -> R.string.verba_call_keep_audio_none
}

private fun dataModeLabelOf(mode: VerbaDataMode): Int = when (mode) {
    VerbaDataMode.Auto -> R.string.verba_call_data_auto
    VerbaDataMode.Low -> R.string.verba_call_data_low
    VerbaDataMode.Audio -> R.string.verba_call_data_audio
}

private fun dataModeNoteOf(mode: VerbaDataMode): Int = when (mode) {
    VerbaDataMode.Auto -> R.string.verba_call_data_auto_note
    VerbaDataMode.Low -> R.string.verba_call_data_low_note
    VerbaDataMode.Audio -> R.string.verba_call_data_audio_note
}

@Composable
fun SignalBars(signal: VerbaSignal, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val label = stringResource(signalLabelOf(signal))
    val tint = when (signal) {
        VerbaSignal.Excellent, VerbaSignal.Good -> colors.success
        VerbaSignal.Weak -> colors.warn
        VerbaSignal.Lost -> colors.danger
    }
    Row(
        verticalAlignment = Alignment.Bottom,
        horizontalArrangement = Arrangement.spacedBy(2.dp),
        modifier = modifier
            .clip(RoundedCornerShape(6.dp))
            .background(colors.nav.copy(alpha = 0.7f))
            .padding(horizontal = 5.dp, vertical = 4.dp)
            .semantics { contentDescription = label },
    ) {
        (1..3).forEach { bar ->
            Box(
                modifier = Modifier
                    .width(3.dp)
                    .height((4 + bar * 3).dp)
                    .clip(RoundedCornerShape(1.dp))
                    .background(if (bar <= signal.bars) tint else colors.onNav.copy(alpha = 0.3f)),
            )
        }
    }
}

@Composable
fun PageDots(page: Int, count: Int, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val label = stringResource(R.string.verba_call_page, page + 1, count)
    Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = modifier.semantics { contentDescription = label }) {
        repeat(count) { index ->
            Box(modifier = Modifier.size(7.dp).clip(CircleShape).background(if (index == page) colors.onNav else colors.onNav.copy(alpha = 0.35f)))
        }
    }
}

private const val MAX_BADGE = 99
private const val MAX_PEOPLE = 80

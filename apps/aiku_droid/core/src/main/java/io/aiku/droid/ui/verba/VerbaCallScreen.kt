package io.aiku.droid.ui.verba

import android.content.res.Configuration
import android.os.Build
import android.os.Handler
import android.os.Looper
import android.view.WindowManager
import androidx.activity.compose.BackHandler
import androidx.activity.compose.LocalActivity
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.annotation.DrawableRes
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.gestures.detectTransformGestures
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.pager.HorizontalPager
import androidx.compose.foundation.pager.rememberPagerState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableFloatStateOf
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.disabled
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.IntSize
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ChoiceRow
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.rememberNavFocusIndication
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.theme.LocalAikuColors
import io.livekit.android.renderer.TextureViewRenderer
import io.livekit.android.room.track.VideoTrack
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import livekit.org.webrtc.RendererCommon
import livekit.org.webrtc.VideoSink

private enum class CallSheet { Audio, More, Background, Chat, People, AddPeople, Record, Microphone, DataMode, Connection, EndLink }

@Composable
fun VerbaCallScreen(call: VerbaCallEngine, isAnswering: Boolean, isAnsweringWithCamera: Boolean) {
    val state by call.state.collectAsStateWithLifecycle()
    val title = call.shownTitle()
    val activity = LocalActivity.current
    val active by VerbaOngoingCall.active.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val permissions = rememberCallPermissions()
    var sheet by remember { mutableStateOf<CallSheet?>(null) }
    val isLive = VerbaCallRules.isLive(state.phase)
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()

    LaunchedEffect(call) {
        call.notices.collect { notice ->
            val text = when (notice) {
                VerbaCallNotice.BackgroundFailed -> R.string.verba_call_background_failed
                VerbaCallNotice.CameraFailed -> R.string.verba_call_camera_failed
                VerbaCallNotice.PictureFailed -> R.string.verba_call_background_picture_failed
                VerbaCallNotice.AudioOnlyCamera -> R.string.verba_call_audio_only_camera
            }
            toasts.show(resources.getString(text), ToastKind.Error)
        }
    }
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    LaunchedEffect(call) {
        call.hostNotices.collect { notice ->
            val host = hub.nameOf(call.state.value.call?.hostUserId, notice.by)
            val text = when (notice.kind) {
                VerbaHostNoticeKind.Muted -> R.string.verba_call_host_muted_you
                VerbaHostNoticeKind.Unmuted -> R.string.verba_call_host_let_you_speak
                VerbaHostNoticeKind.ScreenShareStopped -> R.string.verba_call_host_stopped_share
                VerbaHostNoticeKind.ScreenShareAllowed -> R.string.verba_call_host_allowed_share
                VerbaHostNoticeKind.Removed -> R.string.verba_call_host_removed_you
            }
            toasts.show(resources.getString(text, host), ToastKind.Info)
        }
    }
    val removalText = state.removal?.let { removalTextOf(it, state, hub) }
    LaunchedEffect(removalText) {
        removalText?.let { toasts.show(it, ToastKind.Info) }
    }

    val answer = { withCamera: Boolean ->
        permissions.withMicrophone(action = { if (withCamera) permissions.withCamera { call.answer(withCamera = true) } else call.answer() })
    }
    LaunchedEffect(Unit) {
        when {
            state.phase == VerbaCallPhase.Connecting -> permissions.withMicrophone(
                onRefused = call::hangUp,
                action = {
                    val isStartedHere = call.startIfOutgoing()
                    if (isStartedHere && state.isVideo && !call.isMeeting) {
                        permissions.withCamera(call::previewCamera)
                    }
                },
            )
            state.phase == VerbaCallPhase.Incoming && isAnswering -> answer(isAnsweringWithCamera)
        }
    }
    DisposableEffect(call) {
        val screen = Any()
        VerbaOngoingCall.show(call.callUlid, screen)
        onDispose {
            VerbaOngoingCall.hide(screen)
            if (activity?.isChangingConfigurations != true) {
                call.closePreview()
            }
        }
    }
    LaunchedEffect(state.phase) {
        if (state.phase == VerbaCallPhase.Ended || state.phase == VerbaCallPhase.Failed) {
            delay(if (state.hasMoved || state.removal != null) CLOSE_AFTER_MOVE_MILLIS else CLOSE_AFTER_MILLIS)
            navigator.back()
        }
    }
    KeepScreenForCall()

    Box(modifier = Modifier.fillMaxSize()) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            modifier = Modifier
                .fillMaxSize()
                .background(colors.nav)
                .statusBarsPadding()
                .navigationBarsPadding()
                .padding(16.dp),
        ) {
            Text(text = title, fontSize = 22.sp, fontWeight = FontWeight.Bold, color = colors.onNav, textAlign = TextAlign.Center, maxLines = 2, overflow = TextOverflow.Ellipsis)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(top = 4.dp)) {
                Text(text = callStatusText(state, title), fontSize = 14.sp, color = colors.onNavSecondary, textAlign = TextAlign.Center, modifier = Modifier.weight(1f, fill = false))
                if (isLive) {
                    ConnectionButton(call = call, signal = state.people.firstOrNull { it.isLocal }?.signal, onClick = { sheet = CallSheet.Connection })
                }
            }
            if (state.phase == VerbaCallPhase.InCall && (state.isVideo || state.isCameraOn) && state.isMetered) {
                Text(
                    text = stringResource(R.string.verba_call_mobile_data),
                    fontSize = 12.sp,
                    color = colors.onNavSecondary,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(top = 4.dp),
                )
            }
            if (isLive) {
                CallPills(state = state, onSheet = { sheet = it }, call = call)
                CallBanners(state = state, call = call)
            }
            Box(modifier = Modifier.weight(1f).fillMaxWidth().padding(vertical = 16.dp), contentAlignment = Alignment.Center) {
                CallStage(state = state, call = call, title = title)
            }
            if (state.phase == VerbaCallPhase.Incoming) {
                if (active != null && active !== call) {
                    Text(
                        text = stringResource(R.string.verba_call_answering_leaves),
                        fontSize = 14.sp,
                        color = colors.onNavSecondary,
                        textAlign = TextAlign.Center,
                        modifier = Modifier.padding(bottom = 16.dp),
                    )
                }
                CallAnswerButtons(onDecline = call::decline, onAnswer = answer)
            } else if (state.phase == VerbaCallPhase.Lost) {
                Row(horizontalArrangement = Arrangement.spacedBy(12.dp), modifier = Modifier.fillMaxWidth()) {
                    AikuButton(text = stringResource(R.string.verba_desk_leave), onClick = call::hangUp, style = ButtonStyle.Danger, icon = R.drawable.ic_verba_call_end, modifier = Modifier.weight(1f))
                    AikuButton(text = stringResource(R.string.verba_call_rejoin), onClick = { permissions.withMicrophone(action = call::rejoin) }, icon = R.drawable.ic_ui_phone, modifier = Modifier.weight(1f))
                }
            } else if (isLive) {
                CallControls(state = state, call = call, permissions = permissions, onSheet = { sheet = it })
            }
        }
        state.cameraPreview?.let { preview ->
            CameraPreview(preview = preview, isFrontCamera = state.isFrontCamera, call = call, onBackground = { sheet = CallSheet.Background })
        }
    }

    when (sheet) {
        CallSheet.Audio -> AudioSheet(state = state, onChoose = { option -> call.chooseAudio(option); sheet = null }, onDismiss = { sheet = null })
        CallSheet.More -> MoreSheet(
            state = state,
            call = call,
            onSwitchCamera = { call.switchCamera(); sheet = null },
            onSheet = { sheet = it },
            onDismiss = { sheet = null },
        )
        CallSheet.Background -> BackgroundSheet(state = state, call = call, onDismiss = { sheet = null })
        CallSheet.Chat -> MeetingChatSheet(state = state, call = call, onDismiss = { sheet = null })
        CallSheet.People -> CallPeopleSheet(state = state, call = call, onAddPeople = { sheet = CallSheet.AddPeople }, onDismiss = { sheet = null })
        CallSheet.AddPeople -> AddCallPeopleSheet(state = state, call = call, onDismiss = { sheet = null })
        CallSheet.Record -> RecordCallSheet(call = call, onDismiss = { sheet = null })
        CallSheet.Microphone -> MicrophoneSheet(state = state, call = call, onDismiss = { sheet = null })
        CallSheet.DataMode -> DataModeSheet(state = state, call = call, onDismiss = { sheet = null })
        CallSheet.Connection -> ConnectionSheet(call = call, onDismiss = { sheet = null })
        CallSheet.EndLink -> EndMeetingLinkDialog(
            onConfirm = {
                sheet = null
                scope.launch {
                    if (!call.endMeetingLink()) {
                        toasts.show(resources.getString(R.string.verba_call_end_link_failed), ToastKind.Error)
                    }
                }
            },
            onDismiss = { sheet = null },
        )
        null -> Unit
    }
}

@Composable
fun VerbaCallEngine.shownTitle(): String {
    val current by state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    return VerbaCallRules.titleOf(current.call, myId, opened = title, meeting = stringResource(R.string.verba_meeting), nameOf = hub::nameOf)
}

@Composable
fun CallAnswerButtons(onDecline: () -> Unit, onAnswer: (withCamera: Boolean) -> Unit) {
    val colors = LocalAikuColors.current
    Row(horizontalArrangement = Arrangement.spacedBy(24.dp)) {
        CallButton(icon = R.drawable.ic_verba_call_end, label = stringResource(R.string.verba_call_decline), fill = colors.danger, onClick = onDecline)
        CallButton(icon = R.drawable.ic_ui_phone, label = stringResource(R.string.verba_call_answer), fill = colors.success, onClick = { onAnswer(false) })
        CallButton(icon = R.drawable.ic_verba_video, label = stringResource(R.string.verba_call_answer_video), fill = colors.success, onClick = { onAnswer(true) })
    }
}

@Composable
private fun CameraPreview(preview: VerbaCameraPreview, isFrontCamera: Boolean, call: VerbaCallEngine, onBackground: () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(16.dp)
    BackHandler(onBack = call::closePreview)
    Column(
        horizontalAlignment = Alignment.CenterHorizontally,
        modifier = Modifier
            .fillMaxSize()
            .background(colors.nav)
            .statusBarsPadding()
            .navigationBarsPadding()
            .padding(16.dp),
    ) {
        Text(text = stringResource(R.string.verba_call_preview_title), fontSize = 22.sp, fontWeight = FontWeight.Bold, color = colors.onNav, textAlign = TextAlign.Center)
        Text(
            text = stringResource(R.string.verba_call_preview_note),
            fontSize = 14.sp,
            color = colors.onNavSecondary,
            textAlign = TextAlign.Center,
            modifier = Modifier.padding(top = 4.dp),
        )
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .weight(1f)
                .fillMaxWidth()
                .padding(vertical = 16.dp)
                .clip(shape)
                .background(colors.navActive)
                .border(1.dp, colors.navRing, shape),
        ) {
            val video = preview.video
            if (video != null) {
                VideoTile(track = video, call = call, isMirrored = isFrontCamera, isFitted = false)
            } else {
                Text(text = stringResource(R.string.verba_call_preview_starting), fontSize = 14.sp, color = colors.onNavSecondary)
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(4.dp), verticalAlignment = Alignment.Top, modifier = Modifier.fillMaxWidth()) {
            CallButton(
                icon = R.drawable.ic_verba_wallpaper,
                label = stringResource(R.string.verba_call_background),
                fill = colors.navActive,
                tint = colors.onNav,
                onClick = onBackground,
                modifier = Modifier.weight(1f),
            )
            CallButton(
                icon = R.drawable.ic_verba_switch_camera,
                label = stringResource(R.string.verba_call_switch_camera),
                fill = colors.navActive,
                tint = colors.onNav,
                onClick = call::switchCamera,
                modifier = Modifier.weight(1f),
            )
        }
        Row(horizontalArrangement = Arrangement.spacedBy(12.dp), modifier = Modifier.fillMaxWidth().padding(top = 16.dp)) {
            AikuButton(text = stringResource(R.string.verba_cancel), onClick = call::closePreview, style = ButtonStyle.Soft, modifier = Modifier.weight(1f))
            AikuButton(
                text = stringResource(R.string.verba_call_camera_on),
                onClick = call::shareCamera,
                icon = R.drawable.ic_verba_video,
                enabled = preview.video != null,
                modifier = Modifier.weight(1f),
            )
        }
    }
}

@Composable
private fun CallPills(state: VerbaCallUiState, call: VerbaCallEngine, onSheet: (CallSheet) -> Unit) {
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp, Alignment.CenterHorizontally), modifier = Modifier.fillMaxWidth().padding(top = 10.dp)) {
        if (state.hasChat) {
            CallPill(icon = R.drawable.ic_ui_chat, label = stringResource(R.string.verba_call_chat), badge = state.chatUnread, onClick = { onSheet(CallSheet.Chat) })
        }
        CallPill(
            icon = R.drawable.ic_verba_group_line,
            label = stringResource(R.string.verba_call_people_count, state.people.size),
            badge = state.call?.guestsWaiting?.size ?: 0,
            onClick = { onSheet(CallSheet.People) },
        )
        if (VerbaCallLayouts.canChooseLayout(state.people.size, state.sharedScreen != null)) {
            val isFocus = state.layout == VerbaCallLayout.Focus
            CallPill(
                icon = if (isFocus) R.drawable.ic_verba_grid else R.drawable.ic_verba_pin,
                label = stringResource(if (isFocus) R.string.verba_call_layout_grid else R.string.verba_call_layout_focus),
                onClick = { call.chooseLayout(if (isFocus) VerbaCallLayout.Grid else VerbaCallLayout.Focus) },
            )
        }
    }
}

@Composable
private fun CallControls(state: VerbaCallUiState, call: VerbaCallEngine, permissions: VerbaCallPermissions, onSheet: (CallSheet) -> Unit) {
    val colors = LocalAikuColors.current
    val toasts = LocalToasts.current
    Row(horizontalArrangement = Arrangement.spacedBy(4.dp), verticalAlignment = Alignment.Top, modifier = Modifier.fillMaxWidth()) {
        val slot = Modifier.weight(1f)
        if (state.isHostMuted) {
            val reason = stringResource(R.string.verba_call_host_muted_you_note)
            CallButton(
                icon = R.drawable.ic_verba_mic_host_muted,
                label = stringResource(R.string.verba_call_muted_by_host),
                fill = colors.navActive,
                tint = colors.orange,
                onClick = { toasts.show(reason, ToastKind.Info) },
                description = reason,
                isDisabled = true,
                modifier = slot,
            )
        } else {
            CallButton(
                icon = if (state.isMicrophoneOn) R.drawable.ic_verba_mic else R.drawable.ic_verba_mic_off,
                label = stringResource(if (state.isMicrophoneOn) R.string.verba_call_mute else R.string.verba_call_unmute),
                fill = if (state.isMicrophoneOn) colors.navActive else colors.onNav,
                tint = if (state.isMicrophoneOn) colors.onNav else colors.nav,
                onClick = call::toggleMicrophone,
                modifier = slot,
            )
        }
        CallButton(
            icon = if (state.isCameraOn) R.drawable.ic_verba_video else R.drawable.ic_verba_video_off,
            label = stringResource(if (state.isCameraOn) R.string.verba_call_camera_off else R.string.verba_call_camera_on),
            fill = if (state.isCameraOn) colors.navActive else colors.onNav,
            tint = if (state.isCameraOn) colors.onNav else colors.nav,
            onClick = {
                if (state.isCameraOn || !VerbaDataModes.allowsCamera(state.dataMode)) call.toggleCamera() else permissions.withCamera(call::toggleCamera)
            },
            modifier = slot,
        )
        val option = state.audioOption
        CallButton(
            icon = audioIconOf(option?.route),
            label = option?.let { stringResource(shortLabelOf(it.route)) } ?: stringResource(R.string.verba_call_audio),
            fill = if (option?.route == VerbaAudioRoute.Phone || option == null) colors.navActive else colors.onNav,
            tint = if (option?.route == VerbaAudioRoute.Phone || option == null) colors.onNav else colors.nav,
            onClick = {
                if (VerbaCallRules.needsRouteChoice(state.audioOptions)) {
                    onSheet(CallSheet.Audio)
                } else {
                    VerbaCallRules.quickSwitch(state.audioOptions, option)?.let(call::chooseAudio)
                }
            },
            modifier = slot,
        )
        CallButton(icon = R.drawable.ic_ui_more, label = stringResource(R.string.verba_call_more), fill = colors.navActive, tint = colors.onNav, onClick = { onSheet(CallSheet.More) }, modifier = slot)
        CallButton(icon = R.drawable.ic_verba_call_end, label = stringResource(R.string.verba_call_hang_up), fill = colors.danger, onClick = call::hangUp, modifier = slot)
    }
}

@Composable
private fun AudioSheet(state: VerbaCallUiState, onChoose: (VerbaAudioOption) -> Unit, onDismiss: () -> Unit) {
    AikuBottomSheet(title = stringResource(R.string.verba_call_audio_title), onDismiss = onDismiss) {
        state.audioOptions.forEach { option ->
            ChoiceRow(
                title = audioNameOf(option),
                selected = option == state.audioOption,
                onClick = { onChoose(option) },
            )
        }
        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
private fun MoreSheet(
    state: VerbaCallUiState,
    call: VerbaCallEngine,
    onSwitchCamera: () -> Unit,
    onSheet: (CallSheet) -> Unit,
    onDismiss: () -> Unit,
) {
    val current = state.call
    AikuBottomSheet(title = stringResource(R.string.verba_call_more), onDismiss = onDismiss) {
        if (state.isCameraOn) {
            VerbaSheetAction(icon = R.drawable.ic_verba_switch_camera, label = stringResource(R.string.verba_call_switch_camera), onClick = onSwitchCamera)
        }
        VerbaSheetAction(icon = R.drawable.ic_verba_wallpaper, label = stringResource(R.string.verba_call_background), onClick = { onSheet(CallSheet.Background) })
        VerbaSheetAction(icon = R.drawable.ic_verba_mic, label = stringResource(R.string.verba_call_microphone), onClick = { onSheet(CallSheet.Microphone) })
        VerbaSheetAction(icon = R.drawable.ic_verba_person_add, label = stringResource(R.string.verba_call_add_people), onClick = { onSheet(CallSheet.AddPeople) })
        MeetingLinkAction(call = call, onDone = onDismiss)
        if (current?.meetingUrl != null && VerbaHostRules.mayManageMeeting(current, call.myId)) {
            VerbaSheetAction(
                icon = if (current.isMeetingLocked) R.drawable.ic_ui_unlock else R.drawable.ic_ui_lock,
                label = stringResource(if (current.isMeetingLocked) R.string.verba_call_unlock else R.string.verba_call_lock),
                onClick = { call.lockMeeting(!current.isMeetingLocked); onDismiss() },
            )
            Text(
                text = stringResource(if (current.isMeetingLocked) R.string.verba_call_locked_note else R.string.verba_call_lock_note),
                fontSize = 12.sp,
                lineHeight = 17.sp,
                color = LocalAikuColors.current.textTertiary,
                modifier = Modifier.padding(start = 44.dp, end = 16.dp, bottom = 8.dp),
            )
        }
        if (VerbaMeetingCodes.madeHere.canEnd(current?.meetingUrl, current?.meetingMadeByUserId, call.myId)) {
            VerbaSheetAction(
                icon = R.drawable.ic_fa_unlink,
                label = stringResource(R.string.verba_call_end_link),
                tint = LocalAikuColors.current.danger,
                onClick = { onSheet(CallSheet.EndLink) },
            )
        }
        if (current?.canRecord == true && state.recordingBy == null) {
            VerbaSheetAction(icon = R.drawable.ic_fa_dot_circle, label = stringResource(R.string.verba_call_record), onClick = { onSheet(CallSheet.Record) })
        }
        VerbaSheetAction(icon = R.drawable.ic_verba_gear, label = stringResource(R.string.verba_call_data_use), onClick = { onSheet(CallSheet.DataMode) })
        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
private fun EndMeetingLinkDialog(onConfirm: () -> Unit, onDismiss: () -> Unit) {
    ConfirmDialog(
        title = stringResource(R.string.verba_call_end_link_title),
        body = stringResource(R.string.verba_call_end_link_body),
        confirmLabel = stringResource(R.string.verba_call_end_link),
        confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_fa_unlink),
        onConfirm = onConfirm,
        onDismiss = onDismiss,
    )
}

@Composable
private fun BackgroundSheet(state: VerbaCallUiState, call: VerbaCallEngine, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val picker = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri -> uri?.let(call::useBackgroundPicture) }
    AikuBottomSheet(title = stringResource(R.string.verba_call_background), onDismiss = onDismiss) {
        ChoiceRow(
            title = stringResource(R.string.verba_call_background_none),
            selected = state.background == VerbaCallBackground.None,
            onClick = { call.chooseBackground(VerbaCallBackground.None) },
        )
        ChoiceRow(
            title = stringResource(R.string.verba_call_background_blur),
            selected = state.background == VerbaCallBackground.Blur,
            onClick = { call.chooseBackground(VerbaCallBackground.Blur) },
        )
        Row(
            horizontalArrangement = Arrangement.spacedBy(8.dp),
            modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp),
        ) {
            VerbaCallBackgrounds.presets.forEach { preset ->
                val choice = VerbaCallBackground.Preset(preset.id)
                val isChosen = state.background == choice
                val label = stringResource(preset.label)
                Column(
                    horizontalAlignment = Alignment.CenterHorizontally,
                    verticalArrangement = Arrangement.spacedBy(4.dp),
                    modifier = Modifier
                        .weight(1f)
                        .clip(RoundedCornerShape(10.dp))
                        .selectable(selected = isChosen, role = Role.RadioButton, onClick = { call.chooseBackground(choice) })
                        .padding(4.dp),
                ) {
                    Box(
                        modifier = Modifier
                            .fillMaxWidth()
                            .aspectRatio(1f)
                            .clip(RoundedCornerShape(10.dp))
                            .background(Brush.linearGradient(preset.stops.map { Color(it) }))
                            .border(width = if (isChosen) 3.dp else 1.dp, color = if (isChosen) colors.link else colors.border, shape = RoundedCornerShape(10.dp)),
                    )
                    Text(text = label, fontSize = 11.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
        }
        if (state.hasBackgroundPicture) {
            ChoiceRow(
                title = stringResource(R.string.verba_call_background_picture),
                selected = state.background == VerbaCallBackground.Picture,
                onClick = { call.chooseBackground(VerbaCallBackground.Picture) },
            )
        }
        VerbaSheetAction(
            icon = R.drawable.ic_ui_photo,
            label = stringResource(if (state.hasBackgroundPicture) R.string.verba_call_background_change_picture else R.string.verba_call_background_choose_picture),
            onClick = { picker.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageOnly)) },
        )
        if (state.hasBackgroundPicture) {
            VerbaSheetAction(
                icon = R.drawable.ic_verba_wallpaper,
                label = stringResource(R.string.verba_call_background_remove_picture),
                onClick = call::forgetBackgroundPicture,
                tint = colors.danger,
            )
        }
        Text(
            text = stringResource(R.string.verba_call_background_note),
            fontSize = 12.sp,
            lineHeight = 17.sp,
            color = colors.textTertiary,
            modifier = Modifier.padding(horizontal = 16.dp, vertical = 8.dp),
        )
        Spacer(modifier = Modifier.height(8.dp))
    }
}

@Composable
private fun CallStage(state: VerbaCallUiState, call: VerbaCallEngine, title: String) {
    val people = state.people
    val sharedScreen = state.sharedScreen
    val you = stringResource(R.string.verba_call_you)
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val labelOf = { person: VerbaCallTile -> if (person.isLocal) you else hub.callName(person.identity, person.name) }
    val canPin = VerbaCallLayouts.canChooseLayout(people.size, sharedScreen != null)
    var hostMenuFor by remember { mutableStateOf<String?>(null) }
    CallHostPersonMenu(state = state, call = call, identity = hostMenuFor, onDismiss = { hostMenuFor = null })
    val tile = @Composable { person: VerbaCallTile, modifier: Modifier, ratio: Float? ->
        CallTile(
            person = person,
            call = call,
            label = labelOf(person),
            isHost = VerbaHostRules.isHostIdentity(state.call, person.identity),
            muteState = VerbaHostRules.muteStateOf(state.call, person),
            isFrontCamera = state.isFrontCamera,
            isPinned = state.pinned == person.identity,
            onPin = if (canPin) ({ call.togglePin(person.identity) }) else null,
            onHostMenu = if (VerbaHostRules.menuFor(state.call, call.myId, person).isNotEmpty()) ({ hostMenuFor = person.identity }) else null,
            ratio = ratio,
            modifier = modifier,
        )
    }
    when {
        people.isEmpty() || state.phase == VerbaCallPhase.Incoming -> VerbaAvatar(name = title, url = null, size = 120.dp)
        sharedScreen != null -> Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxSize()) {
            SharedScreenStage(state = state, screen = sharedScreen, call = call, modifier = Modifier.weight(1f).fillMaxWidth())
            LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                items(people, key = { it.identity + it.isLocal }) { person -> tile(person, Modifier.width(SMALL_TILE_WIDTH), TILE_RATIO) }
            }
        }
        canPin && state.layout == VerbaCallLayout.Focus -> {
            val keys = people.map { it.identity }
            val focusKey = VerbaCallLayouts.focusKey(keys, people.firstOrNull { it.isLocal }?.identity, state.pinned, state.lastSpeaker)
            val focused = people.firstOrNull { it.identity == focusKey } ?: people.first()
            Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxSize()) {
                tile(focused, Modifier.weight(1f).fillMaxWidth(), null)
                LazyRow(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                    items(people.filter { it !== focused }, key = { it.identity + it.isLocal }) { person -> tile(person, Modifier.width(SMALL_TILE_WIDTH), TILE_RATIO) }
                }
            }
        }
        else -> PagedGrid(people = people, tile = tile)
    }
}

@Composable
private fun PagedGrid(people: List<VerbaCallTile>, tile: @Composable (VerbaCallTile, Modifier, Float?) -> Unit) {
    val isLandscape = LocalConfiguration.current.orientation == Configuration.ORIENTATION_LANDSCAPE
    val perPage = VerbaCallLayouts.perPage(isLandscape)
    val pageCount = VerbaCallLayouts.pageCount(people.size, perPage)
    val pager = rememberPagerState(pageCount = { pageCount })
    val columns = when {
        people.size <= 2 && !isLandscape -> 1
        isLandscape && people.size > 4 -> 3
        else -> 2
    }
    Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxSize()) {
        HorizontalPager(state = pager, pageSpacing = 8.dp, verticalAlignment = Alignment.Top, modifier = Modifier.weight(1f).fillMaxWidth()) { page ->
            val onPage = people.drop(page * perPage).take(perPage)
            LazyVerticalGrid(
                columns = GridCells.Fixed(columns),
                verticalArrangement = Arrangement.spacedBy(8.dp),
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier.fillMaxSize(),
            ) {
                items(onPage, key = { it.identity + it.isLocal }) { person -> tile(person, Modifier.fillMaxWidth(), TILE_RATIO) }
            }
        }
        if (pageCount > 1) {
            PageDots(page = pager.currentPage, count = pageCount)
        }
    }
}

@Composable
private fun SharedScreenStage(state: VerbaCallUiState, screen: VerbaSharedScreen, call: VerbaCallEngine, modifier: Modifier) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(16.dp)
    var zoom by remember(screen.identity) { mutableStateOf(VerbaZoom()) }
    var size by remember { mutableStateOf(IntSize.Zero) }
    var isDrawing by remember(screen.identity) { mutableStateOf(false) }
    val isDrawingNow = isDrawing && state.canDraw
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val sharer = hub.callName(screen.identity, screen.name).ifBlank { stringResource(R.string.verba_call_someone) }
    val description = stringResource(R.string.verba_call_sharing_screen, sharer)
    val gestures = if (isDrawingNow) {
        Modifier
    } else {
        Modifier
            .pointerInput(screen.identity) {
                detectTapGestures(onDoubleTap = { zoom = VerbaCallRules.doubleTapped(zoom) })
            }
            .pointerInput(screen.identity) {
                detectTransformGestures { _, pan, gestureZoom, _ ->
                    zoom = VerbaCallRules.zoomed(zoom, gestureZoom, pan.x, pan.y, size.width.toFloat(), size.height.toFloat())
                }
            }
    }
    Box(
        modifier = modifier
            .clip(shape)
            .background(colors.navActive)
            .border(1.dp, colors.navRing, shape)
            .onSizeChanged { size = it }
            .semantics { contentDescription = description }
            .then(gestures),
    ) {
        Box(
            modifier = Modifier
                .fillMaxSize()
                .graphicsLayer {
                    scaleX = zoom.scale
                    scaleY = zoom.scale
                    translationX = zoom.offsetX
                    translationY = zoom.offsetY
                },
        ) {
            VideoTile(track = screen.video, call = call, isMirrored = false, isFitted = true) {
                MarksLayer(state = state, call = call, isDrawing = isDrawingNow)
            }
        }
        CallLabel(text = description, modifier = Modifier.align(Alignment.TopStart).padding(8.dp))
        DrawingTools(state = state, call = call, isDrawing = isDrawingNow, onDrawing = { isDrawing = it }, modifier = Modifier.align(Alignment.TopEnd).padding(top = 36.dp, end = 8.dp))
        if (!zoom.isZoomed && !isDrawingNow) {
            CallLabel(text = stringResource(R.string.verba_call_pinch_to_zoom), modifier = Modifier.align(Alignment.BottomCenter).padding(8.dp))
        }
    }
}

@Composable
private fun CallLabel(text: String, modifier: Modifier = Modifier, muteState: VerbaMuteState = VerbaMuteState.Speaking) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(4.dp),
        modifier = modifier
            .clip(RoundedCornerShape(8.dp))
            .background(colors.nav.copy(alpha = 0.7f))
            .padding(horizontal = 8.dp, vertical = 3.dp),
    ) {
        MuteStateIcon(muteState = muteState, size = 14.dp)
        Text(text = text, fontSize = 12.sp, color = colors.onNav, maxLines = 1, overflow = TextOverflow.Ellipsis)
    }
}

@Composable
fun callStatusText(state: VerbaCallUiState, title: String): String {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    var now by remember { mutableLongStateOf(System.currentTimeMillis()) }
    LaunchedEffect(state.phase) {
        while (state.phase == VerbaCallPhase.InCall) {
            delay(1_000)
            now = System.currentTimeMillis()
        }
    }
    return when (state.phase) {
        VerbaCallPhase.Incoming -> stringResource(if (state.isVideo) R.string.verba_call_incoming_video else R.string.verba_call_incoming_voice)
        VerbaCallPhase.Connecting -> stringResource(R.string.verba_call_connecting)
        VerbaCallPhase.Ringing -> stringResource(R.string.verba_call_ringing)
        VerbaCallPhase.InCall -> if (state.isReconnecting) stringResource(R.string.verba_call_reconnecting) else {
            val seconds = ((now - (state.connectedAtMillis ?: now)) / 1_000).coerceAtLeast(0)
            when {
                state.isLeftAlone -> stringResource(R.string.verba_call_waiting_for_person, title)
                state.people.size < 2 -> stringResource(R.string.verba_call_waiting_for_others)
                else -> stringResource(R.string.verba_call_in_call, "%d:%02d".format(seconds / 60, seconds % 60))
            }
        }
        VerbaCallPhase.Lost -> stringResource(
            when (state.problem) {
                VerbaCallProblem.Refused -> R.string.verba_call_join_failed
                VerbaCallProblem.Unreachable -> R.string.verba_call_unreachable
                VerbaCallProblem.Dropped, null -> R.string.verba_call_dropped
            },
        )
        VerbaCallPhase.Ended -> state.removal?.let { removalTextOf(it, state, hub) } ?: stringResource(
            when {
                state.hasMoved -> R.string.verba_call_moved
                state.wasUnanswered -> R.string.verba_call_no_answer
                else -> R.string.verba_call_ended
            },
        )
        VerbaCallPhase.Failed -> stringResource(R.string.verba_call_join_failed)
    }
}

@Composable
private fun CallTile(
    person: VerbaCallTile,
    call: VerbaCallEngine,
    label: String,
    isHost: Boolean,
    muteState: VerbaMuteState,
    isFrontCamera: Boolean,
    isPinned: Boolean,
    onPin: (() -> Unit)?,
    onHostMenu: (() -> Unit)?,
    ratio: Float?,
    modifier: Modifier,
) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(16.dp)
    val pinLabel = stringResource(if (isPinned) R.string.verba_call_unpin else R.string.verba_call_pin)
    val moreLabel = stringResource(R.string.verba_call_more)
    val onTap = onPin ?: onHostMenu
    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .then(if (ratio != null) Modifier.aspectRatio(ratio) else Modifier)
            .clip(shape)
            .background(colors.navActive)
            .border(if (person.isSpeaking) 3.dp else 1.dp, if (person.isSpeaking) colors.navAccent else colors.navRing, shape)
            .then(
                if (onTap != null) {
                    Modifier.combinedClickable(
                        interactionSource = remember { MutableInteractionSource() },
                        indication = rememberNavFocusIndication(cornerRadius = 16.dp),
                        role = Role.Button,
                        onClickLabel = if (onPin != null) pinLabel else moreLabel,
                        onLongClickLabel = moreLabel.takeIf { onHostMenu != null },
                        onLongClick = onHostMenu,
                        onClick = onTap,
                    )
                } else {
                    Modifier
                },
            ),
    ) {
        val video = person.video
        if (video != null) {
            VideoTile(track = video, call = call, isMirrored = person.isLocal && isFrontCamera, isFitted = false)
        } else {
            VerbaAvatar(name = label, url = null, size = 72.dp)
        }
        val guest = stringResource(R.string.verba_call_guest)
        val host = stringResource(R.string.verba_call_host)
        CallLabel(text = listOfNotNull(label, guest.takeIf { person.isGuest }, host.takeIf { isHost }).joinToString(" · "), muteState = muteState, modifier = Modifier.align(Alignment.BottomStart).padding(8.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.align(Alignment.TopEnd).padding(8.dp)) {
            if (isPinned) {
                Icon(painter = painterResource(R.drawable.ic_verba_pin), contentDescription = stringResource(R.string.verba_call_pinned), tint = colors.onNav, modifier = Modifier.size(18.dp))
            }
            person.signal?.takeIf { it != VerbaSignal.Excellent }?.let { SignalBars(signal = it) }
        }
    }
}

@Composable
private fun VideoTile(track: VideoTrack, call: VerbaCallEngine, isMirrored: Boolean, isFitted: Boolean, overlay: @Composable () -> Unit = {}) {
    val room = call.activeRoom ?: return
    val context = LocalContext.current
    val renderer = remember(track) {
        TextureViewRenderer(context).also {
            room.initVideoRenderer(it)
            it.setScalingType(if (isFitted) RendererCommon.ScalingType.SCALE_ASPECT_FIT else RendererCommon.ScalingType.SCALE_ASPECT_FILL)
        }
    }
    DisposableEffect(track, renderer) {
        track.addRenderer(renderer)
        onDispose {
            track.removeRenderer(renderer)
            renderer.release()
        }
    }
    if (!isFitted) {
        key(renderer) {
            AndroidView(factory = { renderer }, update = { it.setMirror(isMirrored) }, modifier = Modifier.fillMaxSize())
        }
        return
    }
    val frameRatio = rememberFrameRatio(track)
    Box(contentAlignment = Alignment.Center, modifier = Modifier.fillMaxSize()) {
        Box(modifier = if (frameRatio > 0f) Modifier.aspectRatio(frameRatio) else Modifier.fillMaxSize()) {
            key(renderer) {
                AndroidView(factory = { renderer }, update = { it.setMirror(isMirrored) }, modifier = Modifier.fillMaxSize())
            }
            overlay()
        }
    }
}

@Composable
private fun rememberFrameRatio(track: VideoTrack): Float {
    var frameRatio by remember(track) { mutableFloatStateOf(0f) }
    DisposableEffect(track) {
        val mainThread = Handler(Looper.getMainLooper())
        var lastRatio = 0f
        val watcher = VideoSink { frame ->
            val ratio = VerbaCallRules.frameRatio(frame.rotatedWidth, frame.rotatedHeight)
            if (ratio != lastRatio) {
                lastRatio = ratio
                mainThread.post { frameRatio = ratio }
            }
        }
        track.addRenderer(watcher)
        onDispose {
            track.removeRenderer(watcher)
            mainThread.removeCallbacksAndMessages(null)
        }
    }
    return frameRatio
}

@Composable
private fun CallButton(
    @DrawableRes icon: Int,
    label: String,
    fill: Color,
    onClick: () -> Unit,
    tint: Color = Color.White,
    description: String = label,
    isDisabled: Boolean = false,
    modifier: Modifier = Modifier.width(CALL_BUTTON_WIDTH),
) {
    val colors = LocalAikuColors.current
    Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(6.dp), modifier = modifier) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(56.dp)
                .clip(CircleShape)
                .background(fill)
                .clickable(role = Role.Button, onClickLabel = description, onClick = onClick)
                .semantics {
                    contentDescription = description
                    if (isDisabled) {
                        disabled()
                    }
                },
        ) {
            Icon(painter = painterResource(icon), contentDescription = null, tint = tint, modifier = Modifier.size(26.dp))
        }
        Text(text = label, fontSize = 11.sp, color = colors.onNavSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis, textAlign = TextAlign.Center)
    }
}

@DrawableRes
private fun audioIconOf(route: VerbaAudioRoute?): Int = when (route) {
    VerbaAudioRoute.Speaker -> R.drawable.ic_verba_speaker
    VerbaAudioRoute.Wired -> R.drawable.ic_verba_headset
    VerbaAudioRoute.Bluetooth -> R.drawable.ic_verba_bluetooth
    VerbaAudioRoute.Phone, null -> R.drawable.ic_ui_phone
}

private fun shortLabelOf(route: VerbaAudioRoute): Int = when (route) {
    VerbaAudioRoute.Phone -> R.string.verba_call_audio_phone
    VerbaAudioRoute.Speaker -> R.string.verba_call_audio_speaker
    VerbaAudioRoute.Wired -> R.string.verba_call_audio_headset
    VerbaAudioRoute.Bluetooth -> R.string.verba_call_audio_bluetooth
}

@Composable
private fun audioNameOf(option: VerbaAudioOption): String =
    if (option.route == VerbaAudioRoute.Bluetooth && option.deviceName.isNotBlank()) option.deviceName else stringResource(shortLabelOf(option.route))

@Composable
private fun KeepScreenForCall() {
    val activity = LocalActivity.current ?: return
    DisposableEffect(activity) {
        activity.window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
            activity.setShowWhenLocked(true)
            activity.setTurnScreenOn(true)
        }
        onDispose {
            activity.window.clearFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O_MR1) {
                activity.setShowWhenLocked(false)
                activity.setTurnScreenOn(false)
            }
        }
    }
}

private const val CLOSE_AFTER_MILLIS = 1_500L
private const val CLOSE_AFTER_MOVE_MILLIS = 4_000L
private const val TILE_RATIO = 0.8f
private val SMALL_TILE_WIDTH = 96.dp
private val CALL_BUTTON_WIDTH = 64.dp

@Composable
private fun removalTextOf(removal: VerbaRemoval, state: VerbaCallUiState, hub: VerbaHubState): String {
    val hostUserId = VerbaHostRules.hostOf(state.call)
    val knownName = removal.byName
        ?: state.people.firstOrNull { VerbaHostRules.isHostIdentity(state.call, it.identity) }?.name?.takeIf { it.isNotBlank() }
        ?: hub.coworkers.firstOrNull { it.id == hostUserId }?.name.orEmpty()
    val hostName = hostUserId?.let { hub.nameOf(it, knownName) } ?: knownName
    return if (hostName.isNotBlank()) stringResource(R.string.verba_call_host_removed_you, hostName) else stringResource(R.string.verba_call_removed_by_host)
}

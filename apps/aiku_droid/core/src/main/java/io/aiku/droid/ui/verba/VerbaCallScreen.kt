package io.aiku.droid.ui.verba

import android.Manifest
import androidx.activity.compose.LocalActivity
import android.content.pm.PackageManager
import android.os.Build
import android.view.WindowManager
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.annotation.DrawableRes
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.content.ContextCompat
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.repeatOnLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.ui.live.LocalLiveChannels
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.theme.LocalAikuColors
import io.livekit.android.renderer.TextureViewRenderer
import io.livekit.android.room.track.VideoTrack
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.filter

@Composable
fun VerbaCallScreen(call: VerbaCallViewModel, title: String) {
    val state by call.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val context = LocalContext.current
    val live = LocalLiveChannels.current
    val lifecycleOwner = LocalLifecycleOwner.current
    val myId = LocalStaff.current.userId
    val needed = buildList {
        add(Manifest.permission.RECORD_AUDIO)
        if (state.isVideo) add(Manifest.permission.CAMERA)
    }
    val permissions = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { granted ->
        if (granted[Manifest.permission.RECORD_AUDIO] == true || ContextCompat.checkSelfPermission(context, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) {
            if (state.phase == VerbaCallPhase.Incoming) call.answer() else call.startIfOutgoing()
        } else {
            call.hangUp()
        }
    }
    val askThen = { action: () -> Unit ->
        val missing = needed.filter { ContextCompat.checkSelfPermission(context, it) != PackageManager.PERMISSION_GRANTED }
        if (missing.isEmpty()) action() else permissions.launch(missing.toTypedArray())
    }

    LaunchedEffect(Unit) {
        if (state.phase == VerbaCallPhase.Connecting) {
            askThen(call::startIfOutgoing)
        }
    }
    LaunchedEffect(live, myId, lifecycleOwner) {
        lifecycleOwner.repeatOnLifecycle(Lifecycle.State.STARTED) {
            live.events(LiveChannelNames.personal(myId))
                .filter { it.event == LIVE_STAFF_CALL }
                .collect { call.onCallEvent(it.data) }
        }
    }
    LaunchedEffect(state.phase) {
        if (state.phase == VerbaCallPhase.Ended || state.phase == VerbaCallPhase.Failed) {
            delay(CLOSE_AFTER_MILLIS)
            navigator.back()
        }
    }
    KeepScreenForCall()
    BackHandler(enabled = state.phase in setOf(VerbaCallPhase.InCall, VerbaCallPhase.Ringing, VerbaCallPhase.Connecting)) { call.hangUp() }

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
        Text(text = statusText(state), fontSize = 14.sp, color = colors.onNavSecondary, modifier = Modifier.padding(top = 4.dp))
        Box(modifier = Modifier.weight(1f).fillMaxWidth().padding(vertical = 16.dp), contentAlignment = Alignment.Center) {
            val people = state.people
            if (people.isEmpty() || state.phase == VerbaCallPhase.Incoming) {
                VerbaAvatar(name = title, url = null, size = 120.dp)
            } else {
                LazyVerticalGrid(
                    columns = GridCells.Fixed(if (people.size <= 2) 1 else 2),
                    verticalArrangement = Arrangement.spacedBy(8.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    modifier = Modifier.fillMaxSize(),
                ) {
                    items(people, key = { it.identity + it.isLocal }) { person ->
                        CallTile(person = person, call = call, label = if (person.isLocal) stringResource(R.string.verba_call_you) else person.name)
                    }
                }
            }
        }
        if (state.phase == VerbaCallPhase.Incoming) {
            Row(horizontalArrangement = Arrangement.spacedBy(48.dp)) {
                CallButton(icon = R.drawable.ic_verba_call_end, label = stringResource(R.string.verba_call_decline), fill = colors.danger, onClick = call::decline)
                CallButton(icon = if (state.isVideo) R.drawable.ic_verba_video else R.drawable.ic_ui_phone, label = stringResource(R.string.verba_call_answer), fill = colors.success, onClick = { askThen(call::answer) })
            }
        } else if (state.phase != VerbaCallPhase.Ended && state.phase != VerbaCallPhase.Failed) {
            Row(horizontalArrangement = Arrangement.spacedBy(16.dp), verticalAlignment = Alignment.CenterVertically) {
                CallButton(
                    icon = if (state.isMicrophoneOn) R.drawable.ic_verba_mic else R.drawable.ic_verba_mic_off,
                    label = stringResource(if (state.isMicrophoneOn) R.string.verba_call_mute else R.string.verba_call_unmute),
                    fill = if (state.isMicrophoneOn) colors.navActive else colors.onNav,
                    tint = if (state.isMicrophoneOn) colors.onNav else colors.nav,
                    onClick = call::toggleMicrophone,
                )
                if (state.isVideo) {
                    CallButton(
                        icon = if (state.isCameraOn) R.drawable.ic_verba_video else R.drawable.ic_verba_video_off,
                        label = stringResource(if (state.isCameraOn) R.string.verba_call_camera_off else R.string.verba_call_camera_on),
                        fill = if (state.isCameraOn) colors.navActive else colors.onNav,
                        tint = if (state.isCameraOn) colors.onNav else colors.nav,
                        onClick = call::toggleCamera,
                    )
                }
                CallButton(
                    icon = R.drawable.ic_verba_speaker,
                    label = stringResource(if (state.isSpeakerOn) R.string.verba_call_speaker_off else R.string.verba_call_speaker_on),
                    fill = if (state.isSpeakerOn) colors.onNav else colors.navActive,
                    tint = if (state.isSpeakerOn) colors.nav else colors.onNav,
                    onClick = call::toggleSpeaker,
                )
                CallButton(icon = R.drawable.ic_verba_call_end, label = stringResource(R.string.verba_call_hang_up), fill = colors.danger, onClick = call::hangUp)
            }
        }
    }
}

@Composable
private fun statusText(state: VerbaCallUiState): String {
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
        VerbaCallPhase.InCall -> {
            val seconds = ((now - (state.connectedAtMillis ?: now)) / 1_000).coerceAtLeast(0)
            if (state.people.size < 2) stringResource(R.string.verba_call_waiting_for_others) else stringResource(R.string.verba_call_in_call, "%d:%02d".format(seconds / 60, seconds % 60))
        }
        VerbaCallPhase.Ended -> stringResource(if (state.wasUnanswered) R.string.verba_call_no_answer else R.string.verba_call_ended)
        VerbaCallPhase.Failed -> stringResource(R.string.verba_call_join_failed)
    }
}

@Composable
private fun CallTile(person: VerbaCallTile, call: VerbaCallViewModel, label: String) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(16.dp)
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .fillMaxWidth()
            .aspectRatio(TILE_RATIO)
            .clip(shape)
            .background(colors.navActive)
            .border(if (person.isSpeaking) 3.dp else 1.dp, if (person.isSpeaking) colors.navAccent else colors.navRing, shape),
    ) {
        val video = person.video
        if (video != null) {
            VideoTile(track = video, call = call)
        } else {
            VerbaAvatar(name = label, url = null, size = 72.dp)
        }
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(4.dp),
            modifier = Modifier
                .align(Alignment.BottomStart)
                .padding(8.dp)
                .clip(RoundedCornerShape(8.dp))
                .background(colors.nav.copy(alpha = 0.7f))
                .padding(horizontal = 8.dp, vertical = 3.dp),
        ) {
            if (!person.isMicrophoneOn) {
                Icon(painter = painterResource(R.drawable.ic_verba_mic_off), contentDescription = null, tint = colors.onNav, modifier = Modifier.size(14.dp))
            }
            Text(text = label, fontSize = 12.sp, color = colors.onNav, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}

@Composable
private fun VideoTile(track: VideoTrack, call: VerbaCallViewModel) {
    val room = call.activeRoom ?: return
    val context = LocalContext.current
    val renderer = remember(track) { TextureViewRenderer(context).also { room.initVideoRenderer(it) } }
    DisposableEffect(track, renderer) {
        track.addRenderer(renderer)
        onDispose {
            track.removeRenderer(renderer)
            renderer.release()
        }
    }
    AndroidView(factory = { renderer }, modifier = Modifier.fillMaxSize())
}

@Composable
private fun CallButton(@DrawableRes icon: Int, label: String, fill: Color, onClick: () -> Unit, tint: Color = Color.White) {
    val colors = LocalAikuColors.current
    Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(6.dp)) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(60.dp)
                .clip(CircleShape)
                .background(fill)
                .clickable(role = Role.Button, onClickLabel = label, onClick = onClick)
                .semantics { contentDescription = label },
        ) {
            Icon(painter = painterResource(icon), contentDescription = null, tint = tint, modifier = Modifier.size(28.dp))
        }
        Text(text = label, fontSize = 12.sp, color = colors.onNavSecondary, maxLines = 1)
    }
}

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
private const val TILE_RATIO = 0.8f

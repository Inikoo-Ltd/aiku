package io.aiku.droid.ui.verba

import android.content.Context
import android.media.AudioAttributes
import android.media.AudioManager
import android.media.Ringtone
import android.media.RingtoneManager
import android.os.Build
import android.os.PowerManager
import android.os.SystemClock
import android.os.VibrationEffect
import android.os.Vibrator
import androidx.activity.compose.LocalActivity
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.LiveRegionMode
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.liveRegion
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import androidx.lifecycle.compose.LifecycleStartEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaJson
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.data.live.LiveChannels
import io.aiku.droid.push.PushData
import io.aiku.droid.push.VerbaNotifications
import io.aiku.droid.push.VerbaPushMessage
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.live.LiveEventEffect
import io.aiku.droid.ui.live.LiveReconnectEffect
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaCallRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.ZoneId

enum class VerbaRingKind { Direct, Invite, MeetingStarted }

data class VerbaRing(
    val call: VerbaCall,
    val kind: VerbaRingKind,
    val callerId: Long?,
    val callerName: String,
    val key: String,
) {
    val callUlid: String get() = call.ulid
    val isRinging: Boolean get() = kind != VerbaRingKind.MeetingStarted
    val meetingName: String? get() = call.conversationName?.takeIf { kind != VerbaRingKind.Direct && it.isNotBlank() }
    val tag: String get() = (if (isRinging) RING_TAG else MEETING_TAG) + callUlid

    fun routeOf(title: String, withCamera: Boolean): VerbaCallRoute = VerbaCallRoute(
        callId = 0,
        conversationUlid = call.conversationUlid.orEmpty(),
        title = title,
        isVideo = call.isVideo,
        isIncoming = isRinging,
        callUlid = callUlid,
        isAnswering = isRinging,
        isMeeting = kind != VerbaRingKind.Direct,
        isAnsweringWithCamera = withCamera,
    )

    fun pushOf(title: String, body: String): VerbaPushMessage = VerbaPushMessage(
        mapOf(
            PushData.TYPE to PushData.TYPE_VERBA_CALL,
            PushData.KIND to PushData.CALL_RING,
            PushData.CALL to callUlid,
            PushData.CONVERSATION to call.conversationUlid.orEmpty(),
            PushData.IS_VIDEO to if (call.isVideo) "1" else "0",
            PushData.IS_MEETING to if (kind == VerbaRingKind.Direct) "0" else "1",
            PushData.TITLE to title,
            PushData.BODY to body,
            PushData.TAG to tag,
        ),
    )

    private companion object {
        const val RING_TAG = "staff-call-"
        const val MEETING_TAG = "staff-meeting-"
    }
}

data class VerbaSeenCall(val call: VerbaCall, val ringKey: String?, val ringingSinceMillis: Long, val seenAtMillis: Long)

data class VerbaIncomingState(val calls: Map<String, VerbaSeenCall> = emptyMap(), val settled: Set<String> = emptySet())

object VerbaRingRules {
    const val RING_MILLIS = 35_000L
    private const val TYPE_DIRECT = "dm"

    fun ringOf(call: VerbaCall, myId: Long): VerbaRing? {
        if (call.endedAt != null || myId in call.presentUserIds || myId in call.silencedUserIds) {
            return null
        }
        val invite = call.invites.firstOrNull { it.userId == myId }
        val starter = call.startedByName.orEmpty()
        return when {
            invite != null -> if (invite.isRinging) {
                VerbaRing(call, VerbaRingKind.Invite, invite.invitedById ?: call.startedByUserId, invite.invitedByName ?: starter, key = "${call.ulid}@${invite.rungAt}")
            } else {
                null
            }
            call.startedByUserId == myId -> null
            call.conversationType == TYPE_DIRECT || call.isDirect -> VerbaRing(call, VerbaRingKind.Direct, call.startedByUserId, starter, key = call.ulid).takeIf { call.answeredAt == null }
            else -> VerbaRing(call, VerbaRingKind.MeetingStarted, call.startedByUserId, starter, key = call.ulid).takeIf { myId !in call.joinedUserIds }
        }
    }

    fun isStillRinging(call: VerbaCall, myId: Long): Boolean = ringOf(call.copy(silencedUserIds = emptyList()), myId)?.isRinging == true

    fun received(state: VerbaIncomingState, call: VerbaCall, myId: Long, nowMillis: Long): VerbaIncomingState {
        if (call.endedAt != null) {
            return state.copy(calls = state.calls - call.ulid)
        }
        val ring = ringOf(call, myId)
        val before = state.calls[call.ulid]
        val since = when {
            ring != null && before?.ringKey == ring.key -> before.ringingSinceMillis
            ring?.kind == VerbaRingKind.Direct -> nowMillis - call.elapsedSeconds * 1_000
            else -> nowMillis
        }
        return state.copy(calls = state.calls + (call.ulid to VerbaSeenCall(call, ring?.key, since, nowMillis)))
    }

    fun reloaded(state: VerbaIncomingState, live: List<VerbaCall>, myId: Long, askedAtMillis: Long, nowMillis: Long): VerbaIncomingState {
        val newer = state.calls.filterValues { it.seenAtMillis > askedAtMillis }
        val known = live.filterNot { it.ulid in newer }.fold(state) { kept, call -> received(kept, call, myId, nowMillis) }
        val stillLive = live.map { it.ulid }.toSet() + newer.keys
        return known.copy(calls = known.calls.filterKeys { it in stillLive })
    }

    fun settled(state: VerbaIncomingState, callUlid: String): VerbaIncomingState =
        state.copy(settled = state.settled + (state.calls[callUlid]?.ringKey ?: callUlid))

    fun ringsIn(state: VerbaIncomingState, myId: Long, nowMillis: Long, isQuiet: Boolean): List<VerbaRing> {
        if (isQuiet) {
            return emptyList()
        }
        return state.calls.values.mapNotNull { seen ->
            ringOf(seen.call, myId)
                ?.takeUnless { it.key in state.settled }
                ?.takeIf { !it.isRinging || nowMillis - seen.ringingSinceMillis < RING_MILLIS }
        }
    }

    fun fullScreenRing(rings: List<VerbaRing>, isInCall: Boolean, folded: Set<String>): VerbaRing? =
        rings.firstOrNull { it.kind == VerbaRingKind.Direct && it.key !in folded }.takeUnless { isInCall }
}

object VerbaIncomingCalls {
    private val mutableState = MutableStateFlow(VerbaIncomingState())
    val state: StateFlow<VerbaIncomingState> = mutableState.asStateFlow()

    fun receive(call: VerbaCall, myId: Long) {
        mutableState.update { VerbaRingRules.received(it, call, myId, SystemClock.elapsedRealtime()) }
        rememberMyMeeting(call, myId)
    }

    suspend fun reload(client: VerbaClient, myId: Long): Boolean {
        val askedAt = SystemClock.elapsedRealtime()
        val live = (client.callsNow() as? GoodsOutResult.Loaded)?.value ?: return false
        mutableState.update { VerbaRingRules.reloaded(it, live, myId, askedAt, SystemClock.elapsedRealtime()) }
        live.forEach { rememberMyMeeting(it, myId) }
        return true
    }

    fun settle(callUlid: String) = mutableState.update { VerbaRingRules.settled(it, callUlid) }

    fun clear() {
        mutableState.value = VerbaIncomingState()
    }

    private fun rememberMyMeeting(call: VerbaCall, myId: Long) {
        if (call.conversationType == VerbaCall.TYPE_MEETING && VerbaRingRules.ringOf(call, myId)?.kind == VerbaRingKind.MeetingStarted) {
            VerbaMeetingCodes.madeHere.rememberLink(call.meetingUrl)
        }
    }
}

class VerbaRinger(private val context: Context) {
    private var ringtone: Ringtone? = null
    private val attributes = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()
    private val vibrator: Vibrator? get() = context.getSystemService(Vibrator::class.java)

    @Suppress("DEPRECATION")
    fun start(isAloud: Boolean) {
        stop()
        val mode = context.getSystemService(AudioManager::class.java)?.ringerMode ?: AudioManager.RINGER_MODE_NORMAL
        if (mode != AudioManager.RINGER_MODE_SILENT) {
            runCatching { vibrator?.vibrate(VibrationEffect.createWaveform(PATTERN, if (isAloud) 0 else -1), attributes) }
        }
        if (isAloud && mode == AudioManager.RINGER_MODE_NORMAL) {
            ringtone = runCatching {
                RingtoneManager.getRingtone(context, RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE))?.apply {
                    audioAttributes = attributes
                    if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.P) {
                        isLooping = true
                    }
                    play()
                }
            }.getOrNull()
        }
    }

    fun keepPlaying() {
        ringtone?.let { runCatching { if (!it.isPlaying) it.play() } }
    }

    fun stop() {
        ringtone?.let { runCatching { it.stop() } }
        ringtone = null
        runCatching { vibrator?.cancel() }
    }

    private companion object {
        val PATTERN = longArrayOf(0, 800, 1_000)
    }
}

@Composable
fun VerbaIncomingCallsHost(myId: Long, live: LiveChannels, front: VerbaFront, modifier: Modifier = Modifier) {
    val context = LocalContext.current
    val activity = LocalActivity.current
    val client = LocalVerbaClient.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val navigator = LocalAppNavigator.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val scope = rememberCoroutineScope()
    val permissions = rememberCallPermissions()
    val state by VerbaIncomingCalls.state.collectAsStateWithLifecycle()
    val active by VerbaOngoingCall.active.collectAsStateWithLifecycle()
    val shown by VerbaOngoingCall.shown.collectAsStateWithLifecycle()
    val notifications = remember(context) { VerbaNotifications(context.applicationContext) }
    val ringer = remember(context) { VerbaRinger(context.applicationContext) }
    var now by remember { mutableLongStateOf(SystemClock.elapsedRealtime()) }
    var folded by remember { mutableStateOf(emptySet<String>()) }
    val isQuiet = VerbaPresenceRules.isQuiet(hub.myPresence, Instant.now(), VerbaSchedule.zoneOrNull(hub.settings?.timezone) ?: ZoneId.systemDefault())
    val rings = VerbaRingRules.ringsIn(state, myId, now, isQuiet)
    val currentRings by rememberUpdatedState(rings)
    val isInCall = active != null
    val ringing = rings.firstOrNull { it.isRinging }

    LiveEventEffect(channel = LiveChannelNames.personal(myId), event = LIVE_STAFF_CALL, live = live) { event ->
        runCatching { VerbaJson.json.decodeFromString<VerbaCall>(event.data) }.getOrNull()?.let { VerbaIncomingCalls.receive(it, myId) }
    }
    LiveReconnectEffect(live = live) { scope.launch { VerbaIncomingCalls.reload(client, myId) } }
    LifecycleStartEffect(client, myId, front) {
        front.takeCallPushes { message ->
            scope.launch {
                if (!VerbaIncomingCalls.reload(client, myId)) {
                    notifications.show(message)
                }
            }
        }
        scope.launch { VerbaIncomingCalls.reload(client, myId) }
        onStopOrDispose { front.leaveCallPushes() }
    }
    LaunchedEffect(state.calls.isNotEmpty()) {
        while (state.calls.isNotEmpty()) {
            now = SystemClock.elapsedRealtime()
            ringer.keepPlaying()
            delay(TICK_MILLIS)
        }
    }
    LaunchedEffect(state) { now = SystemClock.elapsedRealtime() }
    LifecycleStartEffect(rings.map { it.tag }) {
        rings.forEach { notifications.cancel(it.tag) }
        onStopOrDispose { }
    }
    LifecycleStartEffect(ringing?.key, isInCall) {
        if (ringing != null) {
            ringer.start(isAloud = !isInCall)
        }
        onStopOrDispose { ringer.stop() }
    }

    val nameOf = { ring: VerbaRing -> hub.nameOf(ring.callerId, ring.callerName).ifBlank { resources.getString(R.string.verba_call_someone) } }
    val textOf = { ring: VerbaRing ->
        val text = when (ring.kind) {
            VerbaRingKind.Direct -> R.string.verba_call_person_calling
            VerbaRingKind.Invite -> R.string.verba_call_person_calling_meeting
            VerbaRingKind.MeetingStarted -> R.string.verba_call_person_started
        }
        resources.getString(text, nameOf(ring))
    }
    val kindOf = { ring: VerbaRing -> resources.getString(if (ring.call.isVideo) R.string.verba_call_incoming_video else R.string.verba_call_incoming_voice) }
    val currentTextOf by rememberUpdatedState(textOf)
    LifecycleEventEffect(Lifecycle.Event.ON_STOP) {
        val isScreenOn = context.getSystemService(PowerManager::class.java)?.isInteractive != false
        if (activity?.isChangingConfigurations != true && isScreenOn) {
            currentRings.filter { it.isRinging }.forEach { ring -> notifications.show(ring.pushOf(title = currentTextOf(ring), body = kindOf(ring))) }
        }
    }

    val answer = { ring: VerbaRing, withCamera: Boolean ->
        val title = if (ring.kind == VerbaRingKind.Direct) nameOf(ring) else ring.meetingName ?: resources.getString(R.string.verba_meeting)
        val open = {
            VerbaIncomingCalls.settle(ring.callUlid)
            navigator.open(ring.routeOf(title = title, withCamera = withCamera))
        }
        permissions.withMicrophone { if (withCamera) permissions.withCamera(open) else open() }
    }
    val decline = { ring: VerbaRing ->
        VerbaIncomingCalls.settle(ring.callUlid)
        val opened = VerbaOngoingCall.find(ring.callUlid)?.takeIf { it.state.value.phase == VerbaCallPhase.Incoming }
        when {
            opened != null -> opened.decline()
            ring.isRinging -> scope.launch { client.declineCall(ring.callUlid) }
        }
    }

    LaunchedEffect(Unit) {
        VerbaOngoingCall.moved.collect { callUlid ->
            if (VerbaOngoingCall.shown.value != callUlid) {
                toasts.show(resources.getString(R.string.verba_call_moved), ToastKind.Info)
            }
        }
    }

    val offered = rings.filter { it.callUlid != shown && it.callUlid != active?.callUlid }
    val fullScreen = VerbaRingRules.fullScreenRing(offered, isInCall, folded)
    if (fullScreen != null) {
        VerbaFullScreenRing(
            name = nameOf(fullScreen),
            avatarUrl = fullScreen.callerId?.let(hub::avatarOf),
            note = kindOf(fullScreen),
            onDecline = { decline(fullScreen) },
            onAnswer = { withCamera -> answer(fullScreen, withCamera) },
            onFold = { folded = folded + fullScreen.key },
        )
    }
    Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = modifier.fillMaxWidth().statusBarsPadding().padding(horizontal = 12.dp)) {
        offered.filter { it !== fullScreen }.forEach { ring ->
            VerbaRingCard(
                ring = ring,
                title = textOf(ring),
                leavesCurrentCall = isInCall,
                onDismiss = { decline(ring) },
                onAnswer = { withCamera -> answer(ring, withCamera) },
            )
        }
    }
}

@Composable
private fun VerbaFullScreenRing(name: String, avatarUrl: String?, note: String, onDecline: () -> Unit, onAnswer: (withCamera: Boolean) -> Unit, onFold: () -> Unit) {
    val colors = LocalAikuColors.current
    Dialog(onDismissRequest = onFold, properties = DialogProperties(usePlatformDefaultWidth = false, dismissOnClickOutside = false, decorFitsSystemWindows = false)) {
        Column(
            horizontalAlignment = Alignment.CenterHorizontally,
            modifier = Modifier.fillMaxSize().background(colors.nav).statusBarsPadding().navigationBarsPadding().padding(16.dp),
        ) {
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(12.dp, Alignment.CenterVertically),
                modifier = Modifier.weight(1f).semantics(mergeDescendants = true) { liveRegion = LiveRegionMode.Assertive },
            ) {
                VerbaAvatar(name = name, url = avatarUrl, size = 120.dp)
                Text(text = name, fontSize = 22.sp, fontWeight = FontWeight.Bold, color = colors.onNav, textAlign = TextAlign.Center, maxLines = 2, overflow = TextOverflow.Ellipsis)
                Text(text = note, fontSize = 14.sp, color = colors.onNavSecondary)
            }
            CallAnswerButtons(onDecline = onDecline, onAnswer = onAnswer)
        }
    }
}

@Composable
private fun VerbaRingCard(ring: VerbaRing, title: String, leavesCurrentCall: Boolean, onDismiss: () -> Unit, onAnswer: (withCamera: Boolean) -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier
            .fillMaxWidth()
            .shadow(8.dp, shape)
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .semantics { liveRegion = LiveRegionMode.Assertive }
            .padding(12.dp),
    ) {
        Column {
            Text(text = title, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text)
            ring.meetingName?.let { Text(text = it, fontSize = 13.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis) }
            if (leavesCurrentCall) {
                Text(text = stringResource(R.string.verba_call_answering_leaves), fontSize = 13.sp, color = colors.textSecondary)
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
            AikuButton(
                text = stringResource(if (ring.isRinging) R.string.verba_call_decline else R.string.verba_call_dismiss),
                onClick = onDismiss,
                style = if (ring.isRinging) ButtonStyle.Danger else ButtonStyle.Outline,
                height = 44.dp,
                modifier = Modifier.weight(1f),
            )
            if (ring.kind == VerbaRingKind.Direct) {
                AikuButton(text = stringResource(R.string.verba_call_answer_video), onClick = { onAnswer(true) }, style = ButtonStyle.Soft, height = 44.dp, modifier = Modifier.weight(1f))
            }
            AikuButton(
                text = stringResource(if (ring.kind == VerbaRingKind.Direct) R.string.verba_call_answer else R.string.verba_join),
                onClick = { onAnswer(false) },
                height = 44.dp,
                modifier = Modifier.weight(1f),
            )
        }
    }
}

@Composable
fun isVerbaCallBarShown(): Boolean {
    val active by VerbaOngoingCall.active.collectAsStateWithLifecycle()
    val shown by VerbaOngoingCall.shown.collectAsStateWithLifecycle()
    return active != null && active?.callUlid != shown
}

@Composable
fun VerbaCallBar() {
    val active by VerbaOngoingCall.active.collectAsStateWithLifecycle()
    val call = active ?: return
    val state by call.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val title = call.shownTitle()
    val isLost = state.phase == VerbaCallPhase.Lost
    val ink = if (isLost) colors.onDangerStrong else colors.onNav
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.fillMaxWidth().background(if (isLost) colors.dangerStrong else colors.navActive).statusBarsPadding().padding(start = 16.dp, end = 4.dp),
    ) {
        Column(
            modifier = Modifier
                .weight(1f)
                .clickable(role = Role.Button, onClick = { navigator.open(call.route) })
                .heightIn(min = 48.dp)
                .padding(vertical = 6.dp),
            verticalArrangement = Arrangement.Center,
        ) {
            Text(text = stringResource(R.string.verba_call_back_to), fontSize = 14.sp, fontWeight = FontWeight.Bold, color = ink)
            Text(text = listOf(title, callStatusText(state, title)).filter { it.isNotBlank() }.joinToString(" · "), fontSize = 12.sp, color = ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        if (!isLost) {
            CallBarButton(
                icon = if (state.isMicrophoneOn) R.drawable.ic_verba_mic else R.drawable.ic_verba_mic_off,
                label = stringResource(if (state.isMicrophoneOn) R.string.verba_call_mute else R.string.verba_call_unmute),
                tint = ink,
                onClick = call::toggleMicrophone,
            )
        }
        CallBarButton(icon = R.drawable.ic_verba_call_end, label = stringResource(if (isLost) R.string.verba_desk_leave else R.string.verba_call_hang_up), tint = ink, onClick = call::hangUp)
    }
}

@Composable
private fun CallBarButton(icon: Int, label: String, tint: Color, onClick: () -> Unit) {
    Box(contentAlignment = Alignment.Center, modifier = Modifier.size(48.dp).clip(RoundedCornerShape(24.dp)).clickable(role = Role.Button, onClick = onClick)) {
        Icon(painter = painterResource(icon), contentDescription = label, tint = tint, modifier = Modifier.size(22.dp))
    }
}

private const val TICK_MILLIS = 1_000L

package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.rotate
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaChatTask
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaCallRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.delay
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeFormatter

object VerbaLiveCallRules {
    const val KIND_SCREEN = "screen"

    fun liveIn(calls: Collection<VerbaCall>, conversationUlid: String, activeCallUlid: String?, myId: Long): VerbaCall? = calls.firstOrNull { call ->
        call.conversationUlid == conversationUlid && call.endedAt == null && call.ulid != activeCallUlid && !hasLeft(call, myId)
    }

    private fun hasLeft(call: VerbaCall, myId: Long): Boolean = call.isDirect && myId in call.joinedUserIds && myId !in call.presentUserIds
}

@Composable
fun VerbaLiveCallBanner(conversationUlid: String, title: String, hub: VerbaHubState, myId: Long) {
    val incoming by VerbaIncomingCalls.state.collectAsStateWithLifecycle()
    val active by VerbaOngoingCall.active.collectAsStateWithLifecycle()
    val call = VerbaLiveCallRules.liveIn(incoming.calls.values.map { it.call }, conversationUlid, active?.callUlid, myId) ?: return
    val navigator = LocalAppNavigator.current
    val colors = LocalAikuColors.current
    val starter = hub.nameOf(call.startedByUserId, call.startedByName.orEmpty())
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().background(colors.successSoft).padding(horizontal = 16.dp, vertical = 6.dp),
    ) {
        Icon(painter = painterResource(if (call.isVideo) R.drawable.ic_verba_video else R.drawable.ic_ui_phone), contentDescription = null, tint = colors.success, modifier = Modifier.size(18.dp))
        Text(
            text = stringResource(if (call.kind == VerbaLiveCallRules.KIND_SCREEN) R.string.verba_call_sharing_by else R.string.verba_call_started_by, starter),
            fontSize = 13.sp,
            color = colors.text,
            maxLines = 2,
            overflow = TextOverflow.Ellipsis,
            modifier = Modifier.weight(1f),
        )
        AikuButton(
            text = stringResource(R.string.verba_join),
            enabled = active == null,
            height = 40.dp,
            onClick = {
                VerbaIncomingCalls.settle(call.ulid)
                navigator.open(VerbaCallRoute(callId = 0, conversationUlid = conversationUlid, title = title, isVideo = call.isVideo, callUlid = call.ulid))
            },
        )
    }
    HorizontalDivider(thickness = 1.dp, color = colors.border)
}

@Composable
fun VerbaTaskDetails(task: VerbaChatTask) {
    val colors = LocalAikuColors.current
    val opener = rememberWebOpener()
    var isOpen by rememberSaveable { mutableStateOf(false) }
    val description = task.description?.trim().orEmpty()
    val summary = description.ifEmpty { task.recordLabel.orEmpty() }
    Column(modifier = Modifier.fillMaxWidth().background(colors.surface)) {
        if (summary.isNotEmpty()) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(6.dp),
                modifier = Modifier.fillMaxWidth().clickable(role = Role.Button) { isOpen = !isOpen }.heightIn(min = 40.dp).padding(horizontal = 16.dp),
            ) {
                Icon(painter = painterResource(R.drawable.ic_ui_chevron_right), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(12.dp).rotate(if (isOpen) OPEN_DEGREES else 0f))
                Text(text = stringResource(R.string.verba_task_description), fontSize = 12.sp, fontWeight = FontWeight.SemiBold, color = colors.text)
                if (!isOpen) {
                    Text(text = summary.lineSequence().first(), fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                }
            }
            if (isOpen) {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth().padding(start = 34.dp, end = 16.dp, bottom = 10.dp)) {
                    if (description.isNotEmpty()) {
                        Text(text = description, fontSize = 13.sp, color = colors.text, modifier = Modifier.heightIn(max = 140.dp).verticalScroll(rememberScrollState()))
                    }
                    task.recordLabel?.let { label ->
                        val url = task.recordUrl
                        Text(
                            text = label,
                            fontSize = 13.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = if (url != null) colors.link else colors.textSecondary,
                            modifier = if (url != null) Modifier.clickable(role = Role.Button) { opener(url) }.padding(vertical = 6.dp) else Modifier,
                        )
                    }
                }
            }
        }
        if (!task.isOpen) {
            Text(
                text = stringResource(R.string.verba_task_closed, task.reference, (task.statusLabel ?: stringResource(R.string.verba_task_closed_status)).lowercase()),
                fontSize = 12.sp,
                color = colors.textSecondary,
                modifier = Modifier.fillMaxWidth().background(colors.background).padding(horizontal = 16.dp, vertical = 8.dp),
            )
        }
    }
}

object VerbaOutsideHours {
    const val TICK_MILLIS = 30_000L
    const val TICKS_PER_RELOAD = 10
    private const val DATE_LENGTH = 10

    fun timeThere(card: VerbaProfileCard?, now: Instant): String? {
        val zone = card?.zone()?.takeIf { card.isOutsideHours && card.leaveUntil == null } ?: return null
        return now.atZone(zone).format(DateTimeFormatter.ofPattern("HH:mm"))
    }

    fun leaveEnd(leaveUntil: String?, zone: ZoneId): String? {
        leaveUntil ?: return null
        if (leaveUntil.length == DATE_LENGTH) {
            return runCatching { LocalDate.parse(leaveUntil).format(DateTimeFormatter.ofPattern("EEE d MMM")) }.getOrNull()
        }
        val end = VerbaTime.instantOf(leaveUntil)?.atZone(zone) ?: return null
        return end.format(DateTimeFormatter.ofPattern(if (end.second == 0) "HH:mm" else "EEE d MMM"))
    }
}

@Composable
fun VerbaOutsideHoursNotice(personId: Long, name: String, showsLeave: Boolean) {
    val client = LocalVerbaClient.current
    var card by remember(personId) { mutableStateOf<VerbaProfileCard?>(null) }
    var now by remember { mutableStateOf(Instant.now()) }
    LaunchedEffect(personId) {
        var tick = 0
        while (true) {
            now = Instant.now()
            if (tick % VerbaOutsideHours.TICKS_PER_RELOAD == 0) {
                (client.profileCard(personId) as? GoodsOutResult.Loaded)?.let { card = it.value }
            }
            tick += 1
            delay(VerbaOutsideHours.TICK_MILLIS)
        }
    }
    val leaveEnd = VerbaOutsideHours.leaveEnd(card?.leaveUntil, ZoneId.systemDefault()).takeIf { showsLeave }
    val timeThere = VerbaOutsideHours.timeThere(card, now)
    val notice = when {
        leaveEnd != null -> "🌴 $name: " + stringResource(R.string.verba_on_leave_until, leaveEnd)
        timeThere != null -> stringResource(R.string.verba_outside_hours, timeThere, name)
        else -> return
    }
    Text(text = notice, fontSize = 12.sp, color = LocalAikuColors.current.textSecondary, modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp))
}

private const val OPEN_DEGREES = 90f

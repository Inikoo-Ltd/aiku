package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaMyPresence
import io.aiku.droid.data.api.VerbaMyStatus
import io.aiku.droid.data.api.updateFocus
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalAppearanceController
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.ProfileRoute
import io.aiku.droid.ui.navigation.VerbaSettingsRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import io.aiku.droid.ui.theme.ThemeMode
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter
import java.util.Locale

object VerbaMeRules {
    fun statusOf(presence: VerbaMyPresence?, now: Instant = Instant.now()): VerbaMyStatus? =
        presence?.status?.takeIf { (!it.emoji.isNullOrBlank() || !it.text.isNullOrBlank()) && !VerbaNameMarks.hasEnded(it.until, now) }

    fun momentOf(end: Instant, now: ZonedDateTime, locale: Locale = Locale.getDefault()): String? {
        if (VerbaPresenceRules.isUntilTurnedOff(end)) {
            return null
        }
        val local = end.atZone(now.zone)
        val clock = VerbaPresenceRules.clockOf(local.toLocalTime())
        return if (local.toLocalDate() == now.toLocalDate()) clock else "${local.format(DateTimeFormatter.ofPattern("EEE d MMM", locale))} $clock"
    }
}

@Composable
fun VerbaMe() {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val staff = LocalStaff.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var isOpen by remember { mutableStateOf(false) }
    var isWhatsNewOpen by remember { mutableStateOf(false) }
    val memory = rememberVerbaPhoneMemory()
    LaunchedEffect(memory) {
        if (VerbaReleases.isUnseen(memory.seenRelease)) {
            delay(WHATS_NEW_DELAY_MILLIS)
            isWhatsNewOpen = true
        }
    }
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: staff.userId
    val name = hub.settings?.chatName?.takeIf { it.isNotBlank() } ?: staff.displayName
    val avatarUrl = hub.avatarOf(myId) ?: hub.conversations.firstNotNullOfOrNull { conversation -> conversation.participants.firstOrNull { it.id == myId }?.avatar?.url }
    val statusEmoji = VerbaMeRules.statusOf(hub.myPresence, hub.rememberNow().toInstant())?.emoji?.takeIf { it.isNotBlank() }
    val label = stringResource(R.string.verba_me_you, name)

    Box(
        modifier = Modifier
            .size(36.dp)
            .clip(CircleShape)
            .clickable(role = Role.Button) { isOpen = true }
            .semantics { contentDescription = label },
    ) {
        Box(modifier = Modifier.clearAndSetSemantics {}) {
            VerbaAvatar(name = name, url = avatarUrl, size = 36.dp)
        }
        if (statusEmoji != null) {
            Text(
                text = statusEmoji,
                fontSize = 10.sp,
                modifier = Modifier
                    .align(Alignment.BottomEnd)
                    .offset(x = 2.dp, y = 2.dp)
                    .clip(CircleShape)
                    .background(colors.nav)
                    .padding(1.dp)
                    .clearAndSetSemantics {},
            )
        }
    }

    if (isOpen) {
        val client = LocalVerbaClient.current
        val toasts = LocalToasts.current
        val resources = LocalResources.current
        val setFocus = { minutes: Int ->
            isOpen = false
            scope.launch {
                val result = client.updateFocus(minutes)
                if (result is GoodsOutResult.Loaded) {
                    hubController.replacePresence(result.value)
                    toasts.show(resources.getString(if (minutes == 0) R.string.verba_dnd_turned_off else R.string.verba_dnd_turned_on), ToastKind.Success)
                } else {
                    val reason = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason
                    toasts.show(reason ?: resources.getString(R.string.verba_settings_save_failed), ToastKind.Error)
                }
            }
            Unit
        }
        VerbaMeSheet(
            name = name,
            presence = hub.myPresence,
            onSetFocus = setFocus,
            onWhatsNew = {
                isOpen = false
                isWhatsNewOpen = true
            },
            onDismiss = { isOpen = false },
        )
    }
    if (isWhatsNewOpen) {
        VerbaWhatsNewSheet(onDismiss = { isWhatsNewOpen = false })
    }
}

@Composable
private fun VerbaMeSheet(name: String, presence: VerbaMyPresence?, onSetFocus: (Int) -> Unit, onWhatsNew: () -> Unit, onDismiss: () -> Unit) {
    val navigator = LocalAppNavigator.current
    val appearance = LocalAppearanceController.current
    val colors = LocalAikuColors.current
    var isPauseOpen by remember { mutableStateOf(false) }
    val now = ZonedDateTime.now()
    val focusEnd = VerbaPresenceRules.focusEnd(presence, now.toInstant())
    val presenceLine = when {
        focusEnd == null -> stringResource(R.string.verba_me_active)
        else -> VerbaMeRules.momentOf(focusEnd, now)?.let { stringResource(R.string.verba_me_paused_until, it) } ?: stringResource(R.string.verba_me_paused_until_back_on)
    }
    val open = { route: Any ->
        onDismiss()
        navigator.open(route)
    }

    AikuBottomSheet(title = name, subtitle = presenceLine, onDismiss = onDismiss) {
        val status = VerbaMeRules.statusOf(presence, now.toInstant())
        if (status == null) {
            VerbaSheetAction(icon = R.drawable.ic_fa_clock_pencil, label = stringResource(R.string.verba_me_set_status), onClick = { open(VerbaSettingsRoute(tab = VerbaSettingsTabs.STATUS)) })
        } else {
            StatusRow(status = status, now = now, onClick = { open(VerbaSettingsRoute(tab = VerbaSettingsTabs.STATUS)) })
        }
        RowDivider()
        if (focusEnd != null) {
            VerbaSheetAction(icon = R.drawable.ic_ui_bell, label = stringResource(R.string.verba_me_resume), onClick = { onSetFocus(VerbaDoNotDisturb.Off.minutes) })
        } else {
            VerbaSheetAction(icon = R.drawable.ic_verba_bell_off, label = stringResource(R.string.verba_me_pause), onClick = { isPauseOpen = !isPauseOpen })
            if (isPauseOpen) {
                PAUSE_CHOICES.forEach { (choice, label) ->
                    Text(
                        text = stringResource(label),
                        fontSize = 15.sp,
                        color = colors.text,
                        modifier = Modifier
                            .fillMaxWidth()
                            .clip(RoundedCornerShape(10.dp))
                            .clickable(role = Role.Button) { onSetFocus(choice.minutes) }
                            .heightIn(min = 44.dp)
                            .padding(start = 44.dp, end = 8.dp, top = 12.dp, bottom = 12.dp),
                    )
                }
            }
        }
        RowDivider()
        ToggleRow(
            label = stringResource(R.string.verba_me_dark_mode),
            checked = colors.isDark,
            onCheckedChange = { isOn -> appearance.update(appearance.appearance.copy(mode = if (isOn) ThemeMode.Dark else ThemeMode.Light)) },
        )
        RowDivider()
        VerbaSheetAction(icon = R.drawable.ic_ui_person, label = stringResource(R.string.profile_title), onClick = { open(ProfileRoute) })
        VerbaSheetAction(icon = R.drawable.ic_verba_gear, label = stringResource(R.string.verba_me_settings), onClick = { open(VerbaSettingsRoute()) })
        VerbaSheetAction(icon = R.drawable.ic_verba_sparkles, label = stringResource(R.string.verba_whats_new), onClick = onWhatsNew)
        VerbaSheetAction(
            icon = R.drawable.ic_ui_log_out,
            label = stringResource(R.string.verba_me_sign_out),
            onClick = {
                onDismiss()
                navigator.signOut()
            },
        )
    }
}

@Composable
private fun StatusRow(status: VerbaMyStatus, now: ZonedDateTime, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val until = VerbaTime.instantOf(status.until)?.let { end ->
        VerbaMeRules.momentOf(end, now)?.let { stringResource(R.string.verba_me_status_until, it) } ?: stringResource(R.string.verba_me_status_until_cleared)
    }
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(14.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(10.dp))
            .clickable(role = Role.Button, onClick = onClick)
            .heightIn(min = 48.dp)
            .padding(horizontal = 8.dp, vertical = 6.dp),
    ) {
        Text(text = status.emoji?.takeIf { it.isNotBlank() } ?: VerbaNameMarks.FALLBACK_EMOJI, fontSize = 20.sp, modifier = Modifier.size(22.dp))
        Column(modifier = Modifier.weight(1f)) {
            Text(text = status.text.orEmpty(), fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
            if (until != null) {
                Text(text = until, fontSize = 13.sp, color = colors.textSecondary)
            }
        }
    }
}

private val PAUSE_CHOICES = listOf(
    VerbaDoNotDisturb.HalfHour to R.string.verba_me_pause_30,
    VerbaDoNotDisturb.Hour to R.string.verba_me_pause_60,
    VerbaDoNotDisturb.FourHours to R.string.verba_me_pause_240,
    VerbaDoNotDisturb.EightHours to R.string.verba_me_pause_480,
    VerbaDoNotDisturb.UntilTurnedOff to R.string.verba_me_pause_until_back_on,
)

private const val WHATS_NEW_DELAY_MILLIS = 1000L

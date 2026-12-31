package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import io.aiku.droid.AikuApp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaAlert
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.navigation.LocalAikuApp
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.Instant

data class VerbaAlertActions(val isBusy: Boolean, val onTake: () -> Unit, val onResolve: () -> Unit)

@Composable
fun VerbaAlertsSection(feed: VerbaConversation) {
    val client = LocalVerbaClient.current
    val drafts = LocalVerbaDrafts.current
    val saved = LocalVerbaSavedChats.current
    val chat: VerbaChatViewModel = viewModel(
        key = "verba-chat-${feed.ulid}",
        factory = viewModelFactory { initializer { VerbaChatViewModel(client, drafts, feed.ulid, saved = saved) } },
    )
    WithVerbaLinks { VerbaChatScreen(chat = chat, fallbackTitle = stringResource(R.string.verba_section_alerts), tab = MainTab.VerbaAlerts) }
}

@Composable
fun VerbaTabHeader(title: String, onDetails: (() -> Unit)?, onMenu: () -> Unit) {
    val navigator = LocalAppNavigator.current
    VerbaSidebarColors(isOn = LocalAikuApp.current == AikuApp.Verba) {
        AppHeader(
            title = title,
            showBack = false,
            leading = { VerbaGroupBadge(isOpen = false, size = 36.dp) },
            actions = {
                HeaderIconButton(icon = R.drawable.ic_ui_search, description = stringResource(R.string.verba_search), onClick = { navigator.open(VerbaSearchRoute()) })
                HeaderIconButton(icon = R.drawable.ic_ui_more, description = stringResource(R.string.verba_chat_menu), onClick = onMenu)
            },
            modifier = Modifier.clickable(role = Role.Button, enabled = onDetails != null) { onDetails?.invoke() },
        )
    }
}

@Composable
fun VerbaAlertsNote(modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    Text(
        text = stringResource(R.string.verba_alerts_only_aiku),
        fontSize = 13.sp,
        lineHeight = 18.sp,
        color = colors.textSecondary,
        textAlign = TextAlign.Center,
        modifier = modifier.fillMaxWidth().background(colors.surface).padding(horizontal = 20.dp, vertical = 14.dp),
    )
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaAlertCard(alert: VerbaAlert, actions: VerbaAlertActions?, onReply: () -> Unit, content: @Composable () -> Unit) {
    val colors = LocalAikuColors.current
    val tone = alertTone(alert)
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val shape = RoundedCornerShape(10.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(6.dp),
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 4.dp)
            .clip(shape)
            .background(tone.copy(alpha = CARD_FILL_ALPHA))
            .border(1.dp, tone.copy(alpha = CARD_BORDER_ALPHA), shape)
            .padding(horizontal = 12.dp, vertical = 10.dp),
    ) {
        FlowRow(
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            verticalArrangement = Arrangement.spacedBy(4.dp),
            itemVerticalAlignment = Alignment.CenterVertically,
        ) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                Icon(
                    painter = painterResource(if (alert.isResolved) R.drawable.ic_fa_check_circle else R.drawable.ic_verba_siren),
                    contentDescription = null,
                    tint = tone,
                    modifier = Modifier.size(14.dp),
                )
                Text(text = alertStatusLabel(alert) { hub.nameOf(null, it) }, fontSize = 12.sp, fontWeight = FontWeight.Black, color = tone)
            }
            if (alert.occurrences > 1) {
                Text(
                    text = pluralStringResource(R.plurals.verba_alert_fired, alert.occurrences, alert.occurrences),
                    fontSize = 12.sp,
                    fontWeight = FontWeight.Bold,
                    color = colors.text,
                    modifier = Modifier.clip(CircleShape).background(tone.copy(alpha = CHIP_FILL_ALPHA)).padding(horizontal = 7.dp, vertical = 1.dp),
                )
            }
            alertLastSeen(alert)?.let { Text(text = it, fontSize = 12.sp, color = colors.textTertiary) }
        }
        content()
        if (!alert.isResolved) {
            FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(top = 2.dp)) {
                if (actions != null && alert.isOpen) {
                    AikuButton(text = stringResource(R.string.verba_alert_take), onClick = actions.onTake, enabled = !actions.isBusy, height = 44.dp)
                }
                if (actions != null) {
                    AikuButton(text = stringResource(R.string.verba_alert_resolve), onClick = actions.onResolve, style = ButtonStyle.Soft, icon = R.drawable.ic_ui_check, enabled = !actions.isBusy, height = 44.dp)
                }
                AikuButton(text = stringResource(R.string.verba_action_reply), onClick = onReply, style = ButtonStyle.Outline, icon = R.drawable.ic_verba_reply, height = 44.dp)
            }
        }
    }
}

@Composable
private fun alertTone(alert: VerbaAlert): Color {
    val colors = LocalAikuColors.current
    return when (alert.status) {
        VerbaAlert.RESOLVED -> colors.success
        VerbaAlert.ACKNOWLEDGED -> colors.cautionInk
        else -> colors.danger
    }
}

@Composable
private fun alertStatusLabel(alert: VerbaAlert, nameOf: (String) -> String): String = when (alert.status) {
    VerbaAlert.RESOLVED -> alert.resolvedBy?.let { stringResource(R.string.verba_alert_resolved_by, nameOf(it)) } ?: stringResource(R.string.verba_alert_resolved)
    VerbaAlert.ACKNOWLEDGED -> alert.acknowledgedBy?.let { stringResource(R.string.verba_alert_on_it, nameOf(it)) } ?: stringResource(R.string.verba_alert_someone_on_it)
    else -> stringResource(R.string.verba_alert_needs_someone)
}

@Composable
private fun alertLastSeen(alert: VerbaAlert): String? {
    val seen = VerbaTime.instantOf(alert.lastSeenAt) ?: return null
    val seconds = (Instant.now().epochSecond - seen.epochSecond).coerceAtLeast(0)
    val moment = if (seconds < JUST_NOW_SECONDS) stringResource(R.string.verba_alert_just_now) else lastSeenText(seconds)
    return stringResource(R.string.verba_alert_last_seen, moment)
}

private const val CARD_FILL_ALPHA = 0.07f
private const val CARD_BORDER_ALPHA = 0.35f
private const val CHIP_FILL_ALPHA = 0.14f
private const val JUST_NOW_SECONDS = 60L

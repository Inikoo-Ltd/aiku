package io.aiku.droid.ui.verba

import androidx.annotation.DrawableRes
import androidx.annotation.StringRes
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.size
import androidx.compose.material3.Icon
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

@Composable
fun CallHostPersonMenu(state: VerbaCallUiState, call: VerbaCallEngine, identity: String?, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    var removeFor by remember { mutableStateOf<Pair<String, String>?>(null) }
    val isHost = VerbaHostRules.isHost(state.call, call.myId)
    val person = identity?.let { wanted -> state.people.firstOrNull { it.identity == wanted && !it.isLocal } }
    val items = person?.let { VerbaHostRules.menuFor(state.call, call.myId, it) }.orEmpty()
    val isOpen = identity != null
    LaunchedEffect(isOpen, items.isEmpty()) {
        if (isOpen && items.isEmpty()) {
            onDismiss()
        }
    }
    LaunchedEffect(isHost) {
        if (!isHost) {
            removeFor = null
        }
    }
    val act = { action: VerbaHostAction ->
        scope.launch {
            val outcome = call.actAsHost(action)
            if (outcome is VerbaChangeOutcome.Refused) {
                toasts.show(outcome.reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error)
            }
        }
    }
    if (person != null && items.isNotEmpty()) {
        val name = hub.callName(person.identity, person.name)
        AikuBottomSheet(title = name, onDismiss = onDismiss) {
            items.forEach { item ->
                VerbaSheetAction(
                    icon = iconOfHostItem(item),
                    label = stringResource(labelOfHostItem(item)),
                    tint = if (item == VerbaHostMenuItem.Remove) colors.danger else colors.text,
                    onClick = {
                        onDismiss()
                        if (item == VerbaHostMenuItem.Remove) {
                            removeFor = person.identity to name
                        } else {
                            VerbaHostRules.actionOf(item, person.identity)?.let { act(it) }
                        }
                    },
                )
            }
            Spacer(modifier = Modifier.height(8.dp))
        }
    }
    removeFor?.let { (removed, name) ->
        ConfirmDialog(
            title = stringResource(R.string.verba_call_remove_from_meeting),
            body = stringResource(R.string.verba_call_remove_confirm, name),
            confirmLabel = stringResource(R.string.verba_call_remove),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_ui_trash),
            onConfirm = {
                removeFor = null
                act(VerbaHostAction.Remove(removed))
            },
            onDismiss = { removeFor = null },
        )
    }
}

@Composable
fun MuteStateIcon(muteState: VerbaMuteState, size: Dp, quietTint: Color? = null) {
    val colors = LocalAikuColors.current
    when (muteState) {
        VerbaMuteState.MutedByHost -> Icon(
            painter = painterResource(R.drawable.ic_verba_mic_host_muted),
            contentDescription = stringResource(R.string.verba_call_muted_by_host),
            tint = colors.orange,
            modifier = Modifier.size(size),
        )
        VerbaMuteState.MutedByThemselves -> Icon(
            painter = painterResource(R.drawable.ic_verba_mic_off),
            contentDescription = stringResource(R.string.verba_call_muted),
            tint = quietTint ?: colors.danger,
            modifier = Modifier.size(size),
        )
        VerbaMuteState.Speaking -> Unit
    }
}

@DrawableRes
private fun iconOfHostItem(item: VerbaHostMenuItem): Int = when (item) {
    VerbaHostMenuItem.Mute -> R.drawable.ic_verba_mic_host_muted
    VerbaHostMenuItem.LetSpeak -> R.drawable.ic_verba_mic
    VerbaHostMenuItem.StopScreenShare -> R.drawable.ic_verba_video_off
    VerbaHostMenuItem.AllowScreenShare -> R.drawable.ic_verba_video
    VerbaHostMenuItem.MakeHost -> R.drawable.ic_verba_star
    VerbaHostMenuItem.Remove -> R.drawable.ic_ui_trash
}

@StringRes
private fun labelOfHostItem(item: VerbaHostMenuItem): Int = when (item) {
    VerbaHostMenuItem.Mute -> R.string.verba_call_mute
    VerbaHostMenuItem.LetSpeak -> R.string.verba_call_let_speak
    VerbaHostMenuItem.StopScreenShare -> R.string.verba_call_stop_share
    VerbaHostMenuItem.AllowScreenShare -> R.string.verba_call_allow_share
    VerbaHostMenuItem.MakeHost -> R.string.verba_call_make_host
    VerbaHostMenuItem.Remove -> R.string.verba_call_remove_from_meeting
}

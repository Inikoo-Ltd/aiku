package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaParticipant
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaMentionSuggestions(matches: List<VerbaParticipant>, hub: VerbaHubState, onPick: (VerbaParticipant) -> Unit) {
    if (matches.isEmpty()) {
        return
    }
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        modifier = Modifier
            .fillMaxWidth()
            .padding(horizontal = 12.dp, vertical = 6.dp)
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .padding(4.dp),
    ) {
        matches.forEachIndexed { index, participant ->
            val name = hub.nameOf(participant.id, participant.name)
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 44.dp)
                    .clip(RoundedCornerShape(8.dp))
                    .background(if (index == 0) colors.surfaceMuted else Color.Transparent)
                    .clickable(role = Role.Button) { onPick(participant) }
                    .padding(horizontal = 10.dp),
            ) {
                VerbaAvatar(name = name, url = hub.avatarOf(participant.id) ?: participant.avatar?.url, size = 24.dp)
                Text(text = name, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                Text(text = "@${VerbaMentions.handleOf(participant)}", fontSize = 14.sp, color = colors.textSecondary, maxLines = 1)
            }
        }
    }
}

@Composable
fun VerbaQuickReplyRow(kind: VerbaQuickReplies.Kind?, onPick: (String) -> Unit) {
    kind ?: return
    val colors = LocalAikuColors.current
    val replies = when (kind) {
        VerbaQuickReplies.Kind.Thanks -> listOf(stringResource(R.string.verba_quick_welcome), stringResource(R.string.verba_quick_no_problem))
        VerbaQuickReplies.Kind.Question -> listOf(stringResource(R.string.verba_quick_yes), stringResource(R.string.verba_quick_no), stringResource(R.string.verba_quick_check))
    }
    Row(
        horizontalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 12.dp, vertical = 6.dp),
    ) {
        replies.forEach { reply ->
            val shape = RoundedCornerShape(999.dp)
            Text(
                text = reply,
                fontSize = 13.sp,
                color = colors.text,
                modifier = Modifier
                    .clip(shape)
                    .border(1.dp, colors.border, shape)
                    .clickable(role = Role.Button) { onPick(reply) }
                    .heightIn(min = 32.dp)
                    .padding(horizontal = 12.dp, vertical = 7.dp),
            )
        }
    }
}

@Composable
fun VerbaPolishButton(isPolishing: Boolean, isSendingAfter: Boolean, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(8.dp)
    Text(
        text = stringResource(if (isPolishing) R.string.verba_polishing else if (isSendingAfter) R.string.verba_polish_and_send else R.string.verba_polish),
        fontSize = 12.sp,
        fontWeight = FontWeight.SemiBold,
        color = if (isPolishing) colors.textTertiary else colors.text,
        maxLines = 1,
        modifier = Modifier
            .clip(shape)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, enabled = !isPolishing, onClick = onClick)
            .heightIn(min = 32.dp)
            .padding(horizontal = 8.dp, vertical = 8.dp),
    )
}

@Composable
fun VerbaSendButton(isEnabled: Boolean, onSend: () -> Unit, onSendLater: (() -> Unit)?) {
    val colors = LocalAikuColors.current
    val ink = if (isEnabled) colors.onPrimary else colors.textTertiary
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier
            .height(36.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (isEnabled) colors.primary else colors.surfaceMuted),
    ) {
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .width(44.dp)
                .fillMaxHeight()
                .clickable(role = Role.Button, enabled = isEnabled, onClick = onSend),
        ) {
            Icon(painter = painterResource(R.drawable.ic_verba_send), contentDescription = stringResource(R.string.verba_chat_send), tint = ink, modifier = Modifier.size(18.dp))
        }
        if (onSendLater != null) {
            Box(modifier = Modifier.width(1.dp).height(16.dp).background(ink.copy(alpha = 0.35f)))
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .width(32.dp)
                    .fillMaxHeight()
                    .clickable(role = Role.Button, enabled = isEnabled, onClick = onSendLater),
            ) {
                Icon(painter = painterResource(R.drawable.ic_ui_chevron_down), contentDescription = stringResource(R.string.verba_send_later), tint = ink, modifier = Modifier.size(14.dp))
            }
        }
    }
}

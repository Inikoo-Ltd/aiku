package io.aiku.droid.ui.verba

import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.LocalDate
import java.time.ZoneId

data class VerbaVersionLine(val text: String, val replacedAt: String? = null)

@Composable
fun VerbaPinnedSheet(
    pinned: List<VerbaMessage>,
    isLoading: Boolean,
    hasProblem: Boolean,
    hub: VerbaHubState,
    onOpen: (VerbaMessage) -> Unit,
    onUnpin: ((VerbaMessage) -> Unit)?,
    onDismiss: () -> Unit,
) {
    val colors = LocalAikuColors.current
    val today = remember { LocalDate.now() }
    val yesterday = stringResource(R.string.verba_yesterday)
    AikuBottomSheet(title = stringResource(R.string.verba_pinned_title, pinned.size), onDismiss = onDismiss) {
        if (hasProblem) {
            Text(text = stringResource(R.string.verba_pinned_failed), fontSize = 13.sp, color = colors.danger, modifier = Modifier.padding(bottom = 8.dp))
        }
        if (pinned.isEmpty()) {
            Text(
                text = stringResource(if (isLoading) R.string.verba_pinned_loading else R.string.verba_pinned_none),
                fontSize = 14.sp,
                color = colors.textSecondary,
                modifier = Modifier.padding(vertical = 8.dp),
            )
        }
        Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(bottom = 8.dp)) {
            pinned.forEach { message ->
                val shape = RoundedCornerShape(10.dp)
                Row(
                    horizontalArrangement = Arrangement.spacedBy(10.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(shape)
                        .border(1.dp, colors.border, shape)
                        .clickable(role = Role.Button) { onOpen(message) }
                        .padding(10.dp),
                ) {
                    val name = hub.nameOf(message.userId, message.userName)
                    VerbaAvatar(name = name, url = hub.avatarOf(message.userId), size = 32.dp)
                    Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
                            Text(text = name, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                            Text(text = VerbaTime.listLabel(message.createdAt, today, yesterday), fontSize = 12.sp, color = colors.textSecondary)
                        }
                        Text(text = message.body?.takeIf { it.isNotBlank() } ?: stringResource(R.string.verba_attachment), fontSize = 15.sp, color = colors.text, maxLines = 4, overflow = TextOverflow.Ellipsis)
                    }
                    onUnpin?.let { unpin ->
                        Text(
                            text = stringResource(R.string.verba_action_unpin),
                            fontSize = 13.sp,
                            fontWeight = FontWeight.SemiBold,
                            color = colors.link,
                            modifier = Modifier.clip(RoundedCornerShape(8.dp)).clickable(role = Role.Button) { unpin(message) }.padding(6.dp),
                        )
                    }
                }
            }
        }
    }
}

@Composable
fun VerbaReceiptsSheet(receipts: VerbaReceipts, hub: VerbaHubState, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val today = remember { LocalDate.now() }
    val todayWord = stringResource(R.string.verba_today)
    val total = receipts.read.size + receipts.deliveredOnly.size
    val row: @Composable (VerbaReceipt) -> Unit = { receipt ->
        val name = hub.nameOf(receipt.participant.id, receipt.participant.name)
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(10.dp),
            modifier = Modifier.fillMaxWidth().heightIn(min = 40.dp),
        ) {
            VerbaAvatar(name = name, url = hub.avatarOf(receipt.participant.id) ?: receipt.participant.avatar?.url, size = 28.dp)
            Text(text = name, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text, modifier = Modifier.weight(1f))
            Text(text = VerbaSchedule.label(receipt.at.atZone(ZoneId.systemDefault()), today, todayWord), fontSize = 12.sp, color = colors.textTertiary)
        }
    }
    AikuBottomSheet(title = stringResource(R.string.verba_seen_by_title, receipts.read.size, total), onDismiss = onDismiss) {
        if (receipts.read.isNotEmpty()) {
            Text(text = stringResource(R.string.verba_seen_by_read, receipts.read.size), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary, modifier = Modifier.padding(vertical = 4.dp))
            receipts.read.forEach { row(it) }
        }
        if (receipts.read.isNotEmpty() && receipts.deliveredOnly.isNotEmpty()) {
            RowDivider()
        }
        if (receipts.deliveredOnly.isNotEmpty()) {
            Text(text = stringResource(R.string.verba_seen_by_delivered, receipts.deliveredOnly.size), fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary, modifier = Modifier.padding(vertical = 4.dp))
            receipts.deliveredOnly.forEach { row(it) }
        }
        if (total == 0) {
            Text(text = stringResource(R.string.verba_seen_by_none), fontSize = 14.sp, color = colors.textSecondary, modifier = Modifier.padding(vertical = 8.dp))
        }
    }
}

@Composable
fun VerbaEditedVersionsSheet(current: String, load: suspend () -> List<VerbaVersionLine>?, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val today = remember { LocalDate.now() }
    val todayWord = stringResource(R.string.verba_today)
    var versions by remember { mutableStateOf<List<VerbaVersionLine>?>(null) }
    var isLoading by remember { mutableStateOf(true) }
    LaunchedEffect(Unit) {
        versions = load()
        isLoading = false
    }
    val block: @Composable (String, String) -> Unit = { label, text ->
        Column(verticalArrangement = Arrangement.spacedBy(3.dp), modifier = Modifier.fillMaxWidth().padding(vertical = 6.dp)) {
            Text(text = label, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary)
            Text(text = text, fontSize = 15.sp, color = colors.text)
        }
    }
    AikuBottomSheet(title = stringResource(R.string.verba_versions_title), onDismiss = onDismiss) {
        block(stringResource(R.string.verba_versions_now), current)
        val shown = versions
        when {
            isLoading -> Text(text = stringResource(R.string.verba_pinned_loading), fontSize = 13.sp, color = colors.textSecondary)
            shown == null -> Text(text = stringResource(R.string.verba_versions_failed), fontSize = 13.sp, color = colors.danger)
            shown.isEmpty() -> Text(text = stringResource(R.string.verba_versions_none), fontSize = 13.sp, color = colors.textSecondary)
            else -> shown.forEachIndexed { index, version ->
                RowDivider()
                val name = stringResource(if (index == shown.lastIndex) R.string.verba_versions_first else R.string.verba_versions_earlier)
                val replaced = VerbaTime.instantOf(version.replacedAt)?.let { VerbaSchedule.label(it.atZone(ZoneId.systemDefault()), today, todayWord) }
                block(if (replaced == null) name else stringResource(R.string.verba_versions_replaced, name, replaced), version.text)
            }
        }
    }
}

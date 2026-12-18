package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaApproval
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaQuestion
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.theme.LocalAikuColors

sealed interface VerbaAikuStatus {
    data object Working : VerbaAikuStatus
    data object WaitingForAiku : VerbaAikuStatus
    data class WaitingForAssistant(val ownerName: String) : VerbaAikuStatus
    data class AnsweredPrivately(val askerName: String) : VerbaAikuStatus
}

data class VerbaAikuNote(
    val isFromAssistant: Boolean,
    val ownerName: String?,
    val status: VerbaAikuStatus?,
    val shareUlid: String?,
)

data class VerbaAikuActions(val isBusy: Boolean, val onDecide: (Boolean) -> Unit, val onShare: () -> Unit)

object VerbaAikuNotes {

    fun statusOf(question: VerbaQuestion?): VerbaAikuStatus? {
        question ?: return null
        val asker = question.asker.orEmpty()
        return when {
            question.status == VerbaQuestion.WORKING -> VerbaAikuStatus.Working
            question.status == VerbaQuestion.WAITING && question.route == VerbaQuestion.OWN_ASSISTANT -> VerbaAikuStatus.WaitingForAssistant(asker)
            question.status == VerbaQuestion.WAITING -> VerbaAikuStatus.WaitingForAiku
            question.status == VerbaQuestion.ANSWERED && question.isPrivate && !question.isShared -> VerbaAikuStatus.AnsweredPrivately(asker)
            else -> null
        }
    }

    fun of(message: VerbaMessage): VerbaAikuNote? {
        val status = statusOf(message.questionInfo)
        val assistant = message.assistant
        if (assistant == null && status == null) {
            return null
        }
        return VerbaAikuNote(
            isFromAssistant = assistant != null,
            ownerName = assistant?.of?.takeIf { it.isNotBlank() },
            status = status,
            shareUlid = assistant?.share?.takeIf { it.isNotBlank() },
        )
    }

    fun decided(approval: VerbaApproval, isApproved: Boolean): VerbaApproval =
        approval.copy(status = if (isApproved) VerbaApproval.APPROVED else VerbaApproval.DECLINED, details = null)
}

@Composable
fun VerbaAikuLine(note: VerbaAikuNote, actions: VerbaAikuActions?) {
    val colors = LocalAikuColors.current
    Column(verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.padding(top = 2.dp)) {
        if (note.isFromAssistant) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                Icon(painter = painterResource(R.drawable.ic_verba_sparkles), contentDescription = null, tint = colors.link, modifier = Modifier.size(12.dp))
                Text(
                    text = note.ownerName?.let { stringResource(R.string.verba_aiku_answer_by, it) } ?: stringResource(R.string.verba_aiku_assistant),
                    fontSize = 12.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = colors.link,
                )
            }
        }
        note.status?.let { status ->
            Text(text = statusText(status), fontSize = 12.sp, fontStyle = FontStyle.Italic, color = colors.textSecondary)
        }
        if (note.shareUlid != null && actions != null) {
            AikuButton(
                text = stringResource(R.string.verba_aiku_share),
                onClick = actions.onShare,
                style = ButtonStyle.Outline,
                enabled = !actions.isBusy,
                isLoading = actions.isBusy,
                height = 40.dp,
            )
        }
    }
}

@Composable
private fun statusText(status: VerbaAikuStatus): String = when (status) {
    VerbaAikuStatus.Working -> stringResource(R.string.verba_aiku_working)
    VerbaAikuStatus.WaitingForAiku -> stringResource(R.string.verba_aiku_waiting)
    is VerbaAikuStatus.WaitingForAssistant -> stringResource(R.string.verba_aiku_waiting_for, status.ownerName)
    is VerbaAikuStatus.AnsweredPrivately -> stringResource(R.string.verba_aiku_answered_privately, status.askerName)
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaApprovalCard(approval: VerbaApproval, actions: VerbaAikuActions?) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(10.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier
            .fillMaxWidth()
            .padding(top = 4.dp)
            .clip(shape)
            .background(colors.soft)
            .border(1.dp, colors.softBorder, shape)
            .padding(horizontal = 12.dp, vertical = 10.dp),
    ) {
        Text(text = approval.tool, fontSize = 13.sp, fontWeight = FontWeight.Bold, color = colors.text)
        if (approval.isPending) {
            approval.details?.takeIf { it.isNotBlank() }?.let { details ->
                Text(
                    text = details,
                    fontSize = 12.sp,
                    fontFamily = FontFamily.Monospace,
                    color = colors.text,
                    modifier = Modifier
                        .fillMaxWidth()
                        .heightIn(max = 220.dp)
                        .clip(RoundedCornerShape(6.dp))
                        .background(colors.surface)
                        .verticalScroll(rememberScrollState())
                        .horizontalScroll(rememberScrollState())
                        .padding(8.dp),
                )
            }
            Text(text = stringResource(R.string.verba_aiku_approval_note), fontSize = 12.sp, color = colors.textSecondary)
            if (actions != null) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    AikuButton(text = stringResource(R.string.verba_aiku_approve), onClick = { actions.onDecide(true) }, enabled = !actions.isBusy, isLoading = actions.isBusy, height = 44.dp)
                    AikuButton(text = stringResource(R.string.verba_aiku_decline), onClick = { actions.onDecide(false) }, style = ButtonStyle.Outline, enabled = !actions.isBusy, height = 44.dp)
                }
            }
        } else {
            Text(text = stringResource(outcomeOf(approval.status)), fontSize = 12.sp, color = colors.textSecondary)
        }
    }
}

private fun outcomeOf(status: String): Int = when (status) {
    VerbaApproval.APPROVED -> R.string.verba_aiku_approved
    VerbaApproval.DECLINED -> R.string.verba_aiku_declined
    else -> R.string.verba_aiku_expired
}

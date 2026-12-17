package io.aiku.droid.ui.verba

import android.app.DatePickerDialog
import android.app.TimePickerDialog
import android.text.format.DateFormat
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaMessage
import io.aiku.droid.data.api.VerbaRecordSource
import io.aiku.droid.data.api.VerbaUpload
import io.aiku.droid.data.api.VerbaVoice
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import java.time.LocalDateTime
import java.time.LocalTime
import java.time.format.DateTimeFormatter

@Serializable
data class VerbaReminderAnswer(@SerialName("remind_at") val remindAt: String = "")

@Serializable
data class VerbaTicketDraft(
    val subject: String = "",
    val description: String = "",
    val author: String = "",
    @SerialName("is_private") val isPrivate: Boolean = false,
    @SerialName("has_thread") val hasThread: Boolean = false,
)

object VerbaReminders {
    private val wire = DateTimeFormatter.ofPattern("yyyy-MM-dd HH:mm")
    private const val MORNING_HOUR = 9

    fun inOneHour(now: LocalDateTime): LocalDateTime = now.plusHours(1).withSecond(0).withNano(0)

    fun tomorrowMorning(now: LocalDateTime): LocalDateTime = now.toLocalDate().plusDays(1).atTime(LocalTime.of(MORNING_HOUR, 0))

    fun wireOf(moment: LocalDateTime): String = moment.format(wire)
}

suspend fun VerbaClient.remind(messageId: Long, moment: LocalDateTime): GoodsOutResult<VerbaReminderAnswer> =
    postAs("messages/$messageId/reminders", buildJsonObject { put("remind_at", VerbaReminders.wireOf(moment)) })

suspend fun VerbaClient.ticketDraft(source: String, messageId: Long): GoodsOutResult<VerbaTicketDraft> = getAs("message-records/$source/$messageId/draft")

suspend fun VerbaClient.raiseTicket(source: String, messageId: Long, subject: String, description: String, isPrivate: Boolean): GoodsOutResult<Unit> =
    send("message-records/$source/$messageId/ticket", buildJsonObject {
        put("subject", subject)
        put("description", description)
        if (isPrivate) {
            put("confirm_copy", true)
        }
    })

suspend fun VerbaClient.markVoiceListened(messageId: Long): GoodsOutResult<Unit> = send("messages/$messageId/voice/listened")

@Composable
fun VerbaMessageExtraActions(message: VerbaMessage, onDone: () -> Unit) {
    val client = LocalVerbaClient.current

    if (!message.isCallEntry) {
        VerbaMessageWorkActions(origin = VerbaMessageOrigin(VerbaRecordSource.VERBA, message.id, message.body.orEmpty()), onDone = onDone)
    }
    VerbaRemindActions(remind = { moment -> client.remind(message.id, moment) }, onDone = onDone)
}

@Composable
fun VerbaRemindActions(remind: suspend (LocalDateTime) -> GoodsOutResult<VerbaReminderAnswer>, onDone: () -> Unit) {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var isReminderOpen by remember { mutableStateOf(false) }

    val remindAt = { moment: LocalDateTime ->
        scope.launch {
            when (val result = remind(moment)) {
                is GoodsOutResult.Loaded -> toasts.show(resources.getString(R.string.verba_remind_set, result.value.remindAt.ifBlank { VerbaReminders.wireOf(moment) }), ToastKind.Success)
                is GoodsOutResult.Invalid -> toasts.show(result.message.ifBlank { resources.getString(R.string.verba_remind_failed) }, ToastKind.Error)
                else -> toasts.show(resources.getString(R.string.verba_remind_failed), ToastKind.Error)
            }
            onDone()
        }
    }

    VerbaSheetAction(icon = R.drawable.ic_verba_alarm, label = stringResource(R.string.verba_remind_me), onClick = { isReminderOpen = !isReminderOpen })
    if (isReminderOpen) {
        Column(modifier = Modifier.padding(start = 36.dp)) {
            VerbaSheetAction(icon = R.drawable.ic_ui_clock, label = stringResource(R.string.verba_remind_in_hour), onClick = { remindAt(VerbaReminders.inOneHour(LocalDateTime.now())) })
            VerbaSheetAction(icon = R.drawable.ic_ui_clock, label = stringResource(R.string.verba_remind_tomorrow), onClick = { remindAt(VerbaReminders.tomorrowMorning(LocalDateTime.now())) })
            VerbaSheetAction(
                icon = R.drawable.ic_fa_calendar,
                label = stringResource(R.string.verba_remind_pick),
                onClick = {
                    val start = LocalDateTime.now().plusHours(1)
                    DatePickerDialog(context, { _, year, month, day ->
                        TimePickerDialog(context, { _, hour, minute ->
                            remindAt(LocalDateTime.of(year, month + 1, day, hour, minute))
                        }, start.hour, start.minute, DateFormat.is24HourFormat(context)).show()
                    }, start.year, start.monthValue - 1, start.dayOfMonth).show()
                },
            )
        }
    }
}

@Composable
fun VerbaTicketSheet(origin: VerbaMessageOrigin, onDismiss: () -> Unit, onDone: () -> Unit) {
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var draft by remember { mutableStateOf<VerbaTicketDraft?>(null) }
    var subject by remember { mutableStateOf("") }
    var description by remember { mutableStateOf("") }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(origin) {
        when (val result = client.ticketDraft(origin.source, origin.messageId)) {
            is GoodsOutResult.Loaded -> {
                draft = result.value
                subject = result.value.subject
                description = result.value.description
            }
            else -> {
                draft = VerbaTicketDraft(subject = origin.text.lineSequence().firstOrNull().orEmpty().take(SUBJECT_MAX), description = origin.text)
                subject = draft?.subject.orEmpty()
                description = draft?.description.orEmpty()
            }
        }
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_ticket_title),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_ticket_create),
                enabled = draft != null && subject.isNotBlank(),
                isLoading = isSaving,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    isSaving = true
                    scope.launch {
                        when (val result = client.raiseTicket(origin.source, origin.messageId, subject.trim(), description, draft?.isPrivate == true)) {
                            is GoodsOutResult.Loaded -> {
                                toasts.show(resources.getString(R.string.verba_ticket_created), ToastKind.Success)
                                onDismiss()
                                onDone()
                            }
                            is GoodsOutResult.Invalid -> problem = result.message.ifBlank { resources.getString(R.string.verba_ticket_failed) }
                            else -> problem = resources.getString(R.string.verba_ticket_failed)
                        }
                        isSaving = false
                    }
                },
            )
        },
    ) {
        if (draft == null) {
            Text(text = stringResource(R.string.verba_ticket_loading), color = colors.textSecondary, fontSize = 14.sp)
            return@AikuBottomSheet
        }
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(text = stringResource(R.string.verba_ticket_subject), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = subject, onValueChange = { subject = it.take(SUBJECT_MAX) })
            Text(text = stringResource(R.string.verba_ticket_description), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = description, onValueChange = { description = it }, isMultiLine = true, minHeight = 120.dp)
            if (draft?.isPrivate == true) {
                Text(text = stringResource(R.string.verba_ticket_private_note), fontSize = 12.sp, color = colors.textSecondary)
            }
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

private const val SUBJECT_MAX = 250

@Composable
fun VerbaVoiceNote(message: VerbaMessage, voice: VerbaVoice, textColour: Color) {
    VerbaVoicePlayer(message = message, voice = voice, textColour = textColour)
}

@Composable
fun VerbaVoiceRecorderButton(onRecorded: (VerbaUpload, Double) -> Unit) {
    VerbaVoiceRecorder(onRecorded = onRecorded)
}

@Composable
fun VerbaGifButton(onPick: (String) -> Unit) {
    VerbaGifPicker(onPick = onPick)
}

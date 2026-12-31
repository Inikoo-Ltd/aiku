package io.aiku.droid.ui.verba

import android.app.DatePickerDialog
import android.app.TimePickerDialog
import android.text.format.DateFormat
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.material3.Text
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaClient
import io.aiku.droid.data.api.VerbaScheduledMessage
import io.aiku.droid.data.api.cancelScheduled
import io.aiku.droid.data.api.reschedule
import io.aiku.droid.data.api.scheduled
import io.aiku.droid.data.api.sendScheduledNow
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import java.time.LocalDate
import java.time.ZoneId
import java.time.ZonedDateTime

data class VerbaScheduledState(
    val items: List<VerbaScheduledMessage> = emptyList(),
    val accountZone: ZoneId? = null,
    val settingsZone: ZoneId? = null,
    val isLoading: Boolean = false,
    val hasProblem: Boolean = false,
    val busyIds: Set<Long> = emptySet(),
) {
    val zone: ZoneId get() = settingsZone ?: accountZone ?: ZoneId.systemDefault()
}

class VerbaScheduledBook(private val client: VerbaClient, private val scope: CoroutineScope) {

    private val mutableState = MutableStateFlow(VerbaScheduledState())
    val state: StateFlow<VerbaScheduledState> = mutableState.asStateFlow()

    val accountZone: ZoneId get() = mutableState.value.zone

    fun follow(settingsZone: ZoneId?) {
        mutableState.update { it.copy(settingsZone = settingsZone) }
    }

    fun load(myId: Long) {
        scope.launch {
            mutableState.update { it.copy(isLoading = true) }
            val zone = mutableState.value.let { it.settingsZone ?: it.accountZone } ?: (client.profileCard(myId) as? GoodsOutResult.Loaded)?.value?.zone()
            when (val result = client.scheduled()) {
                is GoodsOutResult.Loaded -> mutableState.update { state ->
                    state.copy(
                        items = result.value,
                        accountZone = result.value.firstNotNullOfOrNull { item -> VerbaSchedule.zoneOrNull(item.timezone) } ?: zone ?: state.accountZone,
                        isLoading = false,
                        hasProblem = false,
                    )
                }
                else -> mutableState.update { it.copy(accountZone = zone ?: it.accountZone, isLoading = false, hasProblem = true) }
            }
        }
    }

    fun added(item: VerbaScheduledMessage) {
        mutableState.update { state -> state.copy(items = (state.items.filterNot { it.id == item.id } + item).sortedBy { it.sendAt }) }
    }

    fun reschedule(item: VerbaScheduledMessage, moment: ZonedDateTime, onDone: (VerbaChangeOutcome) -> Unit) = change(item, onDone) {
        val result = client.reschedule(item.id, VerbaSchedule.wireOf(moment, accountZone))
        if (result is GoodsOutResult.Loaded) {
            added(result.value)
        }
        result
    }

    fun changeText(item: VerbaScheduledMessage, text: String, onDone: (VerbaChangeOutcome) -> Unit) = change(item, onDone) {
        val result = client.reschedule(item.id, VerbaSchedule.sendAtOf(item, accountZone), text.trim())
        if (result is GoodsOutResult.Loaded) {
            added(result.value)
        }
        result
    }

    fun cancel(item: VerbaScheduledMessage, onDone: (VerbaChangeOutcome) -> Unit) = change(item, onDone) {
        val result = client.cancelScheduled(item.id)
        if (result is GoodsOutResult.Loaded) {
            mutableState.update { state -> state.copy(items = state.items.filterNot { it.id == item.id }) }
        }
        result
    }

    fun sendNow(item: VerbaScheduledMessage, onDone: (VerbaChangeOutcome) -> Unit) = change(item, onDone) {
        val result = client.sendScheduledNow(item.id)
        if (result is GoodsOutResult.Loaded) {
            mutableState.update { state -> state.copy(items = state.items.filterNot { it.id == item.id }) }
        }
        result
    }

    private fun change(item: VerbaScheduledMessage, onDone: (VerbaChangeOutcome) -> Unit, call: suspend () -> GoodsOutResult<*>) {
        if (item.id in mutableState.value.busyIds) {
            return
        }
        mutableState.update { it.copy(busyIds = it.busyIds + item.id) }
        scope.launch {
            val result = call()
            mutableState.update { it.copy(busyIds = it.busyIds - item.id) }
            onDone(VerbaChatViewModel.changeOutcomeOf(result))
        }
    }
}

@Composable
fun rememberMomentPicker(zone: ZoneId, onPick: (ZonedDateTime) -> Unit): () -> Unit {
    val context = LocalContext.current
    return remember(context, zone, onPick) {
        {
            val start = ZonedDateTime.now(zone).plusHours(2)
            val today = LocalDate.now(zone).atStartOfDay(ZoneId.systemDefault()).toInstant().toEpochMilli()
            DatePickerDialog(context, { _, year, month, day ->
                TimePickerDialog(context, { _, hour, minute ->
                    onPick(ZonedDateTime.of(year, month + 1, day, hour, minute, 0, 0, zone))
                }, start.hour, start.minute, DateFormat.is24HourFormat(context)).show()
            }, start.year, start.monthValue - 1, start.dayOfMonth).apply { datePicker.minDate = today }.show()
        }
    }
}

@Composable
private fun rememberBookZone(book: VerbaScheduledBook): ZoneId {
    val state by book.state.collectAsStateWithLifecycle()
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val settingsZone = VerbaSchedule.zoneOrNull(hub.settings?.timezone)
    LaunchedEffect(book, settingsZone) { book.follow(settingsZone) }
    return settingsZone ?: state.zone
}

@Composable
fun VerbaSendLaterSheet(book: VerbaScheduledBook, myId: Long, onPick: (ZonedDateTime) -> Unit, onShowScheduled: () -> Unit, onDismiss: () -> Unit) {
    val zone = rememberBookZone(book)
    val now = remember(zone) { ZonedDateTime.now(zone) }
    val inAnHour = VerbaSchedule.inAnHour(now)
    val tomorrow = VerbaSchedule.tomorrowMorning(now)
    val monday = VerbaSchedule.nextMondayMorning(now)
    val pickMoment = rememberMomentPicker(zone, onPick)
    LaunchedEffect(Unit) { book.load(myId) }
    AikuBottomSheet(title = stringResource(R.string.verba_send_later), onDismiss = onDismiss) {
        VerbaSheetAction(icon = R.drawable.ic_ui_clock, label = stringResource(R.string.verba_send_later_hour, VerbaSchedule.clockOf(inAnHour)), onClick = { onPick(inAnHour) })
        VerbaSheetAction(icon = R.drawable.ic_ui_clock, label = stringResource(R.string.verba_send_later_tomorrow, VerbaSchedule.clockOf(tomorrow)), onClick = { onPick(tomorrow) })
        if (monday != tomorrow) {
            VerbaSheetAction(icon = R.drawable.ic_ui_clock, label = stringResource(R.string.verba_send_later_monday, VerbaSchedule.dayOf(monday), VerbaSchedule.clockOf(monday)), onClick = { onPick(monday) })
        }
        VerbaSheetAction(icon = R.drawable.ic_fa_calendar, label = stringResource(R.string.verba_send_later_pick), onClick = pickMoment)
        RowDivider()
        VerbaSheetAction(icon = R.drawable.ic_ui_next, label = stringResource(R.string.verba_scheduled_title), onClick = onShowScheduled)
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaScheduledSheet(book: VerbaScheduledBook, myId: Long, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val state by book.state.collectAsStateWithLifecycle()
    val colors = LocalAikuColors.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val zone = rememberBookZone(book)
    val today = remember(zone) { LocalDate.now(zone) }
    val todayWord = stringResource(R.string.verba_today)
    var changing by remember { mutableStateOf<VerbaScheduledMessage?>(null) }
    val outcome = { done: Int, failed: Int ->
        { result: VerbaChangeOutcome ->
            when (result) {
                VerbaChangeOutcome.Done -> toasts.show(resources.getString(done), ToastKind.Success)
                is VerbaChangeOutcome.Refused -> toasts.show(result.reason ?: resources.getString(failed), ToastKind.Error)
            }
        }
    }
    var rewording by remember { mutableStateOf<VerbaScheduledMessage?>(null) }
    val pickMoment = rememberMomentPicker(zone) { moment ->
        changing?.let { item -> book.reschedule(item, moment, outcome(R.string.verba_scheduled_moved, R.string.verba_scheduled_failed)) }
    }
    LaunchedEffect(Unit) { book.load(myId) }

    AikuBottomSheet(title = stringResource(R.string.verba_scheduled_title), onDismiss = onDismiss) {
        if (state.hasProblem) {
            Text(text = stringResource(R.string.verba_scheduled_load_failed), fontSize = 13.sp, color = colors.danger)
        }
        if (state.items.isEmpty() && !state.isLoading) {
            Text(text = stringResource(R.string.verba_scheduled_none), fontSize = 14.sp, color = colors.textSecondary, modifier = Modifier.padding(vertical = 8.dp))
        }
        state.items.forEach { item ->
            val moment = VerbaSchedule.momentOf(item.sendAt, zone)
            val isBusy = item.id in state.busyIds
            Column(verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.fillMaxWidth().padding(vertical = 8.dp)) {
                Text(
                    text = listOfNotNull(item.target.name.takeIf { it.isNotBlank() }?.let { hub.nameOf(null, it) }, moment?.let { VerbaSchedule.label(it, today, todayWord) }).joinToString(" · "),
                    fontSize = 13.sp,
                    fontWeight = FontWeight.Bold,
                    color = colors.text,
                )
                Text(text = item.text, fontSize = 15.sp, color = colors.text)
                item.failureReason?.takeIf { item.isFailed }?.let { Text(text = it, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.danger) }
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.padding(top = 4.dp)) {
                    if (!item.isFailed) {
                        AikuButton(
                            text = stringResource(R.string.verba_scheduled_send_now),
                            style = ButtonStyle.Outline,
                            enabled = !isBusy,
                            height = 36.dp,
                            onClick = { book.sendNow(item, outcome(R.string.verba_scheduled_sent, R.string.verba_scheduled_failed)) },
                        )
                    }
                    if (!item.isFailed && !item.hasMentions) {
                        AikuButton(
                            text = stringResource(R.string.verba_scheduled_change_text),
                            style = ButtonStyle.Outline,
                            enabled = !isBusy,
                            height = 36.dp,
                            onClick = { rewording = item },
                        )
                    }
                    if (!item.isFailed) {
                        AikuButton(
                            text = stringResource(R.string.verba_scheduled_change_time),
                            style = ButtonStyle.Outline,
                            enabled = !isBusy,
                            height = 36.dp,
                            onClick = {
                                changing = item
                                pickMoment()
                            },
                        )
                    }
                    AikuButton(
                        text = stringResource(R.string.verba_action_delete),
                        style = ButtonStyle.Outline,
                        enabled = !isBusy,
                        height = 36.dp,
                        onClick = { book.cancel(item, outcome(R.string.verba_scheduled_deleted, R.string.verba_scheduled_failed)) },
                    )
                }
            }
            RowDivider()
        }
    }
    rewording?.let { item ->
        VerbaEditTextSheet(
            original = item.text,
            key = item.id,
            limit = VerbaTextLimit.of(item.target),
            title = stringResource(R.string.verba_scheduled_change_text),
            onSave = { text, onDone -> book.changeText(item, text, onDone) },
            onDismiss = { rewording = null },
        )
    }
}

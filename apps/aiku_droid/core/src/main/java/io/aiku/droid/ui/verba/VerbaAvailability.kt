package io.aiku.droid.ui.verba

import android.app.TimePickerDialog
import android.text.format.DateFormat
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.selected
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaMyPresence
import io.aiku.droid.data.api.VerbaQuietHours
import io.aiku.droid.data.api.clearStatus
import io.aiku.droid.data.api.updateFocus
import io.aiku.droid.data.api.updateQuietHours
import io.aiku.droid.data.api.updateStatus
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import java.time.Instant
import java.time.LocalTime
import java.time.ZonedDateTime
import java.time.format.DateTimeFormatter

enum class VerbaClearAfter(val key: String, val label: Int) {
    Never("never", R.string.verba_clear_never),
    HalfHour("30", R.string.verba_clear_30),
    Hour("60", R.string.verba_clear_60),
    FourHours("240", R.string.verba_clear_240),
    Today("today", R.string.verba_clear_today);

    fun untilOf(now: ZonedDateTime): ZonedDateTime? = when (this) {
        Never -> null
        HalfHour -> now.plusMinutes(30)
        Hour -> now.plusHours(1)
        FourHours -> now.plusHours(4)
        Today -> now.toLocalDate().atTime(LocalTime.of(23, 59, 59)).atZone(now.zone)
    }

    companion object {
        fun of(key: String?): VerbaClearAfter? = entries.firstOrNull { it.key == key }
    }
}

enum class VerbaDoNotDisturb(val minutes: Int, val label: Int) {
    Off(0, R.string.verba_dnd_off),
    HalfHour(30, R.string.verba_clear_30),
    Hour(60, R.string.verba_clear_60),
    FourHours(240, R.string.verba_clear_240),
    EightHours(480, R.string.verba_dnd_8h),
    UntilTurnedOff(-1, R.string.verba_dnd_until_off),
}

object VerbaPresenceRules {
    private const val TURNED_OFF_YEAR = 2099
    private val clock = DateTimeFormatter.ofPattern("HH:mm")

    fun wireOf(moment: ZonedDateTime?): String? = moment?.format(DateTimeFormatter.ISO_OFFSET_DATE_TIME)

    fun focusEnd(presence: VerbaMyPresence?, now: Instant): Instant? =
        presence?.focusUntil?.let { VerbaTime.instantOf(it) }?.takeIf { it.isAfter(now) }

    fun isUntilTurnedOff(end: Instant?): Boolean = end != null && end.atZone(java.time.ZoneOffset.UTC).year >= TURNED_OFF_YEAR

    fun shownChoice(end: Instant?, now: Instant): VerbaDoNotDisturb = when {
        end == null -> VerbaDoNotDisturb.Off
        isUntilTurnedOff(end) -> VerbaDoNotDisturb.UntilTurnedOff
        else -> {
            val minutesLeft = java.time.Duration.between(now, end).toMinutes()
            VerbaDoNotDisturb.entries.firstOrNull { it.minutes > 0 && it.minutes >= minutesLeft } ?: VerbaDoNotDisturb.EightHours
        }
    }

    fun isQuiet(presence: VerbaMyPresence?, now: Instant, zone: java.time.ZoneId): Boolean {
        val from = timeOf(presence?.quietHours?.from)
        val to = timeOf(presence?.quietHours?.to)
        val time = now.atZone(zone).toLocalTime()
        val isInQuietHours = when {
            from == null || to == null || from == to -> false
            from < to -> time >= from && time < to
            else -> time >= from || time < to
        }
        return focusEnd(presence, now) != null || isInQuietHours
    }

    fun clockOf(time: LocalTime): String = time.format(clock)

    fun timeOf(clockText: String?): LocalTime? = clockText?.let { runCatching { LocalTime.parse(it, clock) }.getOrNull() }
}

private data class StatusPreset(val emoji: String, val text: Int, val clearAfter: VerbaClearAfter)

private val STATUS_PRESETS = listOf(
    StatusPreset("📅", R.string.verba_status_meeting, VerbaClearAfter.Hour),
    StatusPreset("🍽️", R.string.verba_status_lunch, VerbaClearAfter.Hour),
    StatusPreset("🏠", R.string.verba_status_home, VerbaClearAfter.Today),
    StatusPreset("🤒", R.string.verba_status_sick, VerbaClearAfter.Today),
)

private val STATUS_EMOJIS = listOf("💬", "📅", "🍽️", "🏠", "🤒", "🚗", "🎧", "🌴", "📦", "☕")

@Composable
fun VerbaAvailabilitySettings() {
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val context = LocalContext.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val presence = hub.myPresence
    val status = presence?.status?.takeIf { !it.text.isNullOrBlank() }
    var emoji by remember(status) { mutableStateOf(status?.emoji ?: STATUS_EMOJIS.first()) }
    var text by remember(status) { mutableStateOf(status?.text.orEmpty()) }
    var clearAfter by remember(status) { mutableStateOf(VerbaClearAfter.of(status?.clearAfter) ?: VerbaClearAfter.Today) }
    var isSaving by remember { mutableStateOf(false) }
    val savedHours = presence?.quietHours
    var hasQuietHours by remember(savedHours) { mutableStateOf(savedHours?.from != null && savedHours.to != null) }
    var quietFrom by remember(savedHours) { mutableStateOf(VerbaPresenceRules.timeOf(savedHours?.from) ?: LocalTime.of(22, 0)) }
    var quietTo by remember(savedHours) { mutableStateOf(VerbaPresenceRules.timeOf(savedHours?.to) ?: LocalTime.of(7, 0)) }

    val apply = { result: GoodsOutResult<VerbaMyPresence>, done: Int ->
        isSaving = false
        if (result is GoodsOutResult.Loaded) {
            hubController.replacePresence(result.value)
            toasts.show(resources.getString(done), ToastKind.Success)
        } else {
            val reason = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason
            toasts.show(reason ?: resources.getString(R.string.verba_settings_save_failed), ToastKind.Error)
        }
    }
    val pickTime = { start: LocalTime, onPick: (LocalTime) -> Unit ->
        TimePickerDialog(context, { _, hour, minute -> onPick(LocalTime.of(hour, minute)) }, start.hour, start.minute, DateFormat.is24HourFormat(context)).show()
    }

    GroupLabel(text = stringResource(R.string.verba_status))
    Text(text = stringResource(R.string.verba_status_note), fontSize = 13.sp, color = colors.textSecondary)
    Row(horizontalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
        STATUS_EMOJIS.forEach { choice ->
            val isChosen = choice == emoji
            Text(
                text = choice,
                fontSize = 20.sp,
                modifier = Modifier
                    .clip(CircleShape)
                    .then(if (isChosen) Modifier.background(colors.surfaceMuted) else Modifier)
                    .semantics { selected = isChosen }
                    .clickable(role = Role.RadioButton) { emoji = choice }
                    .padding(6.dp),
            )
        }
    }
    PlainTextField(value = text, onValueChange = { text = it.take(STATUS_MAX_LENGTH) }, placeholder = stringResource(R.string.verba_status_placeholder))
    Text(text = stringResource(R.string.verba_clear_after), fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.textSecondary)
    FilterChips(
        options = VerbaClearAfter.entries.map { FilterOption(stringResource(it.label)) },
        selectedIndex = clearAfter.ordinal,
        onSelect = { clearAfter = VerbaClearAfter.entries[it] },
    )
    STATUS_PRESETS.forEach { preset ->
        val label = stringResource(preset.text)
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(8.dp))
                .clickable(role = Role.Button) {
                    emoji = preset.emoji
                    text = label
                    clearAfter = preset.clearAfter
                }
                .heightIn(min = 44.dp)
                .padding(horizontal = 4.dp),
        ) {
            Text(text = preset.emoji, fontSize = 18.sp)
            Text(text = label, fontSize = 15.sp, color = colors.text, modifier = Modifier.weight(1f))
            Text(text = stringResource(preset.clearAfter.label), fontSize = 13.sp, color = colors.textSecondary)
        }
    }
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
        if (status != null) {
            AikuButton(
                text = stringResource(R.string.verba_status_clear),
                style = ButtonStyle.Outline,
                enabled = !isSaving,
                modifier = Modifier.weight(1f),
                onClick = {
                    isSaving = true
                    scope.launch { apply(client.clearStatus(), R.string.verba_status_cleared) }
                },
            )
        }
        AikuButton(
            text = stringResource(R.string.verba_status_save),
            enabled = text.isNotBlank(),
            isLoading = isSaving,
            modifier = Modifier.weight(1f),
            onClick = {
                isSaving = true
                val until = VerbaPresenceRules.wireOf(clearAfter.untilOf(ZonedDateTime.now()))
                scope.launch { apply(client.updateStatus(emoji, text.trim(), until, clearAfter.key), R.string.verba_status_saved) }
            },
        )
    }

    val now = Instant.now()
    val focusEnd = VerbaPresenceRules.focusEnd(presence, now)
    GroupLabel(text = stringResource(R.string.verba_dnd))
    Text(
        text = when {
            focusEnd == null -> stringResource(R.string.verba_dnd_off_note)
            VerbaPresenceRules.isUntilTurnedOff(focusEnd) -> stringResource(R.string.verba_dnd_until_off_note)
            else -> stringResource(R.string.verba_dnd_until, VerbaPresenceRules.clockOf(focusEnd.atZone(java.time.ZoneId.systemDefault()).toLocalTime()))
        },
        fontSize = 13.sp,
        color = colors.textSecondary,
    )
    FilterChips(
        options = VerbaDoNotDisturb.entries.map { FilterOption(stringResource(it.label)) },
        selectedIndex = VerbaPresenceRules.shownChoice(focusEnd, now).ordinal,
        onSelect = { index ->
            val choice = VerbaDoNotDisturb.entries[index]
            scope.launch { apply(client.updateFocus(choice.minutes), if (choice == VerbaDoNotDisturb.Off) R.string.verba_dnd_turned_off else R.string.verba_dnd_turned_on) }
        },
    )
    ToggleRow(
        label = stringResource(R.string.verba_quiet_hours),
        description = stringResource(R.string.verba_quiet_hours_note),
        checked = hasQuietHours,
        onCheckedChange = { hasQuietHours = it },
    )
    if (hasQuietHours) {
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(text = stringResource(R.string.verba_quiet_from), fontSize = 14.sp, color = colors.textSecondary)
            AikuButton(text = VerbaPresenceRules.clockOf(quietFrom), style = ButtonStyle.Outline, height = 40.dp, onClick = { pickTime(quietFrom) { quietFrom = it } })
            Text(text = stringResource(R.string.verba_quiet_to), fontSize = 14.sp, color = colors.textSecondary)
            AikuButton(text = VerbaPresenceRules.clockOf(quietTo), style = ButtonStyle.Outline, height = 40.dp, onClick = { pickTime(quietTo) { quietTo = it } })
        }
    }
    AikuButton(
        text = stringResource(R.string.verba_quiet_save),
        style = ButtonStyle.Outline,
        enabled = !hasQuietHours || quietFrom != quietTo,
        modifier = Modifier.fillMaxWidth(),
        onClick = {
            val hours = if (hasQuietHours) VerbaQuietHours(VerbaPresenceRules.clockOf(quietFrom), VerbaPresenceRules.clockOf(quietTo)) else null
            scope.launch { apply(client.updateQuietHours(hours), if (hours == null) R.string.verba_quiet_off else R.string.verba_quiet_saved) }
        },
    )
}

private const val STATUS_MAX_LENGTH = 100

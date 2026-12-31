package io.aiku.droid.ui.verba

import android.app.TimePickerDialog
import android.text.format.DateFormat
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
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
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.clearAndSetSemantics
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaMyPresence
import io.aiku.droid.data.api.VerbaMyStatus
import io.aiku.droid.data.api.VerbaQuietHours
import io.aiku.droid.data.api.clearStatus
import io.aiku.droid.data.api.updateFocus
import io.aiku.droid.data.api.updateQuietHours
import io.aiku.droid.data.api.updateStatus
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import java.time.ZoneId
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
    Today("today", R.string.verba_clear_today),
    Pick("pick", R.string.verba_clear_pick);

    fun untilOf(now: ZonedDateTime, picked: ZonedDateTime? = null): ZonedDateTime? = when (this) {
        Never -> null
        HalfHour -> now.plusMinutes(30)
        Hour -> now.plusHours(1)
        FourHours -> now.plusHours(4)
        Today -> now.toLocalDate().atTime(LocalTime.of(23, 59, 59)).atZone(now.zone)
        Pick -> picked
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

data class VerbaStatusDraft(
    val emoji: String? = null,
    val text: String = "",
    val clearAfter: VerbaClearAfter = VerbaClearAfter.Today,
    val pickedUntil: ZonedDateTime? = null,
    val isDurationPicked: Boolean = false,
) {
    val isEmpty: Boolean get() = emoji.isNullOrBlank() && text.isBlank()

    fun clearingAfter(choice: VerbaClearAfter): VerbaStatusDraft = copy(clearAfter = choice, isDurationPicked = true)

    fun clearingAt(moment: ZonedDateTime): VerbaStatusDraft = copy(clearAfter = VerbaClearAfter.Pick, pickedUntil = moment, isDurationPicked = true)

    fun keepsEndOf(current: VerbaMyStatus?, now: ZonedDateTime): Boolean = !isDurationPicked && current?.until != null && !VerbaNameMarks.hasEnded(current.until, now.toInstant())

    fun untilOf(current: VerbaMyStatus?, now: ZonedDateTime): String? =
        if (keepsEndOf(current, now)) current?.until else VerbaPresenceRules.wireOf(clearAfter.untilOf(now, pickedUntil))

    fun clearAfterKeyOf(current: VerbaMyStatus?, now: ZonedDateTime): String =
        current?.clearAfter?.takeIf { keepsEndOf(current, now) } ?: clearAfter.key

    fun hasValidEnd(current: VerbaMyStatus?, now: ZonedDateTime): Boolean =
        clearAfter != VerbaClearAfter.Pick || keepsEndOf(current, now) || pickedUntil?.isAfter(now) == true

    companion object {
        fun of(status: VerbaMyStatus?): VerbaStatusDraft {
            status ?: return VerbaStatusDraft()
            return VerbaStatusDraft(
                emoji = status.emoji?.takeIf { it.isNotBlank() },
                text = status.text.orEmpty(),
                clearAfter = VerbaClearAfter.of(status.clearAfter) ?: if (status.until == null) VerbaClearAfter.Never else VerbaClearAfter.Pick,
            )
        }
    }
}

private data class StatusPreset(val emoji: String, val text: Int, val clearAfter: VerbaClearAfter)

private val STATUS_PRESETS = listOf(
    StatusPreset("📅", R.string.verba_status_meeting, VerbaClearAfter.Hour),
    StatusPreset("🍽️", R.string.verba_status_lunch, VerbaClearAfter.Hour),
    StatusPreset("🏠", R.string.verba_status_home, VerbaClearAfter.Today),
    StatusPreset("🤒", R.string.verba_status_sick, VerbaClearAfter.Today),
)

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
    val today = hub.rememberNow()
    val status = VerbaMeRules.statusOf(presence, today.toInstant())
    var edited by remember { mutableStateOf<VerbaStatusDraft?>(null) }
    val draft = edited ?: VerbaStatusDraft.of(status)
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
    val saveStatus = { done: Int, call: suspend () -> GoodsOutResult<VerbaMyPresence> ->
        isSaving = true
        scope.launch {
            val result = call()
            if (result is GoodsOutResult.Loaded) {
                edited = null
            }
            apply(result, done)
        }
        Unit
    }
    val pickTime = { start: LocalTime, onPick: (LocalTime) -> Unit ->
        TimePickerDialog(context, { _, hour, minute -> onPick(LocalTime.of(hour, minute)) }, start.hour, start.minute, DateFormat.is24HourFormat(context)).show()
    }

    GroupLabel(text = stringResource(R.string.verba_status))
    Text(text = stringResource(R.string.verba_status_note), fontSize = 13.sp, color = colors.textSecondary)
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
        VerbaStatusEmojiButton(emoji = draft.emoji, onPick = { edited = draft.copy(emoji = it) })
        PlainTextField(
            value = draft.text,
            onValueChange = { edited = draft.copy(text = it.take(STATUS_MAX_LENGTH)) },
            placeholder = stringResource(R.string.verba_status_placeholder),
            modifier = Modifier.weight(1f),
        )
        if (!draft.isEmpty) {
            HeaderlessIcon(icon = R.drawable.ic_ui_close, description = stringResource(R.string.verba_status_clear), onClick = { edited = draft.copy(emoji = null, text = "") })
        }
    }
    Text(text = stringResource(R.string.verba_clear_after), fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.textSecondary)
    val pickEnd = rememberMomentPicker(ZoneId.systemDefault()) { moment ->
        if (moment.isAfter(ZonedDateTime.now())) {
            edited = (edited ?: VerbaStatusDraft.of(status)).clearingAt(moment)
        } else {
            toasts.show(resources.getString(R.string.verba_status_pick_future), ToastKind.Error)
        }
    }
    FilterChips(
        options = VerbaClearAfter.entries.map { FilterOption(stringResource(it.label)) },
        selectedIndex = draft.clearAfter.ordinal,
        onSelect = { index ->
            val choice = VerbaClearAfter.entries[index]
            if (choice == VerbaClearAfter.Pick) pickEnd() else edited = draft.clearingAfter(choice)
        },
    )
    VerbaTime.instantOf(draft.untilOf(status, today))?.takeUnless { draft.isEmpty }?.let { VerbaMeRules.momentOf(it, today) }?.let { end ->
        Text(text = stringResource(R.string.verba_me_status_until, end), fontSize = 13.sp, color = colors.textSecondary)
    }
    STATUS_PRESETS.forEach { preset ->
        val label = stringResource(preset.text)
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier
                .fillMaxWidth()
                .clip(RoundedCornerShape(8.dp))
                .clickable(role = Role.Button) {
                    edited = VerbaStatusDraft(emoji = preset.emoji, text = label).clearingAfter(preset.clearAfter)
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
                onClick = { saveStatus(R.string.verba_status_cleared) { client.clearStatus() } },
            )
        }
        AikuButton(
            text = stringResource(R.string.verba_status_save),
            enabled = !draft.isEmpty && draft.hasValidEnd(status, today),
            isLoading = isSaving,
            modifier = Modifier.weight(1f),
            onClick = {
                val now = ZonedDateTime.now()
                saveStatus(R.string.verba_status_saved) { client.updateStatus(draft.emoji, draft.text.trim(), draft.untilOf(status, now), draft.clearAfterKeyOf(status, now)) }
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
            else -> stringResource(R.string.verba_dnd_until, VerbaPresenceRules.clockOf(focusEnd.atZone(ZoneId.systemDefault()).toLocalTime()))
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

@Composable
private fun VerbaStatusEmojiButton(emoji: String?, onPick: (String) -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(8.dp)
    val label = stringResource(R.string.verba_status_choose_emoji)
    var isOpen by remember { mutableStateOf(false) }
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .size(46.dp)
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.borderStrong, shape)
            .clickable(role = Role.Button, onClickLabel = label) { isOpen = true }
            .semantics { contentDescription = listOfNotNull(label, emoji).joinToString(", ") },
    ) {
        if (emoji == null) {
            Icon(painter = painterResource(R.drawable.ic_verba_smile), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(22.dp))
        } else {
            VerbaEmojiGlyph(emoji = emoji, fontSize = 22.sp, modifier = Modifier.clearAndSetSemantics {})
        }
    }
    if (isOpen) {
        AikuBottomSheet(title = label, onDismiss = { isOpen = false }) {
            var query by remember { mutableStateOf("") }
            SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_profile_search))
            VerbaReactionPicker(
                query = query,
                isForStatus = true,
                onPick = {
                    onPick(it)
                    isOpen = false
                },
            )
        }
    }
}

private const val STATUS_MAX_LENGTH = 100

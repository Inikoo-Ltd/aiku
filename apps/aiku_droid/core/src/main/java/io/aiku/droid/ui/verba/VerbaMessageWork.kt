package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.selection.selectableGroup
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaCoworker
import io.aiku.droid.data.api.VerbaTaskDraft
import io.aiku.droid.data.api.VerbaTaskOptions
import io.aiku.droid.data.api.VerbaTasks
import io.aiku.droid.data.api.VerbaTicketHit
import io.aiku.droid.data.api.addToTicket
import io.aiku.droid.data.api.createTask
import io.aiku.droid.data.api.searchTickets
import io.aiku.droid.data.api.taskOptions
import io.aiku.droid.ui.clocking.HrDatePickerDialog
import io.aiku.droid.ui.clocking.HrPickerField
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ChoiceRow
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.components.dateText
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.time.LocalDate

data class VerbaMessageOrigin(val source: String, val messageId: Long, val text: String)

object VerbaCopyRules {
    fun draftOf(loaded: VerbaTicketDraft?, text: String): VerbaTicketDraft = loaded ?: VerbaTicketDraft(description = text, isPrivate = true)

    fun mustAsk(draft: VerbaTicketDraft?, isConfirmed: Boolean): Boolean = draft?.isPrivate == true && !isConfirmed
}

private enum class VerbaMessageWork { Task, Ticket, AddToTicket }

private enum class VerbaTaskChoice { Priority, Assignee, Department }

object VerbaTaskPeople {
    const val SHOWN_MAX = 40

    fun candidates(hub: VerbaHubState, myId: Long, query: String): List<VerbaCoworker> =
        hub.coworkers
            .filter { it.id > 0 && it.id != myId && it.name.isNotBlank() }
            .filter { hub.isCalled(it.id, it.name, query) }
            .sortedBy { hub.nameOf(it.id, it.name).lowercase() }
            .take(SHOWN_MAX)
}

@Composable
fun VerbaMessageWorkActions(origin: VerbaMessageOrigin, onDone: () -> Unit) {
    var open by remember { mutableStateOf<VerbaMessageWork?>(null) }
    val close = { open = null }

    VerbaSheetAction(icon = R.drawable.ic_fa_tasks_alt, label = stringResource(R.string.verba_task_action), onClick = { open = VerbaMessageWork.Task })
    VerbaSheetAction(icon = R.drawable.ic_verba_ticket, label = stringResource(R.string.verba_ticket_action), onClick = { open = VerbaMessageWork.Ticket })
    VerbaSheetAction(icon = R.drawable.ic_ui_plus, label = stringResource(R.string.verba_ticket_add_action), onClick = { open = VerbaMessageWork.AddToTicket })
    when (open) {
        VerbaMessageWork.Task -> VerbaTaskSheet(origin = origin, onDismiss = close, onDone = onDone)
        VerbaMessageWork.Ticket -> VerbaTicketSheet(origin = origin, onDismiss = close, onDone = onDone)
        VerbaMessageWork.AddToTicket -> VerbaAddToTicketSheet(origin = origin, onDismiss = close, onDone = onDone)
        null -> Unit
    }
}

@Composable
private fun VerbaTaskSheet(origin: VerbaMessageOrigin, onDismiss: () -> Unit, onDone: () -> Unit) {
    val client = LocalVerbaClient.current
    val hubController = LocalVerbaHub.current
    val hub by hubController.state.collectAsStateWithLifecycle()
    val staff = LocalStaff.current
    val myId = hub.settings?.userId?.takeIf { it > 0 } ?: staff.userId
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var copied by remember { mutableStateOf<VerbaTicketDraft?>(null) }
    var isCopyConfirmed by remember { mutableStateOf(false) }
    var options by remember { mutableStateOf(VerbaTaskOptions()) }
    var task by remember { mutableStateOf<VerbaTaskDraft?>(null) }
    var choosing by remember { mutableStateOf<VerbaTaskChoice?>(null) }
    var isPickingDue by remember { mutableStateOf(false) }
    var personQuery by remember { mutableStateOf("") }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(origin) {
        val draft = VerbaCopyRules.draftOf((client.ticketDraft(origin.source, origin.messageId) as? GoodsOutResult.Loaded)?.value, origin.text)
        copied = draft
        val description = draft.author.takeIf { it.isNotBlank() }?.let { VerbaTasks.descriptionOf(resources.getString(R.string.verba_task_asked_by, it), draft.description) } ?: draft.description
        task = VerbaTaskDraft(subject = draft.subject.take(VerbaTasks.SUBJECT_MAX), description = description.take(VerbaTasks.DESCRIPTION_MAX))
        (client.taskOptions() as? GoodsOutResult.Loaded)?.value?.let { options = it }
    }

    val shown = task
    val change = { update: (VerbaTaskDraft) -> VerbaTaskDraft -> task = task?.let(update) }

    if (VerbaCopyRules.mustAsk(copied, isCopyConfirmed)) {
        VerbaCopyQuestion(title = stringResource(R.string.verba_task_title), note = stringResource(R.string.verba_task_private_note), onConfirm = { isCopyConfirmed = true }, onDismiss = onDismiss)
        return
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_task_title),
        onDismiss = onDismiss,
        footer = {
            AikuButton(
                text = stringResource(R.string.verba_task_title),
                enabled = shown?.isReady == true && !isSaving,
                isLoading = isSaving,
                modifier = Modifier.fillMaxWidth(),
                onClick = {
                    val ready = task ?: return@AikuButton
                    isSaving = true
                    problem = null
                    scope.launch {
                        when (val result = client.createTask(ready, origin.source, origin.messageId, isCopyConfirmed)) {
                            is GoodsOutResult.Loaded -> {
                                val reference = result.value
                                toasts.show(if (reference.isBlank()) resources.getString(R.string.verba_task_created) else resources.getString(R.string.verba_task_created_reference, reference), ToastKind.Success)
                                onDismiss()
                                onDone()
                            }
                            else -> problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_task_failed)
                        }
                        isSaving = false
                    }
                },
            )
        },
    ) {
        if (shown == null) {
            Text(text = stringResource(R.string.loading), color = colors.textSecondary, fontSize = 14.sp)
            return@AikuBottomSheet
        }
        when (choosing) {
            VerbaTaskChoice.Priority -> {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.selectableGroup()) {
                    options.priorities.forEach { option ->
                        ChoiceRow(title = option.label, selected = option.value == shown.priority, onClick = {
                            change { it.copy(priority = option.value) }
                            choosing = null
                        })
                    }
                }
                return@AikuBottomSheet
            }
            VerbaTaskChoice.Department -> {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.selectableGroup()) {
                    ChoiceRow(title = stringResource(R.string.verba_task_none), selected = shown.department == null, onClick = {
                        change { it.copy(department = null) }
                        choosing = null
                    })
                    options.departments.forEach { option ->
                        ChoiceRow(title = option.label, selected = option.value == shown.department, onClick = {
                            change { it.copy(department = option.value) }
                            choosing = null
                        })
                    }
                }
                return@AikuBottomSheet
            }
            VerbaTaskChoice.Assignee -> {
                SearchField(value = personQuery, onValueChange = { personQuery = it }, placeholder = stringResource(R.string.verba_task_who))
                Column(verticalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.selectableGroup()) {
                    val pick = { assigneeId: Long? ->
                        change { it.copy(assigneeId = assigneeId) }
                        choosing = null
                        personQuery = ""
                    }
                    if (personQuery.isBlank()) {
                        ChoiceRow(title = stringResource(R.string.verba_task_me), selected = shown.assigneeId == myId, onClick = { pick(myId) })
                        ChoiceRow(title = stringResource(R.string.verba_task_nobody), selected = shown.assigneeId == null, onClick = { pick(null) })
                    }
                    VerbaTaskPeople.candidates(hub, myId, personQuery).forEach { person ->
                        ChoiceRow(title = hub.nameOf(person.id, person.name), selected = shown.assigneeId == person.id, onClick = { pick(person.id) })
                    }
                }
                return@AikuBottomSheet
            }
            null -> Unit
        }
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            Text(text = stringResource(R.string.verba_ticket_subject), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = shown.subject, onValueChange = { text -> change { it.copy(subject = text.take(VerbaTasks.SUBJECT_MAX)) } })
            Text(text = stringResource(R.string.verba_ticket_description), fontSize = 13.sp, color = colors.textSecondary)
            PlainTextField(value = shown.description, onValueChange = { text -> change { it.copy(description = text.take(VerbaTasks.DESCRIPTION_MAX)) } }, isMultiLine = true, minHeight = 110.dp)
            if (options.priorities.isNotEmpty()) {
                HrPickerField(
                    label = stringResource(R.string.verba_task_priority),
                    value = options.priorities.firstOrNull { it.value == shown.priority }?.label ?: shown.priority,
                    placeholder = "",
                    icon = R.drawable.ic_ui_chevron_down,
                    onClick = { choosing = VerbaTaskChoice.Priority },
                )
            }
            HrPickerField(
                label = stringResource(R.string.verba_task_due),
                value = shown.dueDay?.let { dateText(it) },
                placeholder = stringResource(R.string.verba_task_none),
                icon = R.drawable.ic_fa_calendar,
                onClick = { isPickingDue = true },
            )
            if (shown.dueDay != null) {
                Text(
                    text = stringResource(R.string.verba_task_clear_due),
                    fontSize = 13.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = colors.link,
                    modifier = Modifier.clip(RoundedCornerShape(6.dp)).clickable(role = Role.Button) { change { it.copy(dueDay = null) } }.padding(vertical = 4.dp),
                )
            }
            HrPickerField(
                label = stringResource(R.string.verba_task_who),
                value = when (val assignee = shown.assigneeId) {
                    null -> stringResource(R.string.verba_task_nobody)
                    myId -> stringResource(R.string.verba_task_me)
                    else -> hub.coworker(assignee)?.let { hub.nameOf(it.id, it.name) }.orEmpty()
                },
                placeholder = "",
                icon = R.drawable.ic_ui_chevron_down,
                onClick = { choosing = VerbaTaskChoice.Assignee },
            )
            if (options.departments.isNotEmpty()) {
                HrPickerField(
                    label = stringResource(if (shown.assigneeId != null) R.string.verba_task_and_department else R.string.verba_task_or_department),
                    value = options.departments.firstOrNull { it.value == shown.department }?.label ?: stringResource(R.string.verba_task_none),
                    placeholder = "",
                    icon = R.drawable.ic_ui_chevron_down,
                    onClick = { choosing = VerbaTaskChoice.Department },
                )
            }
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }

    if (isPickingDue) {
        val today = LocalDate.now()
        HrDatePickerDialog(
            initial = shown?.dueDay ?: today,
            yearRange = today.year..(today.year + DUE_YEARS_AHEAD),
            isSelectable = { !it.isBefore(today) },
            onPick = { day -> change { it.copy(dueDay = day) } },
            onDismiss = { isPickingDue = false },
        )
    }
}

@Composable
private fun VerbaAddToTicketSheet(origin: VerbaMessageOrigin, onDismiss: () -> Unit, onDone: () -> Unit) {
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var query by remember { mutableStateOf("") }
    var hits by remember { mutableStateOf<List<VerbaTicketHit>>(emptyList()) }
    var hasSearched by remember { mutableStateOf(false) }
    var copied by remember { mutableStateOf<VerbaTicketDraft?>(null) }
    var isCopyConfirmed by remember { mutableStateOf(false) }
    var isWholeThread by remember { mutableStateOf(false) }
    var addingReference by remember { mutableStateOf<String?>(null) }
    var problem by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(origin) {
        copied = VerbaCopyRules.draftOf((client.ticketDraft(origin.source, origin.messageId) as? GoodsOutResult.Loaded)?.value, origin.text)
    }
    LaunchedEffect(query) {
        val search = query.trim()
        if (search.isEmpty()) {
            hits = emptyList()
            hasSearched = false
            return@LaunchedEffect
        }
        delay(SEARCH_DELAY_MILLIS)
        when (val result = client.searchTickets(search)) {
            is GoodsOutResult.Loaded -> {
                hits = result.value
                hasSearched = true
                problem = null
            }
            else -> problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_change_failed)
        }
    }

    if (VerbaCopyRules.mustAsk(copied, isCopyConfirmed)) {
        VerbaCopyQuestion(title = stringResource(R.string.verba_ticket_add_title), note = stringResource(R.string.verba_ticket_copy_note), onConfirm = { isCopyConfirmed = true }, onDismiss = onDismiss)
        return
    }

    AikuBottomSheet(
        title = stringResource(R.string.verba_ticket_add_title),
        onDismiss = onDismiss,
        pinnedTop = { SearchField(value = query, onValueChange = { query = it }, placeholder = stringResource(R.string.verba_ticket_find)) },
    ) {
        if (copied?.hasThread == true) {
            ToggleRow(label = stringResource(R.string.verba_ticket_whole_thread), checked = isWholeThread, onCheckedChange = { isWholeThread = it })
        }
        problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        if (hasSearched && hits.isEmpty()) {
            Text(text = stringResource(R.string.verba_ticket_no_match), fontSize = 14.sp, color = colors.textSecondary)
        }
        hits.forEach { hit ->
            Column(
                verticalArrangement = Arrangement.spacedBy(2.dp),
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 48.dp)
                    .clip(RoundedCornerShape(10.dp))
                    .clickable(role = Role.Button, enabled = addingReference == null && copied != null) {
                        addingReference = hit.reference
                        problem = null
                        scope.launch {
                            when (val result = client.addToTicket(origin.source, origin.messageId, hit.reference, isWholeThread, isCopyConfirmed)) {
                                is GoodsOutResult.Loaded -> {
                                    toasts.show(resources.getString(R.string.verba_ticket_added, result.value.reference.ifBlank { hit.reference }), ToastKind.Success)
                                    onDismiss()
                                    onDone()
                                }
                                else -> problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_ticket_add_failed)
                            }
                            addingReference = null
                        }
                    }
                    .padding(horizontal = 8.dp, vertical = 6.dp),
            ) {
                Text(text = hit.heading, fontSize = 13.sp, fontWeight = FontWeight.Bold, color = if (addingReference == hit.reference) colors.link else colors.textSecondary)
                Text(text = hit.subject, fontSize = 15.sp, color = colors.text)
            }
        }
    }
}

@Composable
fun VerbaCopyQuestion(title: String, note: String, onConfirm: () -> Unit, onDismiss: () -> Unit) {
    AikuBottomSheet(
        title = title,
        onDismiss = onDismiss,
        footer = {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                AikuButton(text = stringResource(R.string.verba_cancel), onClick = onDismiss, style = ButtonStyle.Outline, modifier = Modifier.weight(1f))
                AikuButton(text = stringResource(R.string.verba_copy_continue), onClick = onConfirm, modifier = Modifier.weight(1f))
            }
        },
    ) {
        VerbaCopyNotice(text = note)
    }
}

@Composable
private fun VerbaCopyNotice(text: String) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(8.dp)
    Text(
        text = text,
        fontSize = 13.sp,
        color = colors.text,
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .background(colors.cautionSoft)
            .border(1.dp, colors.cautionBorder, shape)
            .padding(horizontal = 10.dp, vertical = 8.dp),
    )
}

private const val SEARCH_DELAY_MILLIS = 350L
private const val DUE_YEARS_AHEAD = 3

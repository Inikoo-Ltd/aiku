package io.aiku.droid.ui.verba

import androidx.activity.compose.BackHandler
import androidx.activity.compose.LocalActivity
import io.aiku.droid.ui.components.ConfirmDialog
import androidx.compose.ui.semantics.Role
import io.aiku.droid.data.notes.NotesResult
import androidx.compose.foundation.clickable
import androidx.compose.foundation.combinedClickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.input.pointer.PointerEventPass
import androidx.compose.ui.input.pointer.PointerEventType
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.LifecycleResumeEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.live.LiveChannelNames
import io.aiku.droid.data.notes.NoteItem
import io.aiku.droid.data.notes.NoteSecret
import io.aiku.droid.data.notes.NoteText
import io.aiku.droid.data.notes.NotesController
import io.aiku.droid.data.notes.NotesState
import io.aiku.droid.data.notes.noteText
import io.aiku.droid.data.notes.noteTitle
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.LabelCase
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.SearchField
import io.aiku.droid.ui.live.LiveEventEffect
import io.aiku.droid.ui.live.LiveReconnectEffect
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable
import java.time.OffsetDateTime
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.time.format.FormatStyle

@Serializable data object VerbaNotesRoute

internal sealed interface NotesFlow {
    data class Setup(val isReset: Boolean, val secret: NoteSecret? = null) : NotesFlow
    data class ChangePassphrase(val secret: NoteSecret? = null) : NotesFlow
    data object StartOver : NotesFlow
}

@Composable
fun VerbaNotesScreen(notes: NotesController, clipboard: NoteClipboard) {
    SecureNotesWindow()
    val state by notes.state.collectAsStateWithLifecycle()
    val scope = rememberCoroutineScope()
    val staff = LocalStaff.current
    val confirm = rememberDeviceConfirm(notes)

    LifecycleResumeEffect(notes) {
        notes.checkIdle()
        notes.touch()
        scope.launch { notes.comeBack() }
        onPauseOrDispose {}
    }
    LiveEventEffect(channel = LiveChannelNames.personal(staff.userId), event = LIVE_STAFF_NOTES) { event -> scope.launch { notes.onLive(event.data) } }
    LiveReconnectEffect { scope.launch { notes.refreshAll() } }
    val activity = LocalActivity.current
    DisposableEffect(notes) {
        onDispose { if (activity?.isChangingConfigurations != true) notes.leave() }
    }
    LaunchedEffect(state.canOfferToKeep) {
        if (state.canOfferToKeep) {
            val cipher = notes.keepCipher()
            if (cipher == null) {
                notes.declineToKeep()
            } else {
                confirm(cipher) { confirmed -> if (confirmed != null) notes.keepOnDevice(confirmed) else notes.declineToKeep() }
            }
        }
    }

    val touches = Modifier.pointerInput(notes) {
        awaitPointerEventScope {
            while (true) {
                if (awaitPointerEvent(PointerEventPass.Initial).type == PointerEventType.Press) notes.touch()
            }
        }
    }
    Box(modifier = Modifier.fillMaxSize().then(touches).imePadding()) {
        val opened = state.open
        if (opened != null) {
            BackHandler { notes.closeNote() }
            key(opened.id) { NoteEditorScreen(notes = notes, open = opened, clipboard = clipboard) }
        } else if (!state.isInHidden) {
            NotesListScreen(notes = notes, state = state)
        } else key(state.generation) {
            val toNotes: () -> Unit = { notes.open(isInHidden = false) }
            var flow by remember { mutableStateOf<NotesFlow?>(notes.newKey?.let { NotesFlow.Setup(notes.isNewKeyForReset) }) }
            val current = flow
            when {
                current != null -> NotesFlowScreen(
                    notes = notes,
                    state = state,
                    clipboard = clipboard,
                    confirm = confirm,
                    flow = current,
                    onClose = {
                        notes.newKey = null
                        flow = null
                    },
                )
                state.isUnlocked -> {
                    BackHandler(onBack = toNotes)
                    NotesListScreen(notes = notes, state = state, onBack = toNotes, onFlow = { wanted ->
                        val cipher = if (state.canUseDevice && wanted != NotesFlow.StartOver) notes.deviceUnlockCipher() else null
                        if (cipher == null) {
                            flow = wanted
                        } else {
                            confirm(cipher) { confirmed ->
                                if (confirmed != null && notes.isConfirmedByDevice(confirmed)) {
                                    flow = when (wanted) {
                                        is NotesFlow.Setup -> wanted.copy(secret = NoteSecret.OnThisPhone)
                                        is NotesFlow.ChangePassphrase -> wanted.copy(secret = NoteSecret.OnThisPhone)
                                        NotesFlow.StartOver -> wanted
                                    }
                                }
                            }
                        }
                    })
                }
                else -> NotesGateScreen(notes = notes, state = state, confirm = confirm, onBack = toNotes, onFlow = { flow = it })
            }
        }
    }
}

@Composable
internal fun NotesPage(title: String, onBack: (() -> Unit)? = null, actions: @Composable () -> Unit = {}, content: @Composable () -> Unit) {
    AppScreen(
        header = { VerbaSidebarColors { AppHeader(title = title, onBack = onBack, actions = { actions() }) } },
        activeTab = MainTab.Home,
        contentPadding = PaddingValues(16.dp),
        spacing = 12.dp,
    ) {
        content()
    }
}

@Composable
private fun NotesMenu(notes: NotesController, state: NotesState, onFlow: (NotesFlow) -> Unit) {
    var isOpen by remember { mutableStateOf(false) }
    Box {
        HeaderIconButton(icon = R.drawable.ic_ui_more, description = stringResource(R.string.notes_more), onClick = { isOpen = true })
        DropdownMenu(expanded = isOpen, onDismissRequest = { isOpen = false }) {
            listOf<Pair<Int, () -> Unit>>(
                R.string.notes_lock_now to { notes.lock() },
                (if (state.canUseDevice) R.string.notes_save_words else R.string.notes_change_passphrase) to { onFlow(NotesFlow.ChangePassphrase()) },
                R.string.notes_reset to { onFlow(NotesFlow.Setup(isReset = true)) },
                R.string.notes_start_over to { onFlow(NotesFlow.StartOver) },
            ).forEach { (label, onClick) ->
                DropdownMenuItem(text = { Text(stringResource(label)) }, onClick = {
                    isOpen = false
                    onClick()
                })
            }
        }
    }
}

private const val OTHER_NOTES = "other"

@Composable
private fun NotesListScreen(notes: NotesController, state: NotesState, onBack: (() -> Unit)? = null, onFlow: (NotesFlow) -> Unit = {}) {
    val colors = LocalAikuColors.current
    var query by remember { mutableStateOf("") }
    val scope = rememberCoroutineScope()
    var deleting by remember { mutableStateOf<String?>(null) }
    var result by remember { mutableStateOf<NotesResult?>(null) }
    var moving by remember { mutableStateOf<String?>(null) }
    var managed by remember { mutableStateOf<String?>(null) }
    val memory = rememberVerbaPhoneMemory()
    var folded by remember(memory, state.generation) { mutableStateOf(memory.foldedNoteCategories) }
    val fold = { id: String ->
        folded = if (id in folded) folded - id else folded + id
        memory.foldedNoteCategories = folded
    }
    val categories = state.categories.takeIf { !state.isInHidden }
    val categoryEditor = rememberNoteCategoryEditor(notes)
    val items = state.shownItems
    val isLoadFailed = if (state.isInHidden) state.isLoadFailed else state.isListFailed
    val shown = items?.filter { matches(it, query) }.orEmpty()

    NotesPage(
        title = stringResource(if (state.isInHidden) R.string.notes_hidden else R.string.notes_title),
        onBack = onBack,
        actions = { if (state.isInHidden) NotesMenu(notes = notes, state = state, onFlow = onFlow) },
    ) {
        PrivateInput {
            SearchField(value = query, onValueChange = {
                notes.touch()
                query = it
            }, placeholder = stringResource(R.string.notes_search))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
            AikuButton(text = stringResource(R.string.notes_new_note), onClick = { notes.newNote("") }, modifier = Modifier.weight(1f))
            AikuButton(
                text = stringResource(R.string.notes_new_checklist),
                onClick = { notes.newNote(NoteText.NEW_CHECKLIST) },
                style = ButtonStyle.Outline,
                modifier = Modifier.weight(1f),
            )
        }
        (messageOf(state.moved) ?: messageOf(result))?.let { Text(text = it, color = colors.danger, fontSize = 14.sp) }
        when {
            items == null && isLoadFailed -> {
                Text(text = stringResource(R.string.notes_load_failed), color = colors.danger, fontSize = 14.sp)
                AikuButton(text = stringResource(R.string.notes_try_again), onClick = { scope.launch { notes.comeBack() } }, style = ButtonStyle.Outline)
            }
            items == null -> Text(text = stringResource(R.string.notes_loading), color = colors.textTertiary, fontSize = 14.sp)
            items.isEmpty() && categories.isNullOrEmpty() -> Text(text = stringResource(R.string.notes_empty), color = colors.textTertiary, fontSize = 14.sp)
            shown.isEmpty() && query.isNotBlank() -> Text(text = stringResource(R.string.notes_none_found), color = colors.textTertiary, fontSize = 14.sp)
            else -> Column {
                val split = VerbaChatCategoryRules.split(shown, categories.orEmpty()) { it.id }
                val rows: @Composable (List<NoteItem>) -> Unit = { listed ->
                    listed.forEach { item ->
                        key(item.id) {
                            NoteRow(
                                item = item,
                                onClick = { notes.openNote(item.id) },
                                onDelete = { deleting = item.id },
                                onHold = { moving = item.id }.takeIf { categories != null && item.updatedAt != null },
                            )
                            RowDivider()
                        }
                    }
                }
                val shownCategories = VerbaChatCategoryRules.shown(categories.orEmpty(), query.isNotBlank()) { split.byCategory[it.id] != null }
                shownCategories.forEach { category ->
                    key(category.id) {
                        val inside = split.byCategory[category.id].orEmpty()
                        val isFolded = query.isBlank() && category.id in folded
                        VerbaCategoryHeader(category = category, isFolded = isFolded, onFold = { fold(category.id) }, onOptions = { managed = category.id })
                        if (!isFolded) {
                            if (inside.isEmpty()) {
                                VerbaCategoryEmpty(stringResource(R.string.notes_category_empty))
                            }
                            rows(inside)
                        }
                    }
                }
                val hasOtherHeading = !categories.isNullOrEmpty() && (query.isBlank() || (split.rest.isNotEmpty() && shownCategories.isNotEmpty()))
                val isOtherFolded = hasOtherHeading && query.isBlank() && OTHER_NOTES in folded
                if (hasOtherHeading) {
                    VerbaFoldLabel(
                        text = stringResource(R.string.notes_other),
                        isFolded = isOtherFolded,
                        onFold = { fold(OTHER_NOTES) },
                        modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 8.dp),
                    )
                }
                if (!isOtherFolded) {
                    rows(split.rest)
                }
            }
        }
        if (!state.isInHidden) {
            HiddenRow { notes.open(isInHidden = true) }
        } else if (state.isTheOnlyPlace) {
            Text(text = stringResource(R.string.notes_only_here), color = colors.textTertiary, fontSize = 13.sp, lineHeight = 18.sp)
            AikuButton(
                text = stringResource(R.string.notes_save_words),
                onClick = { onFlow(NotesFlow.ChangePassphrase()) },
                style = ButtonStyle.Outline,
                modifier = Modifier.fillMaxWidth(),
            )
        }
    }
    moving?.let { id ->
        VerbaMoveToCategorySheet(
            choice = VerbaCategoryChoice(VerbaChatCategoryRules.NOTES, id),
            all = categories.orEmpty(),
            editor = categoryEditor,
            onDismiss = { moving = null },
        )
    }
    managed?.let { id ->
        VerbaManageCategorySheet(
            categoryId = id,
            all = categories.orEmpty(),
            editor = categoryEditor,
            deleteNote = stringResource(R.string.notes_category_delete_note),
            onDismiss = { managed = null },
        )
    }
    deleting?.let { id ->
        ConfirmDialog(
            title = stringResource(R.string.notes_delete),
            body = stringResource(R.string.notes_delete_confirm),
            confirmLabel = stringResource(R.string.notes_delete),
            onConfirm = {
                deleting = null
                scope.launch { result = notes.delete(id) }
            },
            onDismiss = { deleting = null },
        )
    }
}

private fun matches(item: NoteItem, query: String): Boolean {
    if (query.isBlank()) {
        return true
    }
    val note = item.note ?: return false
    return note.noteTitle.contains(query.trim(), ignoreCase = true) || note.noteText.contains(query.trim(), ignoreCase = true)
}

@Composable
private fun NoteRow(item: NoteItem, onClick: () -> Unit, onDelete: () -> Unit, onHold: (() -> Unit)?) {
    val colors = LocalAikuColors.current
    val locale = LocalConfiguration.current.locales[0]
    val date = item.updatedAt?.let { updated ->
        runCatching {
            OffsetDateTime.parse(updated).atZoneSameInstant(ZoneId.systemDefault()).format(DateTimeFormatter.ofLocalizedDate(FormatStyle.MEDIUM).withLocale(locale))
        }.getOrNull()
    }
    val note = item.note
    Column(
        verticalArrangement = Arrangement.spacedBy(2.dp),
        modifier = Modifier.fillMaxWidth().then(if (note == null) Modifier else Modifier.combinedClickable(onLongClickLabel = stringResource(R.string.verba_chat_category_move), onLongClick = onHold, onClick = onClick)).padding(vertical = 10.dp),
    ) {
        val title = note?.let { it.noteTitle.ifBlank { if (item.isHidden) "" else NoteText.preview(it.noteText) } }
        Text(
            text = if (note == null) stringResource(R.string.notes_cannot_open) else title.orEmpty().ifBlank { stringResource(R.string.notes_new_note) },
            fontSize = 15.sp,
            fontWeight = FontWeight.Bold,
            color = if (note == null) colors.textTertiary else colors.text,
            maxLines = 1,
            overflow = TextOverflow.Ellipsis,
        )
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            if (date != null) {
                Text(text = date, fontSize = 12.sp, color = colors.textTertiary)
            }
            when {
                note == null -> Text(
                    text = stringResource(R.string.notes_delete),
                    fontSize = 14.sp,
                    fontWeight = FontWeight.SemiBold,
                    color = colors.danger,
                    modifier = Modifier.clickable(role = Role.Button, onClick = onDelete).padding(vertical = 4.dp),
                )
                !item.isHidden -> Text(
                    text = NoteText.preview(note.noteText),
                    fontSize = 13.sp,
                    color = colors.textTertiary,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                )
            }
        }
    }
}

@Composable
private fun HiddenRow(onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier.fillMaxWidth().clickable(role = Role.Button, onClick = onClick).padding(vertical = 14.dp),
    ) {
        Icon(painter = painterResource(R.drawable.ic_ui_lock), contentDescription = null, tint = colors.textTertiary, modifier = Modifier.size(18.dp))
        Text(text = stringResource(R.string.notes_hidden), fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text, modifier = Modifier.weight(1f))
        Icon(painter = painterResource(R.drawable.ic_ui_chevron_right), contentDescription = null, tint = colors.textTertiary, modifier = Modifier.size(16.dp))
    }
}

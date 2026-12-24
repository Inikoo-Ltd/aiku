package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.Checkbox
import androidx.compose.material3.CheckboxDefaults
import androidx.compose.material3.Switch
import androidx.compose.material3.SwitchDefaults
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.key
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.focus.onFocusChanged
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.notes.NoteBlock
import io.aiku.droid.data.notes.NoteText
import io.aiku.droid.data.notes.NotesController
import io.aiku.droid.data.notes.NotesResult
import io.aiku.droid.data.notes.OpenNote
import io.aiku.droid.data.notes.SaveState
import io.aiku.droid.data.notes.edited
import io.aiku.droid.data.notes.isSecretNote
import io.aiku.droid.data.notes.noteText
import io.aiku.droid.data.notes.noteTitle
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.theme.Inter
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

@Composable
internal fun NoteEditorScreen(notes: NotesController, open: OpenNote, clipboard: NoteClipboard) {
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    val note = open.note
    val isSecret = note.isSecretNote
    var isShown by remember { mutableStateOf(!isSecret || note.noteText.isEmpty()) }
    var isDeleting by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    val offline = stringResource(R.string.notes_no_connection)

    NotesPage(title = stringResource(R.string.notes_title), onBack = notes::closeNote) {
        val status = when (open.save) {
            SaveState.SAVING -> stringResource(R.string.notes_saving)
            SaveState.SAVED -> stringResource(R.string.notes_saved)
            SaveState.FAILED -> stringResource(R.string.notes_not_saved)
            SaveState.REFUSED -> stringResource(R.string.notes_not_saved_stop)
            SaveState.NONE -> null
        }
        (open.refusal ?: status)?.let {
            Text(text = it, fontSize = 12.sp, color = if (open.save == SaveState.FAILED || open.save == SaveState.REFUSED) colors.danger else colors.textTertiary)
        }
        if (open.isConflict) {
            Text(text = stringResource(R.string.notes_conflict), fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.danger)
            AikuButton(
                text = stringResource(R.string.notes_copy_mine),
                onClick = {
                    clipboard.copy(listOf(note.noteTitle, note.noteText).filter { it.isNotBlank() }.joinToString("\n"))
                    notes.loadNewer()
                },
                modifier = Modifier.fillMaxWidth(),
            )
        }
        PrivateInput(isPrivate = isSecret) {
            NoteField(
                value = note.noteTitle,
                onValueChange = { title -> notes.edit { it.edited(title = title.replace("\n", " ")) } },
                placeholder = stringResource(R.string.notes_note_title),
                style = TextStyle(fontFamily = Inter, fontSize = 20.sp, fontWeight = FontWeight.Bold, color = colors.text),
            )
        }
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
            Text(text = stringResource(R.string.notes_secret), fontSize = 14.sp, color = colors.text, modifier = Modifier.weight(1f))
            Switch(
                checked = isSecret,
                onCheckedChange = { secret ->
                    isShown = true
                    notes.edit { it.edited(secret = secret) }
                },
                colors = SwitchDefaults.colors(checkedTrackColor = colors.primary, checkedThumbColor = colors.onPrimary),
            )
        }
        if (isSecret) {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                AikuButton(
                    text = stringResource(if (isShown) R.string.notes_hide else R.string.notes_show),
                    onClick = { isShown = !isShown },
                    style = ButtonStyle.Outline,
                    modifier = Modifier.weight(1f),
                )
                AikuButton(text = stringResource(R.string.notes_copy), onClick = { clipboard.copy(note.noteText) }, style = ButtonStyle.Outline, modifier = Modifier.weight(1f))
            }
        }
        if (!isSecret || isShown) {
            PrivateInput(isPrivate = isSecret) { NoteBody(notes = notes, text = note.noteText) }
        } else {
            Text(text = "••••••••", fontSize = 20.sp, color = colors.textTertiary)
        }
        problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        AikuButton(text = stringResource(R.string.notes_delete), onClick = { isDeleting = true }, style = ButtonStyle.Danger, modifier = Modifier.fillMaxWidth())
    }
    if (isDeleting) {
        ConfirmDialog(
            title = stringResource(R.string.notes_delete),
            body = stringResource(R.string.notes_delete_confirm),
            confirmLabel = stringResource(R.string.notes_delete),
            onConfirm = {
                isDeleting = false
                scope.launch {
                    problem = when (val result = notes.delete(open.id)) {
                        NotesResult.Offline -> offline
                        is NotesResult.Refused -> result.message
                        else -> null
                    }
                }
            },
            onDismiss = { isDeleting = false },
        )
    }
}

@Composable
private fun NoteBody(notes: NotesController, text: String) {
    val colors = LocalAikuColors.current
    var focusLine by remember { mutableStateOf<Int?>(null) }
    val focus = remember { FocusRequester() }
    val style = TextStyle(fontFamily = Inter, fontSize = 15.sp, lineHeight = 22.sp, color = colors.text)
    val blocks = NoteText.blocks(text)

    Column(modifier = Modifier.fillMaxWidth()) {
        blocks.forEach { block ->
            val line = focusLine
            val isTarget = line != null && when (block) {
                is NoteBlock.Check -> block.line == line
                is NoteBlock.Prose -> line in block.line until block.line + block.lines
            }
            val target = if (isTarget) Modifier.focusRequester(focus) else Modifier
            when (block) {
                is NoteBlock.Check -> key("check", block.line) {
                    var isFocused by remember { mutableStateOf(false) }
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
                        Checkbox(
                            checked = block.isDone,
                            onCheckedChange = { done -> notes.edit { it.edited(text = NoteText.tick(it.noteText, block, done)) } },
                            colors = CheckboxDefaults.colors(checkedColor = colors.primary, checkmarkColor = colors.onPrimary),
                        )
                        NoteField(
                            value = block.label,
                            onValueChange = { value ->
                                val change = NoteText.label(text, block, value)
                                focusLine = change.focusLine
                                notes.edit { it.edited(text = change.text) }
                            },
                            style = if (block.isDone) style.copy(color = colors.textTertiary, textDecoration = TextDecoration.LineThrough) else style,
                            modifier = Modifier.weight(1f).onFocusChanged { isFocused = it.isFocused }.then(target),
                        )
                        if (isFocused) {
                            RemoveLine { notes.edit { it.edited(text = NoteText.removeRow(it.noteText, block)) } }
                        }
                    }
                }
                is NoteBlock.Prose -> key("prose", block.line) {
                    NoteField(
                        value = block.text,
                        onValueChange = { value -> notes.edit { it.edited(text = NoteText.prose(it.noteText, block, value)) } },
                        placeholder = if (blocks.size == 1) stringResource(R.string.notes_note_text) else null,
                        style = style,
                        modifier = Modifier.fillMaxWidth().heightIn(min = 44.dp).then(target),
                    )
                }
            }
        }
    }
    LaunchedEffect(focusLine) {
        if (focusLine != null) {
            runCatching { focus.requestFocus() }
            focusLine = null
        }
    }
}

@Composable
private fun RemoveLine(onClick: () -> Unit) {
    val label = stringResource(R.string.notes_remove_line)
    Text(
        text = "✕",
        color = LocalAikuColors.current.textTertiary,
        modifier = Modifier.clickable(onClickLabel = label, onClick = onClick).semantics { contentDescription = label }.padding(12.dp),
    )
}

@Composable
private fun NoteField(
    value: String,
    onValueChange: (String) -> Unit,
    style: TextStyle,
    modifier: Modifier = Modifier.fillMaxWidth(),
    placeholder: String? = null,
) {
    val colors = LocalAikuColors.current
    var field by remember { mutableStateOf(TextFieldValue(value, TextRange(value.length))) }
    if (field.text != value) {
        field = TextFieldValue(value, TextRange(value.length))
    }
    BasicTextField(
        value = field,
        onValueChange = {
            val isTextChanged = it.text != field.text
            field = it
            if (isTextChanged) onValueChange(it.text)
        },
        textStyle = style,
        cursorBrush = SolidColor(colors.primary),
        keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Sentences),
        modifier = modifier.background(colors.background),
        decorationBox = { inner ->
            Box(contentAlignment = Alignment.CenterStart) {
                if (value.isEmpty() && placeholder != null) {
                    Text(text = placeholder, style = style.copy(color = colors.textQuaternary))
                }
                inner()
            }
        },
    )
}

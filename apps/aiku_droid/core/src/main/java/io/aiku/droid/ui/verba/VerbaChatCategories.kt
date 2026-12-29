package io.aiku.droid.ui.verba

import android.content.res.Resources
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.collapse
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.expand
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.data.notes.NotesController
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonLook
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.forConfirm
import io.aiku.droid.ui.components.LabelCase
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToastState
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlin.random.Random

class VerbaCategoryEditor(
    private val current: () -> List<VerbaChatCategory>,
    private val send: (next: List<VerbaChatCategory>, onRefused: (reason: String?) -> Unit) -> Unit,
    private val toasts: ToastState,
    private val resources: Resources,
    private val failure: Int = R.string.verba_change_failed,
) {
    private val categories: List<VerbaChatCategory> get() = current()

    fun create(section: String, name: String, chatKey: String?): Boolean {
        val id = VerbaChatCategoryRules.newId(System.currentTimeMillis(), Random.nextInt(CATEGORY_ID_RANDOM_RANGE))
        return save(VerbaChatCategoryRules.created(categories, section, name, chatKey, id))
    }

    fun rename(categoryId: String, name: String) {
        save(VerbaChatCategoryRules.renamed(categories, categoryId, name))
    }

    fun move(categoryId: String, step: Int) {
        save(VerbaChatCategoryRules.moved(categories, categoryId, step))
    }

    fun delete(categoryId: String) {
        save(VerbaChatCategoryRules.deleted(categories, categoryId))
    }

    fun moveChat(chatKey: String, categoryId: String?) {
        save(VerbaChatCategoryRules.withChatIn(categories, chatKey, categoryId))
    }

    private fun save(next: List<VerbaChatCategory>?): Boolean {
        next ?: return false
        send(next) { reason -> toasts.show(reason ?: resources.getString(failure), ToastKind.Error) }
        return true
    }

    private companion object {
        const val CATEGORY_ID_RANDOM_RANGE = 1_679_616
    }
}

@Composable
fun rememberCategoryEditor(): VerbaCategoryEditor {
    val hub = LocalVerbaHub.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    return remember(hub, toasts, resources) { VerbaCategoryEditor({ hub.state.value.categories }, hub::saveCategories, toasts, resources) }
}

@Composable
fun rememberNoteCategoryEditor(notes: NotesController): VerbaCategoryEditor {
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    return remember(notes, toasts, resources) { VerbaCategoryEditor({ notes.state.value.categories.orEmpty() }, notes::saveCategories, toasts, resources, R.string.notes_categories_not_saved) }
}

data class VerbaCategoryChoice(val section: String, val chatKey: String)

@Composable
fun VerbaCategoryHeader(category: VerbaChatCategory, isFolded: Boolean = false, onFold: (() -> Unit)? = null, onOptions: () -> Unit) {
    val colors = LocalAikuColors.current
    val description = stringResource(R.string.verba_chat_category_options, category.name)
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 8.dp)) {
        if (onFold == null) {
            GroupLabel(text = category.name, case = LabelCase.AsWritten, icon = R.drawable.ic_verba_folder, modifier = Modifier.weight(1f))
        } else {
            VerbaFoldLabel(text = category.name, isFolded = isFolded, onFold = onFold, modifier = Modifier.weight(1f))
        }
        Box(
            contentAlignment = Alignment.Center,
            modifier = Modifier
                .size(40.dp)
                .clip(RoundedCornerShape(8.dp))
                .clickable(role = Role.Button, onClickLabel = description, onClick = onOptions)
                .semantics { contentDescription = description },
        ) {
            Icon(painter = painterResource(R.drawable.ic_ui_more), contentDescription = null, tint = colors.textTertiary, modifier = Modifier.size(18.dp))
        }
    }
}

@Composable
fun VerbaFoldLabel(text: String, isFolded: Boolean, onFold: () -> Unit, modifier: Modifier = Modifier) {
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = modifier
            .heightIn(min = 40.dp)
            .clip(RoundedCornerShape(8.dp))
            .clickable(role = Role.Button, onClick = onFold)
            .semantics { if (isFolded) expand { onFold(); true } else collapse { onFold(); true } },
    ) {
        GroupLabel(
            text = text,
            case = LabelCase.AsWritten,
            icon = if (isFolded) R.drawable.ic_ui_chevron_right else R.drawable.ic_ui_chevron_down,
        )
    }
}

@Composable
fun VerbaCategoryEmpty(text: String = stringResource(R.string.verba_chat_category_empty)) {
    Text(
        text = text,
        fontSize = 13.sp,
        color = LocalAikuColors.current.textTertiary,
        modifier = Modifier.padding(horizontal = 20.dp, vertical = 4.dp),
    )
}

@Composable
private fun VerbaCategoryNameField(name: String, onNameChange: (String) -> Unit, buttonLabel: String, onSubmit: () -> Unit) {
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth().padding(vertical = 4.dp)) {
        PlainTextField(
            value = name,
            onValueChange = { onNameChange(VerbaChatCategoryRules.shortened(it)) },
            placeholder = stringResource(R.string.verba_chat_category_name),
            modifier = Modifier.weight(1f),
        )
        AikuButton(text = buttonLabel, onClick = onSubmit, enabled = VerbaChatCategoryRules.cleanName(name).isNotEmpty(), height = 46.dp)
    }
}

@Composable
fun VerbaMoveToCategorySheet(choice: VerbaCategoryChoice, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    VerbaMoveToCategorySheet(choice = choice, all = hub.categories, editor = rememberCategoryEditor(), onDismiss = onDismiss)
}

@Composable
fun VerbaMoveToCategorySheet(choice: VerbaCategoryChoice, all: List<VerbaChatCategory>, editor: VerbaCategoryEditor, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val categories = VerbaChatCategoryRules.inSection(all, choice.section)
    val current = VerbaChatCategoryRules.categoryOf(all, choice.section, choice.chatKey)
    var isNaming by remember { mutableStateOf(false) }
    var name by remember { mutableStateOf("") }

    AikuBottomSheet(title = stringResource(R.string.verba_chat_category_move), onDismiss = onDismiss) {
        Column {
            categories.forEach { category ->
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(14.dp),
                    modifier = Modifier
                        .fillMaxWidth()
                        .clip(RoundedCornerShape(10.dp))
                        .clickable(role = Role.Button) {
                            editor.moveChat(choice.chatKey, category.id)
                            onDismiss()
                        }
                        .heightIn(min = 48.dp)
                        .padding(horizontal = 8.dp),
                ) {
                    Icon(painter = painterResource(R.drawable.ic_verba_folder), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(22.dp))
                    Text(text = category.name, fontSize = 15.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                    if (category.id == current?.id) {
                        Icon(painter = painterResource(R.drawable.ic_ui_check), contentDescription = null, tint = colors.text, modifier = Modifier.size(18.dp))
                    }
                }
            }
            if (categories.isNotEmpty()) {
                RowDivider()
            }
            when {
                isNaming -> VerbaCategoryNameField(
                    name = name,
                    onNameChange = { name = it },
                    buttonLabel = stringResource(R.string.verba_chat_category_create),
                    onSubmit = {
                        if (editor.create(choice.section, name, choice.chatKey)) {
                            onDismiss()
                        }
                    },
                )
                VerbaChatCategoryRules.canAdd(all, choice.section) -> VerbaSheetAction(
                    icon = R.drawable.ic_verba_folder_plus,
                    label = stringResource(R.string.verba_chat_category_new),
                    onClick = { isNaming = true },
                )
            }
            if (current != null) {
                VerbaSheetAction(
                    icon = R.drawable.ic_verba_folder_minus,
                    label = stringResource(R.string.verba_chat_category_remove),
                    onClick = {
                        editor.moveChat(choice.chatKey, null)
                        onDismiss()
                    },
                )
            }
            Spacer(modifier = Modifier.padding(bottom = 8.dp))
        }
    }
}

@Composable
fun VerbaManageCategorySheet(categoryId: String, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    VerbaManageCategorySheet(
        categoryId = categoryId,
        all = hub.categories,
        editor = rememberCategoryEditor(),
        deleteNote = stringResource(R.string.verba_chat_category_delete_note),
        onDismiss = onDismiss,
    )
}

@Composable
fun VerbaManageCategorySheet(categoryId: String, all: List<VerbaChatCategory>, editor: VerbaCategoryEditor, deleteNote: String, onDismiss: () -> Unit) {
    val colors = LocalAikuColors.current
    val category = all.firstOrNull { it.id == categoryId }
    var name by remember(categoryId) { mutableStateOf(category?.name.orEmpty()) }
    var isDeleting by remember(categoryId) { mutableStateOf(false) }

    AikuBottomSheet(title = stringResource(R.string.verba_chat_category_title), onDismiss = onDismiss) {
        Column {
            VerbaCategoryNameField(
                name = name,
                onNameChange = { name = it },
                buttonLabel = stringResource(R.string.verba_chat_category_rename),
                onSubmit = {
                    editor.rename(categoryId, name)
                    onDismiss()
                },
            )
            if (VerbaChatCategoryRules.canMove(all, categoryId, -1)) {
                VerbaSheetAction(icon = R.drawable.ic_verba_arrow_up, label = stringResource(R.string.verba_chat_category_move_up), onClick = { editor.move(categoryId, -1) })
            }
            if (VerbaChatCategoryRules.canMove(all, categoryId, 1)) {
                VerbaSheetAction(icon = R.drawable.ic_verba_arrow_down, label = stringResource(R.string.verba_chat_category_move_down), onClick = { editor.move(categoryId, 1) })
            }
            RowDivider()
            VerbaSheetAction(
                icon = R.drawable.ic_ui_trash,
                label = stringResource(R.string.verba_chat_category_delete),
                tint = colors.danger,
                onClick = { isDeleting = true },
            )
            Text(text = deleteNote, fontSize = 12.sp, color = colors.textSecondary, modifier = Modifier.padding(horizontal = 8.dp))
            Spacer(modifier = Modifier.padding(bottom = 8.dp))
        }
    }
    if (isDeleting) {
        ConfirmDialog(
            title = stringResource(R.string.verba_chat_category_delete_title, category?.name.orEmpty()),
            body = deleteNote,
            confirmLabel = stringResource(R.string.verba_chat_category_delete),
            confirmLook = ButtonLook(ButtonStyle.Danger, R.drawable.ic_ui_trash).forConfirm(),
            onConfirm = {
                isDeleting = false
                editor.delete(categoryId)
                onDismiss()
            },
            onDismiss = { isDeleting = false },
        )
    }
}

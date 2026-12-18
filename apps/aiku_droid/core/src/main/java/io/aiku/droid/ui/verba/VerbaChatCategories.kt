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
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.LabelCase
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToastState
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlin.random.Random

class VerbaCategoryEditor(
    private val hub: VerbaHubController,
    private val toasts: ToastState,
    private val resources: Resources,
) {
    private val categories: List<VerbaChatCategory> get() = hub.state.value.categories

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
        hub.saveCategories(next) { reason -> toasts.show(reason ?: resources.getString(R.string.verba_change_failed), ToastKind.Error) }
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
    return remember(hub, toasts, resources) { VerbaCategoryEditor(hub, toasts, resources) }
}

data class VerbaCategoryChoice(val section: String, val chatKey: String)

@Composable
fun VerbaCategoryHeader(category: VerbaChatCategory, onOptions: () -> Unit) {
    val colors = LocalAikuColors.current
    val description = stringResource(R.string.verba_chat_category_options, category.name)
    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth().padding(start = 16.dp, end = 8.dp)) {
        GroupLabel(text = category.name, case = LabelCase.AsWritten, icon = R.drawable.ic_verba_folder, modifier = Modifier.weight(1f))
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
fun VerbaCategoryEmpty() {
    Text(
        text = stringResource(R.string.verba_chat_category_empty),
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
            onValueChange = { onNameChange(it.take(VerbaChatCategoryRules.NAME_LENGTH)) },
            placeholder = stringResource(R.string.verba_chat_category_name),
            modifier = Modifier.weight(1f),
        )
        AikuButton(text = buttonLabel, onClick = onSubmit, enabled = VerbaChatCategoryRules.cleanName(name).isNotEmpty(), height = 46.dp)
    }
}

@Composable
fun VerbaMoveToCategorySheet(choice: VerbaCategoryChoice, onDismiss: () -> Unit) {
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val editor = rememberCategoryEditor()
    val colors = LocalAikuColors.current
    val categories = hub.categoriesIn(choice.section)
    val current = VerbaChatCategoryRules.categoryOf(hub.categories, choice.section, choice.chatKey)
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
                VerbaChatCategoryRules.canAdd(hub.categories, choice.section) -> VerbaSheetAction(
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
    val editor = rememberCategoryEditor()
    val colors = LocalAikuColors.current
    val category = hub.categories.firstOrNull { it.id == categoryId }
    var name by remember(categoryId) { mutableStateOf(category?.name.orEmpty()) }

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
            if (VerbaChatCategoryRules.canMove(hub.categories, categoryId, -1)) {
                VerbaSheetAction(icon = R.drawable.ic_verba_arrow_up, label = stringResource(R.string.verba_chat_category_move_up), onClick = { editor.move(categoryId, -1) })
            }
            if (VerbaChatCategoryRules.canMove(hub.categories, categoryId, 1)) {
                VerbaSheetAction(icon = R.drawable.ic_verba_arrow_down, label = stringResource(R.string.verba_chat_category_move_down), onClick = { editor.move(categoryId, 1) })
            }
            RowDivider()
            VerbaSheetAction(
                icon = R.drawable.ic_ui_trash,
                label = stringResource(R.string.verba_chat_category_delete),
                tint = colors.danger,
                onClick = {
                    editor.delete(categoryId)
                    onDismiss()
                },
            )
            Text(text = stringResource(R.string.verba_chat_category_delete_note), fontSize = 12.sp, color = colors.textSecondary, modifier = Modifier.padding(horizontal = 8.dp))
            Spacer(modifier = Modifier.padding(bottom = 8.dp))
        }
    }
}

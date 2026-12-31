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
import androidx.compose.foundation.layout.size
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
import androidx.compose.ui.platform.LocalResources
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.data.api.VerbaConversation
import io.aiku.droid.data.api.VerbaSlackBookmark
import io.aiku.droid.data.api.VerbaSlackMember
import io.aiku.droid.data.api.addBookmark
import io.aiku.droid.data.api.editBookmark
import io.aiku.droid.data.api.removeBookmark
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.ButtonStyle
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.RowDivider
import io.aiku.droid.ui.components.ToastKind
import io.aiku.droid.ui.components.ToggleRow
import io.aiku.droid.ui.goodsout.extra.PlainTextField
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.coroutines.launch

data class VerbaBookmarkEdit(val bookmark: VerbaSlackBookmark?)

object VerbaBookmarkRules {
    private val webLink = Regex("^https?://[^\\s\"<>\\\\`]+$", RegexOption.IGNORE_CASE)

    fun linkOf(typed: String): String {
        val trimmed = typed.trim()
        return if (trimmed.isEmpty() || trimmed.contains("://")) trimmed else "https://$trimmed"
    }

    fun isValid(title: String, link: String): Boolean = title.isNotBlank() && title.trim().length <= MAX_TITLE && webLink.matches(linkOf(link))

    const val MAX_TITLE = 200
}

@Composable
private fun DeskPanel(content: @Composable () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape)) { content() }
}

@Composable
fun VerbaBookmarkList(
    bookmarks: List<VerbaSlackBookmark>,
    canChange: Boolean,
    onOpen: (VerbaSlackBookmark) -> Unit,
    onEdit: (VerbaSlackBookmark) -> Unit,
    onAdd: () -> Unit,
) {
    if (bookmarks.isEmpty() && !canChange) {
        return
    }
    val colors = LocalAikuColors.current
    GroupLabel(text = stringResource(R.string.verba_bookmarks))
    DeskPanel {
        bookmarks.forEachIndexed { index, bookmark ->
            if (index > 0) {
                RowDivider()
            }
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                modifier = Modifier.fillMaxWidth().clickable(role = Role.Button, enabled = bookmark.url != null) { onOpen(bookmark) }.heightIn(min = 52.dp).padding(start = 14.dp, end = 4.dp, top = 6.dp, bottom = 6.dp),
            ) {
                Icon(painter = painterResource(R.drawable.ic_verba_bookmark), contentDescription = null, tint = colors.textSecondary, modifier = Modifier.size(18.dp))
                Column(modifier = Modifier.weight(1f)) {
                    Text(text = bookmark.title, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    bookmark.url?.let { Text(text = it, fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis) }
                }
                if (canChange) {
                    HeaderlessIcon(icon = R.drawable.ic_ui_edit, description = stringResource(R.string.verba_bookmark_edit, bookmark.title), onClick = { onEdit(bookmark) })
                }
            }
        }
        if (canChange) {
            if (bookmarks.isNotEmpty()) {
                RowDivider()
            }
            Text(
                text = stringResource(R.string.verba_bookmark_add),
                fontWeight = FontWeight.SemiBold,
                color = colors.link,
                modifier = Modifier.fillMaxWidth().clickable(role = Role.Button, onClick = onAdd).padding(horizontal = 14.dp, vertical = 14.dp),
            )
        }
    }
}

@Composable
fun VerbaBookmarkSheet(channelId: Long, bookmark: VerbaSlackBookmark?, onSaved: (List<VerbaSlackBookmark>) -> Unit, onDismiss: () -> Unit) {
    val client = LocalVerbaClient.current
    val toasts = LocalToasts.current
    val resources = LocalResources.current
    val colors = LocalAikuColors.current
    val scope = rememberCoroutineScope()
    var title by remember { mutableStateOf(bookmark?.title.orEmpty()) }
    var link by remember { mutableStateOf(bookmark?.url.orEmpty()) }
    var isSaving by remember { mutableStateOf(false) }
    var problem by remember { mutableStateOf<String?>(null) }
    val finish = { result: GoodsOutResult<List<VerbaSlackBookmark>>, done: Int ->
        isSaving = false
        if (result is GoodsOutResult.Loaded) {
            onSaved(result.value)
            toasts.show(resources.getString(done), ToastKind.Success)
            onDismiss()
        } else {
            problem = (VerbaChatViewModel.changeOutcomeOf(result) as? VerbaChangeOutcome.Refused)?.reason ?: resources.getString(R.string.verba_bookmark_failed)
        }
    }

    AikuBottomSheet(
        title = stringResource(if (bookmark == null) R.string.verba_bookmark_add else R.string.verba_bookmark_edit_title),
        onDismiss = onDismiss,
        footer = {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth()) {
                if (bookmark != null) {
                    AikuButton(
                        text = stringResource(R.string.verba_bookmark_remove),
                        style = ButtonStyle.Danger,
                        enabled = !isSaving,
                        modifier = Modifier.weight(1f),
                        onClick = {
                            isSaving = true
                            scope.launch { finish(client.removeBookmark(channelId, bookmark.id), R.string.verba_bookmark_removed) }
                        },
                    )
                }
                AikuButton(
                    text = stringResource(R.string.verba_edit_save),
                    enabled = VerbaBookmarkRules.isValid(title, link),
                    isLoading = isSaving,
                    modifier = Modifier.weight(1f),
                    onClick = {
                        isSaving = true
                        problem = null
                        val url = VerbaBookmarkRules.linkOf(link)
                        scope.launch {
                            val result = if (bookmark == null) client.addBookmark(channelId, title, url) else client.editBookmark(channelId, bookmark.id, title, url)
                            finish(result, R.string.verba_bookmark_saved)
                        }
                    },
                )
            }
        },
    ) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(text = stringResource(R.string.verba_bookmark_title), fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.textSecondary)
            PlainTextField(value = title, onValueChange = { title = it.take(VerbaBookmarkRules.MAX_TITLE) })
            Text(text = stringResource(R.string.verba_bookmark_link), fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = colors.textSecondary)
            PlainTextField(value = link, onValueChange = { link = it }, placeholder = "https://")
            problem?.let { Text(text = it, fontSize = 13.sp, color = colors.danger) }
        }
    }
}

@Composable
fun VerbaGroupPeopleCard(
    conversation: VerbaConversation,
    onAddPeople: () -> Unit,
    onOpenChange: (Boolean) -> Unit,
    onLeave: () -> Unit,
    isBusy: Boolean = false,
    onMembersInviteChange: (Boolean) -> Unit = {},
) {
    val colors = LocalAikuColors.current
    val canLeave = VerbaGroupRules.canLeave(conversation)
    if (!conversation.canInvite && !canLeave) {
        return
    }
    GroupLabel(text = stringResource(R.string.verba_people))
    DeskPanel {
        if (conversation.canInvite) {
            Column(modifier = Modifier.padding(horizontal = 6.dp)) {
                VerbaSheetAction(icon = R.drawable.ic_verba_person_add, label = stringResource(R.string.verba_add_people), onClick = onAddPeople)
            }
            RowDivider()
            Column(modifier = Modifier.padding(horizontal = 14.dp, vertical = 6.dp)) {
                ToggleRow(
                    label = stringResource(R.string.verba_open_to_everyone),
                    description = stringResource(R.string.verba_open_to_everyone_note),
                    checked = conversation.isOpen,
                    onCheckedChange = onOpenChange,
                    enabled = !isBusy,
                )
            }
            if (conversation.canManage) {
                val mayInvite = VerbaDeskCreatorRules.mayMembersInvite(conversation)
                RowDivider()
                Column(modifier = Modifier.padding(horizontal = 14.dp, vertical = 6.dp)) {
                    ToggleRow(
                        label = stringResource(R.string.verba_desk_members_invite),
                        description = stringResource(if (mayInvite) R.string.verba_desk_members_invite_on else R.string.verba_desk_members_invite_off),
                        checked = mayInvite,
                        onCheckedChange = onMembersInviteChange,
                        enabled = !isBusy,
                    )
                }
            }
        }
        if (canLeave) {
            if (conversation.canInvite) {
                RowDivider()
            }
            Column(modifier = Modifier.padding(horizontal = 6.dp)) {
                VerbaSheetAction(icon = R.drawable.ic_fa_sign_out, label = stringResource(R.string.verba_desk_leave), onClick = onLeave, tint = colors.danger)
            }
        }
    }
}

@Composable
fun VerbaSlackMemberList(members: List<VerbaSlackMember>, hub: VerbaHubState, onOpen: (Long) -> Unit) {
    val colors = LocalAikuColors.current
    DeskPanel {
        members.forEachIndexed { index, member ->
            if (index > 0) {
                RowDivider()
            }
            val userId = member.userId
            val name = userId?.let { hub.nameOf(it, member.name) } ?: member.name
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(12.dp),
                modifier = Modifier
                    .fillMaxWidth()
                    .clickable(role = Role.Button, enabled = userId != null) { userId?.let(onOpen) }
                    .heightIn(min = 56.dp)
                    .padding(horizontal = 14.dp, vertical = 8.dp),
            ) {
                VerbaAvatar(name = name, url = member.avatar?.url ?: userId?.let { hub.avatarOf(it) }, size = 36.dp)
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.weight(1f)) {
                    Text(text = name, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f, fill = false))
                    VerbaStatusMarks(marks = hub.nameMarksOf(userId.takeUnless { member.isBot }))
                }
                if (member.isBot) {
                    VerbaTag(text = stringResource(R.string.verba_bot_tag))
                }
            }
        }
    }
}

package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.data.api.VerbaSlackMentionable
import io.aiku.droid.ui.components.AikuBottomSheet
import io.aiku.droid.ui.components.ConfirmDialog
import io.aiku.droid.ui.theme.LocalAikuColors

object VerbaSlackMentions {
    const val MARK = ''
    const val EVERYONE_CONFIRM_ABOVE = 6
    const val NOTIFY_EVERYONE = "notify_everyone"
    const val HERE = "!here"
    const val CHANNEL = "!channel"
    private const val MAX_SUGGESTIONS = 6
    private const val NAME_ENDS = "(?![\\p{L}\\p{N}_])"

    fun queryOf(draft: String): String? = VerbaMentions.queryOf(draft)

    fun matches(people: List<VerbaSlackMentionable>, query: String, nameOf: (String) -> String = { it }): List<VerbaSlackMentionable> =
        people.filter { person -> person.label.contains(query, ignoreCase = true) || nameOf(person.label).contains(query, ignoreCase = true) || person.id.removePrefix("!").startsWith(query, ignoreCase = true) }
            .take(MAX_SUGGESTIONS)

    fun labelOf(person: VerbaSlackMentionable): String = person.label.ifBlank { person.id.removePrefix("!") }

    fun insert(draft: String, person: VerbaSlackMentionable): String {
        val at = draft.lastIndexOf('@')
        if (at < 0) {
            return draft
        }
        return draft.substring(0, at) + "@" + labelOf(person) + " "
    }

    fun tokenOf(person: VerbaSlackMentionable): String = "$MARK" + (if (person.id.startsWith("!")) person.id else "@" + person.id) + "$MARK"

    fun encode(text: String, chosen: Collection<VerbaSlackMentionable>): String =
        replaceNames(text, chosen.distinctBy { it.id }.map { "@" + labelOf(it) to tokenOf(it) })

    fun replaceNames(text: String, codes: List<Pair<String, String>>): String {
        if (codes.isEmpty()) {
            return text
        }
        val codeByName = codes.reversed().toMap()
        val names = codeByName.keys.sortedByDescending { it.length }.joinToString("|") { Regex.escape(it) }
        return Regex("(?:$names)$NAME_ENDS").replace(text) { found -> codeByName.getValue(found.value) }
    }

    fun mentionsEveryone(encoded: String): Boolean = "$MARK$HERE$MARK" in encoded || "$MARK$CHANNEL$MARK" in encoded

    fun needsEveryoneConfirm(encoded: String, memberCount: Int?): Boolean {
        if (!mentionsEveryone(encoded)) {
            return false
        }
        val members = memberCount ?: 0
        return members == 0 || members > EVERYONE_CONFIRM_ABOVE
    }

    fun stillChosen(draft: String, chosen: Collection<VerbaSlackMentionable>): List<VerbaSlackMentionable> =
        chosen.filter { ("@" + labelOf(it)) in draft }
}

@Composable
fun VerbaEmojiButton(onPick: (String) -> Unit) {
    var isOpen by remember { mutableStateOf(false) }
    HeaderlessIcon(icon = R.drawable.ic_verba_smile, description = stringResource(R.string.verba_emoji), onClick = { isOpen = true })
    if (isOpen) {
        AikuBottomSheet(title = stringResource(R.string.verba_emoji), onDismiss = { isOpen = false }) {
            VerbaReactionPicker(onPick = { emoji ->
                onPick(emoji)
                isOpen = false
            })
        }
    }
}

@Composable
fun VerbaSlackMentionSuggestions(matches: List<VerbaSlackMentionable>, hub: VerbaHubState, onPick: (VerbaSlackMentionable) -> Unit) {
    val colors = LocalAikuColors.current
    Column(modifier = Modifier.fillMaxWidth().background(colors.surface).padding(vertical = 4.dp)) {
        matches.forEach { person ->
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(8.dp),
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = 44.dp)
                    .clickable(role = Role.Button) { onPick(person) }
                    .padding(horizontal = 16.dp),
            ) {
                val label = VerbaSlackMentions.labelOf(person)
                val name = hub.nameOf(null, label)
                Text(text = "@$label", fontSize = 14.sp, fontWeight = FontWeight.SemiBold, color = colors.text)
                if (name != label) {
                    Text(text = name, fontSize = 14.sp, color = colors.textSecondary)
                }
            }
        }
    }
}

@Composable
fun VerbaNotifyEveryoneDialog(onConfirm: () -> Unit, onDismiss: () -> Unit) {
    ConfirmDialog(
        title = stringResource(R.string.verba_everyone_title),
        body = stringResource(R.string.verba_everyone_body),
        confirmLabel = stringResource(R.string.verba_everyone_confirm),
        onConfirm = onConfirm,
        onDismiss = onDismiss,
        dismissLabel = stringResource(R.string.verba_cancel),
    )
}

package io.aiku.droid.ui.verba

import androidx.annotation.StringRes
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.components.FilterChips
import io.aiku.droid.ui.components.FilterOption
import io.aiku.droid.ui.theme.LocalAikuColors

enum class VerbaReactionGroup(@StringRes val label: Int, val emojis: List<String>) {
    Status(
        R.string.verba_status,
        listOf("💬", "📅", "🍽️", "🍴", "☕", "🏠", "🏢", "💻", "🎧", "📞", "📦", "🚚", "🛠️", "📚", "🎓", "🚗", "🚕", "🚌", "🚆", "🛵", "🚲", "🚶", "✈️", "🧳", "🌴", "🏖️", "🏕️", "🤒", "😷", "🏥", "🦷", "👶", "🏫", "🏋️", "🏃", "⚽", "🎮", "😴", "🎂", "🎄", "⛔", "⏳", "🎯"),
    ),
    Smileys(
        R.string.verba_reactions_smileys,
        listOf("😀", "😃", "😄", "😁", "😆", "😅", "🤣", "😂", "🙂", "😉", "😊", "😇", "🥰", "😍", "😘", "😋", "😜", "🤪", "🤨", "🧐", "😎", "🥳", "😏", "😒", "😞", "😔", "😢", "😭", "😤", "😠", "🤯", "😳", "🥶", "😱", "🤗", "🤔", "🤫", "😴", "🤤", "🙄"),
    ),
    Gestures(
        R.string.verba_reactions_gestures,
        listOf("👍", "👎", "👏", "🙌", "🙏", "👀", "💪", "🤝", "✌️", "🤞", "👌", "🤙", "👋", "🫡", "✋", "🤷", "🤦", "🫶"),
    ),
    Work(
        R.string.verba_reactions_work,
        listOf("✅", "❌", "⚠️", "🔥", "💯", "🎉", "📦", "🚚", "🏷️", "📋", "🔧", "🧹", "⏰", "📞", "💬", "🛒", "✍️", "🔍", "🚀", "⭐", "💡", "🧠", "😮‍💨", "☕"),
    ),
    Hearts(
        R.string.verba_reactions_hearts,
        listOf("❤️", "🧡", "💛", "💚", "💙", "💜", "🖤", "🤍", "💔", "💕"),
    ),
    Custom(R.string.verba_emoji_custom, VerbaCustomEmoji.names.map(VerbaCustomEmoji::codeOf));

    companion object {
        fun shown(isForStatus: Boolean): List<VerbaReactionGroup> = entries.filter { it != if (isForStatus) Custom else Status }
    }
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaReactionPicker(onPick: (String) -> Unit, modifier: Modifier = Modifier, query: String = "", isForStatus: Boolean = false) {
    var group by rememberSaveable { mutableIntStateOf(0) }
    val groups = VerbaReactionGroup.shown(isForStatus)
    val found = remember(query, isForStatus) { if (query.isBlank()) null else VerbaEmojiNames.found(query, hasCustom = !isForStatus) }

    Column(verticalArrangement = Arrangement.spacedBy(12.dp), modifier = modifier.fillMaxWidth().padding(vertical = 8.dp)) {
        if (found == null) {
            FilterChips(options = groups.map { FilterOption(stringResource(it.label)) }, selectedIndex = group, onSelect = { group = it })
        }
        if (found?.isEmpty() == true) {
            Text(text = stringResource(R.string.verba_emoji_none), fontSize = 14.sp, color = LocalAikuColors.current.textSecondary)
        }
        FlowRow(horizontalArrangement = Arrangement.spacedBy(4.dp), verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.fillMaxWidth()) {
            (found ?: groups[group].emojis).forEach { emoji ->
                Box(
                    contentAlignment = Alignment.Center,
                    modifier = Modifier
                        .size(48.dp)
                        .clip(CircleShape)
                        .clickable(role = Role.Button, onClickLabel = emoji) { onPick(emoji) },
                ) {
                    VerbaEmojiGlyph(emoji = emoji, fontSize = 26.sp)
                }
            }
        }
    }
}

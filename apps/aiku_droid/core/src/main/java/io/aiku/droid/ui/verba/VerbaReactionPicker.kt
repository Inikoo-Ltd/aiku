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

enum class VerbaReactionGroup(@StringRes val label: Int, val emojis: List<String>) {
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
    Custom(R.string.verba_emoji_custom, VerbaCustomEmoji.names.map(VerbaCustomEmoji::codeOf)),
}

@OptIn(ExperimentalLayoutApi::class)
@Composable
fun VerbaReactionPicker(onPick: (String) -> Unit, modifier: Modifier = Modifier) {
    var group by rememberSaveable { mutableIntStateOf(0) }
    val groups = VerbaReactionGroup.entries

    Column(verticalArrangement = Arrangement.spacedBy(12.dp), modifier = modifier.fillMaxWidth().padding(vertical = 8.dp)) {
        FilterChips(options = groups.map { FilterOption(stringResource(it.label)) }, selectedIndex = group, onSelect = { group = it })
        FlowRow(horizontalArrangement = Arrangement.spacedBy(4.dp), verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.fillMaxWidth()) {
            groups[group].emojis.forEach { emoji ->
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

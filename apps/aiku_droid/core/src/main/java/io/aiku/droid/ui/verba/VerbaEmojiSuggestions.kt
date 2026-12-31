package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaEmojiSuggestions(draft: String, onDraft: (String) -> Unit) {
    val query = VerbaEmojiNames.queryOf(draft) ?: return
    val matches = VerbaEmojiNames.matching(query)
    if (matches.isEmpty()) {
        return
    }
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(999.dp)
    Column(verticalArrangement = Arrangement.spacedBy(4.dp), modifier = Modifier.fillMaxWidth().background(colors.surface).padding(top = 8.dp)) {
        Text(text = stringResource(R.string.verba_emoji_matching, ":$query"), fontSize = 12.sp, color = colors.textSecondary, modifier = Modifier.padding(horizontal = 16.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 12.dp)) {
            matches.forEach { match ->
                Row(
                    verticalAlignment = Alignment.CenterVertically,
                    horizontalArrangement = Arrangement.spacedBy(6.dp),
                    modifier = Modifier
                        .clip(shape)
                        .border(1.dp, colors.border, shape)
                        .clickable(role = Role.Button) { onDraft(VerbaEmojiNames.insert(draft, match.emoji)) }
                        .heightIn(min = 44.dp)
                        .padding(horizontal = 12.dp),
                ) {
                    VerbaEmojiGlyph(emoji = match.emoji, fontSize = 20.sp)
                    Text(text = match.name, fontSize = 13.sp, color = colors.text)
                }
            }
        }
    }
}

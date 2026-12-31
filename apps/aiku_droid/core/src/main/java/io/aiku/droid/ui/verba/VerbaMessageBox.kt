package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.semantics.stateDescription
import androidx.compose.ui.text.TextRange
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.TextFieldValue
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.components.animateFocusProgress
import io.aiku.droid.ui.components.focusHalo
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaTextLimitLine(text: String, limit: VerbaTextLimit, modifier: Modifier = Modifier) {
    if (!limit.isShownFor(text)) {
        return
    }
    val colors = LocalAikuColors.current
    val isTooLong = limit.isTooLong(text)
    Text(
        text = stringResource(if (isTooLong) R.string.verba_text_too_long else R.string.verba_text_length, VerbaTextLimit.countOf(text), limit.max),
        fontSize = 12.sp,
        color = if (isTooLong) colors.danger else colors.textSecondary,
        modifier = modifier,
    )
}

@Composable
fun VerbaMessageBox(
    draft: String,
    onDraft: (String) -> Unit,
    placeholder: String,
    flavour: VerbaFormatFlavour,
    onAttach: () -> Unit,
    onGif: (String) -> Unit,
    modifier: Modifier = Modifier,
    limit: VerbaTextLimit = VerbaTextLimit.Slack,
    trailing: @Composable RowScope.() -> Unit,
) {
    val colors = LocalAikuColors.current
    var held by remember { mutableStateOf(TextFieldValue(draft, TextRange(draft.length))) }
    val field = if (held.text == draft) held else TextFieldValue(draft, TextRange(draft.length))
    val change = { value: TextFieldValue ->
        held = value
        if (value.text != draft) {
            onDraft(value.text)
        }
    }
    val place = { formatted: VerbaFormatted -> change(TextFieldValue(formatted.text, TextRange(formatted.start, formatted.end))) }
    var isFormatting by rememberSaveable { mutableStateOf(false) }
    var linkDraft by remember { mutableStateOf<VerbaLinkDraft?>(null) }
    val interactions = remember { MutableInteractionSource() }
    val isFocused by interactions.collectIsFocusedAsState()
    val focusProgress = animateFocusProgress(isFocused)
    val shape = RoundedCornerShape(BOX_RADIUS.dp)

    Column(
        modifier = modifier
            .fillMaxWidth()
            .padding(horizontal = 10.dp, vertical = 8.dp)
            .focusHalo(progress = focusProgress, color = colors.focus, cornerRadius = BOX_RADIUS.dp)
            .clip(shape)
            .background(colors.background)
            .border(1.dp, lerp(colors.border, colors.focus, focusProgress), shape),
    ) {
        if (isFormatting) {
            VerbaFormatBar(
                onFormat = { format -> place(VerbaFormatting.apply(format, flavour, field.text, field.selection.start, field.selection.end)) },
                onLink = if (flavour == VerbaFormatFlavour.Verba) {
                    { linkDraft = VerbaLinkMarkup.draftOf(field.text, field.selection.start, field.selection.end) }
                } else {
                    null
                },
            )
        }
        BasicTextField(
            value = field,
            onValueChange = change,
            textStyle = TextStyle(fontSize = 15.sp, color = colors.text),
            cursorBrush = SolidColor(colors.focus),
            maxLines = 6,
            interactionSource = interactions,
            decorationBox = { inner ->
                Box(contentAlignment = Alignment.CenterStart, modifier = Modifier.padding(horizontal = 12.dp, vertical = 8.dp)) {
                    if (field.text.isEmpty()) {
                        Text(text = placeholder, fontSize = 15.sp, color = colors.textTertiary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    inner()
                }
            },
            modifier = Modifier.fillMaxWidth().heightIn(min = 40.dp),
        )
        VerbaTextLimitLine(text = draft, limit = limit, modifier = Modifier.padding(horizontal = 12.dp, vertical = 2.dp))
        Row(
            verticalAlignment = Alignment.CenterVertically,
            modifier = Modifier.fillMaxWidth().padding(start = 2.dp, end = 6.dp, bottom = 4.dp),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f).horizontalScroll(rememberScrollState())) {
                HeaderlessIcon(icon = R.drawable.ic_ui_plus, description = stringResource(R.string.verba_chat_add), onClick = onAttach)
                VerbaFormattingToggle(isOn = isFormatting, onToggle = { isFormatting = !isFormatting })
                VerbaEmojiButton(onPick = { emoji -> place(VerbaFormatting.insert(field.text, field.selection.start, field.selection.end, VerbaCustomEmoji.spaced(emoji, field.text.take(field.selection.min)))) })
                HeaderlessIcon(
                    icon = R.drawable.ic_verba_at,
                    description = stringResource(R.string.verba_mention_someone),
                    onClick = { place(VerbaFormatting.mentionStart(field.text, field.selection.start, field.selection.end)) },
                )
                VerbaGifButton(onPick = onGif)
            }
            trailing()
        }
    }
    linkDraft?.let { link ->
        VerbaLinkSheet(
            draft = link,
            onAdd = { markup ->
                place(VerbaFormatting.insert(field.text, link.start, link.end, "$markup "))
                linkDraft = null
            },
            onDismiss = { linkDraft = null },
        )
    }
}

@Composable
private fun VerbaFormattingToggle(isOn: Boolean, onToggle: () -> Unit) {
    val colors = LocalAikuColors.current
    val label = stringResource(R.string.verba_formatting)
    val state = stringResource(if (isOn) R.string.verba_formatting_shown else R.string.verba_formatting_hidden)
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .size(40.dp)
            .padding(3.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (isOn) colors.surfaceMuted else Color.Transparent)
            .clickable(role = Role.Button, onClick = onToggle)
            .semantics {
                contentDescription = label
                stateDescription = state
            },
    ) {
        Text(
            text = stringResource(R.string.verba_formatting_glyph),
            fontSize = 14.sp,
            fontWeight = FontWeight.Bold,
            textDecoration = TextDecoration.Underline,
            color = if (isOn) colors.text else colors.textSecondary,
        )
    }
}

@Composable
private fun VerbaFormatBar(onFormat: (VerbaFormat) -> Unit, onLink: (() -> Unit)?) {
    val colors = LocalAikuColors.current
    Row(
        verticalAlignment = Alignment.CenterVertically,
        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()).padding(horizontal = 4.dp),
    ) {
        VerbaFormatting.groups.forEachIndexed { index, group ->
            if (index > 0) {
                Box(modifier = Modifier.padding(horizontal = 4.dp).width(1.dp).height(18.dp).background(colors.border))
            }
            group.forEach { format ->
                VerbaFormatButton(icon = format.icon, label = stringResource(format.label), onClick = { onFormat(format) })
                if (format == VerbaFormat.Strike && onLink != null) {
                    VerbaFormatButton(icon = R.drawable.ic_verba_link, label = stringResource(R.string.verba_format_link), onClick = onLink)
                }
            }
        }
    }
}

@Composable
private fun VerbaFormatButton(icon: Int, label: String, onClick: () -> Unit) {
    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .size(40.dp)
            .clip(RoundedCornerShape(8.dp))
            .clickable(role = Role.Button, onClickLabel = label, onClick = onClick),
    ) {
        Icon(painter = painterResource(icon), contentDescription = label, tint = LocalAikuColors.current.textSecondary, modifier = Modifier.size(20.dp))
    }
}

private const val BOX_RADIUS = 12

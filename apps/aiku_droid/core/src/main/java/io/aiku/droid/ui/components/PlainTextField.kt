package io.aiku.droid.ui.components

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.ui.theme.Inter
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun PlainTextField(
    value: String,
    onValueChange: (String) -> Unit,
    modifier: Modifier = Modifier,
    placeholder: String? = null,
    isMultiLine: Boolean = false,
    minHeight: Dp = 46.dp,
) {
    val colors = LocalAikuColors.current
    val fieldInteraction = remember { MutableInteractionSource() }
    val isFieldFocused by fieldInteraction.collectIsFocusedAsState()
    val fieldFocusProgress = animateFocusProgress(isFieldFocused)

    BasicTextField(
        value = value,
        onValueChange = onValueChange,
        singleLine = !isMultiLine,
        minLines = if (isMultiLine) 2 else 1,
        textStyle = TextStyle(fontFamily = Inter, fontSize = 15.sp, color = colors.text),
        cursorBrush = SolidColor(colors.primary),
        interactionSource = fieldInteraction,
        modifier = modifier.fillMaxWidth(),
        decorationBox = { inner ->
            Box(
                contentAlignment = if (isMultiLine) Alignment.TopStart else Alignment.CenterStart,
                modifier = Modifier
                    .fillMaxWidth()
                    .heightIn(min = minHeight)
                    .focusHalo(progress = fieldFocusProgress, color = colors.focus, cornerRadius = 8.dp)
                    .clip(ControlShape)
                    .background(colors.surface)
                    .border(1.dp, lerp(colors.borderStrong, colors.focus, fieldFocusProgress), ControlShape)
                    .padding(horizontal = 12.dp, vertical = 10.dp),
            ) {
                if (value.isEmpty() && placeholder != null) {
                    Text(text = placeholder, fontSize = 15.sp, color = colors.textQuaternary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
                inner()
            }
        },
    )
}

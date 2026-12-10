package io.aiku.droid.ui.verba

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.size
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import io.aiku.droid.ui.theme.LocalAikuColors

@Composable
fun VerbaLogo(tint: Color, hasUnread: Boolean, modifier: Modifier = Modifier, size: Dp = 24.dp) {
    val unreadColour = LocalAikuColors.current.dangerDot
    Canvas(modifier = modifier.size(size)) {
        val scale = this.size.minDimension / LOGO_BOX
        drawCircle(color = tint, radius = FIRST_RADIUS * scale, center = Offset(FIRST_X * scale, FIRST_Y * scale))
        drawCircle(
            color = if (hasUnread) unreadColour else tint.copy(alpha = QUIET_ALPHA),
            radius = SECOND_RADIUS * scale,
            center = Offset(SECOND_X * scale, SECOND_Y * scale),
        )
    }
}

private const val LOGO_BOX = 100f
private const val FIRST_X = 38f
private const val FIRST_Y = 41f
private const val FIRST_RADIUS = 30f
private const val SECOND_X = 66f
private const val SECOND_Y = 60f
private const val SECOND_RADIUS = 27f
private const val QUIET_ALPHA = 0.55f

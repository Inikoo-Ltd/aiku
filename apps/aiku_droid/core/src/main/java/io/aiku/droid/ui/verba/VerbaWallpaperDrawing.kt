package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.drawBehind
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.drawscope.DrawScope
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.graphics.luminance
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.data.api.VerbaSettings
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlin.math.PI
import kotlin.math.sin

object VerbaWallpaperKeys {
    const val NONE = "none"
    const val DOTS = "dots"
    const val WAVES = "waves"
    const val WATERCOLOUR = "watercolour"
    const val SNOW = "snow"

    fun isShown(key: String?): Boolean = !key.isNullOrBlank() && key != NONE

    fun hexOf(colour: String?, settings: VerbaSettings?): String? =
        colour?.takeIf { isShown(it) }?.let { key -> settings?.wallpaper?.colours?.firstOrNull { it.key == key }?.hex }

    fun parseHex(hex: String?): Color? = hex?.takeIf { it.matches(HEX) }?.let { Color(android.graphics.Color.parseColor(it)) }

    private val HEX = Regex("^#[0-9a-fA-F]{6}$")
}

data class VerbaWallpaperLook(val fill: Color?, val ink: Color, val pattern: String?, val lights: List<Color>)

@Composable
fun rememberVerbaWallpaperLook(pattern: String?, colour: String?, settings: VerbaSettings?): VerbaWallpaperLook {
    val colors = LocalAikuColors.current
    val isDark = colors.background.luminance() < DARK_BACKGROUND
    val chosen = VerbaWallpaperKeys.parseHex(VerbaWallpaperKeys.hexOf(colour, settings))
    val fill = chosen?.let { if (isDark) lerp(colors.background, it, DARK_TINT) else it }
    return VerbaWallpaperLook(
        fill = fill,
        ink = colors.borderStrong.copy(alpha = PATTERN_ALPHA),
        pattern = pattern?.takeIf { VerbaWallpaperKeys.isShown(it) },
        lights = listOf(colors.warn, colors.link, colors.success, colors.dangerDot, colors.orange),
    )
}

fun Modifier.drawVerbaWallpaper(look: VerbaWallpaperLook): Modifier = drawBehind {
    look.fill?.let { drawRect(it) }
    when (look.pattern) {
        VerbaWallpaperKeys.DOTS -> drawDots(look.ink)
        VerbaWallpaperKeys.WAVES -> drawWaves(look.ink)
        VerbaWallpaperKeys.WATERCOLOUR -> drawWatercolour(look.lights)
        VerbaWallpaperKeys.SNOW -> drawWinterLights(look.lights, look.ink)
    }
}

private fun DrawScope.drawDots(ink: Color) {
    val step = 18.dp.toPx()
    val radius = 1.5.dp.toPx()
    var y = step / 2
    var row = 0
    while (y < size.height) {
        var x = if (row % 2 == 0) step / 2 else step
        while (x < size.width) {
            drawCircle(ink, radius, Offset(x, y))
            x += step
        }
        y += step
        row += 1
    }
}

private fun DrawScope.drawWaves(ink: Color) {
    val gap = 28.dp.toPx()
    val amplitude = 5.dp.toPx()
    val length = 64.dp.toPx()
    val stroke = Stroke(width = 1.2.dp.toPx())
    var base = gap / 2
    while (base < size.height + gap) {
        val path = Path()
        var x = 0f
        path.moveTo(0f, base)
        while (x <= size.width) {
            path.lineTo(x, base + amplitude * sin((x / length) * 2 * PI).toFloat())
            x += 4.dp.toPx()
        }
        drawPath(path, ink, style = stroke)
        base += gap
    }
}

private fun DrawScope.drawWatercolour(lights: List<Color>) {
    val spots = listOf(Offset(0.15f, 0.2f), Offset(0.85f, 0.35f), Offset(0.3f, 0.75f), Offset(0.9f, 0.9f))
    spots.forEachIndexed { index, spot ->
        val centre = Offset(size.width * spot.x, size.height * spot.y)
        val radius = size.minDimension * WATERCOLOUR_RADIUS
        val colour = lights[index % lights.size].copy(alpha = WATERCOLOUR_ALPHA)
        drawCircle(brush = Brush.radialGradient(listOf(colour, Color.Transparent), center = centre, radius = radius), radius = radius, center = centre)
    }
}

private fun DrawScope.drawWinterLights(lights: List<Color>, ink: Color) {
    val wire = Path()
    val sag = 18.dp.toPx()
    val span = size.width / LIGHTS_PER_ROW
    val rows = (size.height / ROW_SPACING.dp.toPx()).toInt() + 1
    for (row in 0 until rows) {
        val top = row * ROW_SPACING.dp.toPx() + 12.dp.toPx()
        wire.reset()
        wire.moveTo(0f, top)
        for (bulb in 0 until LIGHTS_PER_ROW) {
            val start = bulb * span
            wire.quadraticTo(start + span / 2, top + sag, start + span, top)
        }
        drawPath(wire, ink, style = Stroke(width = 1.dp.toPx()))
        for (bulb in 0 until LIGHTS_PER_ROW) {
            val centre = Offset(bulb * span + span / 2, top + sag / 2)
            val colour = lights[(bulb + row) % lights.size]
            drawCircle(colour.copy(alpha = LIGHT_GLOW_ALPHA), 7.dp.toPx(), centre)
            drawCircle(colour.copy(alpha = LIGHT_ALPHA), 3.dp.toPx(), centre)
        }
    }
}

@Composable
fun VerbaWallpaperPreview(pattern: String?, colour: String?, settings: VerbaSettings?, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val look = rememberVerbaWallpaperLook(pattern, colour, settings)
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = modifier
            .fillMaxWidth()
            .height(140.dp)
            .clip(shape)
            .background(colors.background)
            .drawVerbaWallpaper(look)
            .border(1.dp, colors.border, shape)
            .padding(12.dp),
    ) {
        PreviewBubble(text = androidx.compose.ui.res.stringResource(io.aiku.droid.R.string.verba_wallpaper_preview_them), isMine = false)
        PreviewBubble(text = androidx.compose.ui.res.stringResource(io.aiku.droid.R.string.verba_wallpaper_preview_me), isMine = true, settings = settings)
    }
}

@Composable
private fun PreviewBubble(text: String, isMine: Boolean, settings: VerbaSettings? = null) {
    val colors = LocalAikuColors.current
    val fill = if (isMine) ownBubbleColour(settings) else colors.surface
    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = if (isMine) Arrangement.End else Arrangement.Start) {
        Text(
            text = text,
            fontSize = 13.sp,
            color = if (isMine) textOn(fill) else colors.text,
            modifier = Modifier
                .clip(RoundedCornerShape(12.dp))
                .background(fill)
                .border(1.dp, if (isMine) fill else colors.border, RoundedCornerShape(12.dp))
                .padding(horizontal = 10.dp, vertical = 6.dp),
        )
    }
}

@Composable
fun VerbaWallpaperChoices(
    settings: VerbaSettings?,
    pattern: String,
    colour: String,
    onPattern: (String) -> Unit,
    onColour: (String) -> Unit,
    patternLabel: String,
    colourLabel: String,
    noneLabel: String,
) {
    val colors = LocalAikuColors.current
    val patterns = listOf(VerbaWallpaperKeys.NONE to noneLabel) + settings?.wallpaper?.patterns.orEmpty().map { it.key to it.label }
    Text(text = patternLabel, fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary)
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
        patterns.forEach { (key, label) ->
            val isChosen = key == pattern
            val shape = RoundedCornerShape(999.dp)
            Text(
                text = label,
                fontSize = 13.sp,
                fontWeight = FontWeight.SemiBold,
                color = if (isChosen) colors.softInk else colors.text,
                modifier = Modifier
                    .clip(shape)
                    .background(if (isChosen) colors.soft else colors.surface)
                    .border(1.dp, if (isChosen) colors.softBorder else colors.border, shape)
                    .clickable(role = Role.RadioButton) { onPattern(key) }
                    .padding(horizontal = 12.dp, vertical = 6.dp),
            )
        }
    }
    Text(text = colourLabel, fontSize = 12.sp, fontWeight = FontWeight.Bold, color = colors.textSecondary)
    Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState())) {
        val keys = listOf(VerbaWallpaperKeys.NONE) + settings?.wallpaper?.colours.orEmpty().map { it.key }
        keys.forEach { key ->
            val isChosen = key == colour
            val swatch = VerbaWallpaperKeys.parseHex(VerbaWallpaperKeys.hexOf(key, settings)) ?: colors.background
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(36.dp)
                    .clip(CircleShape)
                    .background(swatch)
                    .border(if (isChosen) 3.dp else 1.dp, if (isChosen) colors.focus else colors.border, CircleShape)
                    .clickable(role = Role.RadioButton, onClickLabel = if (key == VerbaWallpaperKeys.NONE) noneLabel else key) { onColour(key) },
            ) {
                if (key == VerbaWallpaperKeys.NONE) {
                    Text(text = "∅", fontSize = 14.sp, color = colors.textTertiary)
                }
            }
        }
    }
}

private const val DARK_BACKGROUND = 0.4f
private const val DARK_TINT = 0.12f
private const val PATTERN_ALPHA = 0.45f
private const val WATERCOLOUR_RADIUS = 0.55f
private const val WATERCOLOUR_ALPHA = 0.12f
private const val LIGHTS_PER_ROW = 6
private const val ROW_SPACING = 140
private const val LIGHT_GLOW_ALPHA = 0.18f
private const val LIGHT_ALPHA = 0.6f

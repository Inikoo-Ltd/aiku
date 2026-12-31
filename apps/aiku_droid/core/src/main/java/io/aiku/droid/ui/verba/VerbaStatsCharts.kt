package io.aiku.droid.ui.verba

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.BoxWithConstraints
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.CornerRadius
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.geometry.Size
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.LocalConfiguration
import androidx.compose.ui.platform.LocalDensity
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import io.aiku.droid.R
import io.aiku.droid.ui.theme.AikuColors
import io.aiku.droid.ui.theme.LocalAikuColors
import java.text.NumberFormat
import java.time.DayOfWeek
import java.time.LocalDate
import java.time.temporal.ChronoUnit
import java.time.temporal.TemporalAdjusters
import kotlin.math.ceil

data class VerbaHeatCell(val column: Int, val row: Int)

data class VerbaHeat(val columns: Int, val counts: Map<VerbaHeatCell, Int>) {
    val most: Int get() = counts.values.maxOrNull() ?: 0

    val busiest: VerbaHeatCell? get() = counts.entries.filter { it.value > 0 }.maxByOrNull { it.value }?.key

    fun levelOf(cell: VerbaHeatCell): Int? = counts[cell]?.let { VerbaStatsHeat.levelOf(it, most) }
}

object VerbaStatsHeat {
    const val DAYS_IN_WEEK = 7
    const val HOURS_IN_DAY = 24
    const val LEVELS = 4
    private const val WEEKS_SHOWN = 26L

    fun levelOf(count: Int, most: Int): Int = if (count <= 0 || most <= 0) 0 else ceil(LEVELS.toDouble() * count / most).toInt().coerceIn(1, LEVELS)

    fun firstDayOf(stats: VerbaChatStats): LocalDate? {
        val last = VerbaStatsRules.dateOf(stats.to) ?: return null
        val earliest = last.minusDays(WEEKS_SHOWN * DAYS_IN_WEEK - 1)
        return (VerbaStatsRules.dateOf(stats.from) ?: last).coerceIn(earliest, last)
    }

    fun perDay(stats: VerbaChatStats): VerbaHeat? {
        val first = firstDayOf(stats) ?: return null
        val last = VerbaStatsRules.dateOf(stats.to) ?: return null
        val messages = stats.days.mapNotNull { day -> VerbaStatsRules.dateOf(day.day)?.let { it to day.messages } }.toMap()
        val counts = generateSequence(first) { it.plusDays(1) }.takeWhile { !it.isAfter(last) }.associate { cellOf(it, first) to (messages[it] ?: 0) }
        return VerbaHeat(columns = cellOf(last, first).column + 1, counts = counts)
    }

    fun dayAt(cell: VerbaHeatCell, first: LocalDate): LocalDate = mondayOf(first).plusDays(cell.column.toLong() * DAYS_IN_WEEK + cell.row)

    fun perHour(stats: VerbaChatStats): VerbaHeat {
        val messages = stats.hours.filter { it.size == 3 && it[0] in 1..DAYS_IN_WEEK && it[1] in 0 until HOURS_IN_DAY }.associate { VerbaHeatCell(column = it[1], row = it[0] - 1) to it[2] }
        val everyHour = (0 until DAYS_IN_WEEK).flatMap { row -> (0 until HOURS_IN_DAY).map { VerbaHeatCell(column = it, row = row) } }
        return VerbaHeat(columns = HOURS_IN_DAY, counts = everyHour.associateWith { messages[it] ?: 0 })
    }

    private fun cellOf(day: LocalDate, first: LocalDate): VerbaHeatCell =
        VerbaHeatCell(column = (ChronoUnit.DAYS.between(mondayOf(first), day) / DAYS_IN_WEEK).toInt(), row = day.dayOfWeek.value - 1)

    private fun mondayOf(day: LocalDate): LocalDate = day.with(TemporalAdjusters.previousOrSame(DayOfWeek.MONDAY))
}

@Composable
fun VerbaStatsPerDay(stats: VerbaChatStats) {
    val heat = remember(stats) { VerbaStatsHeat.perDay(stats) } ?: return
    val first = remember(stats) { VerbaStatsHeat.firstDayOf(stats) } ?: return
    val last = VerbaStatsRules.dateOf(stats.to) ?: return
    var picked by remember(stats) { mutableStateOf(heat.busiest) }
    VerbaHeatCard(
        title = stringResource(R.string.verba_stats_per_day),
        heat = heat,
        picked = picked,
        pickedLabel = picked?.let { dayLabelOf(VerbaStatsHeat.dayAt(it, first)) },
        onPick = { picked = it },
        range = "${dayLabelOf(first)} – ${dayLabelOf(last)}",
        maxCellWidth = 22.dp,
        cellHeight = null,
    )
}

@Composable
fun VerbaStatsWhen(stats: VerbaChatStats) {
    val heat = remember(stats) { VerbaStatsHeat.perHour(stats) }
    if (heat.most == 0) {
        return
    }
    val weekdays = weekdayNames()
    var picked by remember(stats) { mutableStateOf(heat.busiest) }
    VerbaHeatCard(
        title = stringResource(R.string.verba_stats_when),
        heat = heat,
        picked = picked,
        pickedLabel = picked?.let { "${weekdays[it.row]} %02d:00".format(it.column) },
        onPick = { picked = it },
        columnLabels = (0 until VerbaStatsHeat.HOURS_IN_DAY step HOURS_BETWEEN_LABELS).associateWith { it.toString() },
        maxCellWidth = 22.dp,
        cellHeight = 16.dp,
    )
}

@Composable
private fun weekdayNames(): List<String> {
    val locale = LocalConfiguration.current.locales[0]
    return remember(locale) { DayOfWeek.entries.map { it.getDisplayName(java.time.format.TextStyle.SHORT, locale) } }
}

@Composable
private fun VerbaHeatCard(
    title: String,
    heat: VerbaHeat,
    picked: VerbaHeatCell?,
    pickedLabel: String?,
    onPick: (VerbaHeatCell) -> Unit,
    maxCellWidth: Dp,
    cellHeight: Dp?,
    range: String = "",
    columnLabels: Map<Int, String> = emptyMap(),
) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    val count = picked?.let { heat.counts[it] } ?: 0
    Column(
        verticalArrangement = Arrangement.spacedBy(8.dp),
        modifier = Modifier.fillMaxWidth().clip(shape).background(colors.surface).border(1.dp, colors.border, shape).padding(12.dp),
    ) {
        Text(text = title, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = colors.text)
        if (pickedLabel != null) {
            Text(text = "$pickedLabel · ${pluralStringResource(R.plurals.verba_stats_day_messages, count, count)}", fontSize = 13.sp, color = colors.textSecondary)
        }
        VerbaHeatGrid(heat = heat, picked = picked, onPick = onPick, maxCellWidth = maxCellWidth, cellHeight = cellHeight, columnLabels = columnLabels)
        Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            Text(text = range, fontSize = 11.sp, color = colors.textSecondary, modifier = Modifier.weight(1f))
            VerbaHeatLegend(most = heat.most)
        }
    }
}

@Composable
private fun VerbaHeatLegend(most: Int) {
    val colors = LocalAikuColors.current
    val numbers = remember { NumberFormat.getIntegerInstance() }
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(3.dp)) {
        Text(text = numbers.format(0), fontSize = 11.sp, color = colors.textSecondary)
        (0..VerbaStatsHeat.LEVELS).forEach { level -> Box(modifier = Modifier.size(10.dp).clip(RoundedCornerShape(2.dp)).background(heatColorOf(level, colors))) }
        Text(text = numbers.format(most), fontSize = 11.sp, color = colors.textSecondary)
    }
}

@Composable
private fun VerbaHeatGrid(
    heat: VerbaHeat,
    picked: VerbaHeatCell?,
    onPick: (VerbaHeatCell) -> Unit,
    maxCellWidth: Dp,
    cellHeight: Dp?,
    columnLabels: Map<Int, String>,
) {
    val colors = LocalAikuColors.current
    val density = LocalDensity.current
    val measurer = rememberTextMeasurer()
    val weekdays = weekdayNames()
    val labelStyle = TextStyle(fontSize = 10.sp, color = colors.textSecondary)
    val rowLabels = remember(weekdays, labelStyle) { weekdays.map { measurer.measure(it, labelStyle) } }
    val columnTexts = remember(columnLabels, labelStyle) { columnLabels.mapValues { measurer.measure(it.value, labelStyle) } }
    BoxWithConstraints(modifier = Modifier.fillMaxWidth()) {
        val gap = with(density) { 2.dp.toPx() }
        val left = rowLabels.maxOf { it.size.width } + gap * 3
        val stepX = minOf((constraints.maxWidth - left) / heat.columns, with(density) { maxCellWidth.toPx() })
        val stepY = cellHeight?.let { with(density) { it.toPx() } } ?: stepX
        val gridHeight = stepY * VerbaStatsHeat.DAYS_IN_WEEK
        val height = gridHeight + (columnTexts.values.maxOfOrNull { it.size.height + gap } ?: 0f)
        val labelEvery = if (rowLabels.maxOf { it.size.height } > stepY) 2 else 1
        Canvas(
            modifier = Modifier
                .fillMaxWidth()
                .height(with(density) { height.toDp() })
                .pointerInput(heat, stepX, stepY) {
                    detectTapGestures { tap ->
                        val cell = VerbaHeatCell(column = ((tap.x - left) / stepX).toInt(), row = (tap.y / stepY).toInt())
                        if (tap.x >= left && cell in heat.counts) {
                            onPick(cell)
                        }
                    }
                },
        ) {
            val corner = CornerRadius(minOf(stepX, stepY) / 5)
            rowLabels.forEachIndexed { row, label ->
                if (row % labelEvery == 0) {
                    drawText(label, topLeft = Offset(0f, stepY * row + (stepY - label.size.height) / 2))
                }
            }
            columnTexts.forEach { (column, label) -> drawText(label, topLeft = Offset(left + stepX * column, gridHeight + gap)) }
            heat.counts.keys.forEach { cell ->
                val corners = Offset(left + stepX * cell.column + gap / 2, stepY * cell.row + gap / 2)
                val size = Size(stepX - gap, stepY - gap)
                drawRoundRect(color = heatColorOf(heat.levelOf(cell) ?: 0, colors), topLeft = corners, size = size, cornerRadius = corner)
                if (cell == picked) {
                    drawRoundRect(color = colors.text, topLeft = corners, size = size, cornerRadius = corner, style = Stroke(width = gap * 0.75f))
                }
            }
        }
    }
}

private fun heatColorOf(level: Int, colors: AikuColors): Color =
    if (level == 0) colors.border else lerp(colors.surface, colors.link, LIGHTEST_SHARE + (1f - LIGHTEST_SHARE) * (level - 1) / (VerbaStatsHeat.LEVELS - 1))

private const val LIGHTEST_SHARE = 0.3f
private const val HOURS_BETWEEN_LABELS = 6

package io.aiku.droid.ui.verba

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.pluralStringResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.data.api.GoodsOutResult
import io.aiku.droid.ui.components.AppHeader
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.GroupLabel
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.SegmentedControl
import io.aiku.droid.ui.components.SkeletonListCard
import io.aiku.droid.ui.goodsout.GoodsOutLoadProblem
import io.aiku.droid.ui.goodsout.GoodsOutProblem
import io.aiku.droid.ui.goodsout.problem
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.theme.LocalAikuColors
import kotlinx.serialization.Serializable
import java.text.NumberFormat
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

@Serializable
data class VerbaStatsRoute(val title: String, val conversationUlid: String? = null, val slackChannelId: Long? = null)

@Composable
fun VerbaStatsScreen(route: VerbaStatsRoute) {
    val client = LocalVerbaClient.current
    val colors = LocalAikuColors.current
    var range by rememberSaveable { mutableStateOf(VerbaStatsRange.Month) }
    var stats by remember { mutableStateOf<VerbaChatStats?>(null) }
    var problem by remember { mutableStateOf<GoodsOutProblem?>(null) }
    var isLoading by remember { mutableStateOf(true) }
    var attempt by remember { mutableIntStateOf(0) }

    LaunchedEffect(range, attempt) {
        isLoading = true
        when (val result = client.chatStats(route.conversationUlid, route.slackChannelId, range)) {
            is GoodsOutResult.Loaded -> {
                stats = result.value
                problem = null
            }
            else -> {
                stats = null
                problem = result.problem()
            }
        }
        isLoading = false
    }

    AppScreen(
        header = { AppHeader(title = stringResource(R.string.verba_stats_title), kicker = route.title) },
        activeTab = MainTab.Verba,
        spacing = 14.dp,
        contentPadding = PaddingValues(16.dp),
        refresh = PullRefresh(isRefreshing = isLoading && stats != null, onRefresh = { attempt += 1 }),
    ) {
        SegmentedControl(
            options = VerbaStatsRange.entries.map { stringResource(rangeLabelOf(it)) },
            selectedIndex = range.ordinal,
            onSelect = { range = VerbaStatsRange.entries[it] },
        )
        val loaded = stats
        when {
            loaded == null && problem != null -> GoodsOutLoadProblem(problem = problem!!, title = stringResource(R.string.verba_stats_failed), onRetry = { attempt += 1 })
            loaded == null -> SkeletonListCard()
            VerbaStatsRules.isEmpty(loaded) -> Text(
                text = stringResource(R.string.verba_stats_empty),
                fontSize = 14.sp,
                color = colors.textSecondary,
                textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth().padding(vertical = 32.dp),
            )
            else -> VerbaStatsFigures(stats = loaded)
        }
    }
}

private fun rangeLabelOf(range: VerbaStatsRange): Int = when (range) {
    VerbaStatsRange.Week -> R.string.verba_stats_week
    VerbaStatsRange.Month -> R.string.verba_stats_month
    VerbaStatsRange.All -> R.string.verba_stats_all
}

private data class VerbaStatFigure(val title: String, val value: String, val note: String? = null)

@Composable
private fun VerbaStatsFigures(stats: VerbaChatStats) {
    val numbers = remember { NumberFormat.getIntegerInstance() }
    val busiestDay = VerbaStatsRules.busiestDayOf(stats)
    val burst = VerbaStatsRules.shownBurstOf(stats)
    val figures = buildList {
        add(VerbaStatFigure(stringResource(R.string.verba_stats_messages), numbers.format(stats.messages)))
        add(VerbaStatFigure(stringResource(R.string.verba_stats_words), numbers.format(stats.words)))
        add(VerbaStatFigure(stringResource(R.string.verba_stats_people), numbers.format(stats.people)))
        add(VerbaStatFigure(stringResource(R.string.verba_stats_active_days), numbers.format(stats.activeDays)))
        add(VerbaStatFigure(stringResource(R.string.verba_stats_streak), numbers.format(stats.streak), stringResource(R.string.verba_stats_best, stats.bestStreak)))
        if (busiestDay != null) {
            val messages = stats.busiestDay?.messages ?: 0
            add(VerbaStatFigure(stringResource(R.string.verba_stats_busiest_day), dayLabelOf(busiestDay), pluralStringResource(R.plurals.verba_stats_day_messages, messages, messages)))
        }
        if (burst != null) {
            val note = if (VerbaStatsRules.isUnderAMinute(burst)) stringResource(R.string.verba_stats_under_a_minute) else stringResource(R.string.verba_stats_in_minutes, burst.minutes)
            add(VerbaStatFigure(stringResource(R.string.verba_stats_longest_burst), numbers.format(burst.messages), note))
        }
    }
    figures.chunked(2).forEach { pair ->
        Row(horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().height(IntrinsicSize.Max)) {
            pair.forEach { figure -> VerbaStatCard(figure = figure, modifier = Modifier.weight(1f).fillMaxHeight()) }
            if (pair.size == 1) {
                Box(modifier = Modifier.weight(1f))
            }
        }
    }
    VerbaStatsPerDay(stats = stats)
    VerbaStatsWhen(stats = stats)
    if (stats.topPeople.isNotEmpty()) {
        val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
        GroupLabel(text = stringResource(R.string.verba_stats_who_writes_most), modifier = Modifier.padding(top = 6.dp))
        stats.topPeople.forEach { person ->
            VerbaWriterBar(name = hub.nameOf(null, person.name), count = numbers.format(person.messages), share = VerbaStatsRules.shareOf(person, stats.topPeople))
        }
    }
}

fun dayLabelOf(day: LocalDate): String {
    val locale = Locale.getDefault()
    val pattern = android.text.format.DateFormat.getBestDateTimePattern(locale, "EEEdMMM")
    return day.format(DateTimeFormatter.ofPattern(pattern, locale))
}

@Composable
private fun VerbaStatCard(figure: VerbaStatFigure, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Column(
        verticalArrangement = Arrangement.spacedBy(4.dp),
        modifier = modifier.clip(shape).background(colors.surface).border(1.dp, colors.border, shape).padding(12.dp),
    ) {
        Text(text = figure.title, fontSize = 12.sp, color = colors.textSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
        Text(text = figure.value, fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis)
        figure.note?.let { Text(text = it, fontSize = 11.sp, color = colors.textSecondary) }
    }
}

@Composable
private fun VerbaWriterBar(name: String, count: String, share: Float) {
    val colors = LocalAikuColors.current
    val capsule = RoundedCornerShape(999.dp)
    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp), modifier = Modifier.fillMaxWidth().heightIn(min = 32.dp)) {
        Text(text = name, fontSize = 13.sp, color = colors.text, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.width(110.dp))
        Box(modifier = Modifier.weight(1f).height(8.dp).clip(capsule).background(colors.surfaceMuted)) {
            Box(modifier = Modifier.fillMaxWidth(share.coerceAtLeast(MIN_BAR_SHARE)).fillMaxHeight().clip(capsule).background(colors.link))
        }
        Text(text = count, fontSize = 12.sp, color = colors.textSecondary)
    }
}

private const val MIN_BAR_SHARE = 0.02f

@Composable
fun VerbaDetailsEntry(icon: Int, title: String, summary: String?, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val shape = RoundedCornerShape(12.dp)
    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .clip(shape)
            .background(colors.surface)
            .border(1.dp, colors.border, shape)
            .clickable(role = Role.Button, onClick = onClick)
            .heightIn(min = 52.dp)
            .padding(horizontal = 14.dp, vertical = 10.dp),
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.link, modifier = Modifier.size(20.dp))
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(text = title, fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text)
            summary?.let { Text(text = it, fontSize = 13.sp, color = colors.textSecondary) }
        }
        Icon(painter = painterResource(R.drawable.ic_ui_chevron_right), contentDescription = null, tint = colors.faint, modifier = Modifier.size(18.dp))
    }
}

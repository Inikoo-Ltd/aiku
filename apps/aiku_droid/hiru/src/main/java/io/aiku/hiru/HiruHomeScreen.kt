package io.aiku.hiru

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.Layout
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Constraints
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.ui.clocking.ClockingSummaryLines
import io.aiku.droid.ui.clocking.LocalClocking
import io.aiku.droid.ui.clocking.clockingSummaryLines
import io.aiku.droid.ui.clocking.clockingWeekTotal
import io.aiku.droid.ui.clocking.rememberClockingNow
import io.aiku.droid.ui.components.AikuButton
import io.aiku.droid.ui.components.AppScreen
import io.aiku.droid.ui.components.AvatarButton
import io.aiku.droid.ui.components.CardShape
import io.aiku.droid.ui.components.HeaderIconButton
import io.aiku.droid.ui.components.PullRefresh
import io.aiku.droid.ui.components.SkeletonBlock
import io.aiku.droid.ui.components.initialsOf
import io.aiku.droid.ui.components.lastUpdatedLabel
import io.aiku.droid.ui.mywork.LocalWorkBadges
import io.aiku.droid.ui.mywork.inboxBadge
import io.aiku.droid.ui.navigation.ClockingRoute
import io.aiku.droid.ui.navigation.InboxRoute
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.ProfileRoute
import io.aiku.droid.ui.theme.LocalAikuColors
import io.aiku.droid.ui.update.AppUpdateBanner
import io.aiku.droid.update.AppUpdate
import java.time.Instant
import java.time.LocalTime

private const val MORNING_ENDS_AT = 12
private const val AFTERNOON_ENDS_AT = 18
private val BUTTON_BESIDE_GAP = 14.dp
private val BUTTON_BELOW_GAP = 14.dp
private val MIN_TEXT_BESIDE_BUTTON = 150.dp

@Composable
fun HiruHomeScreen(update: AppUpdate.Available? = null, onDismissUpdate: () -> Unit = {}) {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val clocking = LocalClocking.current
    val clockingState by clocking.state.collectAsStateWithLifecycle()
    val now = rememberClockingNow()
    val weekTotal = clockingWeekTotal(clockingState, now)

    LaunchedEffect(Unit) { clocking.refresh() }

    AppScreen(
        header = { HiruHomeHeader() },
        activeTab = MainTab.Home,
        spacing = 20.dp,
        showNeedYou = false,
        refresh = PullRefresh(isRefreshing = clockingState.isRefreshing, onRefresh = { clocking.refresh(isPull = true) }),
    ) {
        if (update != null) {
            AppUpdateBanner(update = update, onDismiss = onDismissUpdate)
        }
        ClockingCard(
            summary = clockingSummaryLines(clockingState, now),
            weekTotal = weekTotal?.let { stringResource(R.string.clocking_summary_this_week, it) },
            lastUpdated = clockingState.lastUpdated,
            onOpen = { navigator.open(ClockingRoute) },
        )
        Row(
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp),
            modifier = Modifier
                .fillMaxWidth()
                .heightIn(min = 56.dp)
                .clip(CardShape)
                .background(colors.surface)
                .border(1.dp, colors.border, CardShape)
                .clickable(role = Role.Button) { navigator.open(ProfileRoute) }
                .padding(horizontal = 14.dp),
        ) {
            Text(text = stringResource(R.string.home_profile_settings), fontSize = 15.sp, fontWeight = FontWeight.SemiBold, color = colors.text, modifier = Modifier.weight(1f))
            Icon(painter = painterResource(R.drawable.ic_ui_chevron_right), contentDescription = null, tint = colors.faint, modifier = Modifier.size(20.dp))
        }
    }
}

@Composable
private fun HiruHomeHeader() {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val staff = LocalStaff.current
    val firstName = staff.displayName.substringBefore(' ').ifBlank { staff.username }
    val greeting = when (LocalTime.now().hour) {
        in 0 until MORNING_ENDS_AT -> stringResource(R.string.home_greeting_morning, firstName)
        in MORNING_ENDS_AT until AFTERNOON_ENDS_AT -> stringResource(R.string.home_greeting_afternoon, firstName)
        else -> stringResource(R.string.home_greeting_evening, firstName)
    }
    val badges by LocalWorkBadges.current.badges.collectAsStateWithLifecycle()

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(12.dp),
        modifier = Modifier
            .fillMaxWidth()
            .background(colors.nav)
            .statusBarsPadding()
            .padding(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 20.dp),
    ) {
        AvatarButton(
            initials = initialsOf(staff.displayName.ifBlank { staff.username }),
            description = stringResource(R.string.home_profile_description),
            onClick = { navigator.open(ProfileRoute) },
        )
        Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
            Text(text = staff.username, fontSize = 12.sp, color = colors.onNavSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Text(text = greeting, fontSize = 20.sp, fontWeight = FontWeight.Bold, color = colors.onNav, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
        HeaderIconButton(
            icon = R.drawable.ic_ui_bell,
            description = stringResource(R.string.tab_inbox),
            onClick = { navigator.open(InboxRoute) },
            badgeCount = badges.inboxBadge,
        )
    }
}

@Composable
private fun ClockingCard(summary: ClockingSummaryLines?, weekTotal: String?, lastUpdated: Instant?, onOpen: () -> Unit) {
    val colors = LocalAikuColors.current
    val isClockedIn = summary?.isClockedIn == true
    val (iconBackground, iconTint) = if (isClockedIn) colors.successSoft to colors.success else colors.background to colors.textTertiary

    ButtonBesideOrBelow(
        modifier = Modifier
            .fillMaxWidth()
            .clip(CardShape)
            .background(colors.surface)
            .border(1.dp, colors.border, CardShape)
            .padding(16.dp),
        main = {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                Box(contentAlignment = Alignment.Center, modifier = Modifier.size(44.dp).clip(CircleShape).background(iconBackground)) {
                    Icon(painter = painterResource(R.drawable.ic_fa_user_clock), contentDescription = null, tint = iconTint, modifier = Modifier.size(22.dp))
                }
                Column(modifier = Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(if (summary == null) 8.dp else 2.dp)) {
                    if (summary == null) {
                        SkeletonBlock(modifier = Modifier.fillMaxWidth(0.6f).height(14.dp))
                        SkeletonBlock(modifier = Modifier.fillMaxWidth(0.45f).height(11.dp))
                    } else {
                        Text(text = summary.title, fontSize = 16.sp, fontWeight = FontWeight.Bold, color = colors.text)
                        Text(text = summary.subtitle, fontSize = 13.sp, color = colors.textTertiary)
                        if (weekTotal != null) {
                            Text(text = weekTotal, fontSize = 13.sp, color = colors.textTertiary)
                        }
                        if (lastUpdated != null) {
                            Text(text = lastUpdatedLabel(lastUpdated), fontSize = 12.sp, color = colors.textTertiary)
                        }
                    }
                }
            }
        },
        button = { AikuButton(text = stringResource(R.string.home_clocking), onClick = onOpen, height = 44.dp) },
    )
}

@Composable
private fun ButtonBesideOrBelow(main: @Composable () -> Unit, button: @Composable () -> Unit, modifier: Modifier = Modifier) {
    Layout(contents = listOf(main, button), modifier = modifier) { (mainMeasurables, buttonMeasurables), constraints ->
        val width = constraints.maxWidth
        val besideGap = BUTTON_BESIDE_GAP.roundToPx()
        val buttonMeasurable = buttonMeasurables.single()
        val mainMeasurable = mainMeasurables.single()
        val besideWidth = width - buttonMeasurable.maxIntrinsicWidth(constraints.maxHeight) - besideGap
        val fitsBeside = besideWidth >= MIN_TEXT_BESIDE_BUTTON.roundToPx() && besideWidth >= mainMeasurable.minIntrinsicWidth(constraints.maxHeight)

        if (fitsBeside) {
            val mainPlaceable = mainMeasurable.measure(Constraints.fixedWidth(besideWidth))
            val buttonPlaceable = buttonMeasurable.measure(Constraints(maxWidth = width - besideWidth - besideGap))
            val height = maxOf(mainPlaceable.height, buttonPlaceable.height)
            layout(width, height) {
                mainPlaceable.place(0, (height - mainPlaceable.height) / 2)
                buttonPlaceable.place(width - buttonPlaceable.width, (height - buttonPlaceable.height) / 2)
            }
        } else {
            val belowGap = BUTTON_BELOW_GAP.roundToPx()
            val mainPlaceable = mainMeasurable.measure(Constraints.fixedWidth(width))
            val buttonPlaceable = buttonMeasurable.measure(Constraints.fixedWidth(width))
            layout(width, mainPlaceable.height + belowGap + buttonPlaceable.height) {
                mainPlaceable.place(0, 0)
                buttonPlaceable.place(0, mainPlaceable.height + belowGap)
            }
        }
    }
}

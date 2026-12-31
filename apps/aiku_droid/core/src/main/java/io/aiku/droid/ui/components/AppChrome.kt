package io.aiku.droid.ui.components

import android.os.SystemClock
import androidx.annotation.DrawableRes
import androidx.annotation.StringRes
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.tween
import androidx.compose.foundation.LocalIndication
import androidx.compose.foundation.ScrollState
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.collectIsFocusedAsState
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.IntrinsicSize
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.offset
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.statusBarsPadding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.selection.selectable
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.BasicTextField
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.LocalTextStyle
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.SolidColor
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.lerp
import androidx.compose.ui.layout.onSizeChanged
import androidx.compose.ui.platform.LocalFocusManager
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.Role
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.style.Hyphens
import androidx.compose.ui.text.style.LineBreak
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.AikuApp
import io.aiku.droid.R
import io.aiku.droid.ui.mywork.LocalWorkBadges
import io.aiku.droid.ui.mywork.badgeText
import io.aiku.droid.ui.mywork.inboxBadge
import io.aiku.droid.ui.mywork.myWorkBadge
import io.aiku.droid.ui.mywork.visibleBadgeCount
import io.aiku.droid.ui.navigation.LocalAikuApp
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalWarehouse
import io.aiku.droid.ui.navigation.LocalWarehouses
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.ScanRoute
import io.aiku.droid.ui.theme.Inter
import io.aiku.droid.ui.theme.LocalAikuColors
import io.aiku.droid.ui.verba.LocalVerbaHub
import io.aiku.droid.ui.verba.VerbaLogo
import io.aiku.droid.ui.verba.VerbaSidebarColors

private const val TAB_HANDOFF_WINDOW_MS = 1500L

@Composable
fun warehouseKicker(extra: String? = null): String {
    val warehouse = LocalWarehouse.current
    return listOf(warehouse.name, warehouse.code).filter { it.isNotBlank() }.plus(listOfNotNull(extra)).joinToString(" · ")
}

@Composable
fun moduleKicker(@StringRes module: Int): String = listOf(stringResource(module), warehouseKicker()).filter { it.isNotBlank() }.joinToString(" · ")

@Composable
fun AppScreen(
    header: @Composable () -> Unit,
    modifier: Modifier = Modifier,
    activeTab: MainTab? = MainTab.Menu,
    showBar: Boolean = true,
    footer: (@Composable ColumnScope.() -> Unit)? = null,
    bottomPanel: (@Composable () -> Unit)? = null,
    contentPadding: PaddingValues = PaddingValues(16.dp),
    spacing: Dp = 14.dp,
    scrollState: ScrollState = rememberScrollState(),
    refresh: PullRefresh? = null,
    showNeedYou: Boolean = true,
    content: @Composable ColumnScope.() -> Unit,
) {
    val colors = LocalAikuColors.current

    Column(modifier = modifier.fillMaxSize().background(colors.background)) {
        header()
        OfflineIndicator(showNeedYou = showNeedYou)
        PullRefreshBox(refresh = refresh, modifier = Modifier.weight(1f).fillMaxWidth()) {
            Column(
                modifier = Modifier
                    .fillMaxSize()
                    .verticalScroll(scrollState)
                    .then(if (!showBar && footer == null && bottomPanel == null) Modifier.navigationBarsPadding() else Modifier)
                    .padding(contentPadding),
                verticalArrangement = Arrangement.spacedBy(spacing),
                content = content,
            )
        }
        if (bottomPanel != null) {
            Box(modifier = if (showBar || footer != null) Modifier else Modifier.navigationBarsPadding()) { bottomPanel() }
        }
        if (footer != null) {
            ActionFooter(modifier = if (showBar) Modifier else Modifier.navigationBarsPadding(), content = footer)
        }
        if (showBar) {
            MainBar(active = activeTab)
        }
    }
}

@Composable
fun ActionFooter(modifier: Modifier = Modifier, content: @Composable ColumnScope.() -> Unit) {
    val colors = LocalAikuColors.current
    val toasts = LocalToasts.current
    val owner = remember { Any() }

    DisposableEffect(toasts, owner) {
        onDispose { toasts.footerGone(owner) }
    }
    Column(modifier = modifier.fillMaxWidth().onSizeChanged { toasts.footerShown(owner, it.height) }.background(colors.surface)) {
        HorizontalDivider(thickness = 1.dp, color = colors.border)
        Column(
            modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 12.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
            content = content,
        )
    }
}

@Composable
fun FooterStatus(title: String, modifier: Modifier = Modifier, body: String? = null) {
    val colors = LocalAikuColors.current

    Column(modifier = modifier.fillMaxWidth().padding(vertical = 4.dp), verticalArrangement = Arrangement.spacedBy(2.dp)) {
        Text(text = title, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.text)
        if (body != null) {
            Text(text = body, fontSize = 12.sp, color = colors.textTertiary)
        }
    }
}

data class SectionTabItem(val label: String, val isActive: Boolean, val onClick: () -> Unit)

class TabHandoff {
    private var key: String? = null
    private var offset = 0
    private var handedAt = 0L

    fun hand(key: String, offset: Int) {
        this.key = key
        this.offset = offset
        handedAt = SystemClock.uptimeMillis()
    }

    fun take(key: String): Int? {
        if (this.key != key) {
            return null
        }
        this.key = null
        return if (SystemClock.uptimeMillis() - handedAt < TAB_HANDOFF_WINDOW_MS) offset else null
    }
}

val LocalTabHandoff = staticCompositionLocalOf { TabHandoff() }

@Composable
fun AppHeader(
    title: String,
    modifier: Modifier = Modifier,
    kicker: String? = null,
    showBack: Boolean = true,
    onBack: (() -> Unit)? = null,
    tabs: List<SectionTabItem> = emptyList(),
    isSample: Boolean = false,
    actions: @Composable RowScope.() -> Unit = {},
    below: (@Composable ColumnScope.() -> Unit)? = null,
    leading: (@Composable () -> Unit)? = null,
) {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current

    CompositionLocalProvider(LocalIndication provides rememberNavFocusIndication()) {
        Column(
            modifier = modifier
                .fillMaxWidth()
                .background(colors.nav)
                .statusBarsPadding()
                .padding(top = 8.dp, bottom = if (tabs.isNotEmpty() && below == null) 0.dp else 12.dp),
            verticalArrangement = Arrangement.spacedBy(if (tabs.isNotEmpty()) 4.dp else 12.dp),
        ) {
            Row(
                verticalAlignment = Alignment.CenterVertically,
                horizontalArrangement = Arrangement.spacedBy(4.dp),
                modifier = Modifier.padding(horizontal = 16.dp),
            ) {
                if (showBack) {
                    HeaderIconButton(
                        icon = R.drawable.ic_ui_back,
                        description = stringResource(R.string.nav_back),
                        onClick = onBack ?: navigator::back,
                        iconSize = 24.dp,
                    )
                }
                if (leading != null) {
                    Box(modifier = Modifier.padding(end = 8.dp)) { leading() }
                }
                Column(
                    modifier = Modifier
                        .weight(1f)
                        .padding(start = if (showBack) 0.dp else 4.dp)
                        .then(if (isSample) Modifier.fakeData(cornerRadius = 6.dp).padding(horizontal = 4.dp) else Modifier),
                ) {
                    if (kicker != null) {
                        Text(text = kicker, fontSize = 12.sp, color = colors.onNavSecondary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    Text(
                        text = title,
                        fontSize = 20.sp,
                        fontWeight = FontWeight.Bold,
                        color = colors.onNav,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                    )
                }
                actions()
            }
            if (tabs.isNotEmpty()) {
                SectionTabs(tabs = tabs)
            }
            if (below != null) {
                Column(modifier = Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp), content = below)
            }
        }
    }
}

@Composable
fun SectionTabs(tabs: List<SectionTabItem>, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val bar = RoundedCornerShape(topStart = 3.dp, topEnd = 3.dp)
    val handoff = LocalTabHandoff.current
    val key = tabs.joinToString("|") { it.label }
    val handedOffset = remember(key) { handoff.take(key) }
    val scrollState = rememberScrollState(handedOffset ?: 0)

    Row(
        modifier = modifier
            .fillMaxWidth()
            .horizontalScroll(scrollState)
            .padding(horizontal = 8.dp),
    ) {
        tabs.forEach { tab ->
            Column(
                horizontalAlignment = Alignment.CenterHorizontally,
                modifier = Modifier
                    .height(44.dp)
                    .width(IntrinsicSize.Max)
                    .selectable(
                        selected = tab.isActive,
                        interactionSource = remember { MutableInteractionSource() },
                        indication = rememberNavFocusIndication(cornerRadius = 8.dp, bottomInset = 5.dp),
                        role = Role.Tab,
                        onClick = {
                            if (!tab.isActive) {
                                handoff.hand(key, scrollState.value)
                            }
                            tab.onClick()
                        },
                    ),
            ) {
                Box(contentAlignment = Alignment.Center, modifier = Modifier.weight(1f).padding(horizontal = 12.dp)) {
                    Text(
                        text = tab.label,
                        fontSize = 14.sp,
                        fontWeight = FontWeight.SemiBold,
                        color = if (tab.isActive) colors.navAccent else colors.onNavSecondary,
                        maxLines = 1,
                    )
                }
                Box(
                    modifier = Modifier
                        .fillMaxWidth()
                        .padding(horizontal = 8.dp)
                        .height(3.dp)
                        .clip(bar)
                        .background(if (tab.isActive) colors.navAccent else Color.Transparent),
                )
            }
        }
    }
}

@Composable
fun HeaderIconButton(
    @DrawableRes icon: Int,
    description: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
    filled: Boolean = false,
    badgeCount: Int? = null,
    iconSize: Dp = 22.dp,
) {
    val colors = LocalAikuColors.current

    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(44.dp)
            .clip(RoundedCornerShape(8.dp))
            .background(if (filled) Color.White.copy(alpha = 0.14f) else Color.Transparent)
            .clickable(role = Role.Button, onClickLabel = description, onClick = onClick)
            .semantics { contentDescription = description },
    ) {
        Icon(painter = painterResource(icon), contentDescription = null, tint = colors.onNav, modifier = Modifier.size(iconSize))
        if (badgeCount != null && badgeCount > 0) {
            CountBadge(count = badgeCount, modifier = Modifier.align(Alignment.TopEnd).offset(x = (-6).dp, y = 6.dp))
        }
    }
}

@Composable
fun CountBadge(count: Int, modifier: Modifier = Modifier, isQuiet: Boolean = false) {
    val colors = LocalAikuColors.current

    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .heightIn(min = 18.dp)
            .widthIn(min = 18.dp)
            .clip(CircleShape)
            .background(if (isQuiet) colors.onNavSecondary else colors.dangerDot)
            .padding(horizontal = 5.dp),
    ) {
        Text(text = badgeText(count), fontSize = 10.sp, fontWeight = FontWeight.Bold, color = if (isQuiet) colors.nav else Color.White, maxLines = 1)
    }
}

@Composable
fun AvatarButton(
    initials: String,
    description: String,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    val colors = LocalAikuColors.current

    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(44.dp)
            .clip(CircleShape)
            .background(colors.navActive)
            .border(2.dp, Color.White.copy(alpha = 0.25f), CircleShape)
            .clickable(role = Role.Button, onClickLabel = description, onClick = onClick)
            .semantics { contentDescription = description },
    ) {
        Text(text = initials, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.navAccent, maxLines = 1)
    }
}

fun initialsOf(name: String): String =
    name.split(' ', '.', '_', '-').filter { it.isNotBlank() }.take(2).joinToString("") { it.first().uppercase() }

@Composable
fun SearchScanField(
    placeholder: String,
    modifier: Modifier = Modifier,
    value: String = "",
    onValueChange: (String) -> Unit = {},
    onScan: (() -> Unit)? = null,
) {
    val colors = LocalAikuColors.current
    val navigator = LocalAppNavigator.current
    val scanDescription = stringResource(R.string.nav_scan)
    val focusManager = LocalFocusManager.current
    val interactionSource = remember { MutableInteractionSource() }
    val isFocused by interactionSource.collectIsFocusedAsState()
    val focusProgress = animateFocusProgress(isFocused)

    Row(
        verticalAlignment = Alignment.CenterVertically,
        horizontalArrangement = Arrangement.spacedBy(10.dp),
        modifier = modifier
            .fillMaxWidth()
            .height(46.dp)
            .focusHalo(progress = focusProgress, color = colors.focus, cornerRadius = 8.dp)
            .clip(ControlShape)
            .background(colors.surface)
            .border(1.dp, lerp(colors.borderStrong, colors.focus, focusProgress), ControlShape)
            .padding(start = 14.dp, end = 6.dp),
    ) {
        Icon(painter = painterResource(R.drawable.ic_ui_search), contentDescription = null, tint = colors.textQuaternary, modifier = Modifier.size(20.dp))
        BasicTextField(
            value = value,
            onValueChange = onValueChange,
            singleLine = true,
            keyboardOptions = KeyboardOptions(imeAction = ImeAction.Search),
            keyboardActions = KeyboardActions(onSearch = { focusManager.clearFocus() }),
            textStyle = TextStyle(fontFamily = Inter, fontSize = 15.sp, color = colors.text),
            cursorBrush = SolidColor(colors.primary),
            interactionSource = interactionSource,
            modifier = Modifier.weight(1f).semantics { contentDescription = placeholder },
            decorationBox = { inner ->
                Box(contentAlignment = Alignment.CenterStart) {
                    if (value.isEmpty()) {
                        Text(text = placeholder, fontSize = 15.sp, color = colors.textQuaternary, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    }
                    inner()
                }
            },
        )
        if (onScan != null || LocalWarehouses.current.isNotEmpty()) {
            Box(
                contentAlignment = Alignment.Center,
                modifier = Modifier
                    .size(36.dp)
                    .clip(ControlShape)
                    .background(colors.scan)
                    .clickable(role = Role.Button, onClickLabel = scanDescription, onClick = onScan ?: { navigator.open(ScanRoute) })
                    .semantics { contentDescription = scanDescription },
            ) {
                Icon(painter = painterResource(R.drawable.ic_ui_scan), contentDescription = null, tint = colors.onScan, modifier = Modifier.size(18.dp))
            }
        }
    }
}

@Composable
fun ScanSquareButton(onClick: () -> Unit, modifier: Modifier = Modifier, size: Dp = 48.dp) {
    val colors = LocalAikuColors.current
    val description = stringResource(R.string.nav_scan)

    Box(
        contentAlignment = Alignment.Center,
        modifier = modifier
            .size(size)
            .clip(RoundedCornerShape(8.dp))
            .background(colors.scan)
            .clickable(role = Role.Button, onClickLabel = description, onClick = onClick)
            .semantics { contentDescription = description },
    ) {
        Icon(painter = painterResource(R.drawable.ic_ui_scan), contentDescription = null, tint = colors.onScan, modifier = Modifier.size(24.dp))
    }
}

private data class BarItem(val tab: MainTab, @StringRes val label: Int, @DrawableRes val icon: Int, val badge: Int? = null, val quietBadge: Int? = null, val hasVerbaUnread: Boolean? = null, @StringRes val pulse: Int? = null)

@Composable
fun MainBar(active: MainTab?, modifier: Modifier = Modifier) {
    if (LocalAikuApp.current == AikuApp.Verba) {
        VerbaSidebarColors(isRail = true) { MainBarRow(active = active, modifier = modifier) }
    } else {
        MainBarRow(active = active, modifier = modifier)
    }
}

@Composable
private fun MainBarRow(active: MainTab?, modifier: Modifier) {
    val colors = LocalAikuColors.current

    CompositionLocalProvider(LocalIndication provides rememberNavFocusIndication()) {
        Row(
            verticalAlignment = Alignment.CenterVertically,
            modifier = modifier
                .fillMaxWidth()
                .background(colors.nav)
                .navigationBarsPadding()
                .padding(horizontal = if (LocalAikuApp.current == AikuApp.Verba) 4.dp else 8.dp, vertical = 8.dp),
        ) {
            when (LocalAikuApp.current) {
                AikuApp.Pika -> PikaBarTabs(active)
                AikuApp.Hiru -> HiruBarTabs(active)
                AikuApp.Verba -> VerbaBarTabs(active)
            }
        }
    }
}

@Composable
private fun RowScope.PikaBarTabs(active: MainTab?) {
    val navigator = LocalAppNavigator.current
    val showScan = LocalWarehouses.current.isNotEmpty()
    val badges by LocalWorkBadges.current.badges.collectAsStateWithLifecycle()

    BarTab(BarItem(MainTab.Home, R.string.tab_home, R.drawable.ic_ui_home), isActive = active == MainTab.Home, onClick = { navigator.openTab(MainTab.Home) })
    BarTab(BarItem(MainTab.MyWork, R.string.tab_my_work, R.drawable.ic_ui_my_work, badges.myWorkBadge), isActive = active == MainTab.MyWork, onClick = { navigator.openTab(MainTab.MyWork) })
    if (showScan) {
        Box(modifier = Modifier.weight(1f), contentAlignment = Alignment.Center) {
            ScanTabButton(onClick = { navigator.openTab(MainTab.Scan) })
        }
    }
    BarTab(BarItem(MainTab.Inbox, R.string.tab_inbox, R.drawable.ic_ui_inbox, badges.inboxBadge), isActive = active == MainTab.Inbox, onClick = { navigator.openTab(MainTab.Inbox) })
    BarTab(BarItem(MainTab.Menu, R.string.tab_menu, R.drawable.ic_ui_menu), isActive = active == MainTab.Menu, onClick = { navigator.openTab(MainTab.Menu) })
}

@Composable
private fun RowScope.HiruBarTabs(active: MainTab?) {
    val navigator = LocalAppNavigator.current
    val badges by LocalWorkBadges.current.badges.collectAsStateWithLifecycle()

    BarTab(BarItem(MainTab.Home, R.string.tab_home, R.drawable.ic_ui_home), isActive = active == MainTab.Home, onClick = { navigator.openTab(MainTab.Home) })
    BarTab(BarItem(MainTab.Clocking, R.string.home_clocking, R.drawable.ic_ui_clock), isActive = active == MainTab.Clocking, onClick = { navigator.openTab(MainTab.Clocking) })
    BarTab(BarItem(MainTab.Inbox, R.string.tab_inbox, R.drawable.ic_ui_inbox, badges.inboxBadge), isActive = active == MainTab.Inbox, onClick = { navigator.openTab(MainTab.Inbox) })
    BarTab(BarItem(MainTab.Menu, R.string.tab_menu, R.drawable.ic_ui_menu), isActive = active == MainTab.Menu, onClick = { navigator.openTab(MainTab.Menu) })
}

@Composable
private fun RowScope.VerbaBarTabs(active: MainTab?) {
    val navigator = LocalAppNavigator.current
    val hub by LocalVerbaHub.current.state.collectAsStateWithLifecycle()
    val items = listOfNotNull(
        BarItem(MainTab.Home, R.string.verba_section_home, R.drawable.ic_ui_home),
        BarItem(MainTab.VerbaOps, R.string.verba_section_ops, R.drawable.ic_verba_ticket, visibleBadgeCount(hub.unreadOps)),
        BarItem(MainTab.VerbaVerbs, R.string.verba_section_verbs, R.drawable.ic_ui_chat, visibleBadgeCount(hub.unreadVerbs)),
        BarItem(MainTab.VerbaDesks, R.string.verba_section_desks, R.drawable.ic_verba_hashtag, visibleBadgeCount(hub.unreadDesks), quietBadge = visibleBadgeCount(hub.desksWithNew)),
        BarItem(MainTab.VerbaAlerts, R.string.verba_section_alerts, R.drawable.ic_verba_siren, pulse = R.string.verba_alerts_needs_look.takeIf { hub.hasUnreadAlerts }).takeIf { hub.alertsFeed != null },
    )
    items.forEach { item ->
        BarTab(item, isActive = active == item.tab, onClick = { navigator.openTab(item.tab) })
    }
}

@Composable
private fun RowScope.BarTab(item: BarItem, isActive: Boolean, onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val tint = if (isActive) colors.navAccent else colors.onNavSecondary
    val shape = RoundedCornerShape(8.dp)

    Box(
        modifier = Modifier
            .weight(1f)
            .padding(horizontal = 4.dp)
            .heightIn(min = if (isActive) 52.dp else 48.dp)
            .clip(shape)
            .background(if (isActive) colors.navActive else Color.Transparent)
            .then(if (isActive) Modifier.border(1.dp, colors.navRing, shape) else Modifier)
            .selectable(
                selected = isActive,
                interactionSource = remember { MutableInteractionSource() },
                indication = rememberNavFocusIndication(cornerRadius = 8.dp),
                role = Role.Tab,
                onClick = onClick,
            ),
        contentAlignment = Alignment.Center,
    ) {
        Column(horizontalAlignment = Alignment.CenterHorizontally, verticalArrangement = Arrangement.spacedBy(4.dp)) {
            if (item.hasVerbaUnread != null) {
                VerbaLogo(tint = tint, hasUnread = item.hasVerbaUnread)
            } else {
                Icon(painter = painterResource(item.icon), contentDescription = null, tint = tint, modifier = Modifier.size(24.dp))
            }
            Text(
                text = stringResource(item.label),
                fontSize = 11.sp,
                fontWeight = FontWeight.SemiBold,
                color = tint,
                textAlign = TextAlign.Center,
                lineHeight = 13.sp,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis,
                style = LocalTextStyle.current.copy(hyphens = Hyphens.Auto, lineBreak = LineBreak.Paragraph),
            )
        }
        if (item.badge != null || item.quietBadge != null) {
            CountBadge(
                count = item.badge ?: item.quietBadge ?: 0,
                isQuiet = item.badge == null,
                modifier = Modifier.align(Alignment.TopCenter).offset(x = 15.dp, y = (-1).dp).padding(3.dp),
            )
        }
        if (item.pulse != null) {
            PulsingDot(description = stringResource(item.pulse), modifier = Modifier.align(Alignment.TopCenter).offset(x = 12.dp, y = 6.dp))
        }
    }
}

@Composable
private fun PulsingDot(description: String, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current
    val transition = rememberInfiniteTransition(label = "pulse")
    val halo by transition.animateFloat(
        initialValue = 1f,
        targetValue = PULSE_HALO_SCALE,
        animationSpec = infiniteRepeatable(tween(PULSE_DURATION_MILLIS, easing = LinearEasing), RepeatMode.Restart),
        label = "pulseHalo",
    )
    Box(contentAlignment = Alignment.Center, modifier = modifier.size(18.dp).semantics { contentDescription = description }) {
        Box(
            modifier = Modifier
                .size(9.dp)
                .graphicsLayer {
                    scaleX = halo
                    scaleY = halo
                    alpha = (PULSE_HALO_SCALE - halo) / (PULSE_HALO_SCALE - 1f)
                }
                .clip(CircleShape)
                .background(colors.danger),
        )
        Box(modifier = Modifier.size(9.dp).clip(CircleShape).background(colors.danger).border(1.5.dp, colors.nav, CircleShape))
    }
}

private const val PULSE_HALO_SCALE = 2.2f
private const val PULSE_DURATION_MILLIS = 1600

@Composable
private fun ScanTabButton(onClick: () -> Unit) {
    val colors = LocalAikuColors.current
    val description = stringResource(R.string.nav_scan)
    val shape = RoundedCornerShape(12.dp)

    Box(
        contentAlignment = Alignment.Center,
        modifier = Modifier
            .offset(y = (-20).dp)
            .size(60.dp)
            .shadow(elevation = 8.dp, shape = shape, ambientColor = colors.shadow, spotColor = colors.shadow)
            .clip(shape)
            .background(colors.scan)
            .border(4.dp, colors.divider, shape)
            .clickable(role = Role.Button, onClickLabel = description, onClick = onClick)
            .semantics { contentDescription = description },
    ) {
        Icon(painter = painterResource(R.drawable.ic_ui_scan), contentDescription = null, tint = colors.onScan, modifier = Modifier.size(28.dp))
    }
}

@Composable
fun BoardStub(board: String, modifier: Modifier = Modifier) {
    val colors = LocalAikuColors.current

    Column(
        horizontalAlignment = Alignment.CenterHorizontally,
        modifier = modifier.fillMaxWidth().fakeData().padding(24.dp),
    ) {
        Text(text = board, fontSize = 15.sp, fontWeight = FontWeight.Bold, color = colors.textTertiary, textAlign = TextAlign.Center)
    }
}

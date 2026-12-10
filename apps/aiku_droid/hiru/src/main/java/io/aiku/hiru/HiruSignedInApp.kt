package io.aiku.hiru

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.compose.LifecycleEventEffect
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import androidx.navigation.NavHostController
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import androidx.navigation.toRoute
import io.aiku.droid.R
import io.aiku.droid.data.api.WorkBadges
import io.aiku.droid.data.offline.SyncReason
import io.aiku.droid.data.session.StaffSession
import io.aiku.droid.ui.clocking.ClockScanQrScreen
import io.aiku.droid.ui.clocking.ClockingAdjustmentsScreen
import io.aiku.droid.ui.clocking.ClockingAdjustmentsViewModel
import io.aiku.droid.ui.clocking.ClockingCalendarScreen
import io.aiku.droid.ui.clocking.ClockingCalendarViewModel
import io.aiku.droid.ui.clocking.ClockingErrorScreen
import io.aiku.droid.ui.clocking.ClockingScreen
import io.aiku.droid.ui.clocking.ClockingViewModel
import io.aiku.droid.ui.clocking.LeaveScreen
import io.aiku.droid.ui.clocking.LeaveViewModel
import io.aiku.droid.ui.clocking.LocalClocking
import io.aiku.droid.ui.clocking.LocalClockingAdjustments
import io.aiku.droid.ui.clocking.LocalClockingCalendar
import io.aiku.droid.ui.clocking.LocalLeave
import io.aiku.droid.ui.clocking.LocalOvertime
import io.aiku.droid.ui.clocking.OvertimeScreen
import io.aiku.droid.ui.clocking.OvertimeViewModel
import io.aiku.droid.ui.clocking.TimesheetDayScreen
import io.aiku.droid.ui.clocking.TimesheetsScreen
import io.aiku.droid.ui.components.BarItem
import io.aiku.droid.ui.components.BarTab
import io.aiku.droid.ui.components.LocalMainBar
import io.aiku.droid.ui.components.LocalTabHandoff
import io.aiku.droid.ui.components.LocalToasts
import io.aiku.droid.ui.components.MainBarRow
import io.aiku.droid.ui.components.TabHandoff
import io.aiku.droid.ui.components.ToastHost
import io.aiku.droid.ui.components.ToastState
import io.aiku.droid.ui.components.LocalImageSource
import io.aiku.droid.ui.inbox.InboxScreen
import io.aiku.droid.ui.inbox.InboxViewModel
import io.aiku.droid.ui.live.LocalLiveChannels
import io.aiku.droid.ui.mywork.LocalWorkBadges
import io.aiku.droid.ui.mywork.WorkBadgesController
import io.aiku.droid.ui.mywork.inboxBadge
import io.aiku.droid.ui.navigation.AppNavigator
import io.aiku.droid.ui.navigation.AppearanceController
import io.aiku.droid.ui.navigation.AppearanceRoute
import io.aiku.droid.ui.navigation.ChangePasswordRoute
import io.aiku.droid.ui.navigation.ClockScanQrRoute
import io.aiku.droid.ui.navigation.ClockingAdjustmentsRoute
import io.aiku.droid.ui.navigation.ClockingCalendarRoute
import io.aiku.droid.ui.navigation.ClockingErrorRoute
import io.aiku.droid.ui.navigation.ClockingRoute
import io.aiku.droid.ui.navigation.HomeRoute
import io.aiku.droid.ui.navigation.InboxRoute
import io.aiku.droid.ui.navigation.LanguageRoute
import io.aiku.droid.ui.navigation.LeaveRoute
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalAppearanceController
import io.aiku.droid.ui.navigation.LocalStaff
import io.aiku.droid.ui.navigation.LocalWarehouse
import io.aiku.droid.ui.navigation.LocalWarehouses
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.navigation.MenuRoute
import io.aiku.droid.ui.navigation.NoWarehouseAccess
import io.aiku.droid.ui.navigation.OvertimeRoute
import io.aiku.droid.ui.navigation.ProfileRoute
import io.aiku.droid.ui.navigation.StatePreviewRoute
import io.aiku.droid.ui.navigation.TimesheetDayRoute
import io.aiku.droid.ui.navigation.TimesheetsRoute
import io.aiku.droid.ui.components.LocalOfflineIndicator
import io.aiku.droid.ui.profile.AppearanceScreen
import io.aiku.droid.ui.profile.ChangePasswordScreen
import io.aiku.droid.ui.profile.ChangePasswordViewModel
import io.aiku.droid.ui.profile.LanguageScreen
import io.aiku.droid.ui.profile.ProfileDetailsViewModel
import io.aiku.droid.ui.profile.ProfileScreen
import io.aiku.droid.ui.scan.LocalScanController
import io.aiku.droid.ui.states.LocalSupportServices
import io.aiku.droid.ui.states.ReportProblemSheet
import io.aiku.droid.ui.states.SessionExpiredScreen
import io.aiku.droid.ui.states.StatePreviewScreen
import io.aiku.droid.ui.states.SupportServices
import io.aiku.droid.ui.theme.Appearance
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update

private class InboxBadges : WorkBadgesController {
    private val mutableBadges = MutableStateFlow(WorkBadges())
    override val badges: StateFlow<WorkBadges> = mutableBadges.asStateFlow()
    override fun refresh() = Unit
    override fun showInboxUnread(count: Int) = mutableBadges.update { it.copy(inboxUnread = count) }
}

@Composable
fun HiruSignedInApp(container: HiruContainer, session: StaffSession) {
    val clockingViewModel: ClockingViewModel = viewModel(
        factory = viewModelFactory {
            initializer {
                ClockingViewModel(container.clockingApi, container.sessions, container.screenCache, onClockedOut = { container.offlineWork.syncNow(SyncReason.CLOCK_OUT) })
            }
        },
    )
    val leaveViewModel: LeaveViewModel = viewModel(factory = viewModelFactory { initializer { LeaveViewModel(container.hrApi, container.sessions) } })
    val adjustmentsViewModel: ClockingAdjustmentsViewModel = viewModel(factory = viewModelFactory { initializer { ClockingAdjustmentsViewModel(container.hrApi, container.sessions) } })
    val overtimeViewModel: OvertimeViewModel = viewModel(factory = viewModelFactory { initializer { OvertimeViewModel(container.hrApi, container.sessions) } })
    val calendarViewModel: ClockingCalendarViewModel = viewModel(factory = viewModelFactory { initializer { ClockingCalendarViewModel(container.hrApi, container.sessions) } })
    val isClockingSessionExpired by clockingViewModel.isSessionExpired.collectAsStateWithLifecycle()
    val isLeaveSessionExpired by leaveViewModel.isSessionExpired.collectAsStateWithLifecycle()
    val isAdjustmentsSessionExpired by adjustmentsViewModel.isSessionExpired.collectAsStateWithLifecycle()
    val isOvertimeSessionExpired by overtimeViewModel.isSessionExpired.collectAsStateWithLifecycle()
    val isCalendarSessionExpired by calendarViewModel.isSessionExpired.collectAsStateWithLifecycle()
    if (isClockingSessionExpired || isLeaveSessionExpired || isAdjustmentsSessionExpired || isOvertimeSessionExpired || isCalendarSessionExpired) {
        SessionExpiredScreen(onSignIn = container::endSession)
        return
    }

    val badges = remember { InboxBadges() }
    val navController = rememberNavController()
    val toasts = remember { ToastState() }
    var isReportOpen by remember { mutableStateOf(false) }
    val navigator = remember(navController) {
        HiruNavigator(navController = navController, onShowReport = { isReportOpen = true }, onSignOut = container::signOut)
    }
    LifecycleEventEffect(Lifecycle.Event.ON_START) { clockingViewModel.refresh() }
    val pendingPush by container.pushInbox.pending.collectAsStateWithLifecycle()
    LaunchedEffect(pendingPush) {
        val pushOpen = container.pushInbox.take() ?: return@LaunchedEffect
        navigator.open(InboxRoute)
        container.pushInbox.markRead(pushOpen.notificationId, onRead = {})
    }
    val appearance by container.settings.appearance.collectAsStateWithLifecycle()
    val isThemePerOrganisation by container.settings.isThemePerOrganisation.collectAsStateWithLifecycle()
    val appearanceController = remember(appearance, isThemePerOrganisation) {
        object : AppearanceController {
            override val appearance: Appearance = appearance
            override val isThemePerOrganisation: Boolean = isThemePerOrganisation
            override fun update(appearance: Appearance) = container.settings.updateAppearance(appearance)
            override fun updateThemePerOrganisation(isOn: Boolean) = container.settings.updateThemePerOrganisation(isOn)
        }
    }

    CompositionLocalProvider(
        LocalAppNavigator provides navigator,
        LocalMainBar provides { active -> HiruMainBar(active = active) },
        LocalWarehouse provides NoWarehouseAccess,
        LocalWarehouses provides emptyList(),
        LocalStaff provides session,
        LocalAppearanceController provides appearanceController,
        LocalToasts provides toasts,
        LocalClocking provides clockingViewModel,
        LocalLeave provides leaveViewModel,
        LocalClockingAdjustments provides adjustmentsViewModel,
        LocalOvertime provides overtimeViewModel,
        LocalClockingCalendar provides calendarViewModel,
        LocalWorkBadges provides badges,
        LocalTabHandoff provides remember { TabHandoff() },
        LocalScanController provides container.scans,
        LocalImageSource provides container.images,
        LocalSupportServices provides remember(container) { SupportServices(container.supportApi, container.sessions) },
        LocalOfflineIndicator provides container.offlineWork,
        LocalLiveChannels provides container.liveUpdates,
    ) {
        Box(modifier = Modifier.fillMaxSize()) {
            HiruNavHost(navController = navController, container = container)
            ToastHost(
                state = toasts,
                modifier = Modifier
                    .align(Alignment.BottomCenter)
                    .navigationBarsPadding()
                    .padding(start = 16.dp, end = 16.dp, bottom = 96.dp),
            )
        }
        if (isReportOpen) {
            ReportProblemSheet(onDismiss = { isReportOpen = false })
        }
    }
}

@Composable
private fun HiruMainBar(active: MainTab?) {
    val navigator = LocalAppNavigator.current
    val badges by LocalWorkBadges.current.badges.collectAsStateWithLifecycle()

    MainBarRow {
        BarTab(BarItem(MainTab.Home, R.string.tab_home, R.drawable.ic_ui_home), isActive = active == MainTab.Home, onClick = { navigator.openTab(MainTab.Home) })
        BarTab(BarItem(MainTab.Clocking, R.string.module_clocking, R.drawable.ic_fa_user_clock), isActive = active == MainTab.Clocking, onClick = { navigator.openTab(MainTab.Clocking) })
        BarTab(BarItem(MainTab.Inbox, R.string.tab_inbox, R.drawable.ic_ui_inbox, badges.inboxBadge), isActive = active == MainTab.Inbox, onClick = { navigator.openTab(MainTab.Inbox) })
        BarTab(BarItem(MainTab.Menu, R.string.tab_menu, R.drawable.ic_ui_menu), isActive = active == MainTab.Menu, onClick = { navigator.openTab(MainTab.Menu) })
    }
}

@Composable
private fun HiruNavHost(navController: NavHostController, container: HiruContainer) {
    NavHost(navController = navController, startDestination = HomeRoute) {
        composable<HomeRoute> {
            val update by container.appVersions.banner.collectAsStateWithLifecycle()
            HiruHomeScreen(update = update, onDismissUpdate = container.appVersions::dismissBanner)
        }
        composable<InboxRoute> {
            val inbox: InboxViewModel = viewModel(
                factory = viewModelFactory { initializer { InboxViewModel(container.inboxApi, container.sessions, container.pushInbox.arrivals, container.screenCache) } },
            )
            InboxScreen(inbox = inbox)
        }
        composable<MenuRoute> { HiruMenuScreen() }
        composable<ProfileRoute> {
            val profileDetailsViewModel: ProfileDetailsViewModel = viewModel(
                factory = viewModelFactory { initializer { ProfileDetailsViewModel(container.accountLanguage, container.sessions) } },
            )
            val profileDetails by profileDetailsViewModel.profile.collectAsStateWithLifecycle()
            val language by container.language.current.collectAsStateWithLifecycle()
            val isProfileRefreshing by profileDetailsViewModel.isRefreshing.collectAsStateWithLifecycle()
            ProfileScreen(
                details = profileDetails,
                language = language,
                isRefreshing = isProfileRefreshing,
                onRefresh = { profileDetailsViewModel.refresh(isPull = true) },
                showsScanning = false,
            )
        }
        composable<AppearanceRoute> { AppearanceScreen() }
        composable<LanguageRoute> { LanguageScreen(settings = container.language, onChoose = container.accountLanguage::choose) }
        composable<ChangePasswordRoute> {
            val changePasswordViewModel: ChangePasswordViewModel = viewModel(
                factory = viewModelFactory { initializer { ChangePasswordViewModel(container.authApi, container.sessions) } },
            )
            val changePasswordState by changePasswordViewModel.state.collectAsStateWithLifecycle()
            ChangePasswordScreen(state = changePasswordState, actions = changePasswordViewModel)
        }
        composable<StatePreviewRoute> { entry -> entry.toRoute<StatePreviewRoute>().let { route -> StatePreviewScreen(route.kind) } }
        composable<ClockingRoute> { ClockingScreen() }
        composable<ClockScanQrRoute> { ClockScanQrScreen() }
        composable<TimesheetsRoute> { TimesheetsScreen() }
        composable<TimesheetDayRoute> { entry -> entry.toRoute<TimesheetDayRoute>().let { route -> TimesheetDayScreen(route.date) } }
        composable<LeaveRoute> { LeaveScreen() }
        composable<ClockingAdjustmentsRoute> { ClockingAdjustmentsScreen() }
        composable<OvertimeRoute> { OvertimeScreen() }
        composable<ClockingCalendarRoute> { ClockingCalendarScreen() }
        composable<ClockingErrorRoute> { entry -> entry.toRoute<ClockingErrorRoute>().let { route -> ClockingErrorScreen(route.kind, route.message, route.scanned) } }
    }
}

private class HiruNavigator(
    private val navController: NavHostController,
    private val onShowReport: () -> Unit,
    private val onSignOut: () -> Unit,
) : AppNavigator {

    override fun open(route: Any) {
        navController.navigate(route) { launchSingleTop = true }
    }

    override fun switchSection(route: Any) {
        val currentDestinationId = navController.currentBackStackEntry?.destination?.id
        navController.navigate(route) {
            if (currentDestinationId != null) {
                popUpTo(currentDestinationId) { inclusive = true }
            }
            launchSingleTop = true
        }
    }

    override fun openTab(tab: MainTab) {
        val route: Any = when (tab) {
            MainTab.Home, MainTab.MyWork, MainTab.Scan -> HomeRoute
            MainTab.Clocking -> ClockingRoute
            MainTab.Inbox -> InboxRoute
            MainTab.Menu -> MenuRoute
        }
        if (route == HomeRoute) {
            navController.popBackStack(HomeRoute, inclusive = false)
            return
        }
        navController.navigate(route) {
            popUpTo(HomeRoute) { inclusive = false }
            launchSingleTop = true
        }
    }

    override fun back() {
        navController.popBackStack()
    }

    override fun showWarehouseSwitcher() = Unit

    override fun showReportProblem() = onShowReport()

    override fun signOut() = onSignOut()
}

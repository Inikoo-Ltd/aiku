package io.aiku.droid.ui.app

import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import io.aiku.droid.R
import io.aiku.droid.ui.components.BarItem
import io.aiku.droid.ui.components.BarTab
import io.aiku.droid.ui.components.MainBarRow
import io.aiku.droid.ui.components.ScanBarSlot
import io.aiku.droid.ui.mywork.LocalWorkBadges
import io.aiku.droid.ui.mywork.myWorkBadge
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.LocalWarehouses
import io.aiku.droid.ui.navigation.MainTab
import io.aiku.droid.ui.mywork.inboxBadge

@Composable
fun AppMainBar(active: MainTab?) {
    val navigator = LocalAppNavigator.current
    val showScan = LocalWarehouses.current.isNotEmpty()
    val badges by LocalWorkBadges.current.badges.collectAsStateWithLifecycle()

    MainBarRow {
        BarTab(BarItem(MainTab.Home, R.string.tab_home, R.drawable.ic_ui_home), isActive = active == MainTab.Home, onClick = { navigator.openTab(MainTab.Home) })
        BarTab(BarItem(MainTab.MyWork, R.string.tab_my_work, R.drawable.ic_ui_my_work, badges.myWorkBadge), isActive = active == MainTab.MyWork, onClick = { navigator.openTab(MainTab.MyWork) })
        if (showScan) {
            ScanBarSlot(onClick = { navigator.openTab(MainTab.Scan) })
        }
        BarTab(BarItem(MainTab.Inbox, R.string.tab_inbox, R.drawable.ic_ui_inbox, badges.inboxBadge), isActive = active == MainTab.Inbox, onClick = { navigator.openTab(MainTab.Inbox) })
        BarTab(BarItem(MainTab.Menu, R.string.tab_menu, R.drawable.ic_ui_menu), isActive = active == MainTab.Menu, onClick = { navigator.openTab(MainTab.Menu) })
    }
}

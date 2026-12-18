package io.aiku.droid.ui.verba

import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable
import androidx.navigation.toRoute
import io.aiku.droid.AppContainer
import io.aiku.droid.data.api.VerbaSections
import io.aiku.droid.ui.navigation.LocalAppNavigator
import io.aiku.droid.ui.navigation.VerbaCallSummaryRoute
import io.aiku.droid.ui.navigation.VerbaRoute
import io.aiku.droid.ui.navigation.VerbaSearchRoute
import io.aiku.droid.ui.navigation.VerbaSettingsRoute

@Composable
fun VerbaHomeSection() {
    VerbaHomeContent()
}

@Composable
fun VerbaActivitySection() {
    VerbaActivityContent()
}

@Composable
fun VerbaCallsSection() {
    VerbaCallListContent()
}

@Suppress("UNUSED_PARAMETER")
fun NavGraphBuilder.verbaHubExtrasDestinations(container: AppContainer) {
    composable<VerbaSettingsRoute> { entry -> VerbaSettingsScreen(initialTab = entry.toRoute<VerbaSettingsRoute>().tab) }
    composable<VerbaSearchRoute> { entry -> VerbaSearchScreen(route = entry.toRoute<VerbaSearchRoute>()) }
    composable<VerbaCallSummaryUlidRoute> { entry ->
        val route = entry.toRoute<VerbaCallSummaryUlidRoute>()
        VerbaCallSummaryScreen(callUlid = route.callUlid, fallbackTitle = route.title)
    }
    composable<VerbaCallSummaryRoute> {
        val navigator = LocalAppNavigator.current
        LaunchedEffect(Unit) { navigator.switchSection(VerbaRoute(VerbaSections.CALLS)) }
    }
}

package io.aiku.droid.ui.splash

import io.aiku.droid.data.session.StaffSession
import io.aiku.droid.ui.app.WarehousesUiState
import io.aiku.droid.update.AppUpdate

fun startupDestination(update: AppUpdate, session: StaffSession?, warehouses: WarehousesUiState?): StartupDestination = when {
    update is AppUpdate.Required -> StartupDestination.UpdateRequired
    session == null -> StartupDestination.SignIn
    warehouses == null || warehouses == WarehousesUiState.Loading -> StartupDestination.Undecided
    else -> StartupDestination.SignedIn
}

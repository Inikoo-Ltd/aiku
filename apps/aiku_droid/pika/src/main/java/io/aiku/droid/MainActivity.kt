package io.aiku.droid

import androidx.compose.runtime.Composable
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import io.aiku.droid.data.session.StaffSession
import io.aiku.droid.ui.app.SignedInApp
import io.aiku.droid.ui.app.WarehousesUiState
import io.aiku.droid.ui.app.WarehousesViewModel
import io.aiku.droid.ui.app.warehousesViewModelFactory

class MainActivity : AikuActivity() {

    private val container: AppContainer get() = (application as AikuDroidApplication).container

    @Composable
    override fun isShellReady(session: StaffSession): Boolean {
        val warehousesViewModel: WarehousesViewModel = viewModel(factory = warehousesViewModelFactory(container))
        return warehousesViewModel.state.collectAsStateWithLifecycle().value != WarehousesUiState.Loading
    }

    @Composable
    override fun SignedInContent(session: StaffSession) {
        SignedInApp(container = container, session = session)
    }
}

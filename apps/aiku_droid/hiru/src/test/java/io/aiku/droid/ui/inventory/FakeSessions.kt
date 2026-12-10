package io.aiku.droid.ui.inventory

import io.aiku.droid.data.session.SessionRepository
import io.aiku.droid.data.session.StaffSession
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow

class FakeSessions(session: StaffSession? = StaffSession(token = "7|abc", userId = 42, username = "stock", displayName = "Ana")) : SessionRepository {
    private val current = MutableStateFlow(session)
    override val session: StateFlow<StaffSession?> = current.asStateFlow()

    override fun start(session: StaffSession, rememberOnDevice: Boolean) {
        current.value = session
    }

    override fun end() {
        current.value = null
    }
}

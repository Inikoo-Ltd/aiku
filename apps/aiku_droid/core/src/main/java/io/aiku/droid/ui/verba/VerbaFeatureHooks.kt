package io.aiku.droid.ui.verba

import androidx.compose.runtime.Composable
import io.aiku.droid.ui.states.SessionExpiredScreen

@Composable
fun SessionExpiredGuard(isExpired: Boolean) {
    if (isExpired) {
        val client = LocalVerbaClient.current
        SessionExpiredScreen(onSignIn = client::signInAgain)
    }
}

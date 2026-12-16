package io.aiku.droid.push

import io.aiku.droid.AikuApp

object PushRouting {
    fun shows(app: AikuApp, data: Map<String, String>, isSignedIn: Boolean, isInstalled: (AikuApp) -> Boolean): Boolean = when {
        !isSignedIn -> false
        PushData.isVerba(data) -> app == AikuApp.Verba
        app == AikuApp.Pika -> true
        app == AikuApp.Hiru -> !isInstalled(AikuApp.Pika)
        else -> false
    }
}

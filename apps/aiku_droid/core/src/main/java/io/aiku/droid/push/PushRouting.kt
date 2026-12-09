package io.aiku.droid.push

import io.aiku.droid.AikuApp

/**
 * Which of the three apps shows a push, so nothing rings twice on a phone with more than one of them.
 * Each app registers its own token (`app` on `PUT push-token`), but until aiku sends each push only to the
 * app it is for, every app receives every push and drops the ones that are not its own:
 * Verba messages and calls show in Verba alone; work notifications (the Inbox) show in Pika, and in Hiru
 * only when Pika is not on the phone.
 */
object PushRouting {
    fun shows(app: AikuApp, data: Map<String, String>, isInstalled: (AikuApp) -> Boolean): Boolean = when {
        PushData.isVerba(data) -> app == AikuApp.Verba
        app == AikuApp.Pika -> true
        app == AikuApp.Hiru -> !isInstalled(AikuApp.Pika)
        else -> false
    }
}

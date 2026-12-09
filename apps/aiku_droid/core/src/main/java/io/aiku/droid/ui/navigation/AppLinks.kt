package io.aiku.droid.ui.navigation

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Bundle
import io.aiku.droid.AikuApp
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.serialization.KSerializer
import kotlinx.serialization.json.Json
import kotlinx.serialization.serializer

/**
 * Which app shows a screen. Verba's screens (and Ask CRM / V·Ops, which opens a record's chat) are Verba's,
 * Clocking & HR is Hiru's, the account screens every app has (Home, Inbox, Menu, Profile and its pages)
 * belong to none, and everything else is warehouse work, Pika's.
 */
object RouteOwners {
    private const val VERBA_PACKAGE = "io.aiku.droid.ui.verba."
    private const val CLOCKING_PACKAGE = "io.aiku.droid.ui.clocking."

    fun ownerOf(route: Any): AikuApp? {
        val className = route.javaClass.name
        return when {
            className.startsWith(VERBA_PACKAGE) -> AikuApp.Verba
            className.startsWith(CLOCKING_PACKAGE) -> AikuApp.Hiru
            else -> when (route) {
                is VerbaRoute, is VerbaChatRoute, is VerbaSlackChatRoute, is VerbaProfileRoute, is VerbaMediaRoute,
                is VerbaDeskDetailsRoute, VerbaSettingsRoute, VerbaSearchRoute, VerbaNewChatRoute, is VerbaCallRoute,
                is VerbaCallSummaryRoute, is AskCrmRoute,
                -> AikuApp.Verba

                ClockingRoute, ClockScanQrRoute, TimesheetsRoute, is TimesheetDayRoute, LeaveRoute, ClockingAdjustmentsRoute,
                OvertimeRoute, ClockingCalendarRoute, is ClockingErrorRoute,
                -> AikuApp.Hiru

                HomeRoute, InboxRoute, MenuRoute, ProfileRoute, AppearanceRoute, LanguageRoute, ChangePasswordRoute,
                is StatePreviewRoute,
                -> null

                else -> AikuApp.Pika
            }
        }
    }

    fun isShownIn(app: AikuApp, route: Any): Boolean = ownerOf(route).let { it == null || it == app }
}

/**
 * A route sent to a sibling app as two intent extras: its class name and its JSON. Only the app's own
 * route classes are accepted back, so another app cannot make one open anything else.
 */
object RouteLinks {
    const val EXTRA_ROUTE_CLASS = "io.aiku.open.route"
    const val EXTRA_ROUTE_JSON = "io.aiku.open.json"

    private val allowedPackages = listOf("io.aiku.droid.ui.navigation.", "io.aiku.droid.ui.verba.", "io.aiku.droid.ui.clocking.")
    private val json = Json { ignoreUnknownKeys = true }

    @Suppress("UNCHECKED_CAST")
    fun encode(route: Any): Pair<String, String>? = runCatching {
        val routeSerializer = serializer(route.javaClass) as KSerializer<Any>
        route.javaClass.name to json.encodeToString(routeSerializer, route)
    }.getOrNull()

    fun decode(className: String?, routeJson: String?): Any? {
        if (className == null || routeJson == null || !isAllowed(className)) {
            return null
        }
        return runCatching { json.decodeFromString(serializer(Class.forName(className)), routeJson) }.getOrNull()
    }

    fun decode(extras: Bundle?): Any? = decode(extras?.getString(EXTRA_ROUTE_CLASS), extras?.getString(EXTRA_ROUTE_JSON))

    fun isAllowed(className: String): Boolean = className.endsWith("Route") && allowedPackages.any { className.startsWith(it) && className.indexOf('.', it.length) < 0 }
}

/** Opens a screen in Pika, Hiru or Verba. When that app is not on the phone, aiku web opens instead (there is no store listing yet). */
class SiblingApps(private val context: Context, private val webBaseUrl: String) {

    fun isInstalled(app: AikuApp): Boolean = context.packageManager.getLaunchIntentForPackage(app.packageName) != null

    fun open(app: AikuApp, route: Any?) {
        val launch = context.packageManager.getLaunchIntentForPackage(app.packageName)
        if (launch != null) {
            route?.let(RouteLinks::encode)?.let { (className, routeJson) ->
                launch.putExtra(RouteLinks.EXTRA_ROUTE_CLASS, className)
                launch.putExtra(RouteLinks.EXTRA_ROUTE_JSON, routeJson)
            }
            launch.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP or Intent.FLAG_ACTIVITY_SINGLE_TOP)
            if (start(launch)) {
                return
            }
        }
        start(Intent(Intent.ACTION_VIEW, Uri.parse(webBaseUrl.trimEnd('/') + app.webPath)).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    }

    private fun start(intent: Intent): Boolean = try {
        context.startActivity(intent)
        true
    } catch (_: ActivityNotFoundException) {
        false
    }
}

/** A screen another app asked this one to open, waiting until the signed-in shell can show it. */
class AppLinkInbox {
    private val pendingRoute = MutableStateFlow<Any?>(null)

    val pending: StateFlow<Any?> = pendingRoute.asStateFlow()

    fun receive(route: Any) {
        pendingRoute.value = route
    }

    fun take(): Any? = pendingRoute.value.also { pendingRoute.value = null }
}

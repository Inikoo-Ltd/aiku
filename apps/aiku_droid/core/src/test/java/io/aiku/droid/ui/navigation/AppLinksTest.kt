package io.aiku.droid.ui.navigation

import io.aiku.droid.AikuApp
import io.aiku.droid.ui.verba.VerbaCallSummaryUlidRoute
import io.aiku.droid.ui.verba.VerbaNotesRoute
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class AppLinksTest {

    @Test
    fun verbaScreensAndRecordChatsBelongToVerba() {
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaRoute("ops")))
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaChatRoute(ulid = "01J", title = "Sarah")))
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaSettingsRoute()))
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaSearchRoute()))
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaNotesRoute))
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaSearchRoute(conversationUlid = "01J", title = "Sarah")))
        assertEquals(AikuApp.Verba, RouteOwners.ownerOf(VerbaCallSummaryUlidRoute(callUlid = "01K", title = "Call")))
    }

    @Test
    fun clockingAndHrBelongToHiru() {
        assertEquals(AikuApp.Hiru, RouteOwners.ownerOf(ClockingRoute))
        assertEquals(AikuApp.Hiru, RouteOwners.ownerOf(LeaveRoute))
        assertEquals(AikuApp.Hiru, RouteOwners.ownerOf(TimesheetDayRoute(date = "2026-12-09")))
    }

    @Test
    fun accountScreensBelongToEveryApp() {
        listOf(HomeRoute, InboxRoute, MenuRoute, ProfileRoute, AppearanceRoute, LanguageRoute, ChangePasswordRoute).forEach { route ->
            assertNull(RouteOwners.ownerOf(route))
            AikuApp.entries.forEach { app -> assertTrue(RouteOwners.isShownIn(app, route)) }
        }
    }

    @Test
    fun warehouseWorkBelongsToPika() {
        assertEquals(AikuApp.Pika, RouteOwners.ownerOf(MyWorkRoute))
        assertEquals(AikuApp.Pika, RouteOwners.ownerOf(DeliveryNoteToDoRoute(id = 3, reference = "AR24811")))
        assertEquals(AikuApp.Pika, RouteOwners.ownerOf(SyncQueueRoute))
        assertEquals(AikuApp.Pika, RouteOwners.ownerOf(AskCrmRoute(context = "delivery_note", id = 7, reference = "AR24811")))
        assertFalse(RouteOwners.isShownIn(AikuApp.Verba, MyWorkRoute))
    }

    @Test
    fun aRouteSurvivesTheTripToASiblingApp() {
        val route = AskCrmRoute(context = "picking_session", id = 42, reference = "PS-0042")
        val (className, json) = requireNotNull(RouteLinks.encode(route))

        assertEquals(route, RouteLinks.decode(className, json))
    }

    @Test
    fun aSearchLimitedToAChatSurvivesTheTrip() {
        val route = VerbaSearchRoute(slackChannelId = 31, title = "#warehouse")
        val (className, json) = requireNotNull(RouteLinks.encode(route))

        assertEquals(route, RouteLinks.decode(className, json))
    }

    @Test
    fun anObjectRouteSurvivesTheTrip() {
        val (className, json) = requireNotNull(RouteLinks.encode(ClockingRoute))

        assertEquals(ClockingRoute, RouteLinks.decode(className, json))
    }

    @Test
    fun onlyTheAppsOwnRoutesAreOpened() {
        assertNull(RouteLinks.decode("java.lang.String", "\"x\""))
        assertNull(RouteLinks.decode("io.aiku.droid.AppContainer", "{}"))
        assertNull(RouteLinks.decode("io.aiku.droid.ui.navigation.nested.EvilRoute", "{}"))
        assertNull(RouteLinks.decode("io.aiku.droid.ui.navigation.ClockingRoute", null))
        assertNull(RouteLinks.decode("io.aiku.droid.ui.navigation.VerbaChatRoute", "not json"))
        assertTrue(RouteLinks.isAllowed("io.aiku.droid.ui.navigation.VerbaChatRoute"))
        assertFalse(RouteLinks.isAllowed("io.aiku.droid.ui.navigation.PreviewNavigator"))
    }

    @Test
    fun anAppIsFoundByItsManifestKey() {
        assertEquals(AikuApp.Hiru, AikuApp.ofKey("hiru"))
        assertNull(AikuApp.ofKey("droid"))
    }
}

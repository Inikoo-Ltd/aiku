import Foundation
import Testing
@testable import Pika

@MainActor
struct AppLinksTests {
    private let ulid = "01JCRMCONVERSATION0000000A"

    @Test func eachAppHasItsOwnSchemeWithTheDebugSuffix() {
        #expect(AikuStaffApp.verba.scheme(isDebug: false) == "io.aiku.verba")
        #expect(AikuStaffApp.verba.scheme(isDebug: true) == "io.aiku.verba.dev")
        #expect(AikuStaffApp.pika.scheme(isDebug: true) == "io.aiku.pika.dev")
        #expect(AikuStaffApp.isDebug(bundleIdentifier: "io.aiku.pika.dev"))
        #expect(AikuStaffApp.isDebug(bundleIdentifier: "io.aiku.pika") == false)
        #expect(AikuStaffApp.isDebug(bundleIdentifier: nil) == false)
    }

    @Test func anAppKnowsWhichOneItIsFromItsBundleIdentifier() {
        #expect(AikuStaffApp.of(bundleIdentifier: "io.aiku.hiru") == .hiru)
        #expect(AikuStaffApp.of(bundleIdentifier: "io.aiku.verba.dev") == .verba)
        #expect(AikuStaffApp.of(bundleIdentifier: "io.aiku.pika.tests") == nil)
        #expect(AikuStaffApp.of(bundleIdentifier: nil) == nil)
    }

    @Test func aConversationLinkOpensVerba() throws {
        let url = try #require(AppLinks.url(for: .conversation(ulid: ulid), isDebug: false))
        #expect(url.absoluteString == "io.aiku.verba://conversation/\(ulid)")
        #expect(AppLinks.link(from: url, openedIn: .verba, isDebug: false) == .conversation(ulid: ulid))

        let debug = try #require(AppLinks.url(for: .conversation(ulid: ulid), isDebug: true))
        #expect(debug.absoluteString == "io.aiku.verba.dev://conversation/\(ulid)")
        #expect(AppLinks.link(from: debug, openedIn: .verba, isDebug: true) == .conversation(ulid: ulid))
    }

    @Test func aRecordLinkOpensPikaAndKeepsItsReferenceAndWarehouse() throws {
        let target = MobileInboxTarget(kind: .deliveryNote, id: 812, reference: "AR24811", warehouseID: 3)
        let url = try #require(AppLinks.url(for: .record(target), isDebug: true))
        #expect(url.absoluteString == "io.aiku.pika.dev://record/delivery_note/812?reference=AR24811&warehouse=3")
        #expect(AppLinks.link(from: url, openedIn: .pika, isDebug: true) == .record(target))

        let session = MobileInboxTarget(kind: .pickingSession, id: 5)
        let sessionURL = try #require(AppLinks.url(for: .record(session), isDebug: false))
        #expect(sessionURL.absoluteString == "io.aiku.pika://record/picking_session/5")
        #expect(AppLinks.link(from: sessionURL, openedIn: .pika, isDebug: false) == .record(session))

        let customerReturn = MobileInboxTarget(kind: .customerReturn, id: 9, reference: "RET 1/2")
        let returnURL = try #require(AppLinks.url(for: .record(customerReturn), isDebug: false))
        #expect(AppLinks.link(from: returnURL, openedIn: .pika, isDebug: false) == .record(customerReturn))
    }

    @Test func linksForAnotherAppOrBuildAreIgnored() throws {
        let conversation = try #require(AppLinks.url(for: .conversation(ulid: ulid), isDebug: false))
        #expect(AppLinks.link(from: conversation, openedIn: .pika, isDebug: false) == nil)
        #expect(AppLinks.link(from: conversation, openedIn: .verba, isDebug: true) == nil)

        let record = try #require(AppLinks.url(for: .record(MobileInboxTarget(kind: .deliveryNote, id: 1)), isDebug: false))
        #expect(AppLinks.link(from: record, openedIn: .verba, isDebug: false) == nil)
    }

    @Test func malformedLinksAreIgnored() throws {
        let broken = [
            "io.aiku.verba://conversation/",
            "io.aiku.verba://conversation/short",
            "io.aiku.verba://conversation/\(ulid)/extra",
            "io.aiku.verba://chat/\(ulid)",
            "io.aiku.pika://record/order/5",
            "io.aiku.pika://record/delivery_note/0",
            "io.aiku.pika://record/delivery_note/abc",
            "io.aiku.pika://record/delivery_note",
            "https://aiku.io/vx/c/\(ulid)",
        ]
        for text in broken {
            let url = try #require(URL(string: text))
            #expect(AppLinks.link(from: url, openedIn: .verba, isDebug: false) == nil)
            #expect(AppLinks.link(from: url, openedIn: .pika, isDebug: false) == nil)
        }
        #expect(AppLinks.url(for: .conversation(ulid: "../x"), isDebug: false) == nil)
        #expect(AppLinks.url(for: .record(MobileInboxTarget(kind: .deliveryNote, id: 0)), isDebug: false) == nil)
    }

    @Test func aWarehouseThatIsNotANumberIsDropped() throws {
        let url = try #require(URL(string: "io.aiku.pika://record/return/9?warehouse=abc&reference=%20RET9%20"))
        #expect(AppLinks.link(from: url, openedIn: .pika, isDebug: false) == .record(MobileInboxTarget(kind: .customerReturn, id: 9, reference: "RET9")))
    }

    @Test func withoutTheOtherAppTheWebOpensOnTheApiHost() throws {
        let release = try #require(URL(string: "https://aiku.io/app/api"))
        #expect(AppLinks.webURL(for: .conversation(ulid: ulid), apiBaseURL: release)?.absoluteString == "https://aiku.io/vx/c/\(ulid)")
        #expect(AppLinks.webURL(for: .record(MobileInboxTarget(kind: .deliveryNote, id: 1)), apiBaseURL: release)?.absoluteString == "https://aiku.io/")

        let device = try #require(URL(string: "http://192.168.1.20:8000/app/api"))
        #expect(AppLinks.webURL(for: .conversation(ulid: ulid), apiBaseURL: device)?.absoluteString == "http://192.168.1.20:8000/vx/c/\(ulid)")
    }

    @Test func aVopsChatsRecordOpensInPikaOnlyForWarehouseRecords() {
        #expect(AppLinks.recordTarget(contextType: "DeliveryNote", contextID: 7, reference: "AR1") == MobileInboxTarget(kind: .deliveryNote, id: 7, reference: "AR1"))
        #expect(AppLinks.recordTarget(contextType: "PickingSession", contextID: 4, reference: "PS4") == MobileInboxTarget(kind: .pickingSession, id: 4, reference: "PS4"))
        #expect(AppLinks.recordTarget(contextType: "ReturnDeliveryNote", contextID: 2, reference: "R2")?.kind == .customerReturn)
        #expect(AppLinks.recordTarget(contextType: "Order", contextID: 7, reference: "O7") == nil)
        #expect(AppLinks.recordTarget(contextType: "DeliveryNote", contextID: nil, reference: "AR1") == nil)
        #expect(AppLinks.recordTarget(contextType: nil, contextID: 7, reference: "AR1") == nil)
    }

    @Test func verbaOpensALinkedConversationAfterOneRefreshAtMost() {
        #expect(ConversationLinkStep.next(chatID: "01JCRM", hasRefreshed: false) == .open(chatID: "01JCRM"))
        #expect(ConversationLinkStep.next(chatID: nil, hasRefreshed: false) == .refresh)
        #expect(ConversationLinkStep.next(chatID: nil, hasRefreshed: true) == .notFound)
        #expect(ConversationLinkStep.next(chatID: "01JCRM", hasRefreshed: true) == .open(chatID: "01JCRM"))
    }

    @Test func theInboxKeepsOnlyLinksForThisAppUntilTaken() throws {
        let inbox = AppLinkInbox()
        let record = try #require(URL(string: "io.aiku.pika.dev://record/delivery_note/812"))
        let conversation = try #require(URL(string: "io.aiku.verba.dev://conversation/\(ulid)"))

        #expect(inbox.receive(conversation, in: .pika, isDebug: true) == false)
        #expect(inbox.pending == nil)
        #expect(inbox.receive(record, in: .pika, isDebug: true))
        #expect(inbox.pending == .record(MobileInboxTarget(kind: .deliveryNote, id: 812)))
        #expect(inbox.take() == .record(MobileInboxTarget(kind: .deliveryNote, id: 812)))
        #expect(inbox.pending == nil)
        #expect(inbox.take() == nil)
    }

    @Test func aMeetingLinkJoinsTheMeetingInVerba() throws {
        let code = "AbCdEfGhIjKlMnOpQrStUvWx"
        let url = try #require(AppLinks.url(for: .meeting(code: code), isDebug: false))
        #expect(url.absoluteString == "io.aiku.verba://meet/\(code)")
        #expect(AppLinks.link(from: url, openedIn: .verba, isDebug: false) == .meeting(code: code))
        #expect(AppLinks.link(from: url, openedIn: .pika, isDebug: false) == nil)

        let api = try #require(URL(string: "https://aiku.io/app/api"))
        let onApiHost = try #require(URL(string: "https://aiku.io/meet/\(code)"))
        let elsewhere = try #require(URL(string: "https://other.example/meet/\(code)"))
        let shortCode = try #require(URL(string: "https://aiku.io/meet/short"))
        let conversation = try #require(URL(string: "https://aiku.io/vx/c/\(ulid)"))
        #expect(AppLinks.meetingLink(from: onApiHost, apiBaseURL: api) == .meeting(code: code))
        #expect(AppLinks.meetingLink(from: elsewhere, apiBaseURL: api) == nil)
        #expect(AppLinks.meetingLink(from: shortCode, apiBaseURL: api) == nil)
        #expect(AppLinks.meetingLink(from: conversation, apiBaseURL: api) == nil)
        #expect(AppLinks.webURL(for: .meeting(code: code), apiBaseURL: api)?.absoluteString == "https://aiku.io/meet/\(code)")
        #expect(AppLinks.url(for: .meeting(code: "x"), isDebug: false) == nil)
    }
}

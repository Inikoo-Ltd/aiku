import Foundation
import Testing
@testable import Pika

@MainActor
struct PikaPushTests {
    private final class CallRecorder: @unchecked Sendable {
        private let lock = NSLock()
        private var recorded: [String] = []

        var calls: [String] {
            lock.withLock { recorded }
        }

        func record(_ call: String) {
            lock.withLock { recorded.append(call) }
        }
    }

    private static let warehousesJSON = #"""
    [
      {"id":1,"code":"WH1","name":"Main Warehouse","organisation":{"id":1,"name":"AW UK"},"can":{"view_locations":true,"edit_locations":false}},
      {"id":2,"code":"ES1","name":"Almacén","organisation":{"id":3,"name":"AW Spain"},"can":{"view_locations":true,"edit_locations":false}}
    ]
    """#

    private static let notificationID = "9f3c2a54-7d1e-4b9a-9a3e-2f1c0b8d7e61"

    private func workPush(
        kind: String = "delivery_note",
        recordType: String = "delivery_note",
        recordID: String = "101",
        warehouseID: String = "1",
        typeGroup: String = ""
    ) -> [AnyHashable: Any] {
        [
            "notification_id": Self.notificationID,
            "kind": kind,
            "event": "assigned",
            "record_type": recordType,
            "record_id": recordID,
            "reference": "GB592347",
            "warehouse_id": warehouseID,
            "state": "handling",
            "type_group": typeGroup,
            "aps": ["alert": ["title": "GB592347 assigned to you", "body": "Louis Perez assigned GB592347 to you."]]
        ]
    }

    private func warehouses() throws -> [MobileWarehouse] {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode([MobileWarehouse].self, from: Data(Self.warehousesJSON.utf8))
    }

    private func center(
        recorder: CallRecorder,
        isAvailable: Bool = true,
        isAllowed: Bool = true,
        token: String? = "fcm-token-1"
    ) -> PikaPushCenter {
        let device = PikaPushDevice(
            requestAuthorization: {
                recorder.record("ask")
                return isAllowed
            },
            registerForRemoteNotifications: { recorder.record("register remote") },
            currentToken: { token },
            forgetToken: { recorder.record("forget token") },
            removeDelivered: { recorder.record("remove delivered") }
        )
        let service = PikaPushService(
            register: { registration in recorder.record("PUT \(registration.token) \(registration.appVersion)") },
            unregister: { recorder.record("DELETE") },
            markRead: { id in recorder.record("read \(id)") }
        )
        let center = PikaPushCenter(device: device, service: service, appVersion: "0.1.0")
        if isAvailable {
            center.becameAvailable()
        }
        return center
    }

    @Test func workPushBecomesTheRecordToOpen() throws {
        let message = PikaPushMessage(userInfo: workPush())

        #expect(message.isWork)
        #expect(!message.isVerba)
        #expect(message.notificationID == Self.notificationID)
        #expect(message.target == MobileInboxTarget(kind: .deliveryNote, id: 101, reference: "GB592347", state: "handling", warehouseID: 1, typeGroup: nil))
    }

    @Test func everyWorkKindIsRead() {
        #expect(PikaPushMessage(userInfo: workPush(kind: "picking_session", recordType: "picking_session", recordID: "9")).target?.kind == .pickingSession)
        #expect(PikaPushMessage(userInfo: workPush(kind: "return", recordType: "return", recordID: "31")).target?.kind == .customerReturn)
        let palletReturn = PikaPushMessage(userInfo: workPush(kind: "pallet_return", recordType: "pallet_return", recordID: "7", typeGroup: "items"))
        #expect(palletReturn.target?.kind == .palletReturn)
        #expect(palletReturn.target?.typeGroup == "items")
        #expect(PikaPushMessage(userInfo: workPush(kind: "", recordType: "return", recordID: "31")).target?.kind == .customerReturn)
    }

    @Test func emptyOrNullValuesAreMissing() {
        let message = PikaPushMessage(userInfo: workPush(warehouseID: "null"))

        #expect(message.target?.warehouseID == nil)
        #expect(message.target?.typeGroup == nil)
        #expect(PikaPushMessage(userInfo: workPush(recordID: "")).target == nil)
        #expect(PikaPushMessage(userInfo: workPush(kind: "invoice", recordType: "invoice")).target == nil)
    }

    @Test func numbersInThePayloadAreRead() {
        let message = PikaPushMessage(userInfo: ["notification_id": Self.notificationID, "kind": "delivery_note", "record_id": NSNumber(value: 101), "warehouse_id": NSNumber(value: 2)])

        #expect(message.target?.id == 101)
        #expect(message.target?.warehouseID == 2)
    }

    @Test func recordInTheCurrentWarehouseOpensDirectly() throws {
        let warehouses = try warehouses()
        let message = PikaPushMessage(userInfo: workPush())
        let target = try #require(message.target)

        #expect(message.destination(currentWarehouseID: 1, warehouses: warehouses) == .record(target, switchTo: nil))
    }

    @Test func recordInAnotherOfTheUsersWarehousesSwitchesFirst() throws {
        let warehouses = try warehouses()
        let message = PikaPushMessage(userInfo: workPush(kind: "pallet_return", recordType: "pallet_return", recordID: "7", warehouseID: "2"))
        let target = try #require(message.target)

        #expect(message.destination(currentWarehouseID: 1, warehouses: warehouses) == .record(target, switchTo: warehouses[1]))
    }

    @Test func recordTheUserCannotOpenHereOpensTheInbox() throws {
        let warehouses = try warehouses()

        #expect(PikaPushMessage(userInfo: workPush(warehouseID: "9")).destination(currentWarehouseID: 1, warehouses: warehouses) == .inbox)
        #expect(PikaPushMessage(userInfo: workPush(warehouseID: "")).destination(currentWarehouseID: 1, warehouses: warehouses) == .inbox)
        #expect(PikaPushMessage(userInfo: workPush()).destination(currentWarehouseID: nil, warehouses: []) == .inbox)
        #expect(PikaPushMessage(userInfo: workPush(recordID: "")).destination(currentWarehouseID: 1, warehouses: warehouses) == .inbox)
    }

    @Test func verbaPushesAreDropped() {
        let chat = PikaPushMessage(userInfo: ["type": "verba", "conversation": "01JABCDEF", "notification_id": "abc"])
        let call = PikaPushMessage(userInfo: ["type": "verba_call", "call": "01JCALL"])

        #expect(chat.isVerba)
        #expect(call.isVerba)
        #expect(!chat.isWork)
        #expect(!PikaPushRules.presentsInFront(chat, isSignedIn: true))
        #expect(!PikaPushRules.presentsInFront(call, isSignedIn: true))
        #expect(!PikaPushRules.opensOnTap(chat, signedIn: true))
    }

    @Test func nothingShowsOrOpensWhileSignedOut() {
        let message = PikaPushMessage(userInfo: workPush())

        #expect(PikaPushRules.presentsInFront(message, isSignedIn: true))
        #expect(!PikaPushRules.presentsInFront(message, isSignedIn: false))
        #expect(PikaPushRules.opensOnTap(message, signedIn: true))
        #expect(PikaPushRules.opensOnTap(message, signedIn: nil))
        #expect(!PikaPushRules.opensOnTap(message, signedIn: false))
    }

    @Test func registerSendsThePikaIOSToken() throws {
        let endpoint = Endpoint.pikaPushToken(PikaPushRegistration(token: "fcm-token-1", appVersion: "0.1.0"))
        let body = try JSONDecoder().decode([String: String].self, from: try #require(endpoint.body))

        #expect(endpoint.path == "mobile/push-token")
        #expect(endpoint.method == .put)
        #expect(body == ["token": "fcm-token-1", "platform": "ios", "app": "pika", "app_version": "0.1.0"])
        #expect(Endpoint.pikaPushTokenRemoval.path == "mobile/push-token")
        #expect(Endpoint.pikaPushTokenRemoval.method == .delete)
    }

    @Test func registerLeavesOutAMissingVersion() {
        #expect(PikaPushRegistration(token: "t", appVersion: "").fields == ["token": "t", "platform": "ios", "app": "pika"])
    }

    @Test func signingInAsksAndRegistersTheToken() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder)

        await push.setSignedIn(true)
        await push.registerCurrentToken()
        await push.tokenRefreshed("fcm-token-2")

        #expect(recorder.calls == ["ask", "register remote", "PUT fcm-token-1 0.1.0", "PUT fcm-token-2 0.1.0"])
    }

    @Test func deniedPermissionRegistersNothingRemote() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder, isAllowed: false)

        await push.setSignedIn(true)

        #expect(recorder.calls == ["ask"])
    }

    @Test func noTokenIsSentWhileSignedOut() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder)

        await push.setSignedIn(false)
        await push.tokenRefreshed("fcm-token-2")
        await push.registerCurrentToken()

        #expect(recorder.calls.isEmpty)
    }

    @Test func sessionEndClearsNotificationsAndForgetsTheToken() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder)
        await push.setSignedIn(true)
        push.tapped(PikaPushMessage(userInfo: workPush()))
        #expect(push.opened != nil)

        await push.setSignedIn(false)

        #expect(push.opened == nil)
        #expect(Array(recorder.calls.suffix(2)) == ["remove delivered", "forget token"])
    }

    @Test func signOutDeletesTheServerToken() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder)
        await push.setSignedIn(true)

        await push.signingOut()
        await push.setSignedIn(false)

        #expect(Array(recorder.calls.suffix(4)) == ["remove delivered", "DELETE", "remove delivered", "forget token"])
    }

    @Test func launchingSignedOutClearsNothing() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder)

        await push.setSignedIn(false)
        await push.signingOut()

        #expect(recorder.calls.isEmpty)
    }

    @Test func withoutFirebaseNothingIsRegistered() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder, isAvailable: false)

        await push.setSignedIn(true)
        await push.registerCurrentToken()
        await push.tokenRefreshed("fcm-token-2")
        await push.signingOut()
        await push.setSignedIn(false)

        #expect(recorder.calls.isEmpty)
        #expect(!push.isAvailable)
    }

    @Test func tapOpensOnlyWorkPushesWhileSignedIn() async {
        let recorder = CallRecorder()
        let push = center(recorder: recorder)
        await push.setSignedIn(true)

        push.tapped(PikaPushMessage(userInfo: ["type": "verba", "conversation": "01JABCDEF"]))
        #expect(push.opened == nil)

        let work = PikaPushMessage(userInfo: workPush())
        push.tapped(work)
        #expect(push.opened == work)
        #expect(await push.markRead(Self.notificationID))
        #expect(recorder.calls.last == "read \(Self.notificationID)")

        push.opened = nil
        await push.setSignedIn(false)
        push.tapped(work)
        #expect(push.opened == nil)
        #expect(!(await push.markRead(Self.notificationID)))
    }
}

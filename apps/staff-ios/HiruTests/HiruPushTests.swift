import Foundation
import Testing
@testable import Hiru

private final class Calls: @unchecked Sendable {
    var registered: [HiruPushRegistration] = []
    var read: [String] = []
    var unregistered = 0
    var forgotten = 0
}

@MainActor
@Suite struct HiruPushTests {
    private func center(_ calls: Calls, isPikaInstalled: Bool = false, token: String? = "fcm-1") -> HiruPushCenter {
        let device = HiruPushDevice(
            requestAuthorization: { true },
            registerForRemoteNotifications: {},
            currentToken: { token },
            forgetToken: { calls.forgotten += 1 },
            removeDelivered: {},
            isPikaInstalled: { isPikaInstalled }
        )
        let service = HiruPushService(
            register: { calls.registered.append($0) },
            unregister: { calls.unregistered += 1 },
            markRead: { calls.read.append($0) }
        )
        let center = HiruPushCenter(device: device, service: service, appVersion: "0.1.1")
        center.becameAvailable()
        return center
    }

    private let work = HiruPushMessage(userInfo: ["notification_id": "n1", "kind": "delivery_note"])
    private let verba = HiruPushMessage(userInfo: ["type": "verba", "notification_id": "n2"])

    @Test("Hiru registers its token as the hiru app")
    func registersAsHiru() async {
        let calls = Calls()
        let push = center(calls)
        await push.setSignedIn(true)
        await push.registerCurrentToken()
        #expect(calls.registered == [HiruPushRegistration(token: "fcm-1", appVersion: "0.1.1")])
        #expect(calls.registered.first?.fields["app"] == "hiru")
    }

    @Test("A work notification shows in Hiru only while Pika is not installed, and Verba never does")
    func showsWorkOnlyWithoutPika() async {
        let alone = center(Calls())
        await alone.setSignedIn(true)
        #expect(alone.presentsInFront(work))
        #expect(!alone.presentsInFront(verba))
        let besidePika = center(Calls(), isPikaInstalled: true)
        await besidePika.setSignedIn(true)
        #expect(!besidePika.presentsInFront(work))
    }

    @Test("Nothing shows while signed out")
    func nothingWhileSignedOut() {
        #expect(!center(Calls()).presentsInFront(work))
    }

    @Test("A tap opens the Inbox and marks the notification read")
    func tapOpensInbox() async {
        let calls = Calls()
        let push = center(calls)
        await push.setSignedIn(true)
        await push.tapped(work)
        #expect(push.opensInbox)
        #expect(calls.read == ["n1"])
        await push.tapped(verba)
        #expect(calls.read == ["n1"])
    }

    @Test("Signing out forgets the token and clears the inbox request")
    func signOutForgets() async {
        let calls = Calls()
        let push = center(calls)
        await push.setSignedIn(true)
        await push.signingOut()
        await push.setSignedIn(false)
        #expect(calls.unregistered == 1)
        #expect(calls.forgotten == 1)
        #expect(!push.opensInbox)
    }
}

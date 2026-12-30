import Foundation
import Observation

struct HiruPushMessage: Equatable, Sendable {
    static let verbaTypes: Set<String> = ["verba", "verba_call"]

    let type: String?
    let notificationID: String?

    init(userInfo: [AnyHashable: Any]) {
        type = Self.text(userInfo["type"])
        notificationID = Self.text(userInfo["notification_id"])
    }

    var isVerba: Bool {
        type.map(Self.verbaTypes.contains) ?? false
    }

    var isWork: Bool {
        !isVerba && notificationID != nil
    }

    private static func text(_ value: Any?) -> String? {
        let raw: String? = switch value {
        case let text as String: text
        case let number as NSNumber: number.stringValue
        default: nil
        }
        guard let trimmed = raw?.trimmingCharacters(in: .whitespacesAndNewlines), !trimmed.isEmpty, trimmed != "null" else { return nil }
        return trimmed
    }
}

enum HiruPushRules {
    static func presentsInFront(_ message: HiruPushMessage, isSignedIn: Bool, isPikaInstalled: Bool) -> Bool {
        isSignedIn && message.isWork && !isPikaInstalled
    }

    static func opensOnTap(_ message: HiruPushMessage, signedIn: Bool?) -> Bool {
        signedIn != false && message.isWork
    }
}

struct HiruPushRegistration: Equatable, Sendable {
    static let platform = "ios"
    static let app = "hiru"

    let token: String
    let appVersion: String

    var fields: [String: String] {
        var fields = ["token": token, "platform": Self.platform, "app": Self.app]
        if !appVersion.isEmpty {
            fields["app_version"] = appVersion
        }
        return fields
    }
}

struct HiruPushService: Sendable {
    var register: @Sendable (HiruPushRegistration) async throws -> Void
    var unregister: @Sendable () async throws -> Void
    var markRead: @Sendable (String) async throws -> Void

    static func live(_ client: APIClient) -> HiruPushService {
        HiruPushService(
            register: { registration in
                _ = try await client.send(Endpoint(path: "mobile/push-token", method: .put, body: try? JSONEncoder().encode(registration.fields)))
            },
            unregister: { _ = try await client.send(Endpoint(path: "mobile/push-token", method: .delete, timeout: 10)) },
            markRead: { id in _ = try await client.markInboxRead(id: id) }
        )
    }
}

struct HiruPushDevice: Sendable {
    var requestAuthorization: @Sendable () async -> Bool
    var registerForRemoteNotifications: @Sendable () async -> Void
    var currentToken: @Sendable () async -> String?
    var forgetToken: @Sendable () async -> Void
    var removeDelivered: @Sendable () -> Void
    var isPikaInstalled: @Sendable @MainActor () -> Bool
}

@MainActor
@Observable
final class HiruPushCenter {
    var opensInbox = false
    private(set) var isAvailable = false
    @ObservationIgnored private(set) var signedIn: Bool?
    @ObservationIgnored private let device: HiruPushDevice
    @ObservationIgnored private let service: HiruPushService
    @ObservationIgnored private let appVersion: String

    init(device: HiruPushDevice, service: HiruPushService, appVersion: String) {
        self.device = device
        self.service = service
        self.appVersion = appVersion
    }

    func becameAvailable() {
        isAvailable = true
    }

    func setSignedIn(_ isSignedIn: Bool) async {
        let wasSignedIn = signedIn
        guard wasSignedIn != isSignedIn else { return }
        signedIn = isSignedIn
        guard isSignedIn else {
            opensInbox = false
            guard isAvailable, wasSignedIn == true else { return }
            device.removeDelivered()
            await device.forgetToken()
            return
        }
        guard isAvailable, await device.requestAuthorization() else { return }
        await device.registerForRemoteNotifications()
    }

    func registerCurrentToken() async {
        guard isAvailable, signedIn == true else { return }
        await register(await device.currentToken())
    }

    func tokenRefreshed(_ token: String?) async {
        guard isAvailable else { return }
        await register(token)
    }

    func signingOut() async {
        guard isAvailable, signedIn == true else { return }
        device.removeDelivered()
        try? await service.unregister()
    }

    func presentsInFront(_ message: HiruPushMessage) -> Bool {
        HiruPushRules.presentsInFront(message, isSignedIn: signedIn == true, isPikaInstalled: device.isPikaInstalled())
    }

    func tapped(_ message: HiruPushMessage) async {
        guard HiruPushRules.opensOnTap(message, signedIn: signedIn) else { return }
        opensInbox = true
        if let notificationID = message.notificationID, signedIn == true {
            try? await service.markRead(notificationID)
        }
    }

    private func register(_ token: String?) async {
        guard signedIn == true, let token, !token.isEmpty else { return }
        try? await service.register(HiruPushRegistration(token: token, appVersion: appVersion))
    }
}

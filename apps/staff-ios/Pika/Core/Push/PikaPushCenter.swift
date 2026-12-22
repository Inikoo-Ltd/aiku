import Foundation
import Observation

struct PikaPushRegistration: Equatable, Sendable {
    static let platform = "ios"
    static let app = "pika"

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

extension Endpoint {
    static func pikaPushToken(_ registration: PikaPushRegistration) -> Endpoint {
        Endpoint(path: "mobile/push-token", method: .put, body: try? JSONEncoder().encode(registration.fields))
    }

    static let pikaPushTokenRemoval = Endpoint(path: "mobile/push-token", method: .delete, timeout: 10)
}

struct PikaPushService: Sendable {
    var register: @Sendable (PikaPushRegistration) async throws -> Void
    var unregister: @Sendable () async throws -> Void
    var markRead: @Sendable (String) async throws -> Void

    static func live(_ client: APIClient) -> PikaPushService {
        PikaPushService(
            register: { registration in _ = try await client.send(.pikaPushToken(registration)) },
            unregister: { _ = try await client.send(.pikaPushTokenRemoval) },
            markRead: { id in _ = try await client.markInboxRead(id: id) }
        )
    }
}

struct PikaPushDevice: Sendable {
    var requestAuthorization: @Sendable () async -> Bool
    var registerForRemoteNotifications: @Sendable () async -> Void
    var currentToken: @Sendable () async -> String?
    var forgetToken: @Sendable () async -> Void
    var removeDelivered: @Sendable () -> Void
}

@MainActor
@Observable
final class PikaPushCenter {
    var opened: PikaPushMessage?
    private(set) var isAvailable = false
    @ObservationIgnored private(set) var signedIn: Bool?
    @ObservationIgnored private let device: PikaPushDevice
    @ObservationIgnored private let service: PikaPushService
    @ObservationIgnored private let appVersion: String

    init(device: PikaPushDevice, service: PikaPushService, appVersion: String) {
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
            opened = nil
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

    func presentsInFront(_ message: PikaPushMessage) -> Bool {
        PikaPushRules.presentsInFront(message, isSignedIn: signedIn == true)
    }

    func tapped(_ message: PikaPushMessage) {
        guard PikaPushRules.opensOnTap(message, signedIn: signedIn) else { return }
        opened = message
    }

    func markRead(_ notificationID: String) async -> Bool {
        guard signedIn == true else { return false }
        do {
            try await service.markRead(notificationID)
            return true
        } catch {
            return false
        }
    }

    private func register(_ token: String?) async {
        guard signedIn == true, let token, !token.isEmpty else { return }
        try? await service.register(PikaPushRegistration(token: token, appVersion: appVersion))
    }
}

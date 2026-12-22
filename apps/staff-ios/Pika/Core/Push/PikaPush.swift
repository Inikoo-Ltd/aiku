import FirebaseCore
@preconcurrency import FirebaseMessaging
import UIKit
@preconcurrency import UserNotifications

extension PikaPushDevice {
    static let live = PikaPushDevice(
        requestAuthorization: {
            (try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .badge, .sound])) ?? false
        },
        registerForRemoteNotifications: {
            await MainActor.run { UIApplication.shared.registerForRemoteNotifications() }
        },
        currentToken: {
            try? await Messaging.messaging().token()
        },
        forgetToken: {
            _ = try? await Messaging.messaging().deleteToken()
        },
        removeDelivered: {
            UNUserNotificationCenter.current().removeAllDeliveredNotifications()
        }
    )
}

extension PikaPushCenter {
    static let shared = PikaPushCenter(device: .live, service: .live(.shared), appVersion: InstalledAppVersion.current().name)
}

@MainActor
final class PikaPush: NSObject {
    static let shared = PikaPush()

    private var hasStarted = false

    private static var configName: String {
        #if DEBUG
        "GoogleService-Info-Debug"
        #else
        "GoogleService-Info"
        #endif
    }

    private static var isUITest: Bool {
        ProcessInfo.processInfo.arguments.contains { $0.hasPrefix("-AikuUITest") }
    }

    func start() {
        guard !hasStarted, !CrashReporting.isRunningTests else { return }
        hasStarted = true
        UNUserNotificationCenter.current().delegate = self
        guard !Self.isUITest, let path = Bundle.main.path(forResource: Self.configName, ofType: "plist"), let options = FirebaseOptions(contentsOfFile: path) else { return }
        FirebaseApp.configure(options: options)
        Messaging.messaging().delegate = self
        PikaPushCenter.shared.becameAvailable()
    }

    func received(apnsToken: Data) {
        guard PikaPushCenter.shared.isAvailable else { return }
        Messaging.messaging().apnsToken = apnsToken
        Task { await PikaPushCenter.shared.registerCurrentToken() }
    }

    private func presentsInFront(identifier: String, message: PikaPushMessage) -> Bool {
        identifier == OfflineNotifications.needsYouIdentifier || PikaPushCenter.shared.presentsInFront(message)
    }

    private func tapped(identifier: String, message: PikaPushMessage) {
        if identifier == OfflineNotifications.needsYouIdentifier {
            OfflineWork.shared.openConflictsFromNotification()
        } else {
            PikaPushCenter.shared.tapped(message)
        }
    }
}

extension PikaPush: MessagingDelegate {
    nonisolated func messaging(_ messaging: Messaging, didReceiveRegistrationToken fcmToken: String?) {
        Task { @MainActor in await PikaPushCenter.shared.tokenRefreshed(fcmToken) }
    }
}

extension PikaPush: UNUserNotificationCenterDelegate {
    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification) async -> UNNotificationPresentationOptions {
        let identifier = notification.request.identifier
        let message = PikaPushMessage(userInfo: notification.request.content.userInfo)
        return await presentsInFront(identifier: identifier, message: message) ? [.banner, .list, .sound] : []
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse) async {
        let identifier = response.notification.request.identifier
        let message = PikaPushMessage(userInfo: response.notification.request.content.userInfo)
        await tapped(identifier: identifier, message: message)
    }
}

final class PikaAppDelegate: NSObject, UIApplicationDelegate {
    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        PikaPush.shared.received(apnsToken: deviceToken)
    }
}

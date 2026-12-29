import FirebaseCore
@preconcurrency import FirebaseMessaging
import UIKit
@preconcurrency import UserNotifications

extension HiruPushDevice {
    static let live = HiruPushDevice(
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
        },
        isPikaInstalled: {
            guard let url = URL(string: AikuStaffApp.pika.scheme(isDebug: AikuStaffApp.isDebugBuild) + "://") else { return false }
            return UIApplication.shared.canOpenURL(url)
        }
    )
}

extension HiruPushCenter {
    static let shared = HiruPushCenter(device: .live, service: .live(.shared), appVersion: InstalledAppVersion.current().name)
}

@MainActor
final class HiruPush: NSObject {
    static let shared = HiruPush()

    private var hasStarted = false

    private static var configName: String {
        #if DEBUG
        "GoogleService-Info-Debug"
        #else
        "GoogleService-Info"
        #endif
    }

    func start() {
        guard !hasStarted, !CrashReporting.isRunningTests else { return }
        hasStarted = true
        UNUserNotificationCenter.current().delegate = self
        guard let path = Bundle.main.path(forResource: Self.configName, ofType: "plist"), let options = FirebaseOptions(contentsOfFile: path) else { return }
        FirebaseApp.configure(options: options)
        Messaging.messaging().delegate = self
        HiruPushCenter.shared.becameAvailable()
    }

    func received(apnsToken: Data) {
        guard HiruPushCenter.shared.isAvailable else { return }
        Messaging.messaging().apnsToken = apnsToken
        Task { await HiruPushCenter.shared.registerCurrentToken() }
    }
}

extension HiruPush: MessagingDelegate {
    nonisolated func messaging(_ messaging: Messaging, didReceiveRegistrationToken fcmToken: String?) {
        Task { @MainActor in await HiruPushCenter.shared.tokenRefreshed(fcmToken) }
    }
}

extension HiruPush: UNUserNotificationCenterDelegate {
    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification) async -> UNNotificationPresentationOptions {
        let message = HiruPushMessage(userInfo: notification.request.content.userInfo)
        return await HiruPushCenter.shared.presentsInFront(message) ? [.banner, .list, .sound] : []
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse) async {
        let message = HiruPushMessage(userInfo: response.notification.request.content.userInfo)
        await HiruPushCenter.shared.tapped(message)
    }
}

final class HiruAppDelegate: NSObject, UIApplicationDelegate {
    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        HiruPush.shared.received(apnsToken: deviceToken)
    }
}

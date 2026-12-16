import FirebaseCore
@preconcurrency import FirebaseMessaging
import Observation
import UIKit
@preconcurrency import UserNotifications

@MainActor
@Observable
final class VerbaPush: NSObject {
    static let shared = VerbaPush()

    var opened: VerbaPushMessage?
    private(set) var isAvailable = false
    @ObservationIgnored private var isSignedIn = false
    @ObservationIgnored private let api = VerbaAPI()

    private static var configName: String {
        #if DEBUG
        "GoogleService-Info-Debug"
        #else
        "GoogleService-Info"
        #endif
    }

    func start() {
        UNUserNotificationCenter.current().delegate = self
        guard let path = Bundle.main.path(forResource: Self.configName, ofType: "plist"), let options = FirebaseOptions(contentsOfFile: path) else { return }
        FirebaseApp.configure(options: options)
        Messaging.messaging().delegate = self
        isAvailable = true
    }

    func setSignedIn(_ signedIn: Bool) {
        guard isAvailable, signedIn != isSignedIn else { return }
        isSignedIn = signedIn
        if signedIn {
            Task { await askAndRegister() }
        } else {
            opened = nil
            UNUserNotificationCenter.current().removeAllDeliveredNotifications()
            Task { try? await Messaging.messaging().deleteToken() }
        }
    }

    func received(apnsToken: Data) {
        guard isAvailable else { return }
        Messaging.messaging().apnsToken = apnsToken
        Task { await register(try? await Messaging.messaging().token()) }
    }

    private func askAndRegister() async {
        let isAllowed = (try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .badge, .sound])) ?? false
        guard isAllowed else { return }
        UIApplication.shared.registerForRemoteNotifications()
    }

    private func register(_ token: String?) async {
        guard isSignedIn, let token, !token.isEmpty else { return }
        try? await api.registerPushToken(token, appVersion: InstalledAppVersion.current().name)
    }

    private func showsInFront(_ message: VerbaPushMessage) -> Bool {
        guard isSignedIn, message.isVerba, !message.isCall else { return false }
        guard let ulid = message.conversationULID, let screen = CurrentScreen.name else { return true }
        return !screen.contains(ulid)
    }

    private func open(_ message: VerbaPushMessage) {
        guard message.isVerba else { return }
        opened = message
    }
}

extension VerbaPush: MessagingDelegate {
    nonisolated func messaging(_ messaging: Messaging, didReceiveRegistrationToken fcmToken: String?) {
        Task { @MainActor in await register(fcmToken) }
    }
}

extension VerbaPush: UNUserNotificationCenterDelegate {
    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, willPresent notification: UNNotification) async -> UNNotificationPresentationOptions {
        let message = VerbaPushMessage(userInfo: notification.request.content.userInfo)
        return await showsInFront(message) ? [.banner, .list, .sound] : []
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse) async {
        let message = VerbaPushMessage(userInfo: response.notification.request.content.userInfo)
        await open(message)
    }
}

final class VerbaAppDelegate: NSObject, UIApplicationDelegate {
    func application(_ application: UIApplication, didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]? = nil) -> Bool {
        VerbaPush.shared.start()
        return true
    }

    func application(_ application: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken deviceToken: Data) {
        VerbaPush.shared.received(apnsToken: deviceToken)
    }
}

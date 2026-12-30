import AudioToolbox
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

    func forgetSignedInPerson() {
        opened = nil
        setSignedIn(false)
        let center = UNUserNotificationCenter.current()
        center.removeAllDeliveredNotifications()
        center.removeAllPendingNotificationRequests()
        showOnIcon(unread: 0)
    }

    private func showsInFront(_ message: VerbaPushMessage) -> Bool {
        guard isSignedIn, Self.mayShowMessage(message, isPhonePushOn: VerbaSettings.shared.showsPushOnThisPhone) else { return false }
        let store = VerbaStore.shared
        guard VerbaSettings.shared.quietUntil(in: store.scheduleTimeZone) == nil else { return false }
        guard let chatID = store.chatID(for: message) else { return true }
        let isOnScreen = message.isInThread ? store.isThreadOnScreen(message.threadTS, in: chatID) : store.isOnScreen(chatID)
        return !isOnScreen && store.chat(chatID)?.isMuted != true
    }

    nonisolated static func mayShowMessage(_ message: VerbaPushMessage, isPhonePushOn: Bool) -> Bool {
        message.isVerba && !message.isCall && isPhonePushOn
    }

    private func presentation(of message: VerbaPushMessage) -> UNNotificationPresentationOptions {
        if isSignedIn, message.isCall {
            Task { await VerbaCallCenter.shared.refreshLive() }
        }
        guard showsInFront(message), VerbaSettings.shared.showsPopUps else { return [] }
        VerbaPopUpSound.play(VerbaSettings.shared.popUpSound)
        return [.banner, .list]
    }

    func clearDelivered(for chatID: String) {
        clearDelivered { message in VerbaStore.shared.chatID(for: message) == chatID }
    }

    func clearDeliveredAndRead(shownBefore: Date) {
        clearDelivered(shownBefore: shownBefore) { message in
            guard !message.isInThread, let chatID = VerbaStore.shared.chatID(for: message), let chat = VerbaStore.shared.chat(chatID) else { return false }
            return chat.unread == 0
        }
    }

    private func clearDelivered(shownBefore: Date = .distantFuture, where isDone: @escaping @MainActor (VerbaPushMessage) -> Bool) {
        Task {
            let center = UNUserNotificationCenter.current()
            let delivered = await center.deliveredNotifications()
            let identifiers = delivered
                .filter { notification in
                    let message = VerbaPushMessage(userInfo: notification.request.content.userInfo)
                    return notification.date < shownBefore && message.isVerba && !message.isCall && isDone(message)
                }
                .map(\.request.identifier)
            guard !identifiers.isEmpty else { return }
            center.removeDeliveredNotifications(withIdentifiers: identifiers)
        }
    }

    func showOnIcon(unread: Int) {
        let count = VerbaSettings.shared.showsUnreadOnIcon ? unread : 0
        Task {
            let center = UNUserNotificationCenter.current()
            var status = await center.notificationSettings().authorizationStatus
            if status == .notDetermined, count > 0 {
                _ = try? await center.requestAuthorization(options: [.alert, .badge, .sound])
                status = await center.notificationSettings().authorizationStatus
            }
            guard status == .authorized || status == .provisional else { return }
            try? await center.setBadgeCount(count)
        }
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
        return await presentation(of: message)
    }

    nonisolated func userNotificationCenter(_ center: UNUserNotificationCenter, didReceive response: UNNotificationResponse) async {
        let message = VerbaPushMessage(userInfo: response.notification.request.content.userInfo)
        await open(message)
    }
}

enum VerbaPopUpSound {
    private static let ids: [String: SystemSoundID] = ["Message": 1007, "Knock": 1104, "Chime": 1016]

    static func play(_ name: String) {
        guard let id = ids[name] else { return }
        AudioServicesPlaySystemSound(id)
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

import SwiftUI

@main
struct AikuApp: App {
    @UIApplicationDelegateAdaptor(PikaAppDelegate.self) private var appDelegate
    private let apiClient = APIClient.shared
    @State private var permissionStore = PermissionStore(apiClient: .shared, live: .shared)
    @State private var session = Session()
    @State private var authStore = AikuApp.makeAuthStore()

    init() {
        CrashReporting.start()
        OfflineWork.shared.start()
        OfflineBackgroundSync.register()
        OfflineNotifications.shared.start()
        PikaPush.shared.start()
    }

    var body: some Scene {
        WindowGroup {
            RootView()
                .environment(\.apiClient, apiClient)
                .environment(permissionStore)
                .environment(session)
                .environment(authStore)
                .onOpenURL { AppLinkInbox.shared.receive($0, in: .pika) }
        }
    }

    private static func makeAuthStore() -> AuthStore {
        let deviceName = DeviceName.make(
            model: UIDevice.current.model,
            systemName: UIDevice.current.systemName,
            systemVersion: UIDevice.current.systemVersion,
            app: "Pika"
        )
        #if DEBUG
        if ProcessInfo.processInfo.arguments.contains("-AikuUITestSignedIn") {
            let loginProfile = ProfileResponse(id: 0, username: StaffProfile.sample.username, contactName: StaffProfile.sample.name, email: nil, employee: [])
            let profile = MobileProfileResponse(
                id: 0,
                username: StaffProfile.sample.username,
                name: StaffProfile.sample.name,
                position: nil,
                jobTitle: nil,
                jobPositions: [],
                organisation: nil
            )
            let service = AuthService(
                login: { _ in MobileLoginResponse(token: "ui-test", expiresAt: nil, user: loginProfile) },
                fetchProfile: { profile },
                logout: {}
            )
            return AuthStore(service: service, tokens: InMemoryTokenStore(token: "ui-test"), deviceName: deviceName)
        }
        if ProcessInfo.processInfo.arguments.contains("-AikuUITestSignedOut") {
            return AuthStore(service: .live(.shared), tokens: InMemoryTokenStore(), deviceName: deviceName)
        }
        #endif
        let store = AuthStore(service: .live(.shared), tokens: KeychainTokenStore.shared, deviceName: deviceName, profileCache: FileProfileCache.standard, sharedSignIn: KeychainSharedSignIn.shared)
        if let userID = store.userID {
            ScreenCache.shared.signedIn(userID: userID)
            WarehouseStore.shared.restoreCached(for: userID)
        }
        return store
    }
}

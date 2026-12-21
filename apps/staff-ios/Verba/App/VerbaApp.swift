import SwiftUI

@main
struct VerbaApp: App {
    @UIApplicationDelegateAdaptor(VerbaAppDelegate.self) private var appDelegate
    private let apiClient = APIClient.shared
    @State private var session = Session()
    @State private var authStore = VerbaApp.makeAuthStore()

    init() {
        CrashReporting.start()
    }

    var body: some Scene {
        WindowGroup {
            StaffRootView(forgetSignedInWork: { VerbaStore.shared.forgetSignedInWork() }) {
                VerbaMainView()
            }
            .environment(\.apiClient, apiClient)
            .environment(session)
            .environment(authStore)
            .verbaScenePhase()
        }
    }

    private static func makeAuthStore() -> AuthStore {
        let deviceName = DeviceName.make(
            model: UIDevice.current.model,
            systemName: UIDevice.current.systemName,
            systemVersion: UIDevice.current.systemVersion
        )
        let store = AuthStore(service: .live(.shared), tokens: KeychainTokenStore.shared, deviceName: deviceName, profileCache: FileProfileCache.standard, sharedSignIn: KeychainSharedSignIn.shared)
        if let userID = store.userID {
            ScreenCache.shared.signedIn(userID: userID)
        }
        return store
    }
}

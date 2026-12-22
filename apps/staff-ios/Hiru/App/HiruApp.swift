import SwiftUI

@main
struct HiruApp: App {
    private let apiClient = APIClient.shared
    @State private var session = Session()
    @State private var authStore = HiruApp.makeAuthStore()

    init() {
        CrashReporting.start()
    }

    var body: some Scene {
        WindowGroup {
            StaffRootView(offersSharedSignIn: true, forgetSignedInWork: HiruApp.forgetSignedInWork) {
                HiruMainView()
            }
                .environment(\.apiClient, apiClient)
                .environment(session)
                .environment(authStore)
        }
    }

    @MainActor
    private static func forgetSignedInWork() {
        ClockingStore.shared.reset()
        LeaveStore.shared.reset()
        OvertimeStore.shared.reset()
        CalendarStore.shared.reset()
        ShellInboxStore.shared.reset()
    }

    private static func makeAuthStore() -> AuthStore {
        let deviceName = DeviceName.make(
            model: UIDevice.current.model,
            systemName: UIDevice.current.systemName,
            systemVersion: UIDevice.current.systemVersion,
            app: "Hiru"
        )
        let store = AuthStore(service: .live(.shared), tokens: KeychainTokenStore.shared, deviceName: deviceName, profileCache: FileProfileCache.standard, sharedSignIn: KeychainSharedSignIn.shared)
        if let userID = store.userID {
            ScreenCache.shared.signedIn(userID: userID)
        }
        return store
    }
}

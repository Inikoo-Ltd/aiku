import SwiftUI

@main
struct HiruApp: App {
    @UIApplicationDelegateAdaptor(HiruAppDelegate.self) private var appDelegate
    private let apiClient = APIClient.shared
    @State private var session = Session()
    @State private var authStore = HiruApp.makeAuthStore()

    init() {
        CrashReporting.start()
        HiruPush.shared.start()
    }

    var body: some Scene {
        WindowGroup {
            StaffRootView(offersSharedSignIn: true, finishSignedInWork: { await HiruPushCenter.shared.signingOut() }, forgetSignedInWork: HiruApp.forgetSignedInWork) {
                HiruMainView()
            }
                .task(id: authStore.isSignedIn) { await HiruPushCenter.shared.setSignedIn(authStore.isSignedIn) }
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

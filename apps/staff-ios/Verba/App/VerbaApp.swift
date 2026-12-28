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
            StaffRootView(finishSignedInWork: {
                await VerbaCallCenter.shared.hangUpAndWait()
                await VerbaNotesStore.shared.lockAndSend()
            }, forgetSignedInWork: { Self.forgetSignedInPerson() }) {
                VerbaMainView()
            }
            .environment(\.apiClient, apiClient)
            .environment(session)
            .environment(authStore)
            .verbaScenePhase()
            .onOpenURL { AppLinkInbox.shared.receive($0, in: .verba) }
        }
    }

    private static func forgetSignedInPerson() {
        VerbaCallCenter.shared.forgetSignedInPerson()
        VerbaStore.forgetSignedInPerson()
        VerbaNotesStore.forgetSignedInPerson()
        VerbaPush.shared.forgetSignedInPerson()
        VerbaSettings.shared.forgetAccount()
        VerbaVoicePlayer.shared.stop()
        VerbaImageLoader.shared.forgetAll()
        VerbaSharedFile.deleteDownloads()
        LiveUpdates.shared.setSignedIn(false)
        URLCache.shared.removeAllCachedResponses()
        CurrentScreen.name = nil
    }

    private static func makeAuthStore() -> AuthStore {
        let deviceName = DeviceName.make(
            model: UIDevice.current.model,
            systemName: UIDevice.current.systemName,
            systemVersion: UIDevice.current.systemVersion,
            app: "Verba"
        )
        let store = AuthStore(service: .live(.shared), tokens: KeychainTokenStore.shared, deviceName: deviceName, profileCache: FileProfileCache.standard, sharedSignIn: KeychainSharedSignIn.shared)
        if let userID = store.userID {
            ScreenCache.shared.signedIn(userID: userID)
        }
        return store
    }
}

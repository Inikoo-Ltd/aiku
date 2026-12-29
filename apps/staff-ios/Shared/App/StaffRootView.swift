import SwiftUI

struct StaffRootView<Main: View>: View {
    @Environment(\.scenePhase) private var scenePhase
    @Environment(\.colorScheme) private var colorScheme
    @Environment(AuthStore.self) private var authStore
    @Environment(Session.self) private var session
    @Environment(\.apiClient) private var apiClient
    private let theme = ThemeStore.shared
    private let languages = LanguageStore.shared
    private let appVersions = AppVersionStore.shared
    let offersSharedSignIn: Bool
    let finishSignedInWork: @MainActor () async -> Void
    let forgetSignedInWork: @MainActor () -> Void
    @ViewBuilder let main: () -> Main

    init(
        offersSharedSignIn: Bool = false,
        finishSignedInWork: @escaping @MainActor () async -> Void = {},
        forgetSignedInWork: @escaping @MainActor () -> Void = {},
        @ViewBuilder main: @escaping () -> Main
    ) {
        self.offersSharedSignIn = offersSharedSignIn
        self.finishSignedInWork = finishSignedInWork
        self.forgetSignedInWork = forgetSignedInWork
        self.main = main
    }

    var body: some View {
        Group {
            if case .required(let latestVersionName, let updateURL) = appVersions.update {
                UpdateRequiredView(
                    latestVersionName: latestVersionName,
                    updateURL: updateURL,
                    installedVersionName: appVersions.installed.name
                )
            } else if authStore.isSignedIn {
                main()
                    .environment(\.signOut, SignOutAction { signOut() })
            } else if authStore.sessionExpired {
                SessionExpiredView { authStore.dismissSessionExpired() }
            } else {
                AuthFlowView(offersSharedSignIn: offersSharedSignIn)
            }
        }
        .startupSplash(destination: startupDestination)
        .environment(\.locale, languages.locale)
        .preferredColorScheme(theme.mode.colorScheme)
        .onChange(of: colorScheme, initial: true) { _, scheme in
            theme.systemIsDark = scheme == .dark
        }
        .task {
            await appVersions.check()
        }
        .task(id: authStore.isSignedIn) {
            await authStore.refreshProfile()
            await sendPendingLanguage()
        }
        .onChange(of: authStore.profile, initial: true) { _, profile in
            if let profile {
                session.apply(profile)
            }
        }
        .onChange(of: authStore.mobileProfile, initial: true) { _, profile in
            if let profile {
                session.apply(profile)
                theme.showOrganisation(profile.organisation?.id)
            }
        }
        .onChange(of: authStore.accountLanguage) { _, answer in
            if let answer {
                languages.applyAccountLanguage(answer.code, askedAt: answer.askedAt)
            }
        }
        .onChange(of: languages.pendingID, initial: true) { _, pending in
            guard pending != nil, authStore.isSignedIn else { return }
            Task { await sendPendingLanguage() }
        }
        .onChange(of: authStore.userID, initial: true) { _, userID in
            CrashReporting.identify(userID: userID)
            if let userID, userID > 0 {
                ScreenCache.shared.signedIn(userID: userID)
            }
        }
        .onChange(of: authStore.isSignedIn) { _, isSignedIn in
            if !isSignedIn {
                forgetSignedInUser()
            }
        }
        .onChange(of: scenePhase) { _, phase in
            guard phase == .active else { return }
            Task { await appVersions.check() }
            Task {
                await authStore.refreshProfile()
                await sendPendingLanguage()
            }
        }
    }

    private var startupDestination: StartupDestination {
        let userID = authStore.userID.flatMap { $0 > 0 ? $0 : nil }
        var isUpdateRequired = false
        if case .required = appVersions.update {
            isUpdateRequired = true
        }
        return StartupDestination.resolve(
            isUpdateRequired: isUpdateRequired,
            isSignedIn: authStore.isSignedIn,
            isWaitingForProfile: userID == nil && authStore.isRefreshingProfile,
            warehouseGate: nil
        )
    }

    private func sendPendingLanguage() async {
        guard authStore.isSignedIn else { return }
        await languages.sendPending { code in
            try await apiClient.updateProfileLanguage(code).language?.code
        }
    }

    private func forgetSignedInUser() {
        session.forgetProfile()
        forgetSignedInWork()
        ScreenCache.shared.clear()
    }

    private func signOut() {
        Task {
            await finishSignedInWork()
            forgetSignedInUser()
            languages.forgetAccount()
            await authStore.signOut()
        }
    }
}

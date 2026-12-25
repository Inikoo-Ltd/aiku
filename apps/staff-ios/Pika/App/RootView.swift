import SwiftUI

struct RootView: View {
    @Environment(PermissionStore.self) private var permissionStore
    @Environment(\.scenePhase) private var scenePhase
    @Environment(\.colorScheme) private var colorScheme
    @Environment(AuthStore.self) private var authStore
    @Environment(Session.self) private var session
    @Environment(\.apiClient) private var apiClient
    private let theme = ThemeStore.shared
    private let warehouseStore = WarehouseStore.shared
    private let languages = LanguageStore.shared
    private let appVersions = AppVersionStore.shared
    private let live = LiveUpdates.shared
    private let push = PikaPushCenter.shared

    private var accountAwareScreen: some View {
        Group {
            if case .required(let latestVersionName, let updateURL) = appVersions.update {
                UpdateRequiredView(
                    latestVersionName: latestVersionName,
                    updateURL: updateURL,
                    installedVersionName: appVersions.installed.name
                )
            } else if authStore.isSignedIn {
                signedIn
                    .environment(\.signOut, SignOutAction { signOut() })
            } else if authStore.sessionExpired {
                SessionExpiredView { authStore.dismissSessionExpired() }
            } else {
                AuthFlowView()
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
            await refreshPermissionsIfSignedIn()
        }
        .onChange(of: authStore.profile, initial: true) { _, profile in
            if let profile {
                session.apply(profile)
            }
        }
        .onChange(of: authStore.mobileProfile, initial: true) { _, profile in
            if let profile {
                session.apply(profile)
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
            startOfflineWork(userID: userID)
        }
        .onChange(of: authStore.isSignedIn) { _, isSignedIn in
            if !isSignedIn {
                OfflineWork.shared.signedOut()
                session.forgetProfile()
                ScreenCache.shared.clear()
                forgetSignedInWork()
            }
        }
    }

    private var warehouseAwareScreen: some View {
        accountAwareScreen
            .onChange(of: warehouseStore.hasSessionEnded) { _, hasEnded in
                endExpiredSession(hasEnded)
            }
            .onChange(of: ShellInboxStore.shared.hasSessionEnded) { _, hasEnded in
                endExpiredSession(hasEnded)
            }
            .onChange(of: authStore.userID, initial: true) { _, userID in
                if let userID, userID > 0 {
                    ScreenCache.shared.signedIn(userID: userID)
                }
            }
            .onChange(of: warehouseStore.warehouses) { _, warehouses in
                if !warehouses.isEmpty {
                    ScreenCache.shared.keepWarehouses(Set(warehouses.map(\.id)))
                }
            }
            .onChange(of: warehouseStore.selected, initial: true) { _, _ in
                applySelectedWarehouse()
            }
            .onChange(of: warehouseStore.selected?.organisation.id, initial: true) { _, organisationID in
                theme.showOrganisation(organisationID)
            }
            .onChange(of: OfflineWork.shared.isOnline) { _, isOnline in
                guard isOnline, authStore.isSignedIn, authStore.mobileProfile == nil else { return }
                Task { await authStore.refreshProfile() }
            }
            .task(id: authStore.userID) {
                guard let userID = authStore.userID, userID > 0 else { return }
                LocationsStore.shared.beginRemoteLoad()
                await warehouseStore.load(for: userID, apiClient: apiClient)
                applySelectedWarehouse()
            }
            .onChange(of: resolvedModules, initial: true) { _, modules in
                if let modules {
                    session.modules = modules
                }
            }
    }

    var body: some View {
        warehouseAwareScreen
            .onChange(of: scenePhase, initial: true) { _, phase in
                if phase == .active {
                    live.setForeground(true)
                } else if phase == .background {
                    live.setForeground(false)
                }
            }
            .onChange(of: authStore.isSignedIn, initial: true) { _, isSignedIn in
                live.setSignedIn(isSignedIn)
                Task { await push.setSignedIn(isSignedIn) }
            }
            .liveReload(on: personalChannel, events: LiveEventName.permissions) {
                await refreshWarehousesIfSignedIn()
            }
            .liveReload(on: personalChannel, events: LiveEventName.badges) {
                await refreshBadges()
            }
            .onChange(of: scenePhase) { _, phase in
                if phase == .background {
                    OfflineBackgroundSync.scheduleIfWaiting()
                }
                guard phase == .active else { return }
                OfflineWork.shared.syncNow(.foreground)
                Task { await appVersions.check() }
                Task {
                    await authStore.refreshProfile()
                    await sendPendingLanguage()
                    await refreshPermissionsIfSignedIn()
                    await refreshWarehousesIfSignedIn()
                    await refreshBadges()
                }
            }
    }

    @ViewBuilder
    private var signedIn: some View {
        if let userID = authStore.userID, userID > 0 {
            let gate = warehouseStore.gate(for: userID)
            if gate == .ready {
                MainView()
            } else {
                WarehouseGateView(gate: gate, onRetry: { retryWarehouses(for: userID) }, onSignOut: { signOut() })
            }
        } else {
            MainView()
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
            warehouseGate: userID.map { warehouseStore.gate(for: $0) }
        )
    }

    private func retryWarehouses(for userID: Int) {
        Task {
            await warehouseStore.retry(for: userID, apiClient: apiClient)
            applySelectedWarehouse()
        }
    }

    private func endExpiredSession(_ hasEnded: Bool) {
        guard hasEnded, authStore.isSignedIn else { return }
        authStore.endSession(expired: true)
    }

    private var personalChannel: String? {
        authStore.isSignedIn ? LiveChannelName.personal(signedInUserID: authStore.userID) : nil
    }

    private func refreshBadges() async {
        await WorkBadgesStore.shared.refresh(warehouseID: warehouseStore.selectedID, apiClient: apiClient)
        if warehouseStore.selectedID == nil {
            await ShellInboxStore.shared.refreshUnread()
        }
    }

    private var resolvedModules: ModuleAccess? {
        ModuleAccess.resolve(warehouse: warehouseStore.selected, isSignedIn: (authStore.userID ?? 0) > 0)
    }

    private func startOfflineWork(userID: Int?) {
        guard authStore.isSignedIn, let token = KeychainTokenStore.shared.load() else { return }
        if let userID, userID > 0 {
            OfflineWork.shared.signedIn(userID: userID, token: token)
        } else {
            OfflineWork.shared.resume(token: token)
        }
    }

    private func sendPendingLanguage() async {
        guard authStore.isSignedIn else { return }
        await languages.sendPending { code in
            try await apiClient.updateProfileLanguage(code).language?.code
        }
    }

    private func refreshPermissionsIfSignedIn() async {
        guard authStore.isSignedIn else { return }
        await permissionStore.refresh()
    }

    private func refreshWarehousesIfSignedIn() async {
        guard authStore.isSignedIn, let userID = authStore.userID, userID > 0 else { return }
        await warehouseStore.refresh(for: userID, apiClient: apiClient)
        applySelectedWarehouse()
    }

    private func applySelectedWarehouse() {
        guard let warehouse = warehouseStore.selected else { return }
        session.apply(warehouse: warehouse.name, code: warehouse.code, organisation: warehouse.organisation.name)
    }

    private func forgetSignedInWork() {
        permissionStore.clear()
        warehouseStore.reset()
        session.modules = .everything
        LocationsStore.shared.reset()
        InventoryFamiliesFeed.shared.reset()
        GoodsInFeeds.shared.reset()
        PalletDeliveriesFeed.shared.reset()
        WorkBadgesStore.shared.reset()
        ShellInboxStore.shared.reset()
        SystemSyncStore.shared.reset()
        RecentSearches().clear()
    }

    private func signOut() {
        languages.forgetAccount()
        Task {
            await push.signingOut()
            await authStore.signOut()
        }
    }
}

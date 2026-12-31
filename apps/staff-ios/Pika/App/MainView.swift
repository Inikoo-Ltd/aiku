import SwiftUI

struct MainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()
    @State private var hasOpenedStartScreen = false
    @Environment(AuthStore.self) private var authStore
    @Environment(Session.self) private var session
    @Environment(\.apiClient) private var apiClient
    private let warehouseStore = WarehouseStore.shared
    private let lastScreen = LastScreenStore.shared
    private let push = PikaPushCenter.shared

    var body: some View {
        NavigationStack(path: $router.path) {
            tabRoot
                .navigationDestination(for: ShellRoute.self) { ShellDestination(route: $0).remembered(as: .shell($0)) }
                .navigationDestination(for: SystemRoute.self) { SystemDestination(route: $0).remembered(as: .system($0)) }
                .navigationDestination(for: InventoryRoute.self) { route in
                    SystemRouteAccessGate(requirement: RouteAccess.requirement(for: route)) { InventoryDestination(route: route) }
                        .remembered(as: .inventory(route))
                }
                .navigationDestination(for: LocationsRoute.self) { route in
                    SystemRouteAccessGate(requirement: RouteAccess.requirement(for: route)) { LocationsDestination(route: route) }
                        .remembered(as: .locations(route))
                }
                .navigationDestination(for: GoodsInRoute.self) { route in
                    SystemRouteAccessGate(requirement: RouteAccess.requirement(for: route)) { GoodsInDestination(route: route) }
                        .remembered(as: .goodsIn(route))
                }
                .navigationDestination(for: GoodsOutRoute.self) { route in
                    SystemRouteAccessGate(requirement: RouteAccess.requirement(for: route)) { GoodsOutDestination(route: route) }
                        .remembered(as: .goodsOut(route))
                }
                .navigationDestination(for: DispatchRoute.self) { route in
                    SystemRouteAccessGate(requirement: RouteAccess.requirement(for: route)) { DispatchDestination(route: route) }
                        .remembered(as: .dispatch(route))
                }
                .navigationDestination(for: FulfilmentRoute.self) { route in
                    SystemRouteAccessGate(requirement: RouteAccess.requirement(for: route)) { FulfilmentDestination(route: route) }
                        .remembered(as: .fulfilment(route))
                }
        }
        .environment(router)
        .environment(toasts)
        .onChange(of: router.path) { toasts.pageChanged() }
        .onChange(of: router.selectedTab) { toasts.pageChanged() }
        .environment(\.appTabBar, AppTabBar { AnyView(MainTabBar()) })
        .environment(\.appOfflineIndicator, AppOfflineIndicator { AnyView(ShellOfflineIndicator(showsNeedYou: $0)) })
        .onChange(of: OfflineWork.shared.opensConflicts, initial: true) { _, opens in
            guard opens else { return }
            OfflineWork.shared.opensConflicts = false
            router.open(SystemRoute.conflicts)
        }
        .onChange(of: OfflineWork.shared.undoneTooLateCount, initial: true) { _, count in
            guard count > 0 else { return }
            OfflineWork.shared.undoneTooLateCount = 0
            toasts.show("An action you undid was already saved in Aiku. Check it and correct it if needed.", tone: .warn)
        }
        .onChange(of: push.opened, initial: true) { _, message in
            guard let message else { return }
            push.opened = nil
            PikaPushOpener(router: router, toasts: toasts, session: session, warehouseStore: warehouseStore, apiClient: apiClient, push: push).open(message)
        }
        .onChange(of: AppLinkInbox.shared.pending, initial: true) { _, link in
            guard link != nil, let link = AppLinkInbox.shared.take() else { return }
            PikaAppLinkOpener(router: router, toasts: toasts, session: session, warehouseStore: warehouseStore).open(link)
        }
        .onChange(of: router.path.isEmpty ? router.selectedTab : nil, initial: true) { _, tab in
            if let tab {
                lastScreen.showed(tab)
            }
        }
        .onChange(of: LastScreenOwner(userID: authStore.userID, warehouseID: warehouseStore.selected?.id), initial: true) { _, owner in
            lastScreen.show(owner)
            if owner != nil {
                openStartScreen()
            }
        }
    }

    private func openStartScreen() {
        guard !hasOpenedStartScreen else { return }
        hasOpenedStartScreen = true
        guard lastScreen.opensOnLastScreen, router.path.isEmpty, router.selectedTab == .home,
              let modules = ModuleAccess.resolve(warehouse: warehouseStore.selected, isSignedIn: true),
              let target = lastScreen.target(for: modules)
        else { return }
        router.shellFollow(target.link)
    }

    @ViewBuilder
    private var tabRoot: some View {
        switch router.selectedTab {
        case .home: HomeView()
        case .work: MyWorkView()
        case .scan: ScanTabView()
        case .inbox: InboxView(openRecord: router.openInboxRecord)
        case .menu: MenuView()
        }
    }
}

private struct RememberedScreen: ViewModifier {
    let link: ShellLink

    func body(content: Content) -> some View {
        content
            .onAppear { LastScreenStore.shared.opened(link) }
            .onChange(of: link) { _, link in LastScreenStore.shared.opened(link) }
    }
}

private extension View {
    func remembered(as link: ShellLink) -> some View {
        modifier(RememberedScreen(link: link))
    }
}

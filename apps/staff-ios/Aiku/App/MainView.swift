import SwiftUI

struct MainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()
    @State private var hasOpenedStartScreen = false
    @Environment(AuthStore.self) private var authStore
    private let warehouseStore = WarehouseStore.shared
    private let lastScreen = LastScreenStore.shared

    var body: some View {
        NavigationStack(path: $router.path) {
            tabRoot
                .navigationDestination(for: ShellRoute.self) { ShellDestination(route: $0).remembered(as: .shell($0)) }
                .navigationDestination(for: SystemRoute.self) { SystemDestination(route: $0).remembered(as: .system($0)) }
                .navigationDestination(for: InventoryRoute.self) { InventoryDestination(route: $0).remembered(as: .inventory($0)) }
                .navigationDestination(for: LocationsRoute.self) { LocationsDestination(route: $0).remembered(as: .locations($0)) }
                .navigationDestination(for: GoodsInRoute.self) { GoodsInDestination(route: $0).remembered(as: .goodsIn($0)) }
                .navigationDestination(for: GoodsOutRoute.self) { GoodsOutDestination(route: $0).remembered(as: .goodsOut($0)) }
                .navigationDestination(for: DispatchRoute.self) { DispatchDestination(route: $0).remembered(as: .dispatch($0)) }
                .navigationDestination(for: FulfilmentRoute.self) { FulfilmentDestination(route: $0).remembered(as: .fulfilment($0)) }
                .navigationDestination(for: ClockingRoute.self) { ClockingDestination(route: $0).remembered(as: .clocking($0)) }
                .navigationDestination(for: VerbaRoute.self) { VerbaDestination(route: $0).remembered(as: .verba($0)) }
        }
        .environment(router)
        .environment(toasts)
        .onChange(of: OfflineWork.shared.opensConflicts, initial: true) { _, opens in
            guard opens else { return }
            OfflineWork.shared.opensConflicts = false
            router.open(SystemRoute.conflicts)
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
        case .inbox: InboxView()
        case .verba: VerbaView()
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

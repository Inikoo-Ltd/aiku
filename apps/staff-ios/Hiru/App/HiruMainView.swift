import SwiftUI

struct HiruMainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()
    @State private var tabs = HiruTabs()
    @Environment(\.scenePhase) private var scenePhase
    private let inbox = ShellInboxStore.shared

    var body: some View {
        NavigationStack(path: $router.path) {
            tabRoot
                .navigationDestination(for: ClockingRoute.self) { route in
                    ClockingDestination(route: route)
                        .onAppear { CurrentScreen.name = String(describing: route) }
                }
                .navigationDestination(for: ShellRoute.self) { route in
                    AccountDestination(route: route)
                        .onAppear { CurrentScreen.name = String(describing: route) }
                }
        }
        .environment(router)
        .environment(toasts)
        .environment(tabs)
        .environment(\.appTabBar, AppTabBar { AnyView(HiruTabBar()) })
        .environment(\.clockingIsTabRoot, tabs.selected == .clocking)
        .onChange(of: router.path.isEmpty ? tabs.selected : nil, initial: true) { _, tab in
            if let tab {
                CurrentScreen.name = tab.rawValue
            }
        }
        .task { await inbox.refreshUnread() }
        .reloadOnReturnToApp { await ClockingStore.shared.load() }
        .onChange(of: scenePhase) { _, phase in
            guard phase == .active else { return }
            Task { await inbox.refreshUnread() }
        }
    }

    @ViewBuilder
    private var tabRoot: some View {
        switch tabs.selected {
        case .home: HiruHomeView()
        case .clocking: ClockingView()
        case .inbox: InboxView()
        case .menu: HiruMenuView()
        }
    }
}

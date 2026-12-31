import SwiftUI

struct HiruMainView: View {
    @State private var router = AppRouter()
    @State private var toasts = ToastCenter()
    @State private var tabs = HiruTabs()
    @Environment(\.scenePhase) private var scenePhase
    private let inbox = ShellInboxStore.shared
    private let push = HiruPushCenter.shared
    private let live = LiveUpdates.shared
    private let clocking = ClockingStore.shared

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
        .onChange(of: router.path) { toasts.pageChanged() }
        .onChange(of: tabs.selected) { toasts.pageChanged() }
        .environment(tabs)
        .environment(\.appTabBar, AppTabBar { AnyView(HiruTabBar()) })
        .environment(\.accountProfileWork, AccountProfileSection(make: { AnyView(HiruProfileWorkSection()) }, refresh: { await ClockingStore.shared.load() }))
        .environment(\.clockingIsTabRoot, tabs.selected == .clocking)
        .onChange(of: router.path.isEmpty ? tabs.selected : nil, initial: true) { _, tab in
            if let tab {
                CurrentScreen.name = tab.rawValue
            }
        }
        .task { await inbox.refreshUnread() }
        .onChange(of: push.opensInbox, initial: true) { _, opens in
            guard opens else { return }
            tabs.select(.inbox, router: router)
            push.opensInbox = false
            Task { await inbox.refreshUnread() }
        }
        .reloadOnReturnToApp { await ClockingStore.shared.load() }
        .liveReload(on: LiveChannelName.employeeClocking(employeeID: clocking.employeeID), events: LiveEventName.clocking) {
            await clocking.load()
        }
        .onAppear { live.setSignedIn(true) }
        .onDisappear { live.setSignedIn(false) }
        .onChange(of: scenePhase, initial: true) { _, phase in
            switch phase {
            case .active: live.setForeground(true)
            case .background: live.setForeground(false)
            default: break
            }
        }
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

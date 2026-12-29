import Observation
import SwiftUI

enum HiruTab: String, Hashable, CaseIterable, Sendable {
    case home
    case clocking
    case inbox
    case menu
}

@MainActor
@Observable
final class HiruTabs {
    var selected: HiruTab = .home

    func select(_ tab: HiruTab, router: AppRouter) {
        router.backToRoot()
        selected = tab
    }

    static func highlighted(selected: HiruTab, topRoute: ClockingRoute?) -> HiruTab {
        topRoute == nil ? selected : .clocking
    }
}

extension EnvironmentValues {
    @Entry var clockingIsTabRoot = false
}

struct HiruTabBar: View {
    @Environment(AppRouter.self) private var router
    @Environment(HiruTabs.self) private var tabs
    private let inbox = ShellInboxStore.shared

    var body: some View {
        TabBarContainer {
            item(.home, icon: .home, title: "Home")
            item(.clocking, icon: .history, title: "Clocking")
            item(.inbox, icon: .bell, title: "Inbox", badge: inbox.unreadCount)
            item(.menu, icon: .menu, title: "Menu")
        }
    }

    private func item(_ tab: HiruTab, icon: AppIcon, title: String, badge: Int = 0) -> some View {
        TabBarItem(title: title, icon: icon, badge: badge, isSelected: HiruTabs.highlighted(selected: tabs.selected, topRoute: router.knownTopRoute(as: ClockingRoute.self)) == tab) {
            tabs.select(tab, router: router)
        }
    }
}

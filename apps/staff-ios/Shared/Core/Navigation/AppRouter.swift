import Observation
import SwiftUI

enum MainTab: Hashable, CaseIterable, Codable, Sendable {
    case home
    case work
    case scan
    case inbox
    case menu
}

@MainActor
@Observable
final class AppRouter {
    var selectedTab: MainTab = .home
    var path = NavigationPath()
    @ObservationIgnored private var openedRoutes: [AnyHashable] = []

    func select(_ tab: MainTab) {
        path = NavigationPath()
        openedRoutes = []
        selectedTab = tab
    }

    func open<R: Hashable>(_ route: R) {
        forgetRoutesTheStackDropped()
        path.append(route)
        openedRoutes.append(AnyHashable(route))
    }

    func replace<R: Hashable>(with route: R) {
        forgetRoutesTheStackDropped()
        withoutAnimation {
            removeTopRoute()
            path.append(route)
            openedRoutes.append(AnyHashable(route))
        }
    }

    func switchSection<R: Hashable>(to route: R) {
        switchSection(to: route, isSameScreen: { $0 == route })
    }

    func switchSection<R: Hashable>(to route: R, isSameScreen: (R) -> Bool) {
        forgetRoutesTheStackDropped()
        withoutAnimation {
            removeTopRoute()
            if let below = knownTopRoute(as: R.self), isSameScreen(below) {
                removeTopRoute()
            }
            path.append(route)
            openedRoutes.append(AnyHashable(route))
        }
    }

    func back() {
        guard !path.isEmpty else { return }
        forgetRoutesTheStackDropped()
        removeTopRoute()
    }

    func backToRoot() {
        path = NavigationPath()
        openedRoutes = []
    }

    func knownTopRoute<R: Hashable>(as type: R.Type) -> R? {
        guard openedRoutes.count == path.count else { return nil }
        return openedRoutes.last?.base as? R
    }

    private func removeTopRoute() {
        guard !path.isEmpty else { return }
        path.removeLast()
        if openedRoutes.count > path.count {
            openedRoutes.removeLast(openedRoutes.count - path.count)
        }
    }

    private func forgetRoutesTheStackDropped() {
        if openedRoutes.count > path.count {
            openedRoutes.removeLast(openedRoutes.count - path.count)
        }
    }

    private func withoutAnimation(_ change: () -> Void) {
        var transaction = Transaction()
        transaction.disablesAnimations = true
        withTransaction(transaction, change)
    }
}

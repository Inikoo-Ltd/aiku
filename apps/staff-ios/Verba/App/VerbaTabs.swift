import Observation
import SwiftUI

enum VerbaRoute: Hashable, Sendable {
    case chat(id: String)
    case thread(chatID: String, messageID: Int)
    case search
    case searchIn(chatID: String)
    case settings
    case settingsPage(VerbaSettingsPage)
    case activity
    case calls
    case notes
}

struct VerbaProfileTarget: Identifiable, Hashable {
    let id: Int
}

@MainActor
@Observable
final class VerbaTabs {
    var selected: VerbaSection = .home
    var showsMeMenu = false
    var showsStatus = false
    var profile: VerbaProfileTarget?
    var visibleChatID: String?

    func showProfile(_ personID: Int) {
        guard VerbaStore.shared.person(personID)?.isApp == false else { return }
        profile = VerbaProfileTarget(id: personID)
    }

    func select(_ section: VerbaSection, router: AppRouter) {
        router.backToRoot()
        selected = section
    }
}

extension VerbaSection {
    var title: String {
        switch self {
        case .home: "Home"
        case .ops: "V·Ops"
        case .verbs: "Verbs"
        case .desks: "Desks"
        case .alerts: "Alerts"
        }
    }

    var systemImage: String {
        switch self {
        case .home: "house"
        case .ops: "cart"
        case .verbs: "bubble.left.and.bubble.right"
        case .desks: "number"
        case .alerts: "light.beacon.max"
        }
    }

    var selectedSystemImage: String {
        switch self {
        case .home: "house.fill"
        case .ops: "cart.fill"
        case .verbs: "bubble.left.and.bubble.right.fill"
        case .desks: "number"
        case .alerts: "light.beacon.max.fill"
        }
    }
}

struct VerbaTabBar: View {
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    private let store = VerbaStore.shared

    var body: some View {
        HStack(spacing: 2) {
            ForEach(shownSections, id: \.self) { section in
                item(section)
            }
        }
        .padding(.horizontal, 6)
        .padding(.top, 6)
        .padding(.bottom, 2)
        .background(VerbaColor.rail.ignoresSafeArea(edges: .bottom))
        .onChange(of: hasAlertsFeed) { _, hasFeed in
            if !hasFeed, tabs.selected == .alerts {
                tabs.select(.home, router: router)
            }
        }
    }

    private var hasAlertsFeed: Bool {
        store.chat(VerbaStore.alertsChatID) != nil
    }

    private var shownSections: [VerbaSection] {
        VerbaSection.allCases.filter { $0 != .alerts || hasAlertsFeed }
    }

    private func item(_ section: VerbaSection) -> some View {
        let isSelected = tabs.selected == section
        let count = store.unreadCount(in: section)
        let spoken = count > 0 ? count : (section == .desks ? store.desksWithNew : 0)
        return Button {
            tabs.select(section, router: router)
        } label: {
            VStack(spacing: 3) {
                Image(systemName: isSelected ? section.selectedSystemImage : section.systemImage)
                    .font(.system(size: 18, weight: isSelected ? .semibold : .regular))
                    .frame(height: 24)
                    .overlay(alignment: .topTrailing) {
                        if section == .alerts, count > 0 {
                            VerbaPulsingDot().offset(x: 5, y: -2)
                        } else if count > 0 {
                            VerbaCountBadge(count: count).offset(x: 12, y: -6)
                        } else if section == .desks, store.desksWithNew > 0 {
                            VerbaCountBadge(count: store.desksWithNew, isQuiet: true).offset(x: 12, y: -6)
                        }
                    }
                Text(L10n.text(section.title))
                    .font(.system(size: 10, weight: .semibold))
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
            }
            .foregroundStyle(isSelected ? VerbaColor.sidebarStrong : VerbaColor.sidebarText)
            .frame(maxWidth: .infinity, minHeight: 50)
            .background(isSelected ? VerbaColor.sidebarChip : .clear, in: RoundedRectangle(cornerRadius: 8))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(spoken > 0 ? "\(L10n.text(section.title)), \(spoken)" : L10n.text(section.title))
        .accessibilityAddTraits(isSelected ? .isSelected : [])
        .accessibilityIdentifier("verba.tab.\(section.rawValue)")
    }
}

struct VerbaMeButton: View {
    var isOnDark = true
    @Environment(VerbaTabs.self) private var tabs
    private let store = VerbaStore.shared

    var body: some View {
        Button {
            tabs.showsMeMenu = true
        } label: {
            VerbaMeAvatar(person: store.me, size: 30, ringColour: isOnDark ? VerbaColor.sidebar : VerbaColor.surface)
        }
        .buttonStyle(.plain)
        .frame(width: 44, height: 44)
        .accessibilityLabel("Your profile and status")
        .accessibilityIdentifier("verba.me")
    }
}

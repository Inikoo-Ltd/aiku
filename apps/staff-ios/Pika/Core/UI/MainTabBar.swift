import SwiftUI

struct MainTabBar: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    private let workBadges = WorkBadgesStore.shared
    private let inbox = ShellInboxStore.shared

    var body: some View {
        TabBarContainer {
            item(.home, icon: .home, title: "Home")
            item(.work, icon: .work, title: "My work", badge: workBadges.myWorkCount)
            if session.canScan {
                scanButton
            }
            item(.inbox, icon: .bell, title: "Inbox", badge: inbox.unreadCount)
            item(.menu, icon: .menu, title: "Menu")
        }
    }

    private func item(_ tab: MainTab, icon: AppIcon, title: String, badge: Int = 0) -> some View {
        TabBarItem(title: title, icon: icon, badge: badge, isSelected: router.selectedTab == tab) {
            router.select(tab)
        }
    }

    private var scanButton: some View {
        Button {
            router.select(.scan)
        } label: {
            AppIcon.scan.image
                .font(.system(size: 26, weight: .medium))
                .foregroundStyle(AikuColor.onScan)
                .frame(width: 60, height: 60)
                .background(AikuColor.scan, in: RoundedRectangle(cornerRadius: 12))
                .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(AikuColor.divider, lineWidth: 4))
                .shadow(color: Color(hex: 0x1E1B4B, opacity: 0.45), radius: 10, y: 8)
        }
        .buttonStyle(.plain)
        .frame(maxWidth: .infinity)
        .offset(y: -22)
        .accessibilityLabel("Scan barcode")
        .accessibilityIdentifier("tab.Scan")
    }
}

import SwiftUI

struct HomeView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @Environment(AuthStore.self) private var authStore
    @Environment(\.apiClient) private var apiClient
    @State private var warehouseStore = WarehouseStore.shared
    private let workBadges = WorkBadgesStore.shared
    private let inbox = ShellInboxStore.shared
    private let appVersions = AppVersionStore.shared
    private let offline = OfflineWork.shared
    private let lastScreen = LastScreenStore.shared

    var body: some View {
        ScreenScaffold(spacing: 20) {
            HeaderContainer {
                header
            }
        } content: {
            if case .available(_, let latestVersionName, let updateURL) = appVersions.banner {
                AppUpdateBanner(latestVersionName: latestVersionName, updateURL: updateURL) {
                    appVersions.dismissBanner()
                }
            }
            if offline.needsYouCount > 0 {
                conflictsRow
            }
            if session.hasWarehouseAccess {
                if let target = lastScreen.target(for: session.modules) {
                    moduleRow(ShellHomeModule(id: "continue", title: "Continue where you left off", subtitle: L10n.text(target.title), icon: .faHistory, link: target.link))
                }
                shortcuts
            }
            modules
            ProfileSettingsLink()
        } footer: {
            EmptyView()
        }
        .offlineIndicatorHidesNeedYou()
        .task(id: warehouseStore.selectedID) {
            await workBadges.refresh(warehouseID: warehouseStore.selectedID, apiClient: apiClient)
            if warehouseStore.selectedID == nil {
                await inbox.refreshUnread()
            }
        }
        .screenRefreshable {
            if authStore.mobileProfile == nil {
                await authStore.refreshProfile()
            }
            await workBadges.refresh(warehouseID: warehouseStore.selectedID, apiClient: apiClient)
            if warehouseStore.selectedID == nil {
                await inbox.refreshUnread()
            }
        }
    }

    private var header: some View {
        HStack(spacing: 12) {
            Button {
                router.open(ShellRoute.profile)
            } label: {
                if session.hasProfile {
                    Avatar(session.profile.initials, size: 44)
                        .overlay(Circle().strokeBorder(Color.white.opacity(0.25), lineWidth: 2))
                } else {
                    SkeletonBlock(width: 44, height: 44, radius: 22, color: AikuColor.onNav.opacity(0.25))
                }
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Your profile and settings")
            .accessibilityIdentifier("shell.home.profile")
            VStack(alignment: .leading, spacing: 2) {
                if let context = ShellHomeContent.context(
                    hasWarehouseAccess: session.hasWarehouseAccess,
                    organisation: session.profile.organisation,
                    warehouseName: session.profile.warehouseName,
                    username: session.profile.username
                ) {
                    Text(context)
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.onNav2)
                        .lineLimit(1)
                } else {
                    SkeletonBlock(width: 160, height: 10, radius: 5, color: AikuColor.onNav.opacity(0.25))
                        .padding(.vertical, 3)
                }
                if session.hasProfile {
                    Text(ShellHomeContent.greeting(hour: Calendar.current.component(.hour, from: .now), firstName: session.profile.firstName))
                        .font(.aiku(20, .bold))
                        .foregroundStyle(AikuColor.onNav)
                        .lineLimit(1)
                        .minimumScaleFactor(0.75)
                        .accessibilityAddTraits(.isHeader)
                } else {
                    SkeletonBlock(width: 200, height: 20, radius: 6, color: AikuColor.onNav.opacity(0.25))
                        .padding(.vertical, 4)
                }
            }
            .frame(maxWidth: .infinity, alignment: .leading)
            inboxButton
        }
        .padding(.top, 4)
        .padding(.bottom, 8)
    }

    private var inboxButton: some View {
        Button {
            router.select(.inbox)
        } label: {
            AppIcon.bell.image
                .font(.system(size: 20, weight: .medium))
                .foregroundStyle(AikuColor.onNav)
                .frame(width: 44, height: 44)
                .overlay(alignment: .topTrailing) {
                    if inbox.unreadCount > 0 {
                        CountBadge(count: inbox.unreadCount).offset(x: -2, y: 4)
                    }
                }
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text("Inbox"))
        .accessibilityValue(InboxFormat.kicker(unread: inbox.unreadCount))
        .accessibilityIdentifier("shell.home.inbox")
    }

    private var shortcuts: some View {
        VStack(alignment: .leading, spacing: 10) {
            SectionHeading("Shortcuts")
            LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 8), count: 4), spacing: 8) {
                ForEach(ShellHomeContent.shortcuts(for: session.visibleModules, goodsOutUnassigned: workBadges.goodsOutUnassignedCount)) { shortcut in
                    Button {
                        router.shellFollow(shortcut.link)
                    } label: {
                        VStack(spacing: 6) {
                            IconTile(shortcut.icon, tone: .info, size: 40, radius: 10)
                            Text(Hyphenation.softHyphens(in: L10n.text(shortcut.title), locale: L10n.formatLocale))
                                .font(.aiku(12, .semibold))
                                .foregroundStyle(AikuColor.text2)
                                .multilineTextAlignment(.center)
                                .lineLimit(2)
                                .minimumScaleFactor(0.8)
                                .fixedSize(horizontal: false, vertical: true)
                        }
                        .padding(.top, 12)
                        .padding(.bottom, 10)
                        .padding(.horizontal, 4)
                        .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .top)
                        .cardSurface()
                        .overlay(alignment: .topTrailing) {
                            if let badge = shortcut.badge {
                                CountBadge(count: badge).padding(.top, 6).padding(.trailing, 8)
                            }
                        }
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(shortcut.badge.map { "\(L10n.text(shortcut.title)), \($0)" } ?? L10n.text(shortcut.title))
                    .accessibilityIdentifier("shell.home.shortcut.\(shortcut.id)")
                }
            }
        }
    }

    private var conflictsRow: some View {
        Button {
            router.open(SystemRoute.conflicts)
        } label: {
            HStack(spacing: 14) {
                AppIcon.faExclamationTriangle.image
                    .font(.system(size: 20))
                    .foregroundStyle(AikuColor.warnInk)
                    .frame(width: 44, height: 44)
                    .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 10))
                    .accessibilityHidden(true)
                VStack(alignment: .leading, spacing: 2) {
                    Text("Resolve conflicts")
                        .font(.aiku(16, .bold))
                        .foregroundStyle(AikuColor.warnInk)
                    Text(ShellHomeContent.conflictsText(needsYou: offline.needsYouCount))
                        .font(.aiku(13, .semibold))
                        .foregroundStyle(AikuColor.warnInk)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.warnInk)
                    .accessibilityHidden(true)
            }
            .padding(14)
            .background(AikuColor.warnSoft, in: RoundedRectangle(cornerRadius: 12))
            .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(AikuColor.warnInk.opacity(0.35)))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityElement(children: .combine)
        .accessibilityIdentifier("shell.home.conflicts")
    }

    private var modules: some View {
        VStack(alignment: .leading, spacing: 10) {
            SectionHeading("Your modules")
            if session.hasWarehouseAccess {
                ForEach(ShellHomeContent.modules(hasWarehouseAccess: true, warehouseLabel: session.warehouseLabel)) { module in
                    moduleRow(module)
                }
            } else {
                Text("Warehouse appears here when your account has access to it.")
                    .font(.aiku(13))
                    .foregroundStyle(AikuColor.text3)
                    .padding(.horizontal, 4)
            }
        }
    }

    private func moduleRow(_ module: ShellHomeModule) -> some View {
        Button {
            router.shellFollow(module.link)
        } label: {
            HStack(spacing: 14) {
                IconTile(module.icon, tone: .info, size: 44, radius: 10)
                VStack(alignment: .leading, spacing: 2) {
                    Text(L10n.text(module.title))
                        .font(.aiku(16, .bold))
                        .foregroundStyle(AikuColor.text)
                    if module.subtitle.isEmpty {
                        SkeletonBlock(width: 110, height: 10, radius: 5)
                            .padding(.vertical, 3)
                    } else {
                        Text(module.subtitle)
                            .font(.aiku(13))
                            .foregroundStyle(AikuColor.text3)
                    }
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
            .padding(14)
            .cardSurface()
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier("shell.home.module.\(module.id)")
    }
}

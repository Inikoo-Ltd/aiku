import SwiftUI

struct MenuView: View {
    @Environment(AppRouter.self) private var router
    @Environment(Session.self) private var session
    @Environment(\.signOut) private var signOut
    @State private var isChoosingWarehouse = false
    @State private var report: ProblemReportContext?
    @Environment(\.apiClient) private var apiClient
    @State private var warehouseStore = WarehouseStore.shared
    private let workBadges = WorkBadgesStore.shared
    private let clocking = ClockingStore.shared

    var body: some View {
        ScreenScaffold(spacing: 18) {
            HeaderContainer {
                VStack(alignment: .leading, spacing: 0) {
                    Text("Everything you can open in Aiku")
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.onNav2)
                    Text("Menu")
                        .font(.aiku(20, .bold))
                        .foregroundStyle(AikuColor.onNav)
                        .accessibilityAddTraits(.isHeader)
                }
                .padding(.leading, 4)
                .frame(minHeight: 44)
                if session.hasWarehouseAccess {
                    searchButton
                }
            }
        } content: {
            profileCard
            if session.hasWarehouseAccess {
                ShellWarehouseRow(label: "Warehouse", lines: [session.profile.organisation, session.warehouseLabel]) {
                    isChoosingWarehouse = true
                }
                .background(AikuColor.soft, in: RoundedRectangle(cornerRadius: 12))
                .overlay(RoundedRectangle(cornerRadius: 12).strokeBorder(AikuColor.softBd))
                Card {
                    ShellMenuRow(title: "Warehouse dashboard", subtitle: "Backlogs, deliveries, stock movements", icon: .faWarehouse) {
                        router.open(ShellRoute.warehouseDashboard)
                    }
                }
            }
            ForEach(ShellMenuCatalog.groups(for: session.visibleModules, goodsOutUnassigned: workBadges.goodsOutUnassignedCount, goodsInReceived: workBadges.goodsInReceivedCount, clocking: ShellMenuClocking(clocking))) { group in
                VStack(alignment: .leading, spacing: 8) {
                    ShellGroupHeading(title: group.title, icon: group.icon, note: group.note)
                    CardList(group.items) { item in
                        ShellMenuRow(
                            title: item.title,
                            subtitle: item.subtitle,
                            subtitleTone: item.subtitleTone,
                            icon: item.icon,
                            iconTone: item.iconTone,
                            badge: item.badge
                        ) {
                            router.shellFollow(item.link)
                        }
                        .accessibilityIdentifier("shell.menu.\(item.id)")
                    }
                }
            }
            Card {
                ShellMenuRow(title: "Appearance", subtitle: "Theme colour · light or dark", icon: .palette) {
                    router.open(ShellRoute.appearance)
                }
                RowDivider()
                ShellMenuRow(title: "Report a problem", subtitle: "Something wrong in the app or in Aiku? Tell the Aiku team", icon: .warning) {
                    report = ProblemReportContext()
                }
                .accessibilityIdentifier("shell.menu.report")
            }
            AikuButton("Log out", icon: .logout, kind: .danger) {
                signOut()
            }
            .accessibilityIdentifier("shell.menu.logout")
        } footer: {
            EmptyView()
        }
        .shellWarehouseSheet(isPresented: $isChoosingWarehouse)
        .reportProblemSheet($report)
        .task(id: warehouseStore.selectedID) {
            await workBadges.refresh(warehouseID: warehouseStore.selectedID, apiClient: apiClient)
        }
        .task {
            await clocking.load()
        }
    }

    private var searchButton: some View {
        Button {
            router.open(ShellRoute.search)
        } label: {
            HStack(spacing: 10) {
                AppIcon.search.image
                    .font(.system(size: 17))
                    .accessibilityHidden(true)
                Text("Search SKO, location, delivery note")
                    .font(.aiku(15))
                    .lineLimit(1)
                    .minimumScaleFactor(0.85)
                    .frame(maxWidth: .infinity, alignment: .leading)
            }
            .foregroundStyle(AikuColor.text4)
            .padding(.horizontal, 14)
            .frame(height: 46)
            .background(AikuColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel("Search SKOs, locations or delivery notes")
        .accessibilityIdentifier("shell.menu.search")
    }

    private var profileCard: some View {
        Button {
            router.open(ShellRoute.profile)
        } label: {
            HStack(spacing: 12) {
                if session.hasProfile {
                    Avatar(session.profile.initials, size: 44)
                } else {
                    SkeletonBlock(width: 44, height: 44, radius: 22)
                }
                VStack(alignment: .leading, spacing: 2) {
                    if session.hasProfile {
                        Text(session.profile.name)
                            .font(.aiku(16, .bold))
                            .foregroundStyle(AikuColor.text)
                    } else {
                        SkeletonBlock(width: 160, height: 16)
                            .padding(.vertical, 2)
                    }
                    Text("Profile & settings")
                        .font(.aiku(13))
                        .foregroundStyle(AikuColor.text3)
                }
                .frame(maxWidth: .infinity, alignment: .leading)
                AppIcon.chevronRight.image
                    .font(.system(size: 14, weight: .semibold))
                    .foregroundStyle(AikuColor.faint)
                    .accessibilityHidden(true)
            }
            .padding(.horizontal, 14)
            .padding(.vertical, 12)
            .cardSurface()
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier("shell.menu.profile")
    }
}

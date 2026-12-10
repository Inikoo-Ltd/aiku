import SwiftUI

struct HiruMenuView: View {
    @Environment(AppRouter.self) private var router
    @Environment(\.signOut) private var signOut
    @State private var report: ProblemReportContext?
    private let clocking = ClockingStore.shared

    var body: some View {
        ScreenScaffold(spacing: 18) {
            HeaderContainer {
                VStack(alignment: .leading, spacing: 0) {
                    Text("Everything you can open in Hiru")
                        .font(.aiku(12))
                        .foregroundStyle(AikuColor.onNav2)
                    Text("Menu")
                        .font(.aiku(20, .bold))
                        .foregroundStyle(AikuColor.onNav)
                        .accessibilityAddTraits(.isHeader)
                }
                .padding(.leading, 4)
                .frame(minHeight: 44)
            }
        } content: {
            MenuProfileCard()
                .accessibilityIdentifier("hiru.menu.profile")
            VStack(alignment: .leading, spacing: 8) {
                ShellGroupHeading(title: ClockingModuleText.module, icon: .faUserClock)
                CardList(HiruHomeContent.items(clocking: clocking)) { item in
                    ShellMenuRow(
                        title: item.title,
                        subtitle: item.subtitle,
                        subtitleTone: item.isClockedIn ? .success : nil,
                        icon: item.icon,
                        iconTone: item.isClockedIn ? .success : .info
                    ) {
                        router.open(item.route)
                    }
                    .accessibilityIdentifier("hiru.menu.\(item.id)")
                }
            }
            VStack(alignment: .leading, spacing: 8) {
                ShellGroupHeading(title: "App")
                Card {
                    ShellMenuRow(title: "Appearance", subtitle: "Theme colour · light or dark", icon: .palette) {
                        router.open(ShellRoute.appearance)
                    }
                    RowDivider()
                    ShellMenuRow(title: "Report a problem", subtitle: "Something wrong in the app or in Aiku? Tell the Aiku team", icon: .warning) {
                        report = ProblemReportContext()
                    }
                    .accessibilityIdentifier("hiru.menu.report")
                }
            }
            AikuButton("Log out", icon: .logout, kind: .danger) {
                signOut()
            }
            .accessibilityIdentifier("hiru.menu.logout")
        } footer: {
            EmptyView()
        }
        .reportProblemSheet($report)
        .task { await clocking.load() }
    }
}

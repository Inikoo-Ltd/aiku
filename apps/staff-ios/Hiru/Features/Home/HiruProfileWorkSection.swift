import SwiftUI

struct HiruProfileWorkSection: View {
    @Environment(AppRouter.self) private var router
    @Environment(HiruTabs.self) private var tabs
    private let clocking = ClockingStore.shared

    var body: some View {
        VStack(alignment: .leading, spacing: 8) {
            SectionHeading("Work")
            Card {
                ShellValueRow(title: "Clocking", value: HiruHomeContent.profileClockingValue(clocking), valueTone: clocking.hasStatus && clocking.isClockedIn ? .success : nil) {
                    tabs.select(.clocking, router: router)
                }
                .accessibilityIdentifier("account.profile.clocking")
                RowDivider()
                ShellValueRow(title: "Timesheets", value: HiruHomeContent.weekTotal(clocking).map { L10n.format("This week %@", $0) } ?? "—") {
                    router.open(ClockingRoute.timesheets)
                }
                .accessibilityIdentifier("account.profile.timesheets")
            }
        }
    }
}

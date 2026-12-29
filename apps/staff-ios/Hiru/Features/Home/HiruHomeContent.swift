import Foundation

enum ClockingModuleText {
    static let module = "Clocking & Attendance"

    @MainActor
    static func kicker(_ organisation: String) -> String {
        organisation.isEmpty ? L10n.text(module) : L10n.format("%@ · %@", L10n.text(module), organisation)
    }
}

struct HiruClockStatus: Hashable, Sendable {
    let title: String
    let detail: String
    let isClockedIn: Bool
}

struct HiruMenuItem: Identifiable, Hashable, Sendable {
    let id: String
    let title: String
    let icon: AppIcon
    let route: ClockingRoute
    var subtitle: String?
    var isClockedIn = false
}

@MainActor
enum HiruHomeContent {
    static let items: [HiruMenuItem] = [
        HiruMenuItem(id: "clocking.clocking", title: "Clocking", icon: .faUserClock, route: .clocking),
        HiruMenuItem(id: "clocking.timesheets", title: "Timesheets", icon: .faStopwatch, route: .timesheets),
        HiruMenuItem(id: "clocking.leave", title: "Leave", icon: .faCalendarMinus, route: .leave),
        HiruMenuItem(id: "clocking.adjustments", title: "Clocking adjustment", icon: .faClockPencil, route: .adjustments),
        HiruMenuItem(id: "clocking.overtime", title: "Overtime", icon: .faClock, route: .overtime),
        HiruMenuItem(id: "clocking.calendar", title: "Calendar", icon: .faCalendar, route: .calendar)
    ]

    static func items(clocking: ClockingStore) -> [HiruMenuItem] {
        items.map { item in
            var item = item
            if item.route == .clocking, clocking.hasStatus {
                let today = clocking.today
                item.isClockedIn = today.isClockedIn
                if today.isClockedIn {
                    item.subtitle = today.trackers.last.map { L10n.format("Clocked in since %@", ClockingFormat.shortTime($0.inAt)) } ?? L10n.text("Clocked in")
                } else {
                    item.subtitle = L10n.text("Clocked out")
                }
            }
            return item
        }
    }

    static func clockStatus(_ clocking: ClockingStore) -> HiruClockStatus? {
        guard clocking.hasStatus else {
            return clocking.loadError == nil ? nil : HiruClockStatus(title: L10n.text("Clocking"), detail: L10n.text("Clocking status unavailable"), isClockedIn: false)
        }
        let today = clocking.today
        if today.isClockedIn {
            let since = today.trackers.last.map { ClockingFormat.shortTime($0.inAt) } ?? "—"
            let organisation = clocking.organisationName.flatMap { $0.isEmpty ? nil : $0 }
            return HiruClockStatus(
                title: L10n.format("Clocked in · %@", ClockingFormat.duration(today.working(now: clocking.now))),
                detail: organisation.map { L10n.format("Since %@ · %@", since, $0) } ?? L10n.format("Since %@", since),
                isClockedIn: true
            )
        }
        return HiruClockStatus(
            title: L10n.text("Clocked out"),
            detail: today.lastOut.map { L10n.format("Last clock out %@", ClockingFormat.shortTime($0)) } ?? L10n.text("No clocking today"),
            isClockedIn: false
        )
    }

    static func profileClockingValue(_ clocking: ClockingStore) -> String {
        guard clocking.hasStatus else { return "—" }
        return L10n.text(clocking.isClockedIn ? "Clocked in" : "Clocked out")
    }

    static func weekTotal(_ clocking: ClockingStore) -> String? {
        guard clocking.hasStatus, let week = clocking.weeks.first, week.label == "This week" else { return nil }
        return ClockingFormat.duration(week.working(now: clocking.now))
    }
}

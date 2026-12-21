import Foundation

struct VerbaScheduledMessage: Identifiable, Hashable, Sendable {
    let id: Int
    let chatID: String
    var place = ""
    var body: String
    var sendAt: Date
    var failure: String?
    var hasMentions = false

    var goesToSlack: Bool {
        chatID.hasPrefix("slack-")
    }
}

struct VerbaTaskDraft: Sendable {
    let subject: String
    let description: String
    let priority: String
    let dueDay: String?
    let assigneeID: Int?
    let department: String?
    let confirmsCopy: Bool
}

@MainActor
enum VerbaSchedule {
    static var timeZone: TimeZone {
        VerbaStore.shared.scheduleTimeZone
    }

    private static var calendar: Calendar {
        var calendar = Calendar.current
        calendar.timeZone = timeZone
        return calendar
    }

    static func inAnHour(from now: Date = .now) -> Date {
        now.addingTimeInterval(3600)
    }

    static func tomorrowAtNine(from now: Date = .now) -> Date {
        let calendar = Self.calendar
        let tomorrow = calendar.date(byAdding: .day, value: 1, to: calendar.startOfDay(for: now)) ?? now
        return calendar.date(bySettingHour: 9, minute: 0, second: 0, of: tomorrow) ?? tomorrow
    }

    static func nextMondayAtNine(from now: Date = .now) -> Date {
        let calendar = Self.calendar
        let today = calendar.startOfDay(for: now)
        let weekday = calendar.component(.weekday, from: today)
        let daysUntilMonday = (9 - weekday) % 7 == 0 ? 7 : (9 - weekday) % 7
        let monday = calendar.date(byAdding: .day, value: daysUntilMonday, to: today) ?? today
        return calendar.date(bySettingHour: 9, minute: 0, second: 0, of: monday) ?? monday
    }

    static func shortDay(_ date: Date) -> String {
        formatted(date, pattern: "d MMM")
    }

    static func todayAt(hour: Int, from now: Date = .now) -> Date {
        calendar.date(bySettingHour: hour, minute: 0, second: 0, of: now) ?? now
    }

    static func time(_ date: Date) -> String {
        formatted(date, pattern: "HH:mm")
    }

    static func weekday(_ date: Date) -> String {
        formatted(date, pattern: "EEE")
    }

    static func label(_ date: Date, now: Date = .now) -> String {
        let calendar = Self.calendar
        if calendar.isDate(date, inSameDayAs: now) {
            return L10n.format("Today %@", time(date))
        }
        if let days = calendar.dateComponents([.day], from: calendar.startOfDay(for: now), to: calendar.startOfDay(for: date)).day, days > 0, days < 7 {
            return "\(weekday(date)) \(time(date))"
        }
        return formatted(date, pattern: "d MMM HH:mm")
    }

    static func day(_ date: Date) -> String {
        formatted(date, pattern: "d MMM yyyy")
    }

    private static func formatted(_ date: Date, pattern: String) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.timeZone = timeZone
        formatter.dateFormat = L10n.datePattern(pattern)
        return formatter.string(from: date)
    }
}

struct VerbaTicket: Identifiable, Hashable, Sendable {
    let id: String
    let subject: String
    var status = ""
}

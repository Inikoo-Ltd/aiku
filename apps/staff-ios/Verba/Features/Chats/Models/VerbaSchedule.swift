import Foundation

struct VerbaScheduledMessage: Identifiable, Hashable, Sendable {
    let id: Int
    let chatID: String
    var place = ""
    var body: String
    var sendAt: Date
    var failure: String?
}

enum VerbaTaskPriority: String, CaseIterable, Hashable, Sendable {
    case low = "Low"
    case normal = "Normal"
    case high = "High"
    case urgent = "Urgent"
}

@MainActor
enum VerbaSchedule {
    static let departments = ["Dispatch", "Goods in", "Returns", "Customer service", "Production"]

    static func inAnHour(from now: Date = .now) -> Date {
        now.addingTimeInterval(3600)
    }

    static func tomorrowAtNine(from now: Date = .now) -> Date {
        let calendar = Calendar.current
        let tomorrow = calendar.date(byAdding: .day, value: 1, to: calendar.startOfDay(for: now)) ?? now
        return calendar.date(bySettingHour: 9, minute: 0, second: 0, of: tomorrow) ?? tomorrow
    }

    static func todayAt(hour: Int, from now: Date = .now) -> Date {
        Calendar.current.date(bySettingHour: hour, minute: 0, second: 0, of: now) ?? now
    }

    static func time(_ date: Date) -> String {
        formatted(date, pattern: "HH:mm")
    }

    static func weekday(_ date: Date) -> String {
        formatted(date, pattern: "EEE")
    }

    static func label(_ date: Date, now: Date = .now) -> String {
        let calendar = Calendar.current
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
        formatter.dateFormat = L10n.datePattern(pattern)
        return formatter.string(from: date)
    }
}

struct VerbaReminder: Identifiable, Hashable, Sendable {
    let id: Int
    let chatID: String
    let messageID: Int
    let remindAt: Date
}

struct VerbaTicket: Identifiable, Hashable, Sendable {
    let id: String
    let subject: String
    var messageIDs: [Int] = []
}

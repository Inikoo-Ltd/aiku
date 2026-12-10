import Foundation

struct VerbaSearchFilter: Equatable, Sendable {
    enum After: String, CaseIterable, Sendable {
        case anyDate = "Any date"
        case yesterday = "Yesterday"
        case lastWeek = "Last 7 days"
        case lastMonth = "Last 30 days"

        var maxDaysAgo: Int? {
            switch self {
            case .anyDate: nil
            case .yesterday: 1
            case .lastWeek: 7
            case .lastMonth: 30
            }
        }
    }

    enum Before: String, CaseIterable, Sendable {
        case anyDate = "Any date"
        case today = "Today"
        case weekAgo = "7 days ago"
        case monthAgo = "30 days ago"

        var minDaysAgo: Int? {
            switch self {
            case .anyDate: nil
            case .today: 1
            case .weekAgo: 7
            case .monthAgo: 30
            }
        }
    }

    var chatID: String?
    var personID: Int?
    var isFromMe = false
    var after: After = .anyDate
    var before: Before = .anyDate
    var hasFile = false

    func matches(_ message: VerbaMessage, in chatID: String, query: String, meID: Int, now: Date = Date()) -> Bool {
        guard !message.isDeleted else { return false }
        let words = Self.words(in: query)
        guard !words.isEmpty, words.allSatisfy({ message.body.localizedCaseInsensitiveContains($0) }) else { return false }
        if let wanted = self.chatID, wanted != chatID { return false }
        if isFromMe, message.authorID != meID { return false }
        if let personID, message.authorID != personID { return false }
        if hasFile, message.attachment == nil { return false }
        if after != .anyDate || before != .anyDate {
            guard let daysAgo = Self.daysAgo(message.day, now: now) else { return false }
            if let limit = after.maxDaysAgo, daysAgo > limit { return false }
            if let limit = before.minDaysAgo, daysAgo < limit { return false }
        }
        return true
    }

    static func words(in query: String) -> [String] {
        query.split(whereSeparator: \.isWhitespace).map(String.init)
    }

    static func daysAgo(_ day: String, now: Date = Date()) -> Int? {
        let calendar = Calendar(identifier: .gregorian)
        switch day {
        case "Today": return 0
        case "Yesterday": return 1
        default: break
        }
        let english = Locale(identifier: "en_GB")
        let weekdays = DateFormatter()
        weekdays.locale = english
        let names = weekdays.weekdaySymbols.map { $0.lowercased() } + weekdays.shortWeekdaySymbols.map { $0.lowercased() }
        if let index = names.firstIndex(of: day.lowercased()) {
            let weekday = index % 7 + 1
            let today = calendar.component(.weekday, from: now)
            let back = (today - weekday + 7) % 7
            return back == 0 ? 7 : back
        }
        let formatter = DateFormatter()
        formatter.locale = english
        formatter.dateFormat = "EEEE d MMMM yyyy"
        let year = calendar.component(.year, from: now)
        guard let date = formatter.date(from: "\(day) \(year)") else { return nil }
        let days = calendar.dateComponents([.day], from: calendar.startOfDay(for: date), to: calendar.startOfDay(for: now)).day ?? 0
        return days >= 0 ? days : nil
    }
}

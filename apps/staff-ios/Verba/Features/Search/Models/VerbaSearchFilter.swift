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
    var afterDay: Date?
    var beforeDay: Date?
    var hasFile = false
    var hasLink = false
    var mentionsMe = false

    var hasAnyChoice: Bool {
        chatID != nil || hasChoiceBeyondPlace
    }

    var hasChoiceBeyondPlace: Bool {
        personID != nil || isFromMe || hasFile || hasLink || mentionsMe || hasDates
    }

    var hasDates: Bool {
        after != .anyDate || before != .anyDate || afterDay != nil || beforeDay != nil
    }

    static func words(in query: String) -> [String] {
        query.split(whereSeparator: \.isWhitespace).map(String.init)
    }
}

enum VerbaSearchWords {
    static let minimum = 3

    static func isTooShort(_ words: String) -> Bool {
        let trimmed = words.trimmingCharacters(in: .whitespacesAndNewlines)
        return !trimmed.isEmpty && trimmed.count < minimum
    }

    static func place(isDirect: Bool, isMine: Bool, otherName: String) -> VerbaSearchPlace {
        guard isDirect else { return .named }
        return isMine ? .verbsWith(otherName) : .verbsWithYou
    }
}

enum VerbaSearchPlace: Equatable {
    case named
    case verbsWith(String)
    case verbsWithYou
}

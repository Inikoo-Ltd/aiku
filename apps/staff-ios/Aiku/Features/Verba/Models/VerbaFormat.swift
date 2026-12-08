import Foundation

enum VerbaFormat {
    static func date(_ value: String?) -> Date? {
        guard let value, !value.isEmpty else { return nil }
        let withoutFraction = value.replacing(/\.\d+/, with: "")
        if let date = ISO8601DateFormatter().date(from: withoutFraction) {
            return date
        }
        let formatter = DateFormatter()
        formatter.locale = Locale(identifier: "en_US_POSIX")
        formatter.dateFormat = "yyyy-MM-dd HH:mm:ss"
        return formatter.date(from: withoutFraction)
    }

    static func initials(_ name: String) -> String {
        let words = name.split(whereSeparator: { $0.isWhitespace }).prefix(2)
        let letters = words.compactMap(\.first).map { String($0).uppercased() }.joined()
        return letters.isEmpty ? "?" : letters
    }

    static func firstName(_ name: String) -> String {
        name.split(whereSeparator: { $0.isWhitespace }).first.map(String.init) ?? name
    }

    @MainActor
    static func clock(_ value: String?, timeZone: TimeZone = .current) -> String {
        guard let date = date(value) else { return "" }
        return formatted(date, pattern: "HH:mm", timeZone: timeZone)
    }

    @MainActor
    static func listLabel(_ value: String?, now: Date = .now, timeZone: TimeZone = .current) -> String {
        guard let date = date(value) else { return "" }
        let calendar = calendar(timeZone)
        if calendar.isDate(date, inSameDayAs: now) {
            return formatted(date, pattern: "HH:mm", timeZone: timeZone)
        }
        if let yesterday = calendar.date(byAdding: .day, value: -1, to: now), calendar.isDate(date, inSameDayAs: yesterday) {
            return L10n.text("Yesterday")
        }
        if let weekAgo = calendar.date(byAdding: .day, value: -6, to: calendar.startOfDay(for: now)), date >= weekAgo {
            return formatted(date, pattern: "EEE", timeZone: timeZone)
        }
        return formatted(date, pattern: "d MMM", timeZone: timeZone)
    }

    @MainActor
    static func dayLabel(_ value: String?, now: Date = .now, timeZone: TimeZone = .current) -> String? {
        guard let date = date(value) else { return nil }
        let calendar = calendar(timeZone)
        if calendar.isDate(date, inSameDayAs: now) {
            return L10n.text("Today")
        }
        if let yesterday = calendar.date(byAdding: .day, value: -1, to: now), calendar.isDate(date, inSameDayAs: yesterday) {
            return L10n.text("Yesterday")
        }
        return formatted(date, pattern: "EEEE d MMMM", timeZone: timeZone)
    }

    static func isSameDay(_ first: String?, _ second: String?, timeZone: TimeZone = .current) -> Bool {
        guard let first = date(first), let second = date(second) else { return first == nil && second == nil }
        return calendar(timeZone).isDate(first, inSameDayAs: second)
    }

    @MainActor
    static func contextLabel(_ contextType: String?) -> String {
        switch contextType {
        case "DeliveryNote": L10n.text("Delivery note")
        case "PickingSession": L10n.text("Picking session")
        case "Order": L10n.text("Order")
        case "StaffTask": L10n.text("Task")
        case "Ticket": L10n.text("Ticket")
        case "ChatSession": L10n.text("Customer chat")
        default: L10n.text("Record")
        }
    }

    @MainActor
    static func size(_ bytes: Int) -> String {
        ByteCountFormatter.string(fromByteCount: Int64(bytes), countStyle: .file)
    }

    @MainActor
    static func sendProblem(_ error: Error) -> String {
        switch error as? APIError {
        case .offline: L10n.text("No connection. Your message is still here, send it again when you have signal.")
        case .validation(let message, _, _), .rejected(let message, _): message
        default: L10n.text("The message was not sent")
        }
    }

    @MainActor
    private static func formatted(_ date: Date, pattern: String, timeZone: TimeZone) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.timeZone = timeZone
        formatter.dateFormat = L10n.datePattern(pattern)
        return formatter.string(from: date)
    }

    private static func calendar(_ timeZone: TimeZone) -> Calendar {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = timeZone
        return calendar
    }
}

enum VerbaSection: String, CaseIterable, Hashable, Codable, Sendable {
    case ops
    case verbs
    case desks

    var title: String {
        switch self {
        case .ops: "V·Ops"
        case .verbs: "Verbs"
        case .desks: "V·Desks"
        }
    }
}

enum VerbaOpsFilter: String, CaseIterable, Hashable, Sendable {
    case all
    case unread
    case deliveryNotes
    case picking
    case orders
    case tasks
    case tickets

    var title: String {
        switch self {
        case .all: "All"
        case .unread: "Unread"
        case .deliveryNotes: "Delivery notes"
        case .picking: "Picking"
        case .orders: "Orders"
        case .tasks: "Tasks"
        case .tickets: "Tickets"
        }
    }

    func includes(_ conversation: VerbaConversation) -> Bool {
        switch self {
        case .all: true
        case .unread: conversation.unreadCount > 0
        case .deliveryNotes: conversation.contextType == "DeliveryNote"
        case .picking: conversation.contextType == "PickingSession"
        case .orders: conversation.contextType == "Order"
        case .tasks: conversation.contextType == "StaffTask"
        case .tickets: conversation.contextType == "Ticket"
        }
    }
}

enum VerbaDeskFilter: String, CaseIterable, Hashable, Sendable {
    case all
    case `public`
    case `private`

    var title: String {
        switch self {
        case .all: "All"
        case .public: "Public"
        case .private: "Private"
        }
    }
}

enum VerbaReactions {
    static let quick = ["👍", "❤️", "😂", "😮", "🙏", "✅"]

    static let groups: [(title: String, emojis: [String])] = [
        ("Smileys", ["😀", "😃", "😄", "😁", "😆", "😅", "🤣", "😂", "🙂", "😉", "😊", "😇", "🥰", "😍", "😘", "😋", "😜", "🤪", "🤨", "🧐", "😎", "🥳", "😏", "😒", "😞", "😔", "😢", "😭", "😤", "😠", "🤯", "😳", "🥶", "😱", "🤗", "🤔", "🤫", "😴", "🤤", "🙄"]),
        ("Gestures", ["👍", "👎", "👏", "🙌", "🙏", "👀", "💪", "🤝", "✌️", "🤞", "👌", "🤙", "👋", "🫡", "✋", "🤷", "🤦", "🫶"]),
        ("Work", ["✅", "❌", "⚠️", "🔥", "💯", "🎉", "📦", "🚚", "🏷️", "📋", "🔧", "🧹", "⏰", "📞", "💬", "🛒", "✍️", "🔍", "🚀", "⭐", "💡", "🧠", "😮‍💨", "☕"]),
        ("Hearts", ["❤️", "🧡", "💛", "💚", "💙", "💜", "🖤", "🤍", "💔", "💕"]),
    ]

    static func toggled(_ reactions: [String: [Int]], emoji: String, by userID: Int) -> [String: [Int]] {
        var next = reactions
        let people = reactions[emoji] ?? []
        let updated = people.contains(userID) ? people.filter { $0 != userID } : people + [userID]
        next[emoji] = updated.isEmpty ? nil : updated
        return next
    }
}

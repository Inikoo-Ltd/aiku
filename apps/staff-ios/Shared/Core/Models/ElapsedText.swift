import Foundation

enum ElapsedText {
    @MainActor
    static func since(_ text: String?, now: Date) -> String? {
        guard let text, let start = date(text) else { return nil }
        let minutes = Int(now.timeIntervalSince(start) / 60)
        if minutes < 1 { return L10n.text("just now") }
        if minutes < 60 { return L10n.format("%lld min ago", minutes) }
        if minutes < 1440 { return L10n.format("%lld hours ago", minutes / 60) }
        return L10n.format("%lld days ago", minutes / 1440)
    }

    static func date(_ text: String) -> Date? {
        let fractional = ISO8601DateFormatter()
        fractional.formatOptions = [.withInternetDateTime, .withFractionalSeconds]
        return fractional.date(from: text) ?? ISO8601DateFormatter().date(from: text)
    }
}

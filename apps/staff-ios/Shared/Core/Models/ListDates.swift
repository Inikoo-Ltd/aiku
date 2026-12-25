import Foundation
import os

struct ListDateRange: Hashable, Codable, Sendable {
    var from: Date?
    var to: Date?

    var isSet: Bool { from != nil || to != nil }

    func withFrom(_ date: Date?) -> ListDateRange {
        guard let date, let to, to < date else { return ListDateRange(from: date, to: to) }
        return ListDateRange(from: date, to: nil)
    }

    func withTo(_ date: Date?) -> ListDateRange {
        guard let date, let from, from > date else { return ListDateRange(from: from, to: date) }
        return ListDateRange(from: nil, to: date)
    }

    var queryItems: [URLQueryItem] {
        [from.map { URLQueryItem(name: "from", value: ListDates.apiDay($0)) }, to.map { URLQueryItem(name: "to", value: ListDates.apiDay($0)) }].compactMap { $0 }
    }
}

enum OrganisationTimeZone {
    private static let known = OSAllocatedUnfairLock<TimeZone?>(initialState: nil)

    static var current: TimeZone { current(orElse: .current) }

    static func current(orElse fallback: TimeZone) -> TimeZone {
        known.withLock { $0 } ?? fallback
    }

    static func set(_ timeZone: TimeZone?) {
        known.withLock { $0 = timeZone }
    }
}

enum ServerInstant {
    private struct Formatters {
        let plain = ISO8601DateFormatter()
        let withFraction = ISO8601DateFormatter()

        init() {
            withFraction.formatOptions = [.withInternetDateTime, .withFractionalSeconds]
        }
    }

    private static let formatters = OSAllocatedUnfairLock(uncheckedState: Formatters())

    static func date(_ text: String) -> Date? {
        formatters.withLockUnchecked { known in
            text.contains(".")
                ? known.withFraction.date(from: text) ?? known.plain.date(from: text)
                : known.plain.date(from: text) ?? known.withFraction.date(from: text)
        }
    }

    static func text(_ date: Date) -> String {
        formatters.withLockUnchecked { $0.plain.string(from: date) }
    }
}

enum DateTexts {
    private static let formatters = OSAllocatedUnfairLock<[String: DateFormatter]>(uncheckedState: [:])
    private static let patterns = OSAllocatedUnfairLock<[String: String]>(initialState: [:])

    static func text(_ date: Date, pattern: String, locale: Locale, timeZone: TimeZone = .current, calendar: Calendar.Identifier? = nil) -> String {
        withFormatter(pattern: pattern, locale: locale, timeZone: timeZone, calendar: calendar) { $0.string(from: date) }
    }

    static func date(_ text: String, pattern: String, locale: Locale, timeZone: TimeZone) -> Date? {
        withFormatter(pattern: pattern, locale: locale, timeZone: timeZone, calendar: nil) { $0.date(from: text) }
    }

    static func localised(_ pattern: String, locale: Locale) -> String {
        let key = "\(locale.identifier)|\(pattern)"
        return patterns.withLock { known in
            if let localised = known[key] { return localised }
            let localised = DateFormatter.dateFormat(fromTemplate: pattern.filter(\.isLetter), options: 0, locale: locale) ?? pattern
            known[key] = localised
            return localised
        }
    }

    private static func withFormatter<Result>(pattern: String, locale: Locale, timeZone: TimeZone, calendar: Calendar.Identifier?, _ use: (DateFormatter) -> Result) -> Result {
        let key = "\(locale.identifier)|\(timeZone.identifier)|\(calendar.map { "\($0)" } ?? "")|\(pattern)"
        return formatters.withLockUnchecked { known in
            if let formatter = known[key] { return use(formatter) }
            let formatter = DateFormatter()
            formatter.locale = locale
            formatter.timeZone = timeZone
            if let calendar {
                formatter.calendar = Calendar(identifier: calendar)
            }
            formatter.dateFormat = pattern
            known[key] = formatter
            return use(formatter)
        }
    }
}

enum ListDates {
    static func apiDay(_ date: Date, in timeZone: TimeZone = OrganisationTimeZone.current) -> String {
        let parts = Calendar.gregorian(in: timeZone).dateComponents([.year, .month, .day], from: date)
        return String(format: "%04d-%02d-%02d", parts.year ?? 0, parts.month ?? 0, parts.day ?? 0)
    }

    static func day(_ text: String, in timeZone: TimeZone = OrganisationTimeZone.current) -> Date? {
        let parts = text.split(separator: "-").compactMap { Int($0) }
        guard parts.count == 3 else { return nil }
        return Calendar.gregorian(in: timeZone).date(from: DateComponents(year: parts[0], month: parts[1], day: parts[2]))
    }

    static func instant(_ text: String) -> Date? {
        guard text.count > 10 else { return nil }
        return ServerInstant.date(text)
    }

    static func recordDate(_ value: String?, in timeZone: TimeZone = OrganisationTimeZone.current) -> String? {
        guard let raw = value?.trimmingCharacters(in: .whitespacesAndNewlines), !raw.isEmpty else { return nil }
        guard let date = instant(raw) ?? day(String(raw.prefix(10)), in: timeZone) else { return nil }
        return text(date, in: timeZone)
    }

    static func text(_ date: Date, in timeZone: TimeZone = OrganisationTimeZone.current) -> String {
        DateTexts.text(date, pattern: L10n.datePattern("d MMM yyyy"), locale: L10n.formatLocale, timeZone: timeZone)
    }

    static func rangeText(_ range: ListDateRange) -> String? {
        let from = range.from.map { text($0) }
        let to = range.to.map { text($0) }
        switch (from, to) {
        case let (start?, end?) where start == end: return start
        case let (start?, end?): return "\(start) – \(end)"
        case let (start?, nil): return L10n.formatInSavedLanguage("From %@", start)
        case let (nil, end?): return L10n.formatInSavedLanguage("Until %@", end)
        default: return nil
        }
    }
}

extension Calendar {
    static func gregorian(in timeZone: TimeZone) -> Calendar {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = timeZone
        return calendar
    }
}

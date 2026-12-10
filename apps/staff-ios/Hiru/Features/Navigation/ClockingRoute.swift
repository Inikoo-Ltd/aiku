import Foundation

enum ClockingRoute: Hashable, Codable, Sendable {
    case clocking
    case timesheets
    case leave
    case adjustments
    case overtime
    case calendar
    case day(date: String)
    case qrInvalid
    case locationBlocked
    case noPin
    case noConnection
}

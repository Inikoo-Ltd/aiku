import Foundation

enum ClockingMethod: String, CaseIterable, Hashable, Sendable {
    case qrCode
    case pin
    case barcode
    case cameraQr

    @MainActor
    var title: String {
        switch self {
        case .qrCode: L10n.text("QR Code")
        case .pin: L10n.text("PIN")
        case .barcode: L10n.text("Barcode")
        case .cameraQr: L10n.text("Camera QR")
        }
    }
}

enum ClockingEventKind: Hashable, Sendable {
    case clockIn
    case clockOut

    @MainActor
    var label: String {
        switch self {
        case .clockIn: L10n.text("In")
        case .clockOut: L10n.text("Out")
        }
    }
}

struct ClockingEvent: Identifiable, Hashable, Sendable {
    let id: UUID
    let time: Int
    let kind: ClockingEventKind
    let viaMobileApp: Bool
    let place: String
    var note: String?
    var clockingID: Int?
    var isLate = false
    var isVisiting = false
    var workingHours: String?
    var typeKey: String?
    var workplace: String?
    var machine: String?

    init(time: Int, kind: ClockingEventKind, viaMobileApp: Bool = true, place: String = "Main Warehouse", note: String? = nil, clockingID: Int? = nil, isLate: Bool = false, isVisiting: Bool = false, workingHours: String? = nil, typeKey: String? = nil, workplace: String? = nil, machine: String? = nil) {
        self.id = UUID()
        self.time = time
        self.kind = kind
        self.viaMobileApp = viaMobileApp
        self.place = place
        self.note = note
        self.clockingID = clockingID
        self.isLate = isLate
        self.isVisiting = isVisiting
        self.workingHours = workingHours
        self.typeKey = typeKey
        self.workplace = workplace
        self.machine = machine
    }

    static func typeLabel(_ key: String?) -> String? {
        switch key {
        case "clocking-machine": "Clocking machine"
        case "manual": "Manual"
        case "self-check": "Self check"
        case "system": "System"
        default: nil
        }
    }

    @MainActor
    var typeSummary: String {
        guard let type = Self.typeLabel(typeKey) else { return kind.label }
        return "\(kind.label) · \(L10n.text(type))"
    }

    var placeSummary: String? {
        let names = [workplace, machine].compactMap { $0?.trimmingCharacters(in: .whitespaces) }.filter { !$0.isEmpty }
        return names.isEmpty ? nil : names.joined(separator: " · ")
    }

    @MainActor
    var detail: String {
        [kind.label, viaMobileApp ? L10n.text("Mobile app") : L10n.text("Clocking machine"), place].joined(separator: " · ")
    }
}

struct ClockingTracker: Hashable, Sendable {
    let inAt: Int
    var outAt: Int?
    var notes: [String] = []

    var isOpen: Bool { outAt == nil }

    func duration(now: Int?) -> Int {
        if let outAt {
            return max(outAt - inAt, 0)
        }
        guard let now else { return 0 }
        return max(now - inAt, 0)
    }
}

enum ClockingDayStatus: Hashable, Sendable {
    case ok
    case open
    case error
}

struct ClockingDay: Identifiable, Hashable, Sendable {
    let date: String
    let weekday: String
    let dayOfMonth: String
    let monthYear: String
    var events: [ClockingEvent]
    var shift = "08:00 – 16:30"
    var workplace = "Main Warehouse · WH1"
    var note: String?
    var isToday = false
    var timesheetID: Int?
    var hasPendingAdjustment = false

    var id: String { date }
    var title: String { formatted("EEE dd MMM yyyy") ?? "\(weekday) \(dayOfMonth) \(monthYear)" }
    var shortTitle: String { formatted("EEE dd MMM") ?? "\(weekday) \(dayOfMonth) \(monthYear.split(separator: " ").first.map(String.init) ?? "")" }
    var weekdayTitle: String {
        guard let short = formatted("EEE") else { return weekday }
        return short.count > 4 ? formatted("EEEEEE") ?? short : short
    }

    private func formatted(_ pattern: String) -> String? {
        ClockingMapper.parseDay(date).map { CalendarText.format(pattern, $0) }
    }

    var trackers: [ClockingTracker] {
        var result: [ClockingTracker] = []
        for event in events.sorted(by: { $0.time < $1.time }) {
            switch event.kind {
            case .clockIn:
                result.append(ClockingTracker(inAt: event.time, notes: Self.noteList(event.note)))
            case .clockOut:
                if let last = result.indices.last, result[last].isOpen {
                    result[last].outAt = event.time
                    result[last].notes += Self.noteList(event.note)
                }
            }
        }
        return result
    }

    var isClockedIn: Bool { trackers.last?.isOpen ?? false }

    private static func noteList(_ note: String?) -> [String] {
        guard let note = note?.trimmingCharacters(in: .whitespacesAndNewlines), !note.isEmpty else { return [] }
        return [note]
    }

    func working(now: Int?) -> Int {
        trackers.reduce(0) { $0 + $1.duration(now: isToday ? now : nil) }
    }

    var breaks: Int {
        let list = trackers
        guard list.count > 1 else { return 0 }
        return zip(list, list.dropFirst()).reduce(0) { total, pair in
            guard let outAt = pair.0.outAt else { return total }
            return total + max(pair.1.inAt - outAt, 0)
        }
    }

    var clockingCount: Int { events.count }

    var firstIn: Int? { trackers.first?.inAt }

    var lastOut: Int? { isClockedIn ? nil : trackers.last?.outAt }

    var status: ClockingDayStatus {
        guard isClockedIn else { return .ok }
        return isToday ? .open : .error
    }

    @MainActor
    var rangeLabel: String {
        guard let firstIn else { return "—" }
        let start = ClockingFormat.shortTime(firstIn)
        if let lastOut {
            return "\(start) → \(ClockingFormat.shortTime(lastOut))"
        }
        return isToday ? L10n.format("%@ → now", start) : "\(start) → —"
    }

    @MainActor
    var summary: String {
        switch status {
        case .open: return L10n.format("Open · %lld clockings", clockingCount)
        case .error: return L10n.text("Error · no clock out")
        case .ok:
            if let note { return L10n.format("%lld clockings · %@", clockingCount, note) }
            return L10n.format("%lld clockings · break %@", clockingCount, breaks > 0 ? ClockingFormat.duration(breaks) : "—")
        }
    }
}

enum ClockingPeriodKind: String, Hashable, Sendable {
    case week
    case month
}

struct ClockingPeriodKey: Hashable, Sendable {
    let kind: ClockingPeriodKind
    let from: String
    let to: String

    static func week(starting start: String) -> ClockingPeriodKey {
        ClockingPeriodKey(kind: .week, from: start, to: ClockingMapper.weekEnd(of: start))
    }

    static func month(_ month: CalendarMonth) -> ClockingPeriodKey {
        ClockingPeriodKey(kind: .month, from: month.firstDay, to: month.lastDay)
    }

    func covers(_ date: String) -> Bool { date >= from && date <= to }
}

struct ClockingTimesheetSummary: Identifiable, Hashable, Sendable {
    let date: String
    let status: ClockingDayStatus
    let firstIn: Int?
    let lastOut: Int?
    let clockingCount: Int
    let workingSeconds: Int
    let breaksSeconds: Int
    let hasPendingAdjustment: Bool

    var id: String { date }

    var weekday: String {
        guard let parsed = ClockingMapper.parseDay(date) else { return date }
        let short = CalendarText.format("EEE", parsed)
        return short.count > 4 ? CalendarText.format("EEEEEE", parsed) : short
    }

    var dayOfMonth: String { String(date.suffix(2)) }

    @MainActor
    var rangeLabel: String {
        let start = firstIn.map(ClockingFormat.shortTime) ?? "—"
        let end: String
        switch status {
        case .open: end = L10n.text("now")
        case .error: end = "—"
        case .ok: end = lastOut.map(ClockingFormat.shortTime) ?? "—"
        }
        return "\(start) → \(end)"
    }

    @MainActor
    var summary: String {
        switch status {
        case .open: return L10n.format("Open · %lld clockings", clockingCount)
        case .error: return L10n.text("Error · no clock out")
        case .ok: return L10n.format("%lld clockings · break %@", clockingCount, breaksSeconds > 0 ? ClockingFormat.duration(breaksSeconds) : "—")
        }
    }
}

struct ClockingWeek: Identifiable, Hashable, Sendable {
    var start = ""
    let label: String
    let range: String
    var days: [ClockingDay]
    var weeksAgo: Int?

    static let weekdays = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"]
    static let workingDays = 5

    var id: String { label }

    func working(now: Int?) -> Int {
        days.reduce(0) { $0 + $1.working(now: now) }
    }

    var breaks: Int { days.reduce(0) { $0 + $1.breaks } }

    @MainActor
    var title: String {
        switch weeksAgo {
        case 0: L10n.text("This week")
        case 1: L10n.text("Last week")
        case let weeks?: L10n.format("%lld weeks ago", weeks)
        case nil: label
        }
    }

    @MainActor
    var daysLabel: String { L10n.format("%lld of %lld", days.count, Self.workingDays) }

    func day(on weekday: String) -> ClockingDay? {
        days.first { $0.weekday == weekday }
    }
}

enum ClockingLocationState: Hashable, Sendable {
    case needed
    case detecting
    case found
    case unavailable
    case notFound

    var allowsScanning: Bool {
        switch self {
        case .found, .unavailable, .notFound: true
        case .needed, .detecting: false
        }
    }
}

enum ClockingScanOutcome: Hashable, Sendable {
    case success(ClockingEvent)
    case rejected
    case locationNeeded
    case alreadySaved(ClockingEvent)
    case offline
}

struct ClockingRejection: Hashable, Sendable {
    let message: String
    let scanned: String
}

struct ClockingShift: Identifiable, Hashable, Sendable {
    let name: String
    let hours: String
    var scheduleID: Int?

    var id: String { name }
}

struct ClockingCoordinate: Hashable, Sendable {
    let latitude: Double
    let longitude: Double
    var accuracyMeters: Int?

    var label: String {
        String(format: "%.5f, %.5f", latitude, longitude)
    }

    @MainActor
    var detail: String {
        guard let accuracyMeters else { return label }
        return L10n.format("%1$@ · accurate to %2$lld m", label, accuracyMeters)
    }
}

enum ClockingShiftsState: Hashable, Sendable {
    case idle
    case loading
    case failed
    case loaded
}

enum ClockingSchedule: Hashable, Sendable {
    case standard
    case shift(String)
}

enum ClockingAdjustmentStatus: String, Sendable {
    case pending
    case approved
    case rejected
    case cancelled

    var tone: Tone {
        switch self {
        case .pending: .warn
        case .approved: .success
        case .rejected: .danger
        case .cancelled: .neutral
        }
    }
}

extension ClockingAdjustmentResponse {
    @MainActor
    var summary: String {
        var parts: [String] = []
        if let start = requestedStartTimeLocal { parts.append(L10n.format("Check-in %@", start)) }
        if let end = requestedEndTimeLocal { parts.append(L10n.format("Check-out %@", end)) }
        if let reason, !reason.isEmpty { parts.append(reason) }
        return parts.joined(separator: " · ")
    }

    var tone: Tone {
        status.flatMap(ClockingAdjustmentStatus.init(rawValue:))?.tone ?? .neutral
    }
}

enum ClockingAdjustmentError: Error, Hashable, Sendable {
    case missingTime
    case endBeforeStart
    case futureDate
    case tooOld
    case missingReason
    case pendingExists
    case server(String)
    case refused(HrFieldErrors)

    var fieldErrors: HrFieldErrors? {
        if case .refused(let errors) = self { return errors }
        return nil
    }

    var message: String {
        switch self {
        case .missingTime: "Fill in check-in, check-out, or both."
        case .endBeforeStart: "The check-out time must be after the check-in time."
        case .futureDate: "The date cannot be in the future."
        case .tooOld: "Requests can only go back one month."
        case .missingReason: "Please explain what happened"
        case .pendingExists: "You already have a pending adjustment request for this date."
        case .server(let message): message
        case .refused(let errors): errors.message
        }
    }
}

enum ClockingNoteOutcome: Hashable, Sendable {
    case saved
    case offline
    case failed
    case refused(String)

    static let maxLength = 500

    var message: String {
        switch self {
        case .refused(let reason): reason
        case .saved: "Note saved"
        case .offline: "No connection. The note was not saved."
        case .failed: "The note was not saved. Try again."
        }
    }
}

enum ClockingPendingAction: Hashable, Sendable {
    case openCamera
    case chooseWorkplace
    case detectLocation
}

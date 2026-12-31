import Foundation
import Observation

@MainActor
@Observable
final class ClockingStore {
    static let shared = ClockingStore(service: .live(.shared), cache: .shared, memory: .standard, publishTimeZone: { OrganisationTimeZone.set($0) })
    static let historyDays = 28

    private(set) var today: ClockingDay
    private(set) var pastDays: [ClockingDay] = []
    private(set) var enabledMethods: [ClockingMethod] = []
    var selectedMethod: ClockingMethod?
    private(set) var pin: String?
    private(set) var employeeCode: String?
    private(set) var employeeID: Int?
    private(set) var employeeName: String?
    private(set) var organisationName: String?
    private(set) var canEditNotes = false
    private(set) var hasActiveShifts = false
    private(set) var shifts: [ClockingShift] = []
    private(set) var shiftsState: ClockingShiftsState = .idle
    var schedule: ClockingSchedule = .standard
    private(set) var location: ClockingLocationState = .needed
    private(set) var coordinate: ClockingCoordinate?
    private(set) var rejection = ClockingRejection(message: "", scanned: "")
    private(set) var workingHoursLabel = "—"
    private(set) var adjustmentRequests: [ClockingAdjustmentResponse] = []
    private(set) var adjustmentsError: LoadProblem?
    private(set) var hasLoadedAdjustments = false
    private(set) var adjustmentsPagination: HrPagination?
    private(set) var isLoadingMoreAdjustments = false
    private(set) var moreAdjustmentsError: LoadProblem?
    private(set) var hasLoaded = false
    private(set) var loadError: LoadProblem?
    private(set) var loadedAt: Date?
    var pendingAction: ClockingPendingAction?
    var openedErrorFromClocking = false
    var isShowingDetails = true
    private(set) var timeZone: TimeZone = .current
    private(set) var savedAt: Date?
    private(set) var periods: [ClockingPeriodKey: ClockingTimesheetsResponse] = [:]
    private(set) var periodProblems: [ClockingPeriodKey: LoadProblem] = [:]
    private(set) var dayTimesheets: [String: ClockingTimesheetResponse] = [:]
    private(set) var loadedDays: Set<String> = []
    private(set) var dayProblems: [String: LoadProblem] = [:]
    private(set) var loadingDays: Set<String> = []

    @ObservationIgnored private let service: ClockingService
    @ObservationIgnored private let clock: @Sendable () -> Date
    @ObservationIgnored private let cache: ScreenCache?
    @ObservationIgnored private let publishTimeZone: @Sendable (TimeZone?) -> Void
    @ObservationIgnored private var loadTask: Task<Void, Never>?
    @ObservationIgnored private let memory: UserDefaults?
    @ObservationIgnored private var unansweredScan: UnansweredScan? {
        didSet { rememberUnansweredScan() }
    }

    private struct UnansweredScan: Codable {
        let qrCode: String
        let requestID: String
        let knownClockings: Set<Int>
        let sentAt: Date
    }

    static let justClockedFor: TimeInterval = 300
    static let asksAboutScanFor: TimeInterval = 6 * 3_600
    private static let unansweredScanKey = "io.aiku.clocking.unanswered-scan"
    static let clockDifference = 60

    private func isFrom(_ scan: UnansweredScan, _ event: ClockingEvent) -> Bool {
        if let id = event.clockingID, scan.knownClockings.contains(id) { return false }
        let sent = ClockingMapper.secondsSinceMidnight(ISO8601DateFormatter().string(from: scan.sentAt), in: timeZone) ?? 0
        return event.time >= sent - Self.clockDifference
    }

    private func isToday(_ scan: UnansweredScan) -> Bool {
        ClockingMapper.dayString(scan.sentAt, in: timeZone) == today.date
    }

    private func isStillWorthAsking(_ scan: UnansweredScan) -> Bool {
        clock().timeIntervalSince(scan.sentAt) < Self.asksAboutScanFor
    }

    private func savedClocking(of scan: UnansweredScan) async throws -> ClockingEvent? {
        let events = isToday(scan) ? today.events : try await eventsOfEarlierDay(scan)
        guard let last = events.max(by: { $0.time < $1.time }), isFrom(scan, last) else { return nil }
        return last
    }

    private func eventsOfEarlierDay(_ scan: UnansweredScan) async throws -> [ClockingEvent] {
        let hasNewerClocking = today.events.contains { event in
            guard let id = event.clockingID else { return false }
            return !scan.knownClockings.contains(id)
        }
        guard isStillWorthAsking(scan), !hasNewerClocking else { return [] }
        let day = ClockingMapper.dayString(scan.sentAt, in: timeZone)
        let answer = try await service.timesheets(day, day)
        return ClockingMapper.events(from: answer.timesheets.first { $0.date == day }?.sessions ?? [], in: timeZone)
    }

    private func isJustSent(_ scan: UnansweredScan) -> Bool {
        clock().timeIntervalSince(scan.sentAt) < Self.justClockedFor
    }

    private func rememberUnansweredScan() {
        guard let memory else { return }
        if let unansweredScan, let data = try? JSONEncoder().encode(unansweredScan) {
            memory.set(data, forKey: Self.unansweredScanKey)
        } else {
            memory.removeObject(forKey: Self.unansweredScanKey)
        }
    }

    init(service: ClockingService, clock: @escaping @Sendable () -> Date = { .now }, cache: ScreenCache? = nil, memory: UserDefaults? = nil, publishTimeZone: @escaping @Sendable (TimeZone?) -> Void = { _ in }) {
        self.service = service
        self.clock = clock
        self.cache = cache
        self.memory = memory
        self.publishTimeZone = publishTimeZone
        unansweredScan = memory?.data(forKey: Self.unansweredScanKey).flatMap { try? JSONDecoder().decode(UnansweredScan.self, from: $0) }
        today = ClockingMapper.day(date: ClockingMapper.dayString(clock(), in: .current), sessions: [], in: .current, isToday: true)
    }

    var hasStatus: Bool { hasLoaded || savedAt != nil }

    var lastUpdated: Date? { loadError == nil ? nil : savedAt ?? loadedAt }

    var now: Int {
        let seconds = ClockingMapper.secondsSinceMidnight(ISO8601DateFormatter().string(from: clock()), in: timeZone) ?? 0
        return max(seconds, today.events.map(\.time).max() ?? 0)
    }

    var isClockedIn: Bool { today.isClockedIn }

    var activeMethod: ClockingMethod? {
        if let selectedMethod, enabledMethods.contains(selectedMethod) {
            return selectedMethod
        }
        return enabledMethods.first
    }

    var coordinates: String { coordinate?.detail ?? "" }

    var weeks: [ClockingWeek] {
        let days = today.events.isEmpty ? pastDays : [today] + pastDays
        let filled = Dictionary(uniqueKeysWithValues: ClockingMapper.weeks(from: days, today: today.date).map { ($0.start, $0) })
        let thisWeekStart = ClockingMapper.weekStart(of: today.date) ?? today.date
        return ClockingMapper.weekStarts(from: historyStart, to: today.date).map { start in
            filled[start] ?? ClockingWeek(
                start: start,
                label: ClockingMapper.weekLabel(start: start, thisWeekStart: thisWeekStart),
                range: ClockingMapper.weekRange(start: start),
                days: [],
                weeksAgo: ClockingMapper.weeksAgo(start: start, thisWeekStart: thisWeekStart)
            )
        }
    }

    var historyStart: String {
        ClockingMapper.parseDay(today.date).map { ClockingMapper.dayString($0.addingTimeInterval(-Double(Self.historyDays - 1) * 86_400), in: TimeZone(identifier: "UTC")!) } ?? today.date
    }

    var thisWeekStart: String { ClockingMapper.weekStart(of: today.date) ?? today.date }

    var thisMonth: CalendarMonth { CalendarMonth(today.date) ?? CalendarMonth(year: 2026, month: 1) }

    func loadPeriod(_ key: ClockingPeriodKey) async {
        guard let sessionToken = service.sessionToken() else { return }
        do {
            let response = try await service.timesheets(key.from, key.to)
            try checkStillCurrent(sessionToken)
            periods[key] = response
            periodProblems[key] = nil
            mergePendingAdjustments(response.timesheets)
        } catch where error.isCancellation || !isCurrent(sessionToken) {
            return
        } catch {
            periodProblems[key] = LoadProblem(error, ClockingText.loadProblem(error))
        }
    }

    func summaries(for key: ClockingPeriodKey) -> [ClockingTimesheetSummary]? {
        periods[key].map { response in
            response.timesheets
                .map { ClockingMapper.timesheetSummary($0, today: today.date, in: timeZone) }
                .sorted { $0.date > $1.date }
        }
    }

    func ongoingSeconds(on date: String) -> Int {
        guard date == today.date, today.isClockedIn, let last = today.trackers.last else { return 0 }
        return max(now - last.inAt, 0)
    }

    func workingSeconds(_ summary: ClockingTimesheetSummary) -> Int {
        summary.workingSeconds + ongoingSeconds(on: summary.date)
    }

    func workingSeconds(for key: ClockingPeriodKey) -> Int {
        let closed = periods[key]?.timesheets.reduce(0) { $0 + $1.workingSeconds } ?? 0
        return closed + (key.covers(today.date) ? ongoingSeconds(on: today.date) : 0)
    }

    func loadDay(_ date: String) async {
        guard let sessionToken = service.sessionToken() else { return }
        loadingDays.insert(date)
        defer { loadingDays.remove(date) }
        do {
            let response = try await service.timesheets(date, date)
            try checkStillCurrent(sessionToken)
            dayTimesheets[date] = response.timesheets.first { $0.date == date }
            loadedDays.insert(date)
            dayProblems[date] = nil
        } catch where error.isCancellation || !isCurrent(sessionToken) {
            return
        } catch {
            dayProblems[date] = LoadProblem(error, ClockingText.loadProblem(error))
        }
    }

    func recordedDayFromServer(on date: String) -> ClockingDay? {
        guard let timesheet = dayTimesheets[date] else { return nil }
        return ClockingMapper.day(date: date, sessions: timesheet.sessions ?? [], in: timeZone, isToday: date == today.date, timesheetID: timesheet.id, hasPendingAdjustment: timesheet.hasPendingAdjustment == true)
    }

    func canRequestCorrection(on date: String) -> Bool {
        guard let timesheet = dayTimesheets[date], timesheet.id != nil, timesheet.hasPendingAdjustment != true else { return false }
        return date <= todayDate && date >= earliestAdjustmentDate
    }

    private func mergePendingAdjustments(_ timesheets: [ClockingTimesheetResponse]) {
        let pending = Dictionary(timesheets.map { ($0.date, $0.hasPendingAdjustment == true) }, uniquingKeysWith: { first, _ in first })
        if let flag = pending[today.date] { today.hasPendingAdjustment = flag }
        pastDays = pastDays.map { day in
            var updated = day
            if let flag = pending[day.date] { updated.hasPendingAdjustment = flag }
            return updated
        }
    }

    var statusSince: String {
        if isClockedIn, let last = today.trackers.last {
            return L10n.format("Since: %@", ClockingFormat.time(last.inAt))
        }
        if let lastOut = today.lastOut {
            return L10n.format("Last clock out %@", ClockingFormat.time(lastOut))
        }
        return L10n.text("Not clocked in today")
    }

    var adjustmentDay: ClockingDay {
        pastDays.first { $0.status == .error } ?? today
    }

    var todayDate: String { ClockingMapper.dayString(clock(), in: timeZone) }

    var earliestAdjustmentDate: String { ClockingMapper.monthBefore(todayDate) ?? todayDate }

    func day(for date: String) -> ClockingDay {
        if date == today.date { return today }
        return pastDays.first { $0.date == date } ?? adjustmentDay
    }

    func recordedDay(on date: String) -> ClockingDay? {
        if date == today.date, today.timesheetID != nil || !today.events.isEmpty { return today }
        return pastDays.first { $0.date == date } ?? recordedDayFromServer(on: date)
    }

    func adjustments(for date: String) -> [ClockingAdjustmentResponse] {
        adjustmentRequests.filter { $0.date == date }
    }

    func code(for method: ClockingMethod) -> String? {
        switch method {
        case .qrCode: nil
        case .pin: pin
        case .barcode, .cameraQr: employeeCode
        }
    }

    func load() async {
        loadTask?.cancel()
        guard let sessionToken = service.sessionToken() else { return }
        showSavedCopy()
        let task = Task { await performLoad(for: sessionToken) }
        loadTask = task
        await task.value
    }

    private func performLoad(for sessionToken: String) async {
        do {
            let status = try await service.status()
            try checkStillCurrent(sessionToken)
            apply(status)
            let history = try await service.timesheets(historyStart, today.date)
            try checkStillCurrent(sessionToken)
            today.timesheetID = history.timesheets.first { $0.date == today.date }?.id
            today.hasPendingAdjustment = history.timesheets.first { $0.date == today.date }?.hasPendingAdjustment == true
            applyPastDays(history.timesheets)
            cache?.save(ClockingSavedCopy(status: status, timesheets: history.timesheets, today: today.date), key: ScreenCacheKey.clocking)
            let adjustments = try? await service.adjustments(1)
            try checkStillCurrent(sessionToken)
            if let adjustments {
                adjustmentRequests = adjustments.adjustments
                adjustmentsPagination = adjustments.pagination
            }
            if hasActiveShifts {
                let available = (try? await service.shifts()) ?? []
                try checkStillCurrent(sessionToken)
                shifts = Self.activeShifts(available)
            }
            savedAt = nil
            loadError = nil
            hasLoaded = true
            loadedAt = Date()
        } catch where Task.isCancelled || error.isCancellation || !isCurrent(sessionToken) {
            return
        } catch {
            loadError = LoadProblem(error, ClockingText.loadProblem(error))
        }
    }

    private func isCurrent(_ sessionToken: String) -> Bool {
        service.sessionToken() == sessionToken
    }

    private func checkStillCurrent(_ sessionToken: String) throws {
        try Task.checkCancellation()
        if !isCurrent(sessionToken) { throw CancellationError() }
    }

    private func applyPastDays(_ timesheets: [ClockingTimesheetResponse]) {
        pastDays = timesheets
            .filter { $0.date != today.date }
            .map { ClockingMapper.day(date: $0.date, sessions: $0.sessions ?? [], in: timeZone, isToday: false, timesheetID: $0.id, hasPendingAdjustment: $0.hasPendingAdjustment == true) }
            .sorted { $0.date > $1.date }
    }

    private func publishOrganisationTimeZone(_ identifier: String?) {
        publishTimeZone(identifier.flatMap(TimeZone.init(identifier:)))
    }

    func showSavedCopy() {
        guard !hasLoaded, savedAt == nil, let saved = cache?.read(ClockingSavedCopy.self, key: ScreenCacheKey.clocking) else { return }
        let copy = saved.value
        timeZone = ClockingMapper.timeZone(copy.timezone)
        publishOrganisationTimeZone(copy.timezone)
        let currentDate = ClockingMapper.dayString(clock(), in: timeZone)
        let sessions = copy.todayDate == currentDate ? copy.sessions : []
        today = ClockingMapper.day(date: currentDate, sessions: sessions, in: timeZone, isToday: true)
        today.timesheetID = copy.thisWeek.first { $0.date == currentDate }?.id
        let weekStart = ClockingMapper.weekStart(of: currentDate) ?? currentDate
        applyPastDays(copy.thisWeek.filter { $0.date >= weekStart && $0.date <= currentDate })
        employeeName = copy.employeeName
        organisationName = copy.organisationName
        savedAt = saved.savedAt
    }

    func apply(_ status: ClockingStatusResponse) {
        timeZone = ClockingMapper.timeZone(status.timezone)
        publishOrganisationTimeZone(status.timezone)
        let todayDate = status.today?.date ?? ClockingMapper.dayString(clock(), in: timeZone)
        today = ClockingMapper.day(date: todayDate, sessions: status.sessions, in: timeZone, isToday: true)
        enabledMethods = status.methods.compactMap(ClockingMapper.method)
        pin = status.code
        employeeCode = status.code
        employeeID = status.employee?.id
        employeeName = status.employee?.name
        organisationName = status.employee?.organisation?.name
        canEditNotes = status.canEditNotes
        hasActiveShifts = status.hasShifts
    }

    func reset() {
        loadTask?.cancel()
        timeZone = .current
        publishOrganisationTimeZone(nil)
        today = ClockingMapper.day(date: ClockingMapper.dayString(clock(), in: .current), sessions: [], in: .current, isToday: true)
        pastDays = []
        periods = [:]
        periodProblems = [:]
        dayTimesheets = [:]
        loadedDays = []
        dayProblems = [:]
        loadingDays = []
        enabledMethods = []
        pin = nil
        employeeCode = nil
        employeeID = nil
        unansweredScan = nil
        employeeName = nil
        organisationName = nil
        canEditNotes = false
        hasActiveShifts = false
        shifts = []
        shiftsState = .idle
        adjustmentRequests = []
        adjustmentsError = nil
        hasLoadedAdjustments = false
        adjustmentsPagination = nil
        moreAdjustmentsError = nil
        hasLoaded = false
        loadError = nil
        loadedAt = nil
        savedAt = nil
        coordinate = nil
        location = .needed
    }

    static func activeShifts(_ list: [ClockingShiftResponse]) -> [ClockingShift] {
        list.filter { $0.type == "shift" && $0.isActive == true }
            .map { ClockingShift(name: $0.name, hours: "", scheduleID: $0.id) }
    }

    func loadShifts() async {
        guard let sessionToken = service.sessionToken() else { return }
        shiftsState = .loading
        do {
            let available = try await service.shifts()
            try checkStillCurrent(sessionToken)
            shifts = Self.activeShifts(available)
            shiftsState = .loaded
        } catch where error.isCancellation || !isCurrent(sessionToken) {
            return
        } catch {
            shiftsState = .failed
        }
    }

    func setLocation(_ coordinate: ClockingCoordinate?) {
        self.coordinate = coordinate
        location = coordinate == nil ? .needed : .found
    }

    func startDetectingLocation() {
        location = .detecting
    }

    func locationFailed(_ state: ClockingLocationState) {
        coordinate = nil
        location = state
    }

    /// A scan whose answer was lost may have clocked. An older one that did is shown first, so the next scan never clocks the other way unasked.
    func clock(code: String, isConfirmed: Bool = false) async -> ClockingScanOutcome {
        let scheduleID: Int? = if case .shift(let name) = schedule { shifts.first { $0.name == name }?.scheduleID } else { nil }
        var request = ClockingQrRequest(qrCode: code, latitude: coordinate?.latitude, longitude: coordinate?.longitude, workScheduleId: scheduleID)
        if !isConfirmed, let unanswered = unansweredScan {
            guard await reloadStatus() else { return .offline }
            let saved: ClockingEvent?
            do {
                saved = try await savedClocking(of: unanswered)
            } catch {
                return .offline
            }
            if let saved {
                guard isJustSent(unanswered) else { return .alreadySaved(saved) }
                unansweredScan = nil
                return .success(saved)
            }
            if unanswered.qrCode == code, isToday(unanswered) || isJustSent(unanswered) {
                request.requestID = unanswered.requestID
            }
        }
        unansweredScan = UnansweredScan(qrCode: code, requestID: request.requestID, knownClockings: Set(today.events.compactMap(\.clockingID)), sentAt: clock())
        do {
            let response = try await service.clockByQr(request)
            var workingHours: String?
            if let start = ClockingMapper.shortTime(response.workingHours?.start), let end = ClockingMapper.shortTime(response.workingHours?.end) {
                workingHoursLabel = "\(start) - \(end)"
                workingHours = "\(start) – \(end)"
            }
            unansweredScan = nil
            let kind: ClockingEventKind = response.clocking?.type == "clock_out" ? .clockOut : .clockIn
            let time = ClockingMapper.secondsSinceMidnight(response.clocking?.clockedAt, in: timeZone) ?? now
            let event = ClockingEvent(
                time: time,
                kind: kind,
                viaMobileApp: true,
                place: response.machine?.name ?? L10n.text("Clocking machine"),
                clockingID: response.clocking?.id,
                isLate: response.clocking?.isLate ?? false,
                isVisiting: response.isVisiting ?? false,
                workingHours: workingHours
            )
            await load()
            return .success(event)
        } catch APIError.offline {
            return .offline
        } catch {
            if !Self.isUnanswered(error) {
                unansweredScan = nil
            }
            if Self.isRefusal(error) {
                ScanFeedback.shared.rejected()
            }
            let message = error.localizedDescription
            rejection = ClockingRejection(message: message, scanned: code)
            if request.latitude == nil, message.localizedCaseInsensitiveContains("location") {
                setLocation(nil)
                return .locationNeeded
            }
            return .rejected
        }
    }

    static func isUnanswered(_ error: Error) -> Bool {
        if error.isCancellation || error is DecodingError { return true }
        if case .http(let statusCode)? = error as? APIError { return statusCode >= 500 }
        return error as? APIError == .offline
    }

    private func reloadStatus() async -> Bool {
        guard let sessionToken = service.sessionToken(), let status = try? await service.status(), isCurrent(sessionToken) else { return false }
        apply(status)
        return true
    }

    static func isRefusal(_ error: Error) -> Bool {
        switch error as? APIError {
        case .validation, .rejected, .http(statusCode: 400), .http(statusCode: 422): true
        default: false
        }
    }

    func saveNote(_ note: String, for event: ClockingEvent) async -> ClockingNoteOutcome {
        let trimmed = note.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty, let clockingID = event.clockingID else { return .failed }
        do {
            try await service.updateNotes(clockingID, trimmed)
            await load()
            return .saved
        } catch APIError.offline {
            return .offline
        } catch APIError.validation(let message, _, _) {
            return .refused(message)
        } catch APIError.rejected(let message, _) {
            return .refused(message)
        } catch {
            return .failed
        }
    }

    func validateAdjustment(date: String, start: String?, end: String?, reason: String) -> ClockingAdjustmentError? {
        if date > todayDate { return .futureDate }
        if date < earliestAdjustmentDate { return .tooOld }
        if start == nil, end == nil { return .missingTime }
        if let start, let end, end <= start { return .endBeforeStart }
        if reason.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty { return .missingReason }
        if adjustments(for: date).contains(where: { $0.status == ClockingAdjustmentStatus.pending.rawValue }) { return .pendingExists }
        return nil
    }

    func requestAdjustment(date: String, start: String?, end: String?, reason: String, attachments: [UploadFile] = []) async -> Result<ClockingAdjustmentResponse, ClockingAdjustmentError> {
        if let error = validateAdjustment(date: date, start: start, end: end, reason: reason) {
            return .failure(error)
        }
        let body = ClockingAdjustmentRequestBody(
            date: date,
            timesheetId: recordedDay(on: date)?.timesheetID ?? dayTimesheets[date]?.id,
            requestedStartAt: start,
            requestedEndAt: end,
            reason: reason.trimmingCharacters(in: .whitespacesAndNewlines)
        )
        do {
            let created = try await service.requestAdjustment(body, attachments)
            adjustmentRequests.insert(created, at: 0)
            return .success(created)
        } catch APIError.offline {
            await loadAdjustments()
            return .failure(.server(HrText.noAnswer))
        } catch {
            let errors = HrFieldErrors(error)
            return .failure(errors.fields.isEmpty ? .server(errors.message) : .refused(errors))
        }
    }

    func loadAdjustments() async {
        do {
            let response = try await service.adjustments(1)
            adjustmentRequests = response.adjustments
            adjustmentsPagination = response.pagination
            moreAdjustmentsError = nil
            adjustmentsError = nil
            hasLoadedAdjustments = true
        } catch where error.isCancellation {
            return
        } catch {
            adjustmentsError = LoadProblem(error, error.localizedDescription)
        }
    }

    var hasMoreAdjustments: Bool { adjustmentsPagination?.hasMore == true }

    func loadMoreAdjustments() async {
        guard let pagination = adjustmentsPagination, pagination.hasMore, !isLoadingMoreAdjustments else { return }
        isLoadingMoreAdjustments = true
        defer { isLoadingMoreAdjustments = false }
        do {
            let response = try await service.adjustments(pagination.nextPage)
            adjustmentRequests = HrPaging.appending(response.adjustments, to: adjustmentRequests)
            adjustmentsPagination = response.pagination
            moreAdjustmentsError = nil
        } catch where error.isCancellation {
            return
        } catch {
            moreAdjustmentsError = LoadProblem(error, error.localizedDescription)
        }
    }

    func cancelAdjustment(_ adjustment: ClockingAdjustmentResponse) async -> String? {
        do {
            try await service.cancelAdjustment(adjustment.id)
            adjustmentRequests.removeAll { $0.id == adjustment.id }
            await loadAdjustments()
            return nil
        } catch {
            await loadAdjustments()
            if adjustmentsError == nil {
                let current = adjustmentRequests.first { $0.id == adjustment.id }
                if current?.status == ClockingAdjustmentStatus.cancelled.rawValue { return nil }
                if current == nil, Self.isUnanswered(error) { return nil }
            }
            if error as? APIError == .offline { return HrText.noAnswer }
            return (error as? FormValidationError)?.message ?? error.localizedDescription
        }
    }

    func download(_ attachment: ClockingAttachment) async throws -> URL {
        try await service.downloadAttachment(attachment)
    }
}

struct ClockingSavedCopy: Codable, Equatable, Sendable {
    let timezone: String?
    let todayDate: String
    let sessions: [ClockingSessionResponse]
    let employeeName: String?
    let organisationName: String?
    let thisWeek: [ClockingTimesheetResponse]

    init(timezone: String?, todayDate: String, sessions: [ClockingSessionResponse], employeeName: String?, organisationName: String?, thisWeek: [ClockingTimesheetResponse]) {
        self.timezone = timezone
        self.todayDate = todayDate
        self.sessions = sessions
        self.employeeName = employeeName
        self.organisationName = organisationName
        self.thisWeek = thisWeek
    }

    init(status: ClockingStatusResponse, timesheets: [ClockingTimesheetResponse], today: String) {
        let weekStart = ClockingMapper.weekStart(of: today) ?? today
        self.init(
            timezone: status.timezone,
            todayDate: today,
            sessions: status.sessions,
            employeeName: status.employee?.name,
            organisationName: status.employee?.organisation?.name,
            thisWeek: timesheets.filter { $0.date >= weekStart && $0.date <= today }
        )
    }
}

enum HrText {
    static let noAnswer = "Aiku did not answer, so this may already be saved. Check the list before you send it again."
}

enum ClockingText {
    static let offline = "There is no connection. Check Wi-Fi and try again."

    static func loadProblem(_ error: Error) -> String {
        error as? APIError == .offline ? offline : error.localizedDescription
    }
}

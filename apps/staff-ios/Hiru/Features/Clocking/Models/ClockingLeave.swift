import Foundation
import Observation

enum LeaveStatus: String, Sendable {
    case pending
    case approved
    case rejected

    var tone: Tone {
        switch self {
        case .pending: .warn
        case .approved: .success
        case .rejected: .danger
        }
    }
}

struct LeaveFormError: Error, Equatable, Sendable {
    let message: String
}

enum LeaveCalculator {
    static func dates(from start: String, to end: String) -> [String] {
        guard let first = ClockingMapper.parseDay(start), let last = ClockingMapper.parseDay(end), first <= last else { return [] }
        var result: [String] = []
        var day = first
        let utc = TimeZone(identifier: "UTC")!
        while day <= last {
            result.append(ClockingMapper.dayString(day, in: utc))
            day = day.addingTimeInterval(86_400)
        }
        return result
    }

    static func workingDays(from start: String, to end: String, holidays: Set<String>) -> Int {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = TimeZone(identifier: "UTC")!
        return dates(from: start, to: end).filter { date in
            guard let parsed = ClockingMapper.parseDay(date) else { return false }
            return !calendar.isDateInWeekend(parsed) && !holidays.contains(date)
        }.count
    }

    static func days(type: LeavesResponse.TypeOption?, start: String, end: String, holidays: Set<String>) -> Double {
        Double(workingDays(from: start, to: end, holidays: holidays)) * (type?.value ?? 1)
    }

    static func isSingleDay(_ type: LeavesResponse.TypeOption?) -> Bool {
        (type?.value ?? 1) < 1
    }

    @MainActor
    static func daysLabel(_ days: Double) -> String {
        if days.truncatingRemainder(dividingBy: 1) == 0 { return L10n.format("%lld days", Int(days)) }
        return L10n.format("%@ days", String(format: "%.1f", days))
    }

    static func rangeLabel(start: String?, end: String?) -> String {
        guard let start, let first = ClockingMapper.parseDay(start) else { return "—" }
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.timeZone = TimeZone(identifier: "UTC")!
        formatter.dateFormat = L10n.datePattern("EEE dd MMM yyyy")
        let startText = formatter.string(from: first)
        guard let end, end != start, let last = ClockingMapper.parseDay(end) else { return startText }
        return "\(startText) – \(formatter.string(from: last))"
    }
}

struct LeaveService: Sendable {
    var list: @Sendable (Int) async throws -> LeavesResponse
    var request: @Sendable (LeaveRequestBody, [UploadFile]) async throws -> LeaveResponse
    var replaceAttachments: @Sendable (Int, [UploadFile]) async throws -> LeaveResponse = { _, _ in throw APIError.unexpectedBody }

    static func live(_ client: APIClient) -> LeaveService {
        LeaveService(
            list: { try await client.leaves(page: $0) },
            request: { try await client.requestLeave($0, attachments: $1) },
            replaceAttachments: { try await client.replaceLeaveAttachments(leaveID: $0, attachments: $1) }
        )
    }
}

@MainActor
@Observable
final class LeaveStore {
    static let shared = LeaveStore(service: .live(.shared))

    private(set) var leaves: [LeaveResponse] = []
    private(set) var balance: LeavesResponse.Balance?
    private(set) var remainingAfterSubmission: Double?
    private(set) var typeOptions: [LeavesResponse.TypeOption] = []
    private(set) var holidays: [LeavesResponse.Holiday] = []
    private(set) var medicalDaysThisMonth: Double?
    private(set) var unpaidDaysThisMonth: Double?
    private(set) var pagination: HrPagination?
    private(set) var isLoadingMore = false
    private(set) var moreError: LoadProblem?
    private(set) var hasLoaded = false
    private(set) var loadError: LoadProblem?

    @ObservationIgnored private let service: LeaveService
    @ObservationIgnored private let today: @Sendable () -> String
    @ObservationIgnored private var loadTask: Task<Void, Never>?

    init(service: LeaveService, today: @escaping @Sendable () -> String = { ClockingMapper.dayString(.now, in: .current) }) {
        self.service = service
        self.today = today
    }

    var holidayDates: Set<String> { Set(holidays.map(\.date)) }

    var pending: [LeaveResponse] { leaves.filter { $0.status == LeaveStatus.pending.rawValue } }

    var upcoming: [LeaveResponse] {
        leaves.filter { $0.status != LeaveStatus.pending.rawValue && ($0.endDate ?? "") >= today() }
            .sorted { ($0.startDate ?? "") < ($1.startDate ?? "") }
    }

    var past: [LeaveResponse] {
        leaves.filter { $0.status != LeaveStatus.pending.rawValue && ($0.endDate ?? "") < today() }
            .sorted { ($0.startDate ?? "") > ($1.startDate ?? "") }
    }

    var upcomingHolidays: [LeavesResponse.Holiday] {
        holidays.filter { $0.date >= today() }.sorted { $0.date < $1.date }
    }

    func load() async {
        loadTask?.cancel()
        let task = Task { await performLoad() }
        loadTask = task
        await task.value
    }

    private func performLoad() async {
        do {
            let response = try await service.list(1)
            try Task.checkCancellation()
            leaves = response.leaves
            pagination = response.pagination
            moreError = nil
            medicalDaysThisMonth = response.medicalRequestCount
            unpaidDaysThisMonth = response.unpaidRequestCount
            balance = response.balance
            remainingAfterSubmission = response.annualRemainingAfterSubmission
            typeOptions = response.typeOptions
            holidays = response.holidays
            loadError = nil
            hasLoaded = true
        } catch where Task.isCancelled || error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, error.localizedDescription)
        }
    }

    var hasMore: Bool { pagination?.hasMore == true }

    func loadMore() async {
        guard let pagination, pagination.hasMore, !isLoadingMore else { return }
        isLoadingMore = true
        defer { isLoadingMore = false }
        do {
            let response = try await service.list(pagination.nextPage)
            leaves = HrPaging.appending(response.leaves, to: leaves)
            self.pagination = response.pagination
            moreError = nil
        } catch where error.isCancellation {
            return
        } catch {
            moreError = LoadProblem(error, error.localizedDescription)
        }
    }

    func reset() {
        loadTask?.cancel()
        leaves = []
        pagination = nil
        moreError = nil
        medicalDaysThisMonth = nil
        unpaidDaysThisMonth = nil
        balance = nil
        remainingAfterSubmission = nil
        typeOptions = []
        holidays = []
        hasLoaded = false
        loadError = nil
    }

    func validate(type: String?, start: String, end: String, reason: String) -> LeaveFormError? {
        guard let type, typeOptions.contains(where: { $0.code == type }) else { return LeaveFormError(message: "Choose a leave type") }
        if start < today() { return LeaveFormError(message: "Leave can’t start in the past") }
        if end < start { return LeaveFormError(message: "The last day must be on or after the first day") }
        if LeaveCalculator.workingDays(from: start, to: end, holidays: holidayDates) == 0 {
            return LeaveFormError(message: "These dates are only weekends or holidays")
        }
        if reason.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty { return LeaveFormError(message: "Add a reason for your manager") }
        return nil
    }

    func isMedical(_ type: String?) -> Bool {
        typeOptions.first { $0.code == type }?.category == "medical"
    }

    func canReplaceCertificate(_ leave: LeaveResponse) -> Bool {
        leave.status == LeaveStatus.pending.rawValue && isMedical(leave.type)
    }

    func replaceCertificate(of leave: LeaveResponse, with files: [UploadFile]) async -> LeaveFormError? {
        guard !files.isEmpty else { return LeaveFormError(message: "Choose at least one file.") }
        do {
            let updated = try await service.replaceAttachments(leave.id, files)
            if let index = leaves.firstIndex(where: { $0.id == leave.id }) {
                leaves[index] = updated
            }
            return nil
        } catch APIError.offline {
            return LeaveFormError(message: "No connection. Nothing was sent.")
        } catch {
            return LeaveFormError(message: error.localizedDescription)
        }
    }

    func request(type: String?, start: String, end: String, reason: String, attachments: [UploadFile] = []) async -> Result<LeaveResponse, LeaveFormError> {
        if let error = validate(type: type, start: start, end: end, reason: reason) { return .failure(error) }
        let option = typeOptions.first { $0.code == type }
        let body = LeaveRequestBody(
            type: type ?? "",
            startDate: start,
            endDate: LeaveCalculator.isSingleDay(option) ? start : end,
            reason: reason.trimmingCharacters(in: .whitespacesAndNewlines)
        )
        do {
            let leave = try await service.request(body, isMedical(type) ? attachments : [])
            leaves.insert(leave, at: 0)
            await load()
            return .success(leave)
        } catch {
            return .failure(LeaveFormError(message: error.localizedDescription))
        }
    }
}

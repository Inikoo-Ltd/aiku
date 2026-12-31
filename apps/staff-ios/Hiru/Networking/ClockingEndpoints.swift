import Foundation

struct ClockingStatusResponse: Decodable, Sendable {
    struct Employee: Decodable, Sendable {
        struct Organisation: Decodable, Sendable {
            let id: Int
            let code: String?
            let name: String?
        }

        let id: Int
        let name: String?
        let organisation: Organisation?
    }

    let employee: Employee?
    let timezone: String?
    let status: String
    let since: String?
    let today: ClockingTimesheetResponse?
    let sessions: [ClockingSessionResponse]
    let methods: [String]
    let code: String?
    let hasShifts: Bool
    let canEditNotes: Bool
}

struct ClockingSessionResponse: Codable, Equatable, Sendable {
    let id: Int
    let sequence: Int?
    let isOpen: Bool
    let startsAt: String?
    let endsAt: String?
    let duration: Int?
    let clockIn: ClockingRecordResponse?
    let clockOut: ClockingRecordResponse?
    var status: String? = nil

    var clockingCount: Int { (clockIn == nil ? 0 : 1) + (clockOut == nil ? 0 : 1) }
    var isError: Bool { status == "error" }
}

struct ClockingRecordResponse: Codable, Equatable, Sendable {
    struct Place: Codable, Equatable, Sendable {
        let id: Int
        let name: String
    }

    let id: Int
    let clockedAt: String?
    let type: String?
    let isLate: Bool?
    let notes: String?
    var workplace: Place? = nil
    var clockingMachine: Place? = nil
}

struct ClockingTimesheetResponse: Codable, Equatable, Sendable {
    var id: Int? = nil
    let date: String
    let firstClockIn: String?
    let lastClockOut: String?
    let workingSeconds: Int
    let breaksSeconds: Int
    var sessions: [ClockingSessionResponse]? = nil
    var hasPendingAdjustment: Bool? = nil
    var clockInCount: Int? = nil
    var clockOutCount: Int? = nil
    var numberTimeTrackers: Int? = nil
    var numberOpenTimeTrackers: Int? = nil
}

struct ClockingStatistics: Codable, Equatable, Sendable {
    var onTime = 0
    var lateClockIn = 0
    var earlyClockOut = 0
    var noClockOut = 0
    var invalid = 0
    var absent = 0
    var total = 0
}

struct ClockingTimesheetsResponse: Decodable, Sendable {
    let from: String
    let to: String
    let timezone: String?
    let targetSeconds: Int?
    var statistics: ClockingStatistics? = nil
    let timesheets: [ClockingTimesheetResponse]
}

extension ClockingTimesheetsResponse {
    private enum CodingKeys: String, CodingKey {
        case from, to, timezone, targetSeconds, statistics, timesheets
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        from = try container.decode(String.self, forKey: .from)
        to = try container.decode(String.self, forKey: .to)
        timezone = try container.decodeIfPresent(String.self, forKey: .timezone)
        targetSeconds = try container.decodeIfPresent(Int.self, forKey: .targetSeconds)
        statistics = try? container.decodeIfPresent(ClockingStatistics.self, forKey: .statistics)
        timesheets = try container.decode([ClockingTimesheetResponse].self, forKey: .timesheets)
    }
}

extension ClockingStatistics {
    private enum CodingKeys: String, CodingKey {
        case onTime, lateClockIn, earlyClockOut, noClockOut, invalid, absent, total
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        onTime = try container.decodeIfPresent(Int.self, forKey: .onTime) ?? 0
        lateClockIn = try container.decodeIfPresent(Int.self, forKey: .lateClockIn) ?? 0
        earlyClockOut = try container.decodeIfPresent(Int.self, forKey: .earlyClockOut) ?? 0
        noClockOut = try container.decodeIfPresent(Int.self, forKey: .noClockOut) ?? 0
        invalid = try container.decodeIfPresent(Int.self, forKey: .invalid) ?? 0
        absent = try container.decodeIfPresent(Int.self, forKey: .absent) ?? 0
        total = try container.decodeIfPresent(Int.self, forKey: .total) ?? 0
    }
}

struct ClockingShiftResponse: Decodable, Equatable, Sendable {
    let id: Int
    let name: String
    let type: String?
    let isActive: Bool?
}

struct ClockingQrResponse: Decodable, Sendable {
    struct Machine: Decodable, Sendable {
        let id: Int
        let name: String?
    }

    struct WorkingHours: Decodable, Sendable {
        let start: String?
        let end: String?
        let name: String?
    }

    struct Record: Decodable, Sendable {
        let id: Int
        let clockedAt: String?
        let type: String?
        let isLate: Bool?
    }

    let success: Bool
    let message: String?
    let machine: Machine?
    let isVisiting: Bool?
    let workingHours: WorkingHours?
    let clocking: Record?
}

struct ClockingQrRequest: Encodable, Sendable {
    let qrCode: String
    let latitude: Double?
    let longitude: Double?
    var workScheduleId: Int?
    var requestID = UUID().uuidString.lowercased()

    private enum CodingKeys: String, CodingKey {
        case qrCode, latitude, longitude, workScheduleId
    }
}

struct ClockingAdjustmentRequestBody: Encodable, Sendable {
    let date: String
    var timesheetId: Int?
    var requestedStartAt: String?
    var requestedEndAt: String?
    let reason: String
}

struct ClockingAdjustmentResponse: Decodable, Equatable, Identifiable, Sendable {
    let id: Int
    let date: String?
    let timesheetId: Int?
    let originalStartTimeLocal: String?
    let originalEndTimeLocal: String?
    let requestedStartTimeLocal: String?
    let requestedEndTimeLocal: String?
    let reason: String?
    let status: String?
    let statusLabel: String?
    let approvalComment: String?
    var attachments: [ClockingAttachment]? = nil
}

struct ClockingAdjustmentsResponse: Decodable, Sendable {
    let adjustments: [ClockingAdjustmentResponse]
    var pagination: HrPagination? = nil
}

private struct ClockingNotesBody: Encodable, Sendable {
    let notes: String?
}

extension Endpoint {
    static let clockingStatus = Endpoint(path: "mobile/clocking")
    static let clockingShifts = Endpoint(path: "mobile/clocking/shifts")

    static func clockingTimesheets(from: String, to: String) -> Endpoint {
        Endpoint(path: "mobile/clocking/timesheets", queryItems: [URLQueryItem(name: "from", value: from), URLQueryItem(name: "to", value: to)])
    }
}

extension APIClient {
    func clockingStatus() async throws -> ClockingStatusResponse {
        try await send(.clockingStatus, as: DataEnvelope<ClockingStatusResponse>.self).value
    }

    func clockingTimesheets(from: String, to: String) async throws -> ClockingTimesheetsResponse {
        try await send(.clockingTimesheets(from: from, to: to), as: DataEnvelope<ClockingTimesheetsResponse>.self).value
    }

    func clockingShifts() async throws -> [ClockingShiftResponse] {
        try await send(.clockingShifts, as: DataEnvelope<[ClockingShiftResponse]>.self).value
    }

    func clockByQr(_ request: ClockingQrRequest) async throws -> ClockingQrResponse {
        var endpoint = Endpoint.jsonBody("mobile/clocking/qr", method: .post, request)
        endpoint.headers[WriteRequestCodes.header] = request.requestID
        return try await send(endpoint, as: ClockingQrResponse.self)
    }

    func requestClockingAdjustment(_ body: ClockingAdjustmentRequestBody, attachments: [UploadFile] = []) async throws -> ClockingAdjustmentResponse {
        if attachments.isEmpty {
            return try await send(.jsonBody("mobile/clocking/adjustments", method: .post, body), as: DataEnvelope<ClockingAdjustmentResponse>.self).value
        }
        var form = MultipartForm()
        form.add("date", body.date)
        form.add("timesheet_id", body.timesheetId.map(String.init))
        form.add("requested_start_at", body.requestedStartAt)
        form.add("requested_end_at", body.requestedEndAt)
        form.add("reason", body.reason)
        form.add(files: attachments, as: "attachments[]")
        return try await send(form.endpoint("mobile/clocking/adjustments"), as: DataEnvelope<ClockingAdjustmentResponse>.self).value
    }

    func cancelClockingAdjustment(id: Int) async throws {
        _ = try await send(Endpoint(path: "mobile/clocking/adjustments/\(id)", method: .delete))
    }

    func clockingAdjustments(page: Int = 1) async throws -> ClockingAdjustmentsResponse {
        try await send(Endpoint(path: "mobile/clocking/adjustments", queryItems: HrPaging.queryItems(page: page)), as: DataEnvelope<ClockingAdjustmentsResponse>.self).value
    }

    func updateClockingNotes(clockingID: Int, notes: String?) async throws {
        _ = try await send(.jsonBody("mobile/clocking/\(clockingID)/notes", method: .patch, ClockingNotesBody(notes: notes)))
    }
}

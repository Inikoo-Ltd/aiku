import Foundation

enum ErrorCode: String, CaseIterable, Codable, Hashable, Sendable {
    case unreachable = "AIKU-APP-001"
    case serverError = "AIKU-APP-002"
    case unavailable = "AIKU-APP-003"
    case sessionExpired = "AIKU-APP-004"
    case noAccess = "AIKU-APP-005"
    case notFound = "AIKU-APP-006"
    case updateRequired = "AIKU-APP-007"
    case cameraBlocked = "AIKU-APP-008"
    case barcodeUnknown = "AIKU-APP-009"
    case clockingQrInvalid = "AIKU-CLK-001"
    case clockingLocationNeeded = "AIKU-CLK-002"
    case clockingNoPin = "AIKU-CLK-003"
    case syncOverRequired = "AIKU-SYNC-001"
    case syncLocationEmpty = "AIKU-SYNC-002"
    case syncNotEnoughStock = "AIKU-SYNC-003"
    case syncOtherChange = "AIKU-SYNC-004"
    case syncNoteCancelled = "AIKU-SYNC-005"
    case syncDeliveryClosed = "AIKU-SYNC-006"
    case syncReturnClosed = "AIKU-SYNC-007"
    case syncWaitingCleared = "AIKU-SYNC-008"
    case syncInPickingSession = "AIKU-SYNC-009"
    case syncNotHandler = "AIKU-SYNC-010"
    case syncOverPacked = "AIKU-SYNC-011"
    case syncOverChecked = "AIKU-SYNC-012"
    case syncOverExpected = "AIKU-SYNC-013"
    case syncSettingOff = "AIKU-SYNC-014"
    case syncWrongState = "AIKU-SYNC-015"
    case syncNoRight = "AIKU-SYNC-016"
    case syncNotFound = "AIKU-SYNC-017"
    case syncInvalid = "AIKU-SYNC-018"

    private static let docsAddress = "https://aiku.io/docs/"
    private static let docsLanguages: Set<String> = ["es", "sk"]

    private static let syncReasons: [String: ErrorCode] = [
        "over_required": .syncOverRequired,
        "location_empty": .syncLocationEmpty,
        "not_enough_stock": .syncNotEnoughStock,
        "other_change": .syncOtherChange,
        "note_cancelled": .syncNoteCancelled,
        "delivery_closed": .syncDeliveryClosed,
        "return_closed": .syncReturnClosed,
        "waiting_cleared": .syncWaitingCleared,
        "in_picking_session": .syncInPickingSession,
        "not_handler": .syncNotHandler,
        "over_packed": .syncOverPacked,
        "over_checked": .syncOverChecked,
        "over_expected": .syncOverExpected,
        "setting_off": .syncSettingOff,
        "wrong_state": .syncWrongState,
        "no_right": .syncNoRight,
        "not_found": .syncNotFound,
        "invalid": .syncInvalid,
    ]

    init?(serverStatus: Int) {
        switch serverStatus {
        case 401: self = .sessionExpired
        case 403: self = .noAccess
        case 404: self = .notFound
        case 502, 503, 504: self = .unavailable
        case 500...: self = .serverError
        default: return nil
        }
    }

    init?(_ error: Error) {
        if error is DecodingError {
            self = .serverError
            return
        }
        guard let apiError = error as? APIError else { return nil }
        switch apiError {
        case .offline: self = .unreachable
        case .unauthorized: self = .sessionExpired
        case .invalidResponse, .unexpectedBody: self = .serverError
        case .http(let statusCode): self.init(serverStatus: statusCode)
        case .rejected(_, let statusCode):
            guard let statusCode else { return nil }
            self.init(serverStatus: statusCode)
        case .validation, .tooManyAttempts: return nil
        }
    }

    static func forSyncReason(_ reason: String?) -> ErrorCode? {
        reason.flatMap { syncReasons[$0] }
    }

    var isServerSide: Bool { self == .serverError || self == .unavailable }

    func docsURL(language: String) -> URL? {
        let suffix = Self.docsLanguages.contains(language) ? "-\(language)" : ""
        return URL(string: Self.docsAddress + rawValue.lowercased() + suffix)
    }
}

struct LoadProblem: Hashable, Sendable {
    let message: String
    let code: ErrorCode?

    init(_ message: String, code: ErrorCode? = nil) {
        self.message = message
        self.code = code
    }

    init(_ error: Error, _ message: String) {
        self.init(message, code: ErrorCode(error))
    }
}

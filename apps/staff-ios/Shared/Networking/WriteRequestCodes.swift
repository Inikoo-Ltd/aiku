import CryptoKit
import Foundation

/// One code per action: the same write sent again after a lost answer carries the code of the first try,
/// so aiku does it once and gives the first answer again.
final class WriteRequestCodes: @unchecked Sendable {
    static let header = "X-Aiku-Request-Id"
    static let keptFor: TimeInterval = 600

    private struct Unanswered {
        let code: String
        let record: String
        let firstSentAt: Date
    }

    private let lock = NSLock()
    private let clock: @Sendable () -> Date
    private var unanswered: [String: Unanswered] = [:]

    init(clock: @escaping @Sendable () -> Date = { .now }) {
        self.clock = clock
    }

    /// `user` keeps the codes of one sign-in away from the next person on the same phone.
    func code(for endpoint: Endpoint, user: String? = nil) -> String {
        let action = Self.fingerprint(endpoint, user: user)
        return lock.withLock {
            let oldest = clock().addingTimeInterval(-Self.keptFor)
            unanswered = unanswered.filter { $0.value.firstSentAt > oldest }
            if let known = unanswered[action] { return known.code }
            let code = UUID().uuidString.lowercased()
            unanswered[action] = Unanswered(code: code, record: Self.record(endpoint), firstSentAt: clock())
            return code
        }
    }

    /// An answer also ends the unanswered writes on the same record, so doing one of them again later is a new action.
    /// An undo ends all of them: its path does not say which write it took back.
    func answered(_ endpoint: Endpoint, statusCode: Int, user: String? = nil) {
        guard Self.isFinal(statusCode) else { return }
        let action = Self.fingerprint(endpoint, user: user)
        let record = Self.record(endpoint)
        let isUndo = endpoint.method == .delete || endpoint.path.contains("undo")
        lock.withLock {
            if isUndo {
                unanswered = [:]
                return
            }
            unanswered = unanswered.filter { $0.key != action && $0.value.record != record }
        }
    }

    static func isFinal(_ statusCode: Int) -> Bool {
        statusCode < 500 && ![408, 409, 423, 425, 429].contains(statusCode)
    }

    private static func isScan(_ endpoint: Endpoint) -> Bool {
        endpoint.path.split(separator: "/").last?.hasPrefix("scan") == true
    }

    private static func record(_ endpoint: Endpoint) -> String {
        endpoint.path.split(separator: "/").dropLast().joined(separator: "/")
    }

    private static func fingerprint(_ endpoint: Endpoint, user: String?) -> String {
        var hash = SHA256()
        hash.update(data: Data("\(user ?? "")\n".utf8))
        hash.update(data: Data("\(endpoint.method.rawValue) \(endpoint.path) \(endpoint.queryItems)\n".utf8))
        hash.update(data: comparableBody(endpoint))
        return hash.finalize().map { String(format: "%02x", $0) }.joined()
    }

    /// A second tap makes a new `client_request_id`, so it is left out: it is still the same action.
    /// A scan keeps it, because scanning the same barcode again is one more unit.
    private static func comparableBody(_ endpoint: Endpoint) -> Data {
        guard var body = endpoint.body else { return Data() }
        if var fields = (try? JSONSerialization.jsonObject(with: body)) as? [String: Any] {
            if !isScan(endpoint) { fields["client_request_id"] = nil }
            return (try? JSONSerialization.data(withJSONObject: fields, options: .sortedKeys)) ?? body
        }
        guard let boundary = endpoint.contentType?.components(separatedBy: "boundary=").last, endpoint.contentType?.contains("boundary=") == true else { return body }
        let marker = Data(boundary.utf8)
        while let range = body.range(of: marker, options: .backwards) {
            body.removeSubrange(range)
        }
        return body
    }
}

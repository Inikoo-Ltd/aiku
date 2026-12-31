import CryptoKit
import Foundation

/// One code per action: the same write sent again after a lost answer carries the code of the first try,
/// so aiku does it once and gives the first answer again. The codes outlive a restart of the app.
final class WriteRequestCodes: @unchecked Sendable {
    static let header = "X-Aiku-Request-Id"
    /// aiku keeps its answers for six hours.
    static let keptFor: TimeInterval = 6 * 60 * 60 - 300
    static let storageKey = "io.aiku.unanswered-writes"

    private struct Unanswered: Codable {
        let code: String
        let path: String
        let firstSentAt: Date
        var lostAt: Date?
        var clientRequestIDs: Set<String>
    }

    private struct Reading {
        let digest: String
        let since: Date
    }

    private let lock = NSLock()
    private let clock: @Sendable () -> Date
    private let storage: UserDefaults?
    private var unanswered: [String: Unanswered]
    private var lastReadings: [String: Reading] = [:]

    init(storage: UserDefaults? = nil, clock: @escaping @Sendable () -> Date = { .now }) {
        self.storage = storage
        self.clock = clock
        let saved = storage?.data(forKey: Self.storageKey).flatMap { try? JSONDecoder().decode([String: Unanswered].self, from: $0) } ?? [:]
        unanswered = saved.mapValues { write in
            var restored = write
            restored.lostAt = write.lostAt ?? write.firstSentAt
            return restored
        }
    }

    func now() -> Date { clock() }

    /// `user` keeps the codes of one sign-in away from the next person on the same phone.
    func code(for endpoint: Endpoint, user: String? = nil) -> String {
        let action = Self.fingerprint(endpoint, user: user)
        let clientRequestID = Self.clientRequestID(endpoint)
        return lock.withLock {
            let oldest = clock().addingTimeInterval(-Self.keptFor)
            unanswered = unanswered.filter { $0.value.firstSentAt > oldest }
            var write = unanswered[action] ?? Unanswered(code: UUID().uuidString.lowercased(), path: endpoint.path, firstSentAt: clock(), lostAt: nil, clientRequestIDs: [])
            write.lostAt = nil
            if let clientRequestID { write.clientRequestIDs.insert(clientRequestID) }
            unanswered[action] = write
            save()
            return write.code
        }
    }

    func lost(_ endpoint: Endpoint, user: String? = nil) {
        let action = Self.fingerprint(endpoint, user: user)
        lock.withLock {
            guard unanswered[action] != nil else { return }
            unanswered[action]?.lostAt = clock()
            save()
        }
    }

    /// An answer also ends the lost writes on the same record, so doing one of them again later is a new action.
    /// An undo ends those of the whole area: its path does not say which write it took back.
    func answered(_ endpoint: Endpoint, statusCode: Int, user: String? = nil, sentAt: Date? = nil) {
        guard Self.isFinal(statusCode) else {
            lost(endpoint, user: user)
            return
        }
        let action = Self.fingerprint(endpoint, user: user)
        let answeredPath = WritePath(endpoint.path)
        let isUndo = endpoint.method == .delete || endpoint.path.contains("undo")
        let isDone = (200..<300).contains(statusCode)
        forget { key, write in
            if key == action { return true }
            guard isDone else { return false }
            let path = WritePath(write.path)
            if isUndo, answeredPath.root != endpoint.path { return path.area == answeredPath.area }
            guard let lostAt = write.lostAt, lostAt <= (sentAt ?? self.clock()) else { return false }
            if let root = answeredPath.root { return root == path.root }
            return endpoint.method != .post && write.path == endpoint.path
        }
    }

    /// Fresh data shows the person whether a lost write was saved, so the same write after it is a new action.
    /// Data that is the same as before the write says it has not arrived, and its code is kept.
    func read(_ endpoint: Endpoint, body: Data, sentAt: Date) {
        let reading = "\(endpoint.path) \(endpoint.queryItems)"
        let digest = SHA256.hash(data: body).map { String(format: "%02x", $0) }.joined()
        let since = lock.withLock { () -> Date in
            if let last = lastReadings[reading], last.digest == digest || last.since > sentAt { return last.since }
            lastReadings[reading] = Reading(digest: digest, since: sentAt)
            return sentAt
        }
        let readPath = WritePath(endpoint.path)
        var text: String?
        forget { _, write in
            guard let lostAt = write.lostAt, lostAt <= sentAt, since > write.firstSentAt else { return false }
            if write.path == endpoint.path { return true }
            let path = WritePath(write.path)
            if path.root == nil { return path.area == readPath.area && write.path.hasPrefix(endpoint.path + "/") }
            guard readPath.root == endpoint.path, let root = path.root else { return false }
            if root == endpoint.path { return true }
            guard path.area == readPath.area, let id = root.split(separator: "/").last else { return false }
            let shown = text ?? String(decoding: body, as: UTF8.self)
            text = shown
            return shown.range(of: ":\\s*\"?\(id)\"?\\s*[,}\\]]", options: .regularExpression) != nil
        }
    }

    /// The offline queue sends this write from now on, under its own id.
    func handedOver(clientRequestID: String) {
        forget { _, write in write.clientRequestIDs.contains(clientRequestID) }
    }

    static func isFinal(_ statusCode: Int) -> Bool {
        statusCode < 500 && ![408, 409, 423, 425, 429].contains(statusCode)
    }

    private func forget(_ isDone: (String, Unanswered) -> Bool) {
        lock.withLock {
            let kept = unanswered.filter { !isDone($0.key, $0.value) }
            guard kept.count != unanswered.count else { return }
            unanswered = kept
            save()
        }
    }

    private func save() {
        guard let storage else { return }
        if unanswered.isEmpty {
            storage.removeObject(forKey: Self.storageKey)
        } else if let data = try? JSONEncoder().encode(unanswered) {
            storage.set(data, forKey: Self.storageKey)
        }
    }

    private static func isScan(_ endpoint: Endpoint) -> Bool {
        endpoint.path.split(separator: "/").last?.hasPrefix("scan") == true
    }

    private static func clientRequestID(_ endpoint: Endpoint) -> String? {
        guard let body = endpoint.body, let fields = (try? JSONSerialization.jsonObject(with: body)) as? [String: Any] else { return nil }
        return fields["client_request_id"] as? String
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

/// `mobile/warehouses/4/stock-deliveries/9/items/7/place` is in the area `stock-deliveries`, its root is the path up to
/// `stock-deliveries/9`. A path without an id of its own has no root.
struct WritePath {
    let area: String
    let root: String?

    private static let areas = [
        "locations": "stock", "location-org-stocks": "stock", "org-stocks": "stock",
        "delivery-notes": "goods-out", "picking-sessions": "goods-out",
        "pallets": "fulfilment", "pallet-deliveries": "fulfilment", "pallet-returns": "fulfilment",
        "stored-items": "fulfilment", "stored-item-audits": "fulfilment",
    ]

    init(_ path: String) {
        let parts = path.split(separator: "/").map(String.init)
        var start = parts.first == "mobile" ? 1 : 0
        if parts.count > start + 2, parts[start] == "warehouses" { start += 2 }
        let own = parts.dropFirst(start)
        let name = own.first ?? ""
        if name == "clocking", let section = own.dropFirst().first, !Self.isID(section) {
            area = "clocking/\(section)"
        } else {
            area = Self.areas[name] ?? name
        }
        if let id = own.firstIndex(where: Self.isID) {
            root = parts[...id].joined(separator: "/")
        } else {
            root = nil
        }
    }

    private static func isID(_ part: String) -> Bool {
        part.allSatisfy(\.isNumber) || (part.count >= 26 && part.contains(where: \.isNumber))
    }
}

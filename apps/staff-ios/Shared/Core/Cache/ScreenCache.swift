import Foundation

enum ScreenCacheKey {
    static let clocking = "clocking"
    static let inbox = "inbox"
    static let workBadgesPrefix = "work_badges."
    static let myWorkPrefix = "my_work."
    static let warehouseDashboardPrefix = "warehouse_dashboard."
    static let warehousePrefixes = [workBadgesPrefix, myWorkPrefix, warehouseDashboardPrefix]

    static func workBadges(warehouseID: Int) -> String {
        workBadgesPrefix + String(warehouseID)
    }

    static func myWork(warehouseID: Int) -> String {
        myWorkPrefix + String(warehouseID)
    }

    static func warehouseDashboard(warehouseID: Int) -> String {
        warehouseDashboardPrefix + String(warehouseID)
    }

    static func isWarehouseWork(_ key: String) -> Bool {
        warehousePrefixes.contains { key.hasPrefix($0) }
    }

    static func answerKey(for route: [String], query: [URLQueryItem]) -> String? {
        if route.count == 3, route[0] == "warehouses", let warehouseID = Int(route[1]) {
            switch route[2] {
            case "my-work": return myWork(warehouseID: warehouseID)
            case "dashboard": return warehouseDashboard(warehouseID: warehouseID)
            default: return nil
            }
        }
        if route == ["inbox"] {
            let page = query.first { $0.name == "page" }?.value ?? "1"
            return page == "1" ? inbox : nil
        }
        return nil
    }

    static func isReadable(_ body: Data, key: String) -> Bool {
        if key.hasPrefix(myWorkPrefix) { return ScreenAnswer.decode(MobileMyWorkPage.self, from: body) != nil }
        if key.hasPrefix(warehouseDashboardPrefix) { return ScreenAnswer.decode(DataEnvelope<MobileWarehouseDashboard>.self, from: body) != nil }
        if key == inbox { return ScreenAnswer.decode(MobileInboxPage.self, from: body) != nil }
        return false
    }
}

enum ScreenAnswer {
    static func decode<Value: Decodable>(_ type: Value.Type, from body: Data) -> Value? {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try? decoder.decode(type, from: body)
    }
}

enum SavedInboxEdit {
    static func markedRead(_ body: Data, id: String, readAt: String) -> Data? {
        guard var list = object(body), var rows = list["data"] as? [Any],
              let index = rows.firstIndex(where: { notificationID($0) == id }),
              var row = rows[index] as? [String: Any] else { return nil }
        let wasUnread = isUnread(row)
        row["read_at"] = readAt
        rows[index] = row
        list["data"] = rows
        if wasUnread, let unread = list["unread"] as? Int {
            list["unread"] = max(unread - 1, 0)
        }
        return try? JSONSerialization.data(withJSONObject: list)
    }

    static func allMarkedRead(_ body: Data, readAt: String, unread: Int) -> Data? {
        guard var list = object(body), let rows = list["data"] as? [Any] else { return nil }
        list["data"] = rows.map { element -> Any in
            guard var row = element as? [String: Any], isUnread(row) else { return element }
            row["read_at"] = readAt
            return row
        }
        list["unread"] = unread
        return try? JSONSerialization.data(withJSONObject: list)
    }

    private static func object(_ body: Data) -> [String: Any]? {
        (try? JSONSerialization.jsonObject(with: body)) as? [String: Any]
    }

    private static func notificationID(_ element: Any) -> String? {
        guard let row = element as? [String: Any] else { return nil }
        let id = (row["id"] as? String) ?? (row["id"] as? Int).map(String.init)
        return id?.trimmingCharacters(in: .whitespacesAndNewlines)
    }

    private static func isUnread(_ row: [String: Any]) -> Bool {
        ((row["read_at"] as? String)?.trimmingCharacters(in: .whitespacesAndNewlines) ?? "").isEmpty
    }
}

enum ScreenCacheDrop: Equatable {
    case nothing
    case clocking
    case inbox
    case warehouseWork

    static let unaffectedRoutes: Set<String> = ["profile", "password", "push-token", "chat", "verba", "login", "logout", "app-version", "permissions", "broadcasting"]

    static func after(writeTo route: [String]) -> ScreenCacheDrop {
        guard let first = route.first else { return .nothing }
        if first == "clocking" { return .clocking }
        if first == "inbox" { return .inbox }
        return unaffectedRoutes.contains(first) ? .nothing : .warehouseWork
    }
}

final class ScreenCache: @unchecked Sendable {
    static let shared = ScreenCache(fileURL: URL.applicationSupportDirectory.appending(path: "ScreenCache/screens.json"))
    static let keptUnopenedFor: TimeInterval = 7 * 86_400

    private struct Entry: Codable {
        var data: Data
        var savedAt: Date
        var openedAt: Date
    }

    private struct Snapshot: Codable {
        var userID: Int
        var entries: [String: Entry]
    }

    private let fileURL: URL
    private let now: @Sendable () -> Date
    private let lock = NSLock()
    private var snapshot: Snapshot?
    private var sweptAt: Date?
    static let sweepEvery: TimeInterval = 86_400

    init(fileURL: URL, now: @escaping @Sendable () -> Date = { .now }) {
        self.fileURL = fileURL
        self.now = now
    }

    private func sweepIfDue() {
        let today = now()
        if let sweptAt, today.timeIntervalSince(sweptAt) < Self.sweepEvery { return }
        sweptAt = today
        guard var current = snapshot else { return }
        let cutoff = today.addingTimeInterval(-Self.keptUnopenedFor)
        let stale = current.entries.filter { $0.value.openedAt < cutoff }.map(\.key)
        guard !stale.isEmpty else { return }
        for key in stale {
            current.entries[key] = nil
        }
        snapshot = current
        persist()
    }

    func signedIn(userID: Int) {
        lock.withLock {
            let stored = snapshot ?? storedSnapshot()
            let cutoff = now().addingTimeInterval(-Self.keptUnopenedFor)
            let kept = stored?.userID == userID ? (stored?.entries ?? [:]).filter { $0.value.openedAt >= cutoff } : [:]
            snapshot = Snapshot(userID: userID, entries: kept)
            sweptAt = now()
            persist()
        }
    }

    func read<Value: Decodable>(_ type: Value.Type, key: String) -> (value: Value, savedAt: Date)? {
        lock.withLock {
            guard var current = snapshot, var entry = current.entries[key] else { return nil }
            guard let value = try? JSONDecoder().decode(type, from: entry.data) else {
                current.entries[key] = nil
                snapshot = current
                persist()
                return nil
            }
            entry.openedAt = now()
            current.entries[key] = entry
            snapshot = current
            persist()
            return (value, entry.savedAt)
        }
    }

    func save<Value: Encodable>(_ value: Value, key: String) {
        lock.withLock {
            sweepIfDue()
            guard var current = snapshot, let data = try? JSONEncoder().encode(value) else { return }
            let savedAt = now()
            current.entries[key] = Entry(data: data, savedAt: savedAt, openedAt: savedAt)
            snapshot = current
            persist()
        }
    }

    func saveAnswer(_ body: Data, key: String) {
        lock.withLock {
            sweepIfDue()
            guard var current = snapshot else { return }
            let savedAt = now()
            current.entries[key] = Entry(data: body, savedAt: savedAt, openedAt: savedAt)
            snapshot = current
            persist()
        }
    }

    func readAnswer<Value: Decodable>(_ type: Value.Type, key: String) -> (value: Value, savedAt: Date)? {
        lock.withLock {
            sweepIfDue()
            guard var current = snapshot, var entry = current.entries[key] else { return nil }
            guard let value = ScreenAnswer.decode(type, from: entry.data) else {
                current.entries[key] = nil
                snapshot = current
                persist()
                return nil
            }
            entry.openedAt = now()
            current.entries[key] = entry
            snapshot = current
            persist()
            return (value, entry.savedAt)
        }
    }

    func record(answerTo route: [String], query: [URLQueryItem], statusCode: Int, body: Data) {
        guard let key = ScreenCacheKey.answerKey(for: route, query: query) else { return }
        switch statusCode {
        case 200:
            if ScreenCacheKey.isReadable(body, key: key) {
                saveAnswer(body, key: key)
            } else {
                remove(key)
            }
        case 403, 404:
            remove(key)
        default:
            return
        }
    }

    func remove(_ key: String) {
        removeAll { $0 == key }
    }

    func keepWarehouses(_ warehouseIDs: Set<Int>) {
        let kept = Set(warehouseIDs.flatMap { id in ScreenCacheKey.warehousePrefixes.map { $0 + String(id) } })
        removeAll { ScreenCacheKey.isWarehouseWork($0) && !kept.contains($0) }
    }

    func forget(afterWriteTo route: [String], answer: Data = Data()) {
        switch ScreenCacheDrop.after(writeTo: route) {
        case .nothing:
            return
        case .clocking:
            remove(ScreenCacheKey.clocking)
        case .inbox:
            recordInboxWrite(route: route, answer: answer)
            removeAll { $0.hasPrefix(ScreenCacheKey.workBadgesPrefix) }
        case .warehouseWork:
            removeAll(where: ScreenCacheKey.isWarehouseWork)
        }
    }

    private func recordInboxWrite(route: [String], answer: Data) {
        let readAt = ISO8601DateFormatter().string(from: now())
        if route == ["inbox", "read-all"] {
            let unread = ScreenAnswer.decode(DataEnvelope<MobileInboxUnread>.self, from: answer)?.value.unread
            editAnswer(key: ScreenCacheKey.inbox) { body in unread.flatMap { SavedInboxEdit.allMarkedRead(body, readAt: readAt, unread: $0) } }
        } else if route.count == 3, route[2] == "read" {
            let read = ScreenAnswer.decode(DataEnvelope<MobileInboxNotification>.self, from: answer)?.value.readAt
            editAnswer(key: ScreenCacheKey.inbox) { body in SavedInboxEdit.markedRead(body, id: route[1], readAt: read ?? readAt) }
        } else {
            remove(ScreenCacheKey.inbox)
        }
    }

    private func editAnswer(key: String, change: (Data) -> Data?) {
        lock.withLock {
            guard var current = snapshot, var entry = current.entries[key] else { return }
            if let changed = change(entry.data) {
                entry.data = changed
                current.entries[key] = entry
            } else {
                current.entries[key] = nil
            }
            snapshot = current
            persist()
        }
    }

    func clear() {
        lock.withLock {
            snapshot = nil
            try? FileManager.default.removeItem(at: fileURL)
        }
    }

    private func removeAll(where shouldRemove: (String) -> Bool) {
        lock.withLock {
            guard var current = snapshot else { return }
            let removed = current.entries.keys.filter(shouldRemove)
            guard !removed.isEmpty else { return }
            removed.forEach { current.entries[$0] = nil }
            snapshot = current
            persist()
        }
    }

    private func storedSnapshot() -> Snapshot? {
        guard let data = try? Data(contentsOf: fileURL) else { return nil }
        return try? JSONDecoder().decode(Snapshot.self, from: data)
    }

    private func persist() {
        guard let snapshot, let data = try? JSONEncoder().encode(snapshot) else { return }
        try? FileManager.default.createDirectory(at: fileURL.deletingLastPathComponent(), withIntermediateDirectories: true)
        try? data.write(to: fileURL, options: [.atomic, .completeFileProtectionUntilFirstUserAuthentication])
        var excludedFromBackup = URLResourceValues()
        excludedFromBackup.isExcludedFromBackup = true
        var fileURL = fileURL
        try? fileURL.setResourceValues(excludedFromBackup)
    }
}

enum LastUpdatedText {
    static func label(for updatedAt: Date, now: Date = .now, timeZone: TimeZone = .current, locale: Locale = L10n.formatLocale) -> String {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = timeZone
        let formatter = DateFormatter()
        formatter.locale = locale
        formatter.timeZone = timeZone
        formatter.dateFormat = L10n.datePattern(calendar.isDate(updatedAt, inSameDayAs: now) ? "HH:mm" : "d MMM HH:mm", locale: locale)
        return L10n.formatInSavedLanguage("Last updated %@", formatter.string(from: updatedAt))
    }
}

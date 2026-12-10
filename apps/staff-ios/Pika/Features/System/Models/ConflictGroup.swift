import Foundation

struct ConflictGroup: Identifiable, Hashable, Sendable {
    let record: OfflineRecordKey?
    let lines: [OfflineOperationEntry]

    var id: String {
        record.map { "\($0.type.rawValue)-\($0.id)" } ?? "line-\(lines.first?.key ?? 0)"
    }

    var sharedRecord: OfflineRecordKey? { lines.count > 1 ? record : nil }

    var bulkResolutions: [OfflineResolution] {
        guard lines.count > 1 else { return [] }
        let shared = lines.map { Set($0.allowedResolutions) }.reduce(Set(OfflineResolution.allCases)) { $0.intersection($1) }
        return OfflineResolution.allCases.filter(shared.contains)
    }

    static func grouping(_ operations: [OfflineOperationEntry]) -> [ConflictGroup] {
        var order: [OfflineRecordKey?] = []
        var alone: [OfflineOperationEntry] = []
        var byRecord: [OfflineRecordKey: [OfflineOperationEntry]] = [:]
        for operation in operations {
            guard let record = operation.record?.key else {
                order.append(nil)
                alone.append(operation)
                continue
            }
            if byRecord[record] == nil { order.append(record) }
            byRecord[record, default: []].append(operation)
        }
        var lonely = alone.makeIterator()
        return order.compactMap { record in
            if let record { return ConflictGroup(record: record, lines: byRecord[record] ?? []) }
            return lonely.next().map { ConflictGroup(record: nil, lines: [$0]) }
        }
    }
}

struct ConflictLineResult: Identifiable, Hashable, Sendable {
    let line: OfflineOperationEntry
    let outcome: OfflineOperationEntry?
    let failure: String?

    var id: Int { line.key ?? 0 }
    var isResolved: Bool { outcome != nil }
}

enum ConflictRecordOutcome: Equatable, Sendable {
    case finished([ConflictLineResult])
    case sessionExpired
}

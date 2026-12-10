import Foundation
import Observation

struct SupportReference: Hashable, Sendable {
    let reference: String
    let at: Date

    private struct Body: Decodable {
        let reference: String?
    }

    static func read(statusCode: Int, data: Data) -> String? {
        guard statusCode >= 500, let body = try? JSONDecoder().decode(Body.self, from: data) else { return nil }
        let reference = body.reference?.trimmingCharacters(in: .whitespacesAndNewlines) ?? ""
        return reference.isEmpty ? nil : reference
    }
}

@MainActor
@Observable
final class SupportReferences {
    nonisolated static let shared = SupportReferences()

    private static let recentSeconds: TimeInterval = 10 * 60

    private var latest: SupportReference?

    nonisolated init() {}

    nonisolated func observe(statusCode: Int, data: Data, at date: Date = .now) {
        guard let reference = SupportReference.read(statusCode: statusCode, data: data) else { return }
        Task { @MainActor in
            record(SupportReference(reference: reference, at: date))
        }
    }

    func record(_ reference: SupportReference) {
        latest = reference
    }

    func recent(now: Date = .now) -> String? {
        guard let latest, (0...Self.recentSeconds).contains(now.timeIntervalSince(latest.at)) else { return nil }
        return latest.reference
    }

    func clear() {
        latest = nil
    }
}

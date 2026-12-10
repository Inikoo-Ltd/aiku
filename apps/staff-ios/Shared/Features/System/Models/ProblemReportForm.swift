import Foundation
import Observation

struct ProblemReportContext: Hashable, Identifiable, Sendable {
    var category: ProblemCategory = .other
    var errorCode: ErrorCode?
    var lastScan: String?

    var id: Self { self }
}

@MainActor
@Observable
final class ProblemReportForm {
    let context: ProblemReportContext
    let screen: String?
    let supportReference: String?
    var category: ProblemCategory
    var details = "" {
        didSet { problem = nil }
    }
    var images: [UploadFile] = []
    private(set) var isSending = false
    private(set) var problem: String?

    init(context: ProblemReportContext, screen: String?, supportReference: String?) {
        self.context = context
        self.screen = screen
        self.supportReference = context.errorCode?.isServerSide == true ? supportReference : nil
        category = context.category
    }

    var addedText: String? {
        let parts = [context.errorCode?.rawValue, supportReference].compactMap { $0 }
        return parts.isEmpty ? nil : parts.joined(separator: " · ")
    }

    func send(warehouseID: Int?, using report: (ProblemReport) async throws -> SentProblemReport) async -> String? {
        guard !isSending else { return nil }
        let written = details.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !written.isEmpty else {
            problem = "Tell us what happened."
            return nil
        }
        isSending = true
        problem = nil
        defer { isSending = false }
        do {
            return try await report(ProblemReport(
                category: category,
                details: written,
                screen: screen,
                errorCode: context.errorCode,
                supportReference: supportReference,
                lastScan: context.lastScan,
                warehouseID: warehouseID,
                images: images
            )).reference
        } catch where error.isCancellation {
            return nil
        } catch {
            problem = Self.message(for: error)
            return nil
        }
    }

    private static func message(for error: Error) -> String {
        switch error as? APIError {
        case .offline: "No connection. Your report is still here; send it again when you are back online."
        case .unauthorized: "You are signed out. Sign in again to send the report."
        case .tooManyAttempts: "You sent several reports in a short time. Try again in a few minutes."
        case .validation(let message, _, _): message
        default: "The report could not be sent. Try again in a moment."
        }
    }
}

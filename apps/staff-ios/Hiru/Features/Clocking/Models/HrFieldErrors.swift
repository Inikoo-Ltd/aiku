import Foundation

struct HrFieldErrors: Hashable, Sendable {
    static let refusedFallback = "Aiku did not accept this request."

    let message: String
    let fields: [String: String]

    init(message: String, fields: [String: String] = [:]) {
        self.message = message
        self.fields = fields
    }

    init(_ error: Error) {
        if let form = error as? FormValidationError {
            self.init(message: form.message, fields: form.fields)
        } else if case .validation(let message, _, let fields) = error as? APIError {
            self.init(message: message, fields: fields.compactMapValues { $0.first { !$0.isEmpty } })
        } else {
            self.init(message: error.localizedDescription)
        }
    }

    static func isRefusal(_ error: Error) -> Bool {
        if error is FormValidationError { return true }
        if case .validation = error as? APIError { return true }
        return false
    }

    func field(_ names: String...) -> String? {
        fields.sorted { $0.key < $1.key }.first { key, _ in names.contains { Self.matches(key, field: $0) } }?.value
    }

    func alertMessage(shownFields: [String]) -> String? {
        let unshown = fields.filter { key, _ in !shownFields.contains { Self.matches(key, field: $0) } }
        if !unshown.isEmpty {
            return unshown.sorted { $0.key < $1.key }.map(\.value).joined(separator: "\n")
        }
        if fields.isEmpty {
            return message.isEmpty ? Self.refusedFallback : message
        }
        return nil
    }

    private static func matches(_ key: String, field: String) -> Bool {
        key == field || key.hasPrefix("\(field).")
    }
}

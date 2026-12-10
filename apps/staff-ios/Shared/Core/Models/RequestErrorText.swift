import Foundation

@MainActor
enum RequestErrorText {
    static func message(_ error: Error, offline: String = "This needs internet. Check Wi-Fi and try again.") -> String {
        if let apiError = error as? APIError {
            switch apiError {
            case .offline: return L10n.text(offline)
            case .unauthorized: return L10n.text("Your session has ended. Sign in again.")
            default: return apiError.errorDescription ?? L10n.text("Something went wrong.")
            }
        }
        return error.localizedDescription
    }
}

import Foundation

struct HelpPage: Identifiable, Sendable {
    let url: URL
    var id: URL { url }

    static func failsToLoad(after error: Error) -> Bool {
        let error = error as NSError
        return !(error.domain == NSURLErrorDomain && error.code == NSURLErrorCancelled)
    }
}

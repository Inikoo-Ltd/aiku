import Foundation
import Observation
import UIKit

@MainActor
@Observable
final class AppLinkInbox {
    static let shared = AppLinkInbox()

    private(set) var pending: AppLink?

    @discardableResult
    func receive(_ url: URL, in app: AikuStaffApp, isDebug: Bool = AikuStaffApp.isDebugBuild) -> Bool {
        guard let link = AppLinks.link(from: url, openedIn: app, isDebug: isDebug) else { return false }
        pending = link
        return true
    }

    func take() -> AppLink? {
        let link = pending
        pending = nil
        return link
    }
}

@MainActor
enum AppLinkOpener {
    static func open(_ link: AppLink, webFallback: URL? = nil) async {
        if let appURL = AppLinks.url(for: link, isDebug: AikuStaffApp.isDebugBuild), UIApplication.shared.canOpenURL(appURL) {
            if await UIApplication.shared.open(appURL) {
                return
            }
        }
        guard let webURL = webFallback ?? AppLinks.webURL(for: link, apiBaseURL: AppConfiguration.current.apiBaseURL) else { return }
        _ = await UIApplication.shared.open(webURL)
    }
}

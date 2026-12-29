import Foundation
import Sentry

enum CrashReporting {
    static var environment: String {
        #if DEBUG
        "debug"
        #else
        "release"
        #endif
    }

    static var isRunningTests: Bool {
        ProcessInfo.processInfo.environment["XCTestConfigurationFilePath"] != nil
    }

    static func start(configuration: AppConfiguration = .current) {
        guard let dsn = configuration.sentryDSN, !isRunningTests else { return }
        SentrySDK.start { options in
            options.dsn = dsn
            options.environment = environment
            options.sendDefaultPii = false
            options.attachScreenshot = false
            options.attachViewHierarchy = false
            options.beforeSend = { event in
                event.request?.headers = withoutSecrets(event.request?.headers)
                return event
            }
        }
    }

    static func withoutSecrets(_ headers: [String: String]?) -> [String: String]? {
        headers?.filter { $0.key.caseInsensitiveCompare("X-Notes-Proof") != .orderedSame }
    }

    static func identify(userID: Int?) {
        guard SentrySDK.isEnabled else { return }
        SentrySDK.setUser(userID.map { User(userId: String($0)) })
    }
}

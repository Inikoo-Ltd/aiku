import Foundation

enum AikuStaffApp: String, CaseIterable, Sendable {
    case pika
    case hiru
    case verba

    static let bundlePrefix = "io.aiku."
    static let debugSuffix = ".dev"
    static let isDebugBuild = AikuStaffApp.isDebug(bundleIdentifier: Bundle.main.bundleIdentifier)
    static let current = AikuStaffApp.of(bundleIdentifier: Bundle.main.bundleIdentifier)

    static func of(bundleIdentifier: String?) -> AikuStaffApp? {
        allCases.first { bundleIdentifier == $0.scheme(isDebug: false) || bundleIdentifier == $0.scheme(isDebug: true) }
    }

    static func isDebug(bundleIdentifier: String?) -> Bool {
        bundleIdentifier?.hasSuffix(debugSuffix) == true
    }

    func scheme(isDebug: Bool) -> String {
        Self.bundlePrefix + rawValue + (isDebug ? Self.debugSuffix : "")
    }
}

enum AppLink: Equatable, Sendable {
    case conversation(ulid: String)
    case record(MobileInboxTarget)

    var app: AikuStaffApp {
        switch self {
        case .conversation: .verba
        case .record: .pika
        }
    }
}

enum ConversationLinkStep: Equatable, Sendable {
    case open(chatID: String)
    case refresh
    case notFound

    static func next(chatID: String?, hasRefreshed: Bool) -> ConversationLinkStep {
        if let chatID {
            return .open(chatID: chatID)
        }
        return hasRefreshed ? .notFound : .refresh
    }
}

enum AppLinks {
    static let conversationHost = "conversation"
    static let recordHost = "record"
    static let referenceParameter = "reference"
    static let warehouseParameter = "warehouse"

    static func url(for link: AppLink, isDebug: Bool) -> URL? {
        var parts = URLComponents()
        parts.scheme = link.app.scheme(isDebug: isDebug)
        switch link {
        case .conversation(let ulid):
            guard isConversationID(ulid) else { return nil }
            parts.host = conversationHost
            parts.path = "/\(ulid)"
        case .record(let target):
            guard target.id > 0 else { return nil }
            parts.host = recordHost
            parts.path = "/\(target.kind.rawValue)/\(target.id)"
            var query: [URLQueryItem] = []
            if !target.reference.isEmpty {
                query.append(URLQueryItem(name: referenceParameter, value: target.reference))
            }
            if let warehouseID = target.warehouseID {
                query.append(URLQueryItem(name: warehouseParameter, value: String(warehouseID)))
            }
            parts.queryItems = query.isEmpty ? nil : query
        }
        return parts.url
    }

    static func link(from url: URL, openedIn app: AikuStaffApp, isDebug: Bool) -> AppLink? {
        guard url.scheme?.lowercased() == app.scheme(isDebug: isDebug),
              let parts = URLComponents(url: url, resolvingAgainstBaseURL: false)
        else { return nil }
        let host = parts.host?.lowercased() ?? ""
        let segments = parts.path.split(separator: "/").map(String.init)
        if app == .verba, host == conversationHost {
            guard segments.count == 1, isConversationID(segments[0]) else { return nil }
            return .conversation(ulid: segments[0])
        }
        if app == .pika, host == recordHost {
            guard segments.count == 2, let kind = MobileMyWorkKind(rawValue: segments[0]), let id = Int(segments[1]), id > 0 else { return nil }
            let query = parts.queryItems ?? []
            let reference = query.first { $0.name == referenceParameter }?.value?.trimmingCharacters(in: .whitespacesAndNewlines) ?? ""
            let warehouseID = query.first { $0.name == warehouseParameter }?.value.flatMap { Int($0) }.flatMap { $0 > 0 ? $0 : nil }
            return .record(MobileInboxTarget(kind: kind, id: id, reference: reference, warehouseID: warehouseID))
        }
        return nil
    }

    static func webOrigin(apiBaseURL: URL) -> URLComponents {
        var parts = URLComponents()
        parts.scheme = apiBaseURL.scheme
        parts.host = apiBaseURL.host
        parts.port = apiBaseURL.port
        return parts
    }

    static func webURL(for link: AppLink, apiBaseURL: URL) -> URL? {
        var parts = webOrigin(apiBaseURL: apiBaseURL)
        switch link {
        case .conversation(let ulid):
            guard isConversationID(ulid) else { return nil }
            parts.path = "/vx/c/\(ulid)"
        case .record:
            parts.path = "/"
        }
        return parts.url
    }

    static func recordTarget(contextType: String?, contextID: Int?, reference: String) -> MobileInboxTarget? {
        guard let contextID, contextID > 0 else { return nil }
        let kind: MobileMyWorkKind? = switch contextType {
        case "DeliveryNote": .deliveryNote
        case "PickingSession": .pickingSession
        case "ReturnDeliveryNote": .customerReturn
        default: nil
        }
        return kind.map { MobileInboxTarget(kind: $0, id: contextID, reference: reference) }
    }

    static func isConversationID(_ text: String) -> Bool {
        (10...40).contains(text.count) && text.allSatisfy { $0.isASCII && ($0.isLetter || $0.isNumber) }
    }
}

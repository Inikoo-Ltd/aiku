import Foundation

struct PikaPushMessage: Equatable, Sendable {
    static let verbaTypes: Set<String> = ["verba", "verba_call"]

    let type: String?
    let notificationID: String?
    let target: MobileInboxTarget?

    init(userInfo: [AnyHashable: Any]) {
        type = Self.text(userInfo["type"])
        notificationID = Self.text(userInfo["notification_id"])
        target = Self.target(of: userInfo)
    }

    var isVerba: Bool {
        guard let type else { return false }
        return Self.verbaTypes.contains(type)
    }

    var isWork: Bool {
        !isVerba && notificationID != nil
    }

    @MainActor
    func destination(currentWarehouseID: Int?, warehouses: [MobileWarehouse]) -> PikaPushDestination {
        guard isWork, let notificationID, let target else { return .inbox }
        let notification = MobileInboxNotification(id: notificationID, target: target)
        switch InboxFormat.opening(for: notification, currentWarehouseID: currentWarehouseID, warehouses: warehouses) {
        case .record(let opened, let warehouse): return .record(opened, switchTo: warehouse)
        case .textOnly, .unavailable: return .inbox
        }
    }

    private static func target(of userInfo: [AnyHashable: Any]) -> MobileInboxTarget? {
        guard let kindKey = text(userInfo["kind"]) ?? text(userInfo["record_type"]),
              let kind = MobileMyWorkKind(rawValue: kindKey),
              let id = text(userInfo["record_id"]).flatMap({ Int($0) })
        else { return nil }
        return MobileInboxTarget(
            kind: kind,
            id: id,
            reference: text(userInfo["reference"]) ?? "",
            state: text(userInfo["state"]) ?? "",
            warehouseID: text(userInfo["warehouse_id"]).flatMap { Int($0) }.flatMap { $0 > 0 ? $0 : nil },
            typeGroup: text(userInfo["type_group"])
        )
    }

    private static func text(_ value: Any?) -> String? {
        let raw: String? = switch value {
        case let text as String: text
        case let number as NSNumber: number.stringValue
        default: nil
        }
        guard let trimmed = raw?.trimmingCharacters(in: .whitespacesAndNewlines), !trimmed.isEmpty, trimmed != "null" else { return nil }
        return trimmed
    }
}

enum PikaPushDestination: Equatable, Sendable {
    case record(MobileInboxTarget, switchTo: MobileWarehouse?)
    case inbox
}

enum PikaPushRules {
    static func presentsInFront(_ message: PikaPushMessage, isSignedIn: Bool) -> Bool {
        isSignedIn && !message.isVerba
    }

    static func opensOnTap(_ message: PikaPushMessage, signedIn: Bool?) -> Bool {
        signedIn != false && message.isWork
    }
}

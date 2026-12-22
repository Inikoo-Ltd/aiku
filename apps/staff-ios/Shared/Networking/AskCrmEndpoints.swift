import Foundation

enum StaffChatContextKind: String, CaseIterable, Sendable {
    case deliveryNote = "delivery_note"
    case pickingSession = "picking_session"

    var verbaContextType: String {
        switch self {
        case .deliveryNote: "DeliveryNote"
        case .pickingSession: "PickingSession"
        }
    }
}

struct AskCrmContextBody: Encodable, Equatable, Sendable {
    static let crmAudience = "crm"

    let contextType: String
    let contextId: Int
    var audience = AskCrmContextBody.crmAudience
}

struct AskCrmMessageBody: Encodable, Equatable, Sendable {
    let body: String
    let idempotencyKey: String
}

struct AskCrmConversation: Decodable, Equatable, Sendable {
    let ulid: String
}

extension Endpoint {
    static func openAskCrmConversation(kind: StaffChatContextKind, contextID: Int) -> Endpoint {
        .jsonBody("mobile/verba/context", method: .post, AskCrmContextBody(contextType: kind.verbaContextType, contextId: contextID))
    }

    static func sendAskCrmMessage(ulid: String, body: String, idempotencyKey: String) -> Endpoint {
        .jsonBody("mobile/verba/conversations/\(ulid)/messages", method: .post, AskCrmMessageBody(body: body, idempotencyKey: idempotencyKey))
    }
}

extension APIClient {
    func openAskCrmConversation(kind: StaffChatContextKind, contextID: Int) async throws -> AskCrmConversation {
        try await send(.openAskCrmConversation(kind: kind, contextID: contextID), as: DataEnvelope<AskCrmConversation>.self).value
    }

    func sendAskCrmMessage(ulid: String, body: String, idempotencyKey: String) async throws {
        _ = try await send(.sendAskCrmMessage(ulid: ulid, body: body, idempotencyKey: idempotencyKey))
    }
}

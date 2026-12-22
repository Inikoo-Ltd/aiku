import Foundation
import Observation

struct AskCrmService: Sendable {
    var open: @Sendable (StaffChatContextKind, Int) async throws -> String
    var send: @Sendable (String, String, String) async throws -> Void

    static func live(_ client: APIClient) -> AskCrmService {
        AskCrmService(
            open: { try await client.openAskCrmConversation(kind: $0, contextID: $1).ulid },
            send: { try await client.sendAskCrmMessage(ulid: $0, body: $1, idempotencyKey: $2) }
        )
    }
}

enum AskCrmFormat {
    static func problem(_ error: Error) -> String {
        switch error as? APIError {
        case .offline: "The chat needs internet. Check Wi-Fi and try again."
        case .http(403): "You can’t open this conversation."
        case .http(404): "This conversation was not found."
        default: error.localizedDescription
        }
    }
}

@MainActor
@Observable
final class AskCrmSendStore {
    static let maxMessageLength = 5000

    let kind: StaffChatContextKind
    let contextID: Int

    private(set) var sentConversationULID: String?
    private(set) var isSending = false
    private(set) var problem: LoadProblem?
    private(set) var isSessionExpired = false
    var draft = "" {
        didSet {
            if draft.count > Self.maxMessageLength {
                draft = String(draft.prefix(Self.maxMessageLength))
            }
        }
    }

    @ObservationIgnored private var sendAttempt: (body: String, key: String)?
    @ObservationIgnored private let service: AskCrmService

    init(kind: StaffChatContextKind, contextID: Int, service: AskCrmService) {
        self.kind = kind
        self.contextID = contextID
        self.service = service
    }

    var trimmedDraft: String { draft.trimmingCharacters(in: .whitespacesAndNewlines) }
    var canSend: Bool { !trimmedDraft.isEmpty && !isSending && !isSessionExpired }
    var verbaLink: AppLink? { sentConversationULID.map { .conversation(ulid: $0) } }

    func send() async {
        guard canSend else { return }
        let body = trimmedDraft
        let key = sendAttempt.flatMap { $0.body == body ? $0.key : nil } ?? UUID().uuidString
        sendAttempt = (body, key)
        isSending = true
        problem = nil
        defer { isSending = false }
        do {
            let ulid = try await service.open(kind, contextID)
            try await service.send(ulid, body, key)
            sendAttempt = nil
            sentConversationULID = ulid
            draft = ""
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch where error.isCancellation {
            return
        } catch {
            problem = LoadProblem(error, AskCrmFormat.problem(error))
        }
    }
}

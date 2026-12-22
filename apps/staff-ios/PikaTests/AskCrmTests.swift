import Foundation
import Testing
@testable import Pika

private actor AskCrmCalls {
    var opened: [(StaffChatContextKind, Int)] = []
    var sent: [(String, String)] = []
    var keys: [String] = []
    let openFailure: APIError?
    let sendFailure: APIError?

    init(openFailure: APIError? = nil, sendFailure: APIError? = nil) {
        self.openFailure = openFailure
        self.sendFailure = sendFailure
    }

    func open(_ kind: StaffChatContextKind, _ id: Int) throws -> String {
        opened.append((kind, id))
        if let openFailure { throw openFailure }
        return "01JCRMCONVERSATION0000000A"
    }

    func send(_ ulid: String, _ body: String, _ key: String) throws {
        sent.append((ulid, body))
        keys.append(key)
        if let sendFailure { throw sendFailure }
    }
}

private func service(_ calls: AskCrmCalls) -> AskCrmService {
    AskCrmService(
        open: { kind, id in try await calls.open(kind, id) },
        send: { ulid, body, key in try await calls.send(ulid, body, key) }
    )
}

private func jsonObject(_ endpoint: Endpoint) -> [String: Any]? {
    endpoint.body.flatMap { try? JSONSerialization.jsonObject(with: $0) as? [String: Any] }
}

@MainActor
struct AskCrmTests {
    @Test func theQuestionOpensTheCrmContextConversationInVerba() {
        let open = Endpoint.openAskCrmConversation(kind: .pickingSession, contextID: 42)
        #expect(open.path == "mobile/verba/context")
        #expect(open.method == .post)
        let body = jsonObject(open)
        #expect(body?["context_type"] as? String == "PickingSession")
        #expect(body?["context_id"] as? Int == 42)
        #expect(body?["audience"] as? String == "crm")
        #expect(body?.count == 3)

        let note = jsonObject(.openAskCrmConversation(kind: .deliveryNote, contextID: 7))
        #expect(note?["context_type"] as? String == "DeliveryNote")
        #expect(note?["context_id"] as? Int == 7)
    }

    @Test func theMessageGoesToThatVerbaConversation() {
        let send = Endpoint.sendAskCrmMessage(ulid: "01JCRM", body: "Is the address right?", idempotencyKey: "KEY-1")
        #expect(send.path == "mobile/verba/conversations/01JCRM/messages")
        #expect(send.method == .post)
        let body = jsonObject(send)
        #expect(body?["body"] as? String == "Is the address right?")
        #expect(body?["idempotency_key"] as? String == "KEY-1")
        #expect(body?.count == 2)
    }

    @Test func aRetryOfTheSameQuestionReusesItsIdempotencyKey() async {
        let calls = AskCrmCalls(sendFailure: .offline)
        let store = AskCrmSendStore(kind: .deliveryNote, contextID: 7, service: service(calls))
        store.draft = "Is the address right?"
        await store.send()
        await store.send()
        let keys = await calls.keys
        #expect(keys.count == 2)
        #expect(keys[0] == keys[1])
        #expect(!keys[0].isEmpty)
    }

    @Test func theContextAnswerGivesTheConversationULID() throws {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let answer = try decoder.decode(DataEnvelope<AskCrmConversation>.self, from: Data(#"{"data":{"ulid":"01JCRM","type":"group","context_type":"DeliveryNote","context_id":7,"context_label":"AR24811"}}"#.utf8)).value
        #expect(answer.ulid == "01JCRM")
    }

    @Test func routeKindsStayTheSame() {
        #expect(StaffChatContextKind(rawValue: "delivery_note") == .deliveryNote)
        #expect(StaffChatContextKind(rawValue: "picking_session") == .pickingSession)
        #expect(StaffChatContextKind(rawValue: "order") == nil)
    }

    @Test func sendingPostsTheContextThenTheTrimmedMessageAndOffersVerba() async {
        let calls = AskCrmCalls()
        let store = AskCrmSendStore(kind: .deliveryNote, contextID: 7, service: service(calls))
        store.draft = "   "
        #expect(store.canSend == false)
        store.draft = "  Is the address right?  "
        await store.send()

        let opened = await calls.opened
        let sent = await calls.sent
        #expect(opened.count == 1)
        #expect(opened.first?.0 == .deliveryNote)
        #expect(opened.first?.1 == 7)
        #expect(sent.count == 1)
        #expect(sent.first?.0 == "01JCRMCONVERSATION0000000A")
        #expect(sent.first?.1 == "Is the address right?")
        #expect(store.draft.isEmpty)
        #expect(store.verbaLink == .conversation(ulid: "01JCRMCONVERSATION0000000A"))
        #expect(store.problem == nil)
    }

    @Test func aRefusedMessageKeepsTheDraftAndOffersNoVerbaLink() async {
        let calls = AskCrmCalls(sendFailure: .validation(message: "The body field must not be greater than 5000 characters.", code: nil))
        let store = AskCrmSendStore(kind: .deliveryNote, contextID: 7, service: service(calls))
        store.draft = "Hello"
        await store.send()

        #expect(store.problem?.message == "The body field must not be greater than 5000 characters.")
        #expect(store.draft == "Hello")
        #expect(store.verbaLink == nil)
    }

    @Test func failuresToOpenTheContextSayWhatWentWrong() async {
        let offline = AskCrmSendStore(kind: .pickingSession, contextID: 3, service: service(AskCrmCalls(openFailure: .offline)))
        offline.draft = "Hello"
        await offline.send()
        #expect(offline.problem?.message == "The chat needs internet. Check Wi-Fi and try again.")
        #expect(offline.verbaLink == nil)

        let calls = AskCrmCalls(openFailure: .unauthorized)
        let expired = AskCrmSendStore(kind: .pickingSession, contextID: 3, service: service(calls))
        expired.draft = "Hello"
        await expired.send()
        #expect(expired.isSessionExpired)
        #expect(expired.problem == nil)
        #expect(expired.canSend == false)
        #expect(await calls.sent.isEmpty)
    }

    @Test func draftIsCappedAtTheServerLimit() {
        let store = AskCrmSendStore(kind: .deliveryNote, contextID: 7, service: service(AskCrmCalls()))
        store.draft = String(repeating: "a", count: 5005)

        #expect(store.draft.count == AskCrmSendStore.maxMessageLength)
    }
}

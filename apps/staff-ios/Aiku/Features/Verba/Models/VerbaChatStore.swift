import Foundation
import Observation

struct VerbaTypist: Equatable, Sendable {
    let userID: Int
    let name: String
    let until: Date
}

@MainActor
@Observable
final class VerbaChatStore {
    static let pageSize = 50
    static let maxMessageLength = 5000
    static let typingEvery: TimeInterval = 4
    static let typingShown: Duration = .seconds(6)

    let ulid: String
    private(set) var messages: [VerbaMessage] = []
    private(set) var hasOlder = false
    private(set) var isLoading = false
    private(set) var hasLoaded = false
    private(set) var isLoadingOlder = false
    private(set) var loadError: LoadProblem?
    private(set) var isSending = false
    private(set) var sendError: String?
    private(set) var tooBig: VerbaUpload?
    private(set) var typists: [VerbaTypist] = []
    private(set) var translatedIDs: Set<Int> = []
    private(set) var isSessionExpired = false
    var replyTo: VerbaMessage?
    private(set) var attachments: [VerbaUpload] = []
    var draft = "" {
        didSet {
            if draft.count > Self.maxMessageLength {
                draft = String(draft.prefix(Self.maxMessageLength))
            }
            guard draft != oldValue else { return }
            sendError = nil
            announceTyping()
        }
    }

    @ObservationIgnored private let service: VerbaService
    @ObservationIgnored private let now: @Sendable () -> Date
    @ObservationIgnored private let sleep: @Sendable (Duration) async throws -> Void
    @ObservationIgnored private var lastTypingSentAt: Date?
    @ObservationIgnored var onRead: (@MainActor (String) -> Void)?

    init(
        ulid: String,
        service: VerbaService,
        now: @escaping @Sendable () -> Date = { .now },
        sleep: @escaping @Sendable (Duration) async throws -> Void = { try await Task.sleep(for: $0) }
    ) {
        self.ulid = ulid
        self.service = service
        self.now = now
        self.sleep = sleep
    }

    var trimmedDraft: String { draft.trimmingCharacters(in: .whitespacesAndNewlines) }
    var canSend: Bool { !isSending && (!trimmedDraft.isEmpty || !attachments.isEmpty) }
    var canAddAttachments: Bool { attachments.count < VerbaUpload.maxCount }

    func load() async {
        guard !isLoading else { return }
        isLoading = true
        loadError = nil
        defer { isLoading = false }
        do {
            let page = try await service.messages(ulid, nil)
            messages = Self.merged(messages, page)
            if !hasLoaded {
                hasOlder = page.count >= Self.pageSize
            }
            hasLoaded = true
            await markRead()
        } catch {
            fail(error)
        }
    }

    func refreshNewest() async {
        guard hasLoaded else {
            await load()
            return
        }
        do {
            let page = try await service.messages(ulid, nil)
            messages = Self.merged(messages, page)
            loadError = nil
            await markRead()
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch {
            return
        }
    }

    func loadOlder() async {
        guard hasOlder, !isLoadingOlder, let oldest = messages.first?.id else { return }
        isLoadingOlder = true
        defer { isLoadingOlder = false }
        do {
            let page = try await service.messages(ulid, oldest)
            messages = Self.merged(messages, page)
            hasOlder = page.count >= Self.pageSize
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch {
            return
        }
    }

    func add(_ uploads: [VerbaUpload]) {
        let allowed = uploads.filter(\.isAllowed)
        let fitting = allowed.filter { !$0.isTooBig }
        tooBig = allowed.first(where: \.isTooBig)
        sendError = allowed.count < uploads.count ? L10n.text("This kind of file can’t be sent") : nil
        attachments = Array((attachments + fitting).prefix(VerbaUpload.maxCount))
    }

    func remove(_ upload: VerbaUpload) {
        attachments.removeAll { $0.id == upload.id }
        tooBig = nil
    }

    func toggleTranslation(_ message: VerbaMessage) {
        if translatedIDs.contains(message.id) {
            translatedIDs.remove(message.id)
        } else {
            translatedIDs.insert(message.id)
        }
    }

    func send() async {
        guard canSend else { return }
        let outgoing = VerbaOutgoing(body: trimmedDraft.isEmpty ? nil : trimmedDraft, parentID: replyTo?.id, attachments: attachments)
        isSending = true
        sendError = nil
        tooBig = nil
        defer { isSending = false }
        do {
            let sent = try await service.send(ulid, outgoing)
            messages = Self.merged(messages, [sent])
            draft = ""
            attachments = []
            replyTo = nil
            lastTypingSentAt = nil
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch where error.isCancellation {
            return
        } catch where Self.isTooLarge(error) {
            tooBig = outgoing.attachments.max { $0.data.count < $1.data.count }
        } catch {
            sendError = VerbaFormat.sendProblem(error)
        }
    }

    func react(_ message: VerbaMessage, emoji: String, myID: Int) async {
        guard let index = messages.firstIndex(where: { $0.id == message.id }) else { return }
        let before = messages[index].reactions
        messages[index].reactions = VerbaReactions.toggled(before, emoji: emoji, by: myID)
        do {
            try await service.react(message.id, emoji)
        } catch {
            if let current = messages.firstIndex(where: { $0.id == message.id }) {
                messages[current].reactions = before
            }
        }
    }

    func forward(_ message: VerbaMessage, to conversation: String) async -> Bool {
        do {
            try await service.forward(message.id, conversation)
            return true
        } catch {
            return false
        }
    }

    func receive(_ event: LiveEvent, myID: Int) async {
        guard let payload = (try? JSONSerialization.jsonObject(with: Data(event.data.utf8))) as? [String: Any],
              payload["conversation_ulid"] as? String == ulid
        else { return }
        switch event.event {
        case VerbaLiveEvent.typing:
            guard let userID = (payload["user_id"] as? NSNumber)?.intValue, userID != myID else { return }
            showTyping(userID: userID, name: payload["user_name"] as? String ?? "")
        case let name where VerbaLiveEvent.messages.contains(name):
            guard let message = Self.decodeMessage(event.data) else {
                await refreshNewest()
                return
            }
            messages = Self.merged(messages, [message])
            typists.removeAll { $0.userID == message.userId }
            if name == LiveEventName.staffMessage, message.userId != myID {
                await markRead()
            }
        default:
            return
        }
    }

    func reset() {
        messages = []
        hasLoaded = false
        hasOlder = false
        typists = []
    }

    private func showTyping(userID: Int, name: String) {
        let until = now().addingTimeInterval(TimeInterval(Self.typingShown.components.seconds))
        typists.removeAll { $0.userID == userID }
        typists.append(VerbaTypist(userID: userID, name: name, until: until))
        let sleep = sleep
        Task { [weak self] in
            try? await sleep(Self.typingShown)
            guard let self else { return }
            let moment = self.now()
            self.typists.removeAll { $0.until <= moment }
        }
    }

    private func announceTyping() {
        guard !trimmedDraft.isEmpty else { return }
        let moment = now()
        if let lastTypingSentAt, moment.timeIntervalSince(lastTypingSentAt) < Self.typingEvery { return }
        lastTypingSentAt = moment
        let service = service
        let ulid = ulid
        Task { try? await service.typing(ulid) }
    }

    private func markRead() async {
        do {
            try await service.markRead(ulid)
            onRead?(ulid)
        } catch {
            return
        }
    }

    private func fail(_ error: Error) {
        if case APIError.unauthorized = error {
            isSessionExpired = true
        } else if !error.isCancellation {
            loadError = LoadProblem(error, VerbaChatStore.loadMessage(error))
        }
    }

    static func loadMessage(_ error: Error) -> String {
        switch error as? APIError {
        case .offline: "The chat needs internet. Check Wi-Fi and try again."
        case .http(403): "You can’t open this conversation."
        case .http(404): "This conversation was not found."
        default: error.localizedDescription
        }
    }

    static func isTooLarge(_ error: Error) -> Bool {
        switch error as? APIError {
        case .http(413): true
        case .rejected(_, let statusCode): statusCode == 413
        default: false
        }
    }

    static func merged(_ current: [VerbaMessage], _ incoming: [VerbaMessage]) -> [VerbaMessage] {
        var byID: [Int: VerbaMessage] = [:]
        for message in current + incoming {
            byID[message.id] = message
        }
        return byID.values.sorted { $0.id < $1.id }
    }

    static func decodeMessage(_ text: String) -> VerbaMessage? {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        if let message = try? decoder.decode(VerbaMessage.self, from: Data(text.utf8)) {
            return message
        }
        return try? decoder.decode(DataEnvelope<VerbaMessage>.self, from: Data(text.utf8)).value
    }
}

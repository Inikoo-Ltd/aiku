import Foundation
import Observation

@MainActor
@Observable
final class VerbaSlackChatStore {
    let channelID: Int
    private(set) var channel: VerbaSlackChannelHeader?
    private(set) var messages: [VerbaSlackMessage] = []
    private(set) var nextCursor: String?
    private(set) var isLoading = false
    private(set) var hasLoaded = false
    private(set) var isLoadingOlder = false
    private(set) var loadError: LoadProblem?
    private(set) var isSending = false
    private(set) var sendError: String?
    private(set) var isSessionExpired = false
    var draft = "" {
        didSet {
            if draft != oldValue {
                sendError = nil
                pendingKey = nil
            }
        }
    }

    @ObservationIgnored private let service: VerbaService
    @ObservationIgnored private let makeKey: @Sendable () -> String
    @ObservationIgnored private var pendingKey: String?
    @ObservationIgnored var onRead: (@MainActor (Int) -> Void)?

    init(channelID: Int, service: VerbaService, makeKey: @escaping @Sendable () -> String = { UUID().uuidString }) {
        self.channelID = channelID
        self.service = service
        self.makeKey = makeKey
    }

    var trimmedDraft: String { draft.trimmingCharacters(in: .whitespacesAndNewlines) }
    var canSend: Bool { !isSending && !trimmedDraft.isEmpty }
    var canWrite: Bool { channel?.write.allowed ?? true }
    var hasOlder: Bool { nextCursor != nil }

    func load() async {
        guard !isLoading else { return }
        isLoading = true
        defer { isLoading = false }
        do {
            let page = try await service.slackMessages(channelID, nil)
            channel = page.channel ?? channel
            if !hasLoaded {
                nextCursor = page.nextCursor
            }
            messages = Self.merged(messages, page.data)
            hasLoaded = true
            loadError = nil
            await markRead()
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch where error.isCancellation {
            return
        } catch {
            loadError = LoadProblem(error, VerbaChatStore.loadMessage(error))
        }
    }

    func loadOlder() async {
        guard let cursor = nextCursor, !isLoadingOlder else { return }
        isLoadingOlder = true
        defer { isLoadingOlder = false }
        do {
            let page = try await service.slackMessages(channelID, cursor)
            messages = Self.merged(messages, page.data)
            nextCursor = page.nextCursor
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch {
            return
        }
    }

    func send() async {
        guard canSend else { return }
        let text = trimmedDraft
        let key = pendingKey ?? makeKey()
        pendingKey = key
        isSending = true
        defer { isSending = false }
        do {
            try await service.sendSlack(channelID, text, key)
            pendingKey = nil
            draft = ""
            await load()
        } catch APIError.unauthorized {
            isSessionExpired = true
        } catch where error.isCancellation {
            return
        } catch {
            sendError = VerbaFormat.sendProblem(error)
        }
    }

    private func markRead() async {
        guard let newest = messages.last?.ts, !newest.isEmpty else { return }
        do {
            try await service.markSlackRead(channelID, newest)
            onRead?(channelID)
        } catch {
            return
        }
    }

    static func merged(_ current: [VerbaSlackMessage], _ incoming: [VerbaSlackMessage]) -> [VerbaSlackMessage] {
        var byID: [Int: VerbaSlackMessage] = [:]
        for message in current + incoming {
            byID[message.id] = message
        }
        return byID.values.sorted { $0.order < $1.order }
    }
}

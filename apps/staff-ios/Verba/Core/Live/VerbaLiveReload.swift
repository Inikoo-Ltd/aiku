import SwiftUI

enum VerbaLiveEvent {
    static let message = "staff-message"
    static let messageUpdated = "staff-message-updated"
    static let messageDeleted = "staff-message-deleted"
    static let reaction = "staff-message-reaction"
    static let translated = "staff-message-translated"
    static let read = "staff-conversation-read"
    static let delivered = "staff-conversation-delivered"
    static let archived = "staff-conversation-archived"
    static let members = "staff-conversation-members"
    static let slackMessage = "slack-message"
    static let slackRead = "slack-channel-read"
    static let slackDeskCounts = "slack-desk-counts"
    static let call = "staff-call"
    static let callSummaries = "call-summaries-update"
    static let typing = "staff-typing"
    static let chatLists = "my-chat-lists"
    static let myPresence = "my-presence"
    static let notesChanged = "staff-notes-changed"

    static let list: Set<String> = [message, messageDeleted, read, archived, members, slackMessage, slackRead, slackDeskCounts, chatLists, myPresence]
    static let conversation: Set<String> = [message, messageUpdated, messageDeleted, reaction, translated, read, delivered, members]
    static let desk: Set<String> = [slackMessage]
    static let activity: Set<String> = [message, slackMessage]
    static let calls: Set<String> = [call]

    static func payload(_ event: LiveEvent) -> [String: Any] {
        guard let data = event.data.data(using: .utf8), let object = try? JSONSerialization.jsonObject(with: data) as? [String: Any] else { return [:] }
        return object
    }

    static func isAbout(_ chat: VerbaChat?, _ event: LiveEvent) -> Bool {
        guard let chat else { return false }
        let payload = payload(event)
        if let ulid = chat.ulid {
            return payload["conversation_ulid"] as? String == ulid
        }
        if let channelID = chat.slackChannelID {
            return (payload["channel_id"] as? Int) == channelID
        }
        return false
    }
}

enum VerbaLiveSettle {
    @MainActor
    static func settled(
        _ hints: AsyncStream<Void>,
        after settle: Duration = LiveUpdates.settle,
        sleep: @escaping @Sendable (Duration) async throws -> Void = { try await Task.sleep(for: $0) }
    ) -> AsyncStream<Void> {
        AsyncStream(bufferingPolicy: .bufferingNewest(1)) { continuation in
            let listening = Task {
                var pending: Task<Void, Never>?
                for await _ in hints {
                    pending?.cancel()
                    pending = Task {
                        do {
                            try await sleep(settle)
                        } catch {
                            return
                        }
                        guard !Task.isCancelled else { return }
                        continuation.yield()
                    }
                }
                pending?.cancel()
                continuation.finish()
            }
            continuation.onTermination = { _ in listening.cancel() }
        }
    }
}

private struct VerbaLiveReloadKey: Equatable {
    let channels: [String]
    let events: Set<String>
}

private struct VerbaLiveReloadModifier: ViewModifier {
    let channels: [String]
    let events: Set<String>
    let matches: @MainActor (LiveEvent) -> Bool
    let action: @MainActor () async -> Void

    func body(content: Content) -> some View {
        content.task(id: VerbaLiveReloadKey(channels: channels, events: events)) {
            guard !channels.isEmpty else { return }
            let live = LiveUpdates.shared
            let (hints, hint) = AsyncStream.makeStream(of: Void.self, bufferingPolicy: .bufferingNewest(1))
            let listeners = channels.map { channel in
                Task { @MainActor in
                    for await event in live.events(on: channel) where events.contains(event.event) && matches(event) {
                        hint.yield()
                    }
                }
            }
            for await _ in VerbaLiveSettle.settled(hints) {
                await action()
            }
            listeners.forEach { $0.cancel() }
            hint.finish()
        }
    }
}

private struct VerbaReconnectModifier: ViewModifier {
    let action: @MainActor () async -> Void
    @State private var hasLostConnection = false

    func body(content: Content) -> some View {
        content.onChange(of: LiveUpdates.shared.isConnected) { _, isConnected in
            guard isConnected else {
                hasLostConnection = true
                return
            }
            guard hasLostConnection else { return }
            hasLostConnection = false
            Task { await action() }
        }
    }
}

extension View {
    func verbaReconnect(perform action: @escaping @MainActor () async -> Void) -> some View {
        modifier(VerbaReconnectModifier(action: action))
    }

    func verbaLiveReload(
        on channels: [String],
        events: Set<String>,
        matching matches: @escaping @MainActor (LiveEvent) -> Bool = { _ in true },
        perform action: @escaping @MainActor () async -> Void
    ) -> some View {
        modifier(VerbaLiveReloadModifier(channels: channels, events: events, matches: matches, action: action))
    }
}

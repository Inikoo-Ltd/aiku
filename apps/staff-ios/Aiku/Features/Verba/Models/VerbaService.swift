import Foundation

struct VerbaService: Sendable {
    var settings: @Sendable () async throws -> VerbaSettings
    var saveStarred: @Sendable ([String]) async throws -> VerbaSettings
    var conversations: @Sendable () async throws -> VerbaConversationList
    var slackDesks: @Sendable () async throws -> VerbaSlackDesks
    var coworkers: @Sendable () async throws -> [VerbaCoworker]
    var markDelivered: @Sendable () async throws -> Void
    var startDirect: @Sendable (Int) async throws -> VerbaConversation
    var messages: @Sendable (String, Int?) async throws -> [VerbaMessage]
    var send: @Sendable (String, VerbaOutgoing) async throws -> VerbaMessage
    var markRead: @Sendable (String) async throws -> Void
    var typing: @Sendable (String) async throws -> Void
    var react: @Sendable (Int, String) async throws -> Void
    var forward: @Sendable (Int, String) async throws -> Void
    var slackMessages: @Sendable (Int, String?) async throws -> VerbaSlackMessagePage
    var sendSlack: @Sendable (Int, String, String) async throws -> Void
    var markSlackRead: @Sendable (Int, String) async throws -> Void
    var media: @Sendable (String) async throws -> Data

    static func live(_ client: APIClient) -> VerbaService {
        VerbaService(
            settings: { try await client.verbaSettings() },
            saveStarred: { try await client.saveVerbaStarred($0) },
            conversations: { try await client.verbaConversations() },
            slackDesks: { try await client.verbaSlackDesks() },
            coworkers: { try await client.verbaCoworkers() },
            markDelivered: { _ = try await client.send(.verbaDelivered) },
            startDirect: { try await client.startVerbaDirect(userID: $0) },
            messages: { try await client.verbaMessages(ulid: $0, beforeID: $1) },
            send: { try await client.sendVerbaMessage(ulid: $0, $1) },
            markRead: { _ = try await client.send(.verbaRead(ulid: $0)) },
            typing: { _ = try await client.send(.verbaTyping(ulid: $0)) },
            react: { _ = try await client.send(.verbaReact(messageID: $0, emoji: $1)) },
            forward: { _ = try await client.send(.verbaForward(messageID: $0, to: $1)) },
            slackMessages: { try await client.verbaSlackMessages(channelID: $0, cursor: $1) },
            sendSlack: { _ = try await client.send(.verbaSlackSend(channelID: $0, text: $1, idempotencyKey: $2)) },
            markSlackRead: { _ = try await client.send(.verbaSlackRead(channelID: $0, ts: $1)) },
            media: { try await client.verbaMedia($0) }
        )
    }

    static let unavailable = VerbaService(
        settings: { throw APIError.offline },
        saveStarred: { _ in throw APIError.offline },
        conversations: { throw APIError.offline },
        slackDesks: { throw APIError.offline },
        coworkers: { throw APIError.offline },
        markDelivered: { throw APIError.offline },
        startDirect: { _ in throw APIError.offline },
        messages: { _, _ in throw APIError.offline },
        send: { _, _ in throw APIError.offline },
        markRead: { _ in throw APIError.offline },
        typing: { _ in throw APIError.offline },
        react: { _, _ in throw APIError.offline },
        forward: { _, _ in throw APIError.offline },
        slackMessages: { _, _ in throw APIError.offline },
        sendSlack: { _, _, _ in throw APIError.offline },
        markSlackRead: { _, _ in throw APIError.offline },
        media: { _ in throw APIError.offline }
    )
}

enum VerbaLiveEvent {
    static let typing = "staff-typing"
    static let read = "staff-conversation-read"
    static let delivered = "staff-conversation-delivered"
    static let updated = "staff-message-updated"
    static let archived = "staff-conversation-archived"
    static let slackMessage = "slack-message"
    static let slackRead = "slack-channel-read"

    static let list: Set<String> = [LiveEventName.staffMessage, read, archived, slackRead]
    static let messages: Set<String> = [LiveEventName.staffMessage, LiveEventName.staffMessageReaction, LiveEventName.staffMessageTranslated, updated]
    static let chat: Set<String> = messages.union([typing, read, delivered])
}

actor VerbaMediaCache {
    static let shared = VerbaMediaCache()
    static let limit = 80

    private var stored: [String: Data] = [:]
    private var order: [String] = []

    func data(for url: String, load: @Sendable (String) async throws -> Data) async throws -> Data {
        if let cached = stored[url] {
            return cached
        }
        let data = try await load(url)
        stored[url] = data
        order.append(url)
        if order.count > Self.limit {
            stored[order.removeFirst()] = nil
        }
        return data
    }

    func clear() {
        stored = [:]
        order = []
    }
}

enum VerbaFiles {
    static func download(_ file: VerbaFile, service: VerbaService) async throws -> URL {
        let data = try await service.media(file.url)
        let folder = FileManager.default.temporaryDirectory.appending(path: "verba-files", directoryHint: .isDirectory)
        try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
        var safeName = file.name.replacingOccurrences(of: "/", with: "-")
        if safeName.isEmpty {
            safeName = "file"
        }
        if (safeName as NSString).pathExtension.isEmpty, let sniffed = fileExtension(of: data) {
            safeName += ".\(sniffed)"
        }
        let target = folder.appending(path: "\(file.id)-\(safeName)")
        try data.write(to: target, options: [.atomic, .completeFileProtection])
        return target
    }

    static func voiceFile(of message: VerbaMessage) -> VerbaFile? {
        guard let voice = message.voice, !voice.url.isEmpty else { return nil }
        return VerbaFile(id: "voice-\(message.id)", name: "voice-\(message.id)", url: voice.url)
    }

    static func fileExtension(of data: Data) -> String? {
        let bytes = [UInt8](data.prefix(12))
        guard bytes.count >= 4 else { return nil }
        if bytes.starts(with: [0x4F, 0x67, 0x67, 0x53]) { return "ogg" }
        if bytes.starts(with: [0x1A, 0x45, 0xDF, 0xA3]) { return "webm" }
        if bytes.starts(with: [0x52, 0x49, 0x46, 0x46]) { return "wav" }
        if bytes.starts(with: [0x49, 0x44, 0x33]) || bytes.starts(with: [0xFF, 0xFB]) || bytes.starts(with: [0xFF, 0xF3]) { return "mp3" }
        if bytes.count >= 8, bytes[4...7].elementsEqual([0x66, 0x74, 0x79, 0x70]) { return "m4a" }
        if bytes.starts(with: [0x25, 0x50, 0x44, 0x46]) { return "pdf" }
        if bytes.starts(with: [0xFF, 0xD8, 0xFF]) { return "jpg" }
        if bytes.starts(with: [0x89, 0x50, 0x4E, 0x47]) { return "png" }
        return nil
    }

    static func clear() {
        try? FileManager.default.removeItem(at: FileManager.default.temporaryDirectory.appending(path: "verba-files", directoryHint: .isDirectory))
    }
}

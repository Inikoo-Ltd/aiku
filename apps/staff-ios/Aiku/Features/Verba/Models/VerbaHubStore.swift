import Foundation
import Observation

@MainActor
@Observable
final class VerbaHubStore {
    static let shared = VerbaHubStore(service: .live(.shared))

    private(set) var settings: VerbaSettings?
    private(set) var conversations: [VerbaConversation] = []
    private(set) var desks = VerbaSlackDesks()
    private(set) var coworkers: [VerbaCoworker] = []
    private(set) var avatars: [String: VerbaAvatar] = [:]
    private(set) var isLoading = false
    private(set) var hasLoaded = false
    private(set) var loadError: LoadProblem?
    private(set) var isSessionExpired = false
    var signedInUserID: Int?

    @ObservationIgnored let service: VerbaService
    @ObservationIgnored private var generation = 0
    @ObservationIgnored private var wantsAnotherRefresh = false

    init(service: VerbaService) {
        self.service = service
    }

    var myID: Int {
        if let userId = settings?.userId, userId > 0 { return userId }
        return signedInUserID ?? 0
    }

    var starred: Set<String> { Set(settings?.starred ?? []) }

    var opsConversations: [VerbaConversation] {
        conversations.filter { $0.isOps && $0.myLeftAt == nil }
    }

    var verbConversations: [VerbaConversation] {
        conversations.filter { !$0.isOps && $0.myLeftAt == nil && ($0.isDirect || $0.team != nil) }
    }

    var deskConversations: [VerbaConversation] {
        conversations.filter { !$0.isOps && !$0.isDirect && $0.team == nil && $0.myLeftAt == nil }
    }

    var deskChannels: [VerbaSlackChannel] {
        let starred = starred
        return desks.everyChannel.filter { $0.isInList || starred.contains($0.starKey) || $0.unreadCount > 0 }
    }

    var unreadOps: Int { opsConversations.filter { $0.unreadCount > 0 }.count }

    var unreadVerbs: Int {
        verbConversations.filter { $0.unreadCount > 0 }.count + desks.directs.filter { $0.unreadCount > 0 }.count
    }

    var unreadDesks: Int {
        deskConversations.filter { $0.unreadCount > 0 }.count + deskChannels.filter { $0.unreadMentions > 0 }.count
    }

    var unreadChats: Int {
        conversations.filter { $0.unreadCount > 0 && !$0.isMuted }.count + desks.directs.filter { $0.unreadCount > 0 }.count + deskChannels.filter { $0.unreadMentions > 0 }.count
    }

    func unread(in section: VerbaSection) -> Int {
        switch section {
        case .ops: unreadOps
        case .verbs: unreadVerbs
        case .desks: unreadDesks
        }
    }

    func conversation(_ ulid: String) -> VerbaConversation? {
        conversations.first { $0.ulid == ulid }
    }

    func coworker(_ userID: Int) -> VerbaCoworker? {
        coworkers.first { $0.id == userID }
    }

    func name(of userID: Int, fallback: String) -> String {
        settings?.nickname(of: userID) ?? fallback
    }

    func avatarURL(of userID: Int) -> String? {
        coworker(userID)?.avatar?.url ?? avatars[String(userID)]?.url
    }

    func otherParticipant(in conversation: VerbaConversation) -> VerbaParticipant? {
        conversation.participants.first { $0.id != myID }
    }

    func title(of conversation: VerbaConversation) -> String {
        if conversation.isDirect, let other = otherParticipant(in: conversation) {
            return name(of: other.id, fallback: other.name)
        }
        if let name = conversation.name?.trimmingCharacters(in: .whitespacesAndNewlines), !name.isEmpty {
            return name
        }
        return conversation.contextLabel ?? ""
    }

    func sorted(_ list: [VerbaConversation]) -> [VerbaConversation] {
        let starred = starred
        return list.sorted { first, second in
            let firstStarred = starred.contains(first.starKey)
            let secondStarred = starred.contains(second.starKey)
            if firstStarred != secondStarred { return firstStarred }
            return (VerbaFormat.date(first.lastMessageAt) ?? .distantPast) > (VerbaFormat.date(second.lastMessageAt) ?? .distantPast)
        }
    }

    func sortedChannels(_ list: [VerbaSlackChannel]) -> [VerbaSlackChannel] {
        let starred = starred
        return list.sorted { first, second in
            let firstStarred = starred.contains(first.starKey)
            let secondStarred = starred.contains(second.starKey)
            if firstStarred != secondStarred { return firstStarred }
            if first.unreadMentions != second.unreadMentions { return first.unreadMentions > second.unreadMentions }
            if first.unreadCount != second.unreadCount { return first.unreadCount > second.unreadCount }
            return (first.name ?? "") < (second.name ?? "")
        }
    }

    func matches(_ conversation: VerbaConversation, query: String) -> Bool {
        let query = query.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !query.isEmpty else { return true }
        let title = conversation.name ?? conversation.participants.filter { $0.id != myID }.map { name(of: $0.id, fallback: $0.name) }.joined(separator: ", ")
        return title.localizedCaseInsensitiveContains(query)
    }

    func existingDirect(with userID: Int) -> VerbaConversation? {
        conversations.first { conversation in
            conversation.isDirect && conversation.myLeftAt == nil
                && conversation.participants.contains { $0.id == userID }
                && conversation.participants.allSatisfy { $0.id == userID || $0.id == myID }
        }
    }

    func refresh() async {
        guard !isLoading else {
            wantsAnotherRefresh = true
            return
        }
        isLoading = true
        let current = generation
        let service = service
        async let settings = Self.attempt { try await service.settings() }
        async let conversations = Self.attempt { try await service.conversations() }
        async let desks = Self.attempt { try await service.slackDesks() }
        async let coworkers = Self.attempt { try await service.coworkers() }
        let results = await (settings, conversations, desks, coworkers)
        guard current == generation else { return }
        if case .success(let value) = results.0 { self.settings = value }
        if case .success(let value) = results.1 {
            self.conversations = value.data
            self.avatars = value.avatars
        }
        if case .success(let value) = results.2 { self.desks = value }
        if case .success(let value) = results.3 { self.coworkers = value }
        let failure = [Self.failure(of: results.0), Self.failure(of: results.1), Self.failure(of: results.2), Self.failure(of: results.3)].compactMap { $0 }.first
        isSessionExpired = failure.map { ($0 as? APIError) == .unauthorized } ?? false
        loadError = failure.flatMap { error in
            error.isCancellation ? nil : LoadProblem(error, Self.loadMessage(error))
        }
        hasLoaded = true
        isLoading = false
        if case .success = results.1 {
            try? await service.markDelivered()
        }
        if wantsAnotherRefresh, current == generation {
            wantsAnotherRefresh = false
            await refresh()
        }
    }

    func markedRead(_ ulid: String) {
        guard let index = conversations.firstIndex(where: { $0.ulid == ulid }) else { return }
        conversations[index].unreadCount = 0
        conversations[index].hasMention = false
    }

    func markedSlackRead(_ channelID: Int) {
        func cleared(_ channels: [VerbaSlackChannel]) -> [VerbaSlackChannel] {
            channels.map { channel in
                guard channel.id == channelID else { return channel }
                var read = channel
                read.unreadCount = 0
                read.unreadMentions = 0
                return read
            }
        }
        desks.channels = cleared(desks.channels)
        desks.privateChannels = cleared(desks.privateChannels)
        desks.directChannels = cleared(desks.directChannels)
    }

    @discardableResult
    func toggleStar(_ key: String) async -> Bool? {
        guard let before = settings else { return nil }
        let willBeStarred = !before.isStarred(key)
        var wanted = before
        wanted.starred = willBeStarred ? before.starred + [key] : before.starred.filter { $0 != key }
        settings = wanted
        let current = generation
        do {
            let saved = try await service.saveStarred(wanted.starred)
            guard current == generation else { return nil }
            if settings?.starred == wanted.starred {
                settings = saved
            }
            return willBeStarred
        } catch {
            guard current == generation else { return nil }
            if settings?.starred == wanted.starred {
                settings?.starred = before.starred
            }
            return nil
        }
    }

    func openDirect(with userID: Int) async throws -> VerbaConversation {
        if let existing = existingDirect(with: userID) {
            return existing
        }
        let started = try await service.startDirect(userID)
        if !conversations.contains(where: { $0.ulid == started.ulid }) {
            conversations.append(started)
        }
        Task { await refresh() }
        return started
    }

    func reset() {
        generation += 1
        settings = nil
        conversations = []
        desks = VerbaSlackDesks()
        coworkers = []
        avatars = [:]
        isLoading = false
        hasLoaded = false
        loadError = nil
        isSessionExpired = false
        wantsAnotherRefresh = false
        signedInUserID = nil
        VerbaFiles.clear()
        Task { await VerbaMediaCache.shared.clear() }
    }

    static func loadMessage(_ error: Error) -> String {
        switch error as? APIError {
        case .offline: "Verba needs internet. Check Wi-Fi and try again."
        case .http(403): "You can’t open Verba."
        default: error.localizedDescription
        }
    }

    nonisolated private static func attempt<Value: Sendable>(_ operation: @Sendable () async throws -> Value) async -> Result<Value, Error> {
        do {
            return .success(try await operation())
        } catch {
            return .failure(error)
        }
    }

    private static func failure<Value>(of result: Result<Value, Error>) -> Error? {
        if case .failure(let error) = result { return error }
        return nil
    }
}

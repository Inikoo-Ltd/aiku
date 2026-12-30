import CryptoKit
import Foundation
import Security

struct VerbaSavedLists: Codable, Sendable {
    var userID: Int
    var settings: VerbaAPISettings
    var conversations: [VerbaAPIConversation]
    var coworkers: [VerbaAPICoworker]
    var desks: VerbaAPISlackDesks?
    var slackDirectUnread: [Int: VerbaAPISlackDirectUnread]?
}

struct VerbaSavedChat: Codable, Sendable {
    var messages: [VerbaAPIMessage] = []
    var deskMessages: [VerbaAPISlackMessage] = []
    var deskChannel: VerbaAPISlackChannelHeader?
    var directSlack: VerbaAPIDirectSlackPage?

    var isEmpty: Bool { messages.isEmpty && deskMessages.isEmpty && (directSlack?.messages ?? []).isEmpty }
}

struct VerbaSavedChatInfo: Codable, Sendable, Equatable {
    var openedAt: Date
    var fetchedAt: Date
    var newest: Date?
}

private struct VerbaSavedIndex: Codable, Sendable {
    var userID: Int
    var chats: [String: VerbaSavedChatInfo] = [:]
}

enum VerbaSavedPlace {
    static let deskPrefix = "slack-"
    static let keptMessages = 200
    static let forgottenAfter: TimeInterval = 60 * 24 * 60 * 60

    static func key(ulid: String?, channelID: Int?) -> String? {
        if let channelID { return deskPrefix + String(channelID) }
        guard let ulid, !ulid.isEmpty, ulid.allSatisfy({ $0.isLetter || $0.isNumber }) else { return nil }
        return ulid
    }

    static func channelID(of key: String) -> Int? {
        key.hasPrefix(deskPrefix) ? Int(key.dropFirst(deskPrefix.count)) : nil
    }

    static func joined<Message, Order: Comparable>(saved: [Message], page: [Message], isWholeChat: Bool, orderOf: (Message) -> Order?) -> [Message] {
        let orders = page.compactMap(orderOf)
        guard let oldest = orders.min() else { return isWholeChat ? [] : saved }
        let overlaps = !isWholeChat && saved.contains { orderOf($0) == oldest }
        let older = overlaps ? saved.filter { orderOf($0).map { $0 < oldest } ?? false } : []
        return Array((older + page).suffix(keptMessages))
    }

    static func prepended<Message, Order: Comparable>(saved: [Message], page: [Message], before: Order?, orderOf: (Message) -> Order?) -> [Message]? {
        guard let before, let savedOldest = saved.compactMap(orderOf).min(), savedOldest == before else { return nil }
        let older = page.filter { orderOf($0).map { $0 < before } ?? false }
        guard !older.isEmpty else { return nil }
        let joined = Array((older + saved).suffix(keptMessages))
        return joined.count == saved.count && saved.count == keptMessages ? nil : joined
    }

    static func upserted<Message, Order: Comparable>(_ message: Message, in saved: [Message], followedFrom: Order?, orderOf: (Message) -> Order?) -> [Message]? {
        guard let order = orderOf(message) else { return nil }
        if let index = saved.firstIndex(where: { orderOf($0) == order }) {
            var changed = saved
            changed[index] = message
            return changed
        }
        guard let followedFrom, order >= followedFrom else { return nil }
        let later = saved.firstIndex { orderOf($0).map { $0 > order } ?? false } ?? saved.endIndex
        var changed = saved
        changed.insert(message, at: later)
        return Array(changed.suffix(keptMessages))
    }

    static func isForgotten(_ info: VerbaSavedChatInfo, now: Date) -> Bool {
        now.timeIntervalSince(info.openedAt) > forgottenAfter
    }
}

actor VerbaSavedChats {
    static let shared = VerbaSavedChats()

    private var index: VerbaSavedIndex?
    private var followedVerba: [String: Int] = [:]
    private var followedDesk: [String: String] = [:]
    private var followedDirectSlack: [String: String] = [:]
    private var changes: [String: Int] = [:]
    private var isIndexRead = false
    private let encoder = JSONEncoder()
    private let decoder = JSONDecoder()

    func lists(of userID: Int) -> VerbaSavedLists? {
        guard readIndex()?.userID == userID, let lists: VerbaSavedLists = read("lists"), lists.userID == userID else { return nil }
        return lists
    }

    func keepLists(_ lists: VerbaSavedLists) {
        claim(lists.userID)
        write(lists, as: "lists")
        forgetUnopened(now: Date())
    }

    func chat(_ key: String, of userID: Int) -> VerbaSavedChat? {
        guard readIndex()?.userID == userID, index?.chats[key] != nil else { return nil }
        return read(fileName(key))
    }

    func chats(of userID: Int) -> [String: VerbaSavedChatInfo] {
        guard let index = readIndex(), index.userID == userID else { return [:] }
        return index.chats
    }

    func keepVerba(_ page: [VerbaAPIMessage], isWholeChat: Bool, slack: VerbaAPIDirectSlackPage?, in key: String, of userID: Int, newest: Date?, isOpened: Bool) {
        claim(userID)
        var chat: VerbaSavedChat = read(fileName(key)) ?? VerbaSavedChat()
        chat.messages = VerbaSavedPlace.joined(saved: chat.messages, page: page, isWholeChat: isWholeChat, orderOf: Self.verbaOrder)
        followedVerba[key] = chat.messages.compactMap(Self.verbaOrder).min() ?? 0
        if let slack {
            var kept = slack
            kept.messages = VerbaSavedPlace.joined(saved: chat.directSlack?.messages ?? [], page: slack.messages ?? [], isWholeChat: slack.hasMore != true) { $0.ts }
            chat.directSlack = kept
            followedDirectSlack[key] = kept.messages?.compactMap(\.ts).min() ?? ""
        }
        keep(chat, in: key, newest: newest, isOpened: isOpened)
    }

    func keepDesk(_ answer: VerbaAPISlackMessages, in key: String, of userID: Int, newest: Date?, isOpened: Bool) {
        claim(userID)
        var chat: VerbaSavedChat = read(fileName(key)) ?? VerbaSavedChat()
        chat.deskMessages = VerbaSavedPlace.joined(saved: chat.deskMessages, page: answer.data ?? [], isWholeChat: answer.nextCursor == nil) { $0.ts }
        chat.deskChannel = answer.channel ?? chat.deskChannel
        followedDesk[key] = chat.deskMessages.compactMap(\.ts).min() ?? ""
        keep(chat, in: key, newest: newest, isOpened: isOpened)
    }

    func keepOlder(verba page: [VerbaAPIMessage], before: Int?, in key: String, of userID: Int) {
        guard var chat = held(key, of: userID), let joined = VerbaSavedPlace.prepended(saved: chat.messages, page: page, before: before, orderOf: Self.verbaOrder) else { return }
        chat.messages = joined
        followedVerba[key] = joined.compactMap(Self.verbaOrder).min()
        write(chat, as: fileName(key))
    }

    func keepOlder(desk page: [VerbaAPISlackMessage], before: String?, in key: String, of userID: Int) {
        guard var chat = held(key, of: userID), let joined = VerbaSavedPlace.prepended(saved: chat.deskMessages, page: page, before: before, orderOf: { $0.ts }) else { return }
        chat.deskMessages = joined
        followedDesk[key] = joined.compactMap(\.ts).min()
        write(chat, as: fileName(key))
    }

    func keepOlder(directSlack page: [VerbaAPISlackMessage], before: String?, in key: String, of userID: Int) {
        guard var chat = held(key, of: userID), var slack = chat.directSlack,
              let joined = VerbaSavedPlace.prepended(saved: slack.messages ?? [], page: page, before: before, orderOf: { $0.ts }) else { return }
        slack.messages = joined
        chat.directSlack = slack
        followedDirectSlack[key] = joined.compactMap(\.ts).min()
        write(chat, as: fileName(key))
    }

    func arrived(verba message: VerbaAPIMessage, in key: String, of userID: Int) {
        changes[key, default: 0] += 1
        guard var chat = held(key, of: userID),
              let changed = VerbaSavedPlace.upserted(message, in: chat.messages, followedFrom: followedVerba[key], orderOf: Self.verbaOrder) else { return }
        chat.messages = changed
        write(chat, as: fileName(key))
    }

    func arrived(desk message: VerbaAPISlackMessage, in key: String, of userID: Int) {
        changes[key, default: 0] += 1
        guard var chat = held(key, of: userID),
              let changed = VerbaSavedPlace.upserted(message, in: chat.deskMessages, followedFrom: followedDesk[key], orderOf: { $0.ts }) else { return }
        chat.deskMessages = changed
        write(chat, as: fileName(key))
    }

    func arrived(directSlack message: VerbaAPISlackMessage, in key: String, of userID: Int) {
        changes[key, default: 0] += 1
        guard var chat = held(key, of: userID), var slack = chat.directSlack,
              let changed = VerbaSavedPlace.upserted(message, in: slack.messages ?? [], followedFrom: followedDirectSlack[key], orderOf: { $0.ts }) else { return }
        slack.messages = changed
        chat.directSlack = slack
        write(chat, as: fileName(key))
    }

    func removeVerba(_ messageID: Int, in key: String, of userID: Int) {
        changes[key, default: 0] += 1
        guard var chat = held(key, of: userID) else { return }
        chat.messages = chat.messages.compactMap { message in
            guard message.id != messageID else { return nil }
            var kept = message
            if kept.replyTo?.id == messageID {
                kept.replyTo = nil
            }
            return kept
        }
        write(chat, as: fileName(key))
    }

    func removeSlack(_ ts: String, in key: String, of userID: Int) {
        changes[key, default: 0] += 1
        guard var chat = held(key, of: userID) else { return }
        chat.deskMessages.removeAll { $0.ts == ts }
        if var slack = chat.directSlack {
            slack.messages?.removeAll { $0.ts == ts }
            chat.directSlack = slack
        }
        write(chat, as: fileName(key))
    }

    func changes(of key: String) -> Int {
        changes[key] ?? 0
    }

    func isFollowing(_ key: String) -> Bool {
        followedVerba[key] != nil || followedDesk[key] != nil
    }

    func followedKeys() -> Set<String> {
        Set(followedVerba.keys).union(followedDesk.keys)
    }

    func stopFollowing(_ key: String) {
        followedVerba[key] = nil
        followedDesk[key] = nil
        followedDirectSlack[key] = nil
    }

    func stopFollowingAll() {
        followedVerba = [:]
        followedDesk = [:]
        followedDirectSlack = [:]
    }

    func markOpened(_ key: String, of userID: Int) {
        guard readIndex()?.userID == userID, index?.chats[key] != nil else { return }
        index?.chats[key]?.openedAt = Date()
        saveIndex()
    }

    func forget(_ keys: [String]) {
        guard !keys.isEmpty, readIndex() != nil else { return }
        for key in keys {
            stopFollowing(key)
            changes[key, default: 0] += 1
            index?.chats[key] = nil
            try? FileManager.default.removeItem(at: Self.folder.appendingPathComponent(fileName(key)))
        }
        saveIndex()
    }

    func erase() {
        stopFollowingAll()
        changes = [:]
        index = nil
        isIndexRead = true
        try? FileManager.default.removeItem(at: Self.folder)
        VerbaSavedChatsKey.forget()
    }

    private func keep(_ chat: VerbaSavedChat, in key: String, newest: Date?, isOpened: Bool) {
        let now = Date()
        let known = index?.chats[key]
        write(chat, as: fileName(key))
        index?.chats[key] = VerbaSavedChatInfo(openedAt: isOpened ? now : known?.openedAt ?? now, fetchedAt: now, newest: newest ?? known?.newest)
        saveIndex()
    }

    private func held(_ key: String, of userID: Int) -> VerbaSavedChat? {
        guard readIndex()?.userID == userID, index?.chats[key] != nil else { return nil }
        return read(fileName(key))
    }

    private static func verbaOrder(_ message: VerbaAPIMessage) -> Int? {
        message.id > 0 ? message.id : nil
    }

    private func claim(_ userID: Int) {
        if readIndex()?.userID != userID {
            erase()
            index = VerbaSavedIndex(userID: userID)
            saveIndex()
        }
    }

    private func forgetUnopened(now: Date) {
        let old = (index?.chats ?? [:]).filter { VerbaSavedPlace.isForgotten($0.value, now: now) }.map(\.key)
        forget(old)
    }

    private func readIndex() -> VerbaSavedIndex? {
        if !isIndexRead {
            index = read("index")
            isIndexRead = true
        }
        return index
    }

    private func saveIndex() {
        if let index {
            write(index, as: "index")
        }
    }

    private func fileName(_ key: String) -> String {
        "chat-" + key
    }

    private func read<Value: Decodable>(_ name: String) -> Value? {
        guard let sealed = try? Data(contentsOf: Self.folder.appendingPathComponent(name + ".bin")),
              let key = VerbaSavedChatsKey.existing(),
              let plain = VerbaDraftSeal.open(sealed, with: key) else { return nil }
        return try? decoder.decode(Value.self, from: plain)
    }

    private func write<Value: Encodable>(_ value: Value, as name: String) {
        guard let plain = try? encoder.encode(value), let key = VerbaSavedChatsKey.made(), let sealed = VerbaDraftSeal.seal(plain, with: key) else { return }
        var folder = Self.folder
        if !FileManager.default.fileExists(atPath: folder.path) {
            try? FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
            var values = URLResourceValues()
            values.isExcludedFromBackup = true
            try? folder.setResourceValues(values)
        }
        try? sealed.write(to: folder.appendingPathComponent(name + ".bin"), options: [.atomic, .completeFileProtectionUntilFirstUserAuthentication])
    }

    private static var folder: URL {
        URL.applicationSupportDirectory.appendingPathComponent("VerbaSaved", isDirectory: true)
    }
}

enum VerbaSavedChatsKey {
    private static var service: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".saved-chats-key" }

    static func existing() -> SymmetricKey? {
        var search = query
        search[kSecReturnData as String] = true
        var item: CFTypeRef?
        guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess, let data = item as? Data else { return nil }
        return SymmetricKey(data: data)
    }

    static func made() -> SymmetricKey? {
        if let known = existing() {
            return known
        }
        let fresh = SymmetricKey(size: .bits256)
        var attributes = query
        attributes[kSecValueData as String] = fresh.withUnsafeBytes { Data($0) }
        attributes[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
        let status = SecItemAdd(attributes as CFDictionary, nil)
        if status == errSecDuplicateItem {
            return existing()
        }
        return status == errSecSuccess ? fresh : nil
    }

    static func forget() {
        SecItemDelete(query as CFDictionary)
    }

    private static var query: [String: Any] {
        [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: "verba",
            kSecAttrSynchronizable as String: false
        ]
    }
}

enum VerbaChatFetch: Sendable {
    case done
    case overtaken
    case failed
    case unreachable
}

struct VerbaFetchedChat: Equatable, Sendable {
    var newest: Date?
    var at: Date
}

enum VerbaRecentChats {
    static let kept = 20
    static let atOnce = 2
    static let firstAfter: Duration = .seconds(3)
    static let reconnectSpreadMilliseconds = 5_000
    static let fetchAgainAfter: Duration = .seconds(5)
    static let unchangedAgainAfter: TimeInterval = 300
    static let retryAfter: [Duration] = [.seconds(30), .seconds(60), .seconds(120), .seconds(300)]
    static let fullConversationList = 100

    static func isKept(_ chat: VerbaChat) -> Bool {
        guard VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID) != nil, chat.lastMessageAt != nil, !chat.isArchived else { return false }
        guard chat.slackChannelID != nil else { return true }
        return chat.isInList || (chat.unread > 0 && !chat.isQuiet)
    }

    static func due(_ chats: [VerbaChat], fetched: [String: VerbaFetchedChat], following: Set<String>, now: Date) -> [VerbaChat] {
        chats.filter(isKept)
            .sorted { ($0.lastMessageAt ?? .distantPast) > ($1.lastMessageAt ?? .distantPast) }
            .prefix(kept)
            .filter { chat in
                guard let key = VerbaSavedPlace.key(ulid: chat.ulid, channelID: chat.slackChannelID), !following.contains(key) else { return false }
                return isDue(fetched[key], newest: chat.lastMessageAt, now: now)
            }
    }

    static func isDue(_ fetched: VerbaFetchedChat?, newest: Date?, now: Date) -> Bool {
        guard let fetched else { return true }
        return fetched.newest != newest || !(0..<unchangedAgainAfter).contains(now.timeIntervalSince(fetched.at))
    }

    static func unlisted(in saved: [String: VerbaSavedChatInfo], conversations: [VerbaAPIConversation], desks: VerbaAPISlackDesks?) -> [String] {
        let listed = Set(conversations.filter { $0.myLeftAt == nil }.map(\.ulid))
        let isFull = conversations.count >= fullConversationList
        let lastListed = conversations.compactMap { VerbaRemote.date($0.lastMessageAt) }.min()
        let deskIDs = desks.map { Set((($0.slackChannels ?? []) + ($0.slackPrivateChannels ?? []) + ($0.slackDirectChannels ?? [])).map(\.id)) }
        return saved.compactMap { key, info in
            if let channelID = VerbaSavedPlace.channelID(of: key) {
                guard let deskIDs, !deskIDs.contains(channelID) else { return nil }
                return key
            }
            guard !listed.contains(key) else { return nil }
            if isFull {
                guard let newest = info.newest, let lastListed, newest > lastListed else { return nil }
            }
            return key
        }
    }

    static func isRefusal(_ error: Error) -> Bool {
        guard case .rejected(_, let statusCode)? = error as? APIError else { return false }
        return statusCode == 403 || statusCode == 404
    }
}

import Foundation

struct VerbaLiveSlackMessage: Equatable, Sendable {
    let channelID: Int
    let ts: String
    let isNew: Bool
    let movesCounts: Bool
    let isThreadReply: Bool
    let isSystemOrDeleted: Bool
    let authorUserID: Int?
    let sentAt: Date?
    let mentionsMe: Bool

    private static let kindChanged = "changed"
    private static let kindNew = "new"

    init?(payload: [String: Any], myUserID: Int) {
        guard let channelID = Self.int(payload["channel_id"]) else { return nil }
        self.channelID = channelID
        let kind = payload["kind"] as? String
        movesCounts = kind != Self.kindChanged
        isNew = kind == Self.kindNew
        let message = payload["message"] as? [String: Any]
        guard let message else { return nil }
        let ts = Self.text(message["ts"]) ?? Self.text(payload["ts"]) ?? ""
        self.ts = ts
        let threadTS = Self.text(message["thread_ts"])
        isThreadReply = threadTS != nil && threadTS != ts && !Self.flag(message["is_broadcast"])
        isSystemOrDeleted = Self.flag(message["is_system"]) || Self.flag(message["is_deleted"])
        authorUserID = Self.int((message["author"] as? [String: Any])?["user_id"])
        sentAt = VerbaRemote.date(Self.text(message["sent_at"]))
        mentionsMe = Self.mentions(message["nodes"], myUserID: myUserID)
    }

    var key: String { "\(channelID):\(ts)" }

    static func mentions(_ node: Any?, myUserID: Int) -> Bool {
        if let nodes = node as? [Any] {
            return nodes.contains { mentions($0, myUserID: myUserID) }
        }
        guard let object = node as? [String: Any] else { return false }
        if isMention(object, myUserID: myUserID) { return true }
        return object.values.contains { value in
            (value is [Any] || value is [String: Any]) && mentions(value, myUserID: myUserID)
        }
    }

    private static func isMention(_ node: [String: Any], myUserID: Int) -> Bool {
        switch node["type"] as? String {
        case "user": int(node["user_id"]) == myUserID
        case "broadcast": ["here", "channel"].contains(node["range"] as? String ?? "")
        default: false
        }
    }

    private static func int(_ value: Any?) -> Int? {
        if let number = value as? Int { return number }
        if let number = value as? Double { return Int(number) }
        if let text = value as? String { return Int(text) }
        return nil
    }

    private static func text(_ value: Any?) -> String? {
        if let text = value as? String { return text }
        if let number = value as? Double { return String(number) }
        if let number = value as? Int { return String(number) }
        return nil
    }

    private static func flag(_ value: Any?) -> Bool {
        if let flag = value as? Bool { return flag }
        if let text = value as? String { return text == "true" || text == "1" }
        if let number = value as? Int { return number != 0 }
        return false
    }
}

enum VerbaLiveSlackCount {
    static let rememberedKeys = 200

    static func counted(_ chat: VerbaChat, message: VerbaLiveSlackMessage, myUserID: Int, isBeingRead: Bool) -> VerbaChat {
        var counted = chat
        if let sentAt = message.sentAt {
            counted.lastMessageAt = sentAt
        }
        guard !message.isThreadReply, !message.isSystemOrDeleted else { return chat }
        let isMine = message.authorUserID == myUserID
        guard !isMine, !isBeingRead else { return counted }
        counted.unread += 1
        if message.mentionsMe, chat.countsMentions, !chat.isMuted {
            counted.badge += 1
            counted.hasMention = true
        }
        return counted
    }
}

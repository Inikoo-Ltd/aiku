import Foundation

struct VerbaPushMessage: Equatable, Sendable {
    static let verbaType = "verba"
    static let callType = "verba_call"

    let type: String?
    let kind: String?
    let conversationULID: String?
    let messageID: Int?
    let callULID: String?
    let slackChannelID: Int?
    let isMeeting: Bool
    let isInThread: Bool
    let threadTS: String?

    init(userInfo: [AnyHashable: Any]) {
        type = Self.text(userInfo["type"])
        kind = Self.text(userInfo["kind"])
        conversationULID = Self.text(userInfo["conversation"])
        messageID = Self.text(userInfo["message_id"]).flatMap { Int($0) }
        callULID = Self.text(userInfo["call"])
        slackChannelID = Self.text(userInfo["slack_channel"]).flatMap { Int($0) }
        isMeeting = Self.text(userInfo["is_meeting"]) == "1"
        isInThread = Self.text(userInfo["in_thread"]) == "1"
        threadTS = Self.text(userInfo["thread_ts"])
    }

    var isVerba: Bool {
        type == Self.verbaType || type == Self.callType
    }

    var isCall: Bool {
        type == Self.callType
    }

    var joinsMeeting: Bool {
        isCall && isMeeting && (kind == "call" || kind == "meeting_started")
    }

    private static func text(_ value: Any?) -> String? {
        switch value {
        case let text as String: text.isEmpty ? nil : text
        case let number as NSNumber: number.stringValue
        default: nil
        }
    }
}

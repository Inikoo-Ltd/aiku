import Foundation
import Testing
@testable import Verba

@Suite struct VerbaLiveSlackMessageTests {
    private let me = 7

    private func payload(kind: String = "new", channel: Int = 42, ts: String = "1700000000.000100", threadTS: String? = nil, isBroadcast: Bool = false, author: Int = 9, nodes: [[String: Any]] = [], isSystem: Bool = false, isDeleted: Bool = false, sentAt: String? = "2026-12-29T10:15:00+00:00") -> [String: Any] {
        var message: [String: Any] = ["ts": ts, "author": ["user_id": author], "nodes": nodes, "is_system": isSystem, "is_deleted": isDeleted, "is_broadcast": isBroadcast]
        if let threadTS { message["thread_ts"] = threadTS }
        if let sentAt { message["sent_at"] = sentAt }
        return ["channel_id": channel, "kind": kind, "ts": ts, "message": message]
    }

    private func desk(unread: Int = 0, badge: Int = 0, isMuted: Bool = false, countsMentions: Bool = true) -> VerbaChat {
        VerbaChat(id: "slack-42", title: "warehouse", kind: .desk(isPrivate: false), unread: unread, hasMention: badge > 0, isMuted: isMuted, slackChannelID: 42, badge: badge, countsMentions: countsMentions)
    }

    @Test func aNewMessageFromSomeoneElseCountsOnce() throws {
        let message = try #require(VerbaLiveSlackMessage(payload: payload(), myUserID: me))
        let counted = VerbaLiveSlackCount.counted(desk(), message: message, myUserID: me, isBeingRead: false)
        #expect(counted.unread == 1)
        #expect(counted.badge == 0)
        #expect(counted.hasMention == false)
        #expect(counted.lastMessageAt != nil)
        #expect(message.key == "42:1700000000.000100")
    }

    @Test func aMentionOfMeAddsToTheBadgeUnlessMutedOrNotCounted() throws {
        let nodes: [[String: Any]] = [["type": "paragraph", "children": [["type": "text", "text": "hi "], ["type": "user", "user_id": me]]]]
        let message = try #require(VerbaLiveSlackMessage(payload: payload(nodes: nodes), myUserID: me))
        #expect(message.mentionsMe)
        let counted = VerbaLiveSlackCount.counted(desk(), message: message, myUserID: me, isBeingRead: false)
        #expect(counted.badge == 1)
        #expect(counted.hasMention)
        #expect(VerbaLiveSlackCount.counted(desk(isMuted: true), message: message, myUserID: me, isBeingRead: false).badge == 0)
        #expect(VerbaLiveSlackCount.counted(desk(countsMentions: false), message: message, myUserID: me, isBeingRead: false).badge == 0)
    }

    @Test func hereAndChannelCountAsMentions() throws {
        let nodes: [[String: Any]] = [["type": "broadcast", "range": "channel"]]
        let message = try #require(VerbaLiveSlackMessage(payload: payload(nodes: nodes), myUserID: me))
        #expect(message.mentionsMe)
        #expect(VerbaLiveSlackMessage.mentions([["type": "broadcast", "range": "everyone"]], myUserID: me) == false)
    }

    @Test func myOwnMessageAndTheChatBeingReadOnlyMoveTheTime() throws {
        let mine = try #require(VerbaLiveSlackMessage(payload: payload(author: me), myUserID: me))
        let countedMine = VerbaLiveSlackCount.counted(desk(unread: 2), message: mine, myUserID: me, isBeingRead: false)
        #expect(countedMine.unread == 2)
        #expect(countedMine.lastMessageAt != nil)
        let theirs = try #require(VerbaLiveSlackMessage(payload: payload(), myUserID: me))
        let countedWhileReading = VerbaLiveSlackCount.counted(desk(unread: 2), message: theirs, myUserID: me, isBeingRead: true)
        #expect(countedWhileReading.unread == 2)
        #expect(countedWhileReading.lastMessageAt != nil)
    }

    @Test func threadRepliesSystemLinesAndDeletionsChangeNothing() throws {
        let reply = try #require(VerbaLiveSlackMessage(payload: payload(ts: "2.0", threadTS: "1.0"), myUserID: me))
        #expect(reply.isThreadReply)
        #expect(VerbaLiveSlackCount.counted(desk(unread: 1), message: reply, myUserID: me, isBeingRead: false) == desk(unread: 1))
        let broadcastReply = try #require(VerbaLiveSlackMessage(payload: payload(ts: "2.0", threadTS: "1.0", isBroadcast: true), myUserID: me))
        #expect(broadcastReply.isThreadReply == false)
        let system = try #require(VerbaLiveSlackMessage(payload: payload(isSystem: true), myUserID: me))
        #expect(VerbaLiveSlackCount.counted(desk(), message: system, myUserID: me, isBeingRead: false) == desk())
        let deleted = try #require(VerbaLiveSlackMessage(payload: payload(isDeleted: true), myUserID: me))
        #expect(VerbaLiveSlackCount.counted(desk(), message: deleted, myUserID: me, isBeingRead: false) == desk())
    }

    @Test func aChangedMessageMovesNoCountsAndAnUnknownShapeIsNotReadable() throws {
        let changed = try #require(VerbaLiveSlackMessage(payload: payload(kind: "changed"), myUserID: me))
        #expect(changed.movesCounts == false)
        #expect(changed.isNew == false)
        #expect(VerbaLiveSlackMessage(payload: ["channel_id": 42, "kind": "new"], myUserID: me) == nil)
        #expect(VerbaLiveSlackMessage(payload: ["kind": "new", "message": [:]], myUserID: me) == nil)
    }
}

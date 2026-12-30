import Foundation
import Testing
@testable import Verba

struct VerbaSavedChatsTests {
    private struct Row: Equatable {
        let order: Int
        var text = ""
    }

    private func rows(_ orders: ClosedRange<Int>, text: String = "") -> [Row] {
        orders.map { Row(order: $0, text: text) }
    }

    @Test func aNewestPageThatOverlapsKeepsTheOlderMessages() {
        let joined = VerbaSavedPlace.joined(saved: rows(1...10, text: "old"), page: rows(8...12, text: "new"), isWholeChat: false) { $0.order }
        #expect(joined.map(\.order) == Array(1...12))
        #expect(joined.filter { $0.order >= 8 }.allSatisfy { $0.text == "new" })
    }

    @Test func aPageThatLeavesAGapDropsTheOlderMessages() {
        let joined = VerbaSavedPlace.joined(saved: rows(1...10), page: rows(20...25), isWholeChat: false) { $0.order }
        #expect(joined.map(\.order) == Array(20...25))
    }

    @Test func aWholeChatReplacesWhatWasSaved() {
        let joined = VerbaSavedPlace.joined(saved: rows(1...10), page: rows(5...7), isWholeChat: true) { $0.order }
        #expect(joined.map(\.order) == Array(5...7))
        #expect(VerbaSavedPlace.joined(saved: rows(1...3), page: [Row](), isWholeChat: true) { $0.order }.isEmpty)
    }

    @Test func aChatKeepsItsNewestTwoHundredMessages() {
        let joined = VerbaSavedPlace.joined(saved: rows(1...300), page: rows(290...310), isWholeChat: false) { $0.order }
        #expect(joined.count == VerbaSavedPlace.keptMessages)
        #expect(joined.first?.order == 111)
        #expect(joined.last?.order == 310)
    }

    @Test func placesAreKeyedByConversationOrDesk() {
        #expect(VerbaSavedPlace.key(ulid: "01JABC", channelID: nil) == "01JABC")
        #expect(VerbaSavedPlace.key(ulid: nil, channelID: 42) == "slack-42")
        #expect(VerbaSavedPlace.key(ulid: "../x", channelID: nil) == nil)
        #expect(VerbaSavedPlace.channelID(of: "slack-42") == 42)
        #expect(VerbaSavedPlace.channelID(of: "01JABC") == nil)
    }

    @Test func aChatNotOpenedForSixtyDaysIsForgotten() {
        let now = Date()
        let recent = VerbaSavedChatInfo(openedAt: now.addingTimeInterval(-59 * 86_400), fetchedAt: now)
        let old = VerbaSavedChatInfo(openedAt: now.addingTimeInterval(-61 * 86_400), fetchedAt: now)
        #expect(!VerbaSavedPlace.isForgotten(recent, now: now))
        #expect(VerbaSavedPlace.isForgotten(old, now: now))
    }

    @Test func anUnchangedChatIsFetchedAgainOnlyAfterFiveMinutes() {
        let now = Date()
        let newest = now.addingTimeInterval(-600)
        let fetched = VerbaFetchedChat(newest: newest, at: now.addingTimeInterval(-60))
        #expect(VerbaRecentChats.isDue(nil, newest: newest, now: now))
        #expect(!VerbaRecentChats.isDue(fetched, newest: newest, now: now))
        #expect(VerbaRecentChats.isDue(fetched, newest: now, now: now))
        #expect(VerbaRecentChats.isDue(VerbaFetchedChat(newest: newest, at: now.addingTimeInterval(-301)), newest: newest, now: now))
    }

    @Test func theTwentyMostRecentlyActiveChatsAreKept() {
        let now = Date()
        var chats = (0..<25).map { index in
            var chat = VerbaChat(id: "dm-\(index)", title: "\(index)", kind: .group)
            chat.ulid = "ULID\(index)"
            chat.lastMessageAt = now.addingTimeInterval(TimeInterval(-index * 60))
            return chat
        }
        var archived = VerbaChat(id: "dm-archived", title: "archived", kind: .group)
        archived.ulid = "ARCHIVED"
        archived.isArchived = true
        archived.lastMessageAt = now
        var unjoined = VerbaChat(id: "slack-7", title: "public", kind: .desk(isPrivate: false), slackChannelID: 7)
        unjoined.isInList = false
        unjoined.lastMessageAt = now
        chats += [archived, unjoined]
        let due = VerbaRecentChats.due(chats, fetched: ["ULID0": VerbaFetchedChat(newest: chats[0].lastMessageAt, at: now)], following: ["ULID1"], now: now)
        #expect(due.count == 18)
        #expect(due.first?.id == "dm-2")
        #expect(!due.contains { $0.id == "dm-archived" || $0.id == "slack-7" || $0.id == "dm-20" })
    }

    @Test func olderMessagesScrolledToAreKeptWhenTheyMeetTheSavedCopy() {
        let saved = rows(51...100)
        #expect(VerbaSavedPlace.prepended(saved: saved, page: rows(1...50), before: 51) { $0.order }?.map(\.order) == Array(1...100))
        #expect(VerbaSavedPlace.prepended(saved: saved, page: rows(1...50), before: 60) { $0.order } == nil)
        #expect(VerbaSavedPlace.prepended(saved: rows(1...200), page: rows(-49...0), before: 1) { $0.order } == nil)
    }

    @Test func aLiveMessageIsKeptFromWhereTheChatIsFollowed() {
        let saved = rows(10...20, text: "old")
        #expect(VerbaSavedPlace.upserted(Row(order: 21), in: saved, followedFrom: 10) { $0.order }?.last?.order == 21)
        #expect(VerbaSavedPlace.upserted(Row(order: 15, text: "edited"), in: saved, followedFrom: nil) { $0.order }?.first { $0.order == 15 }?.text == "edited")
        #expect(VerbaSavedPlace.upserted(Row(order: 21), in: saved, followedFrom: nil) { $0.order } == nil)
        #expect(VerbaSavedPlace.upserted(Row(order: 5), in: saved, followedFrom: 10) { $0.order } == nil)
        #expect(VerbaSavedPlace.upserted(Row(order: 12, text: "new"), in: rows(10...11) + rows(13...14), followedFrom: 10) { $0.order }?.map(\.order) == [10, 11, 12, 13, 14])
    }

    @Test func chatsNoLongerListedAreForgotten() throws {
        let now = Date()
        let info = VerbaSavedChatInfo(openedAt: now, fetchedAt: now, newest: now)
        let saved = ["KEPT": info, "LEFT": info, "GONE": info, "slack-1": info, "slack-2": info]
        let conversations = try conversations(#"[{"ulid":"KEPT"},{"ulid":"LEFT","my_left_at":"2026-12-01T10:00:00Z"}]"#)
        let desks = VerbaAPISlackDesks(slackChannels: [VerbaAPISlackChannel(id: 1)])
        #expect(Set(VerbaRecentChats.unlisted(in: saved, conversations: conversations, desks: desks)) == ["LEFT", "GONE", "slack-2"])
        #expect(Set(VerbaRecentChats.unlisted(in: saved, conversations: conversations, desks: nil)) == ["LEFT", "GONE"])
    }

    @Test func aFullListForgetsOnlyChatsNewerThanItsLastChat() throws {
        let listed = (0..<VerbaRecentChats.fullConversationList).map { #"{"ulid":"L\#($0)","last_message_at":"2026-12-20T10:00:00Z"}"# }
        let conversations = try conversations("[" + listed.joined(separator: ",") + "]")
        let older = VerbaSavedChatInfo(openedAt: .now, fetchedAt: .now, newest: VerbaRemote.date("2026-12-01T10:00:00Z"))
        let newer = VerbaSavedChatInfo(openedAt: .now, fetchedAt: .now, newest: VerbaRemote.date("2026-12-25T10:00:00Z"))
        #expect(VerbaRecentChats.unlisted(in: ["OLDER": older, "NEWER": newer], conversations: conversations, desks: nil) == ["NEWER"])
    }

    @Test func onlyAikusOwnRefusalForgetsAChat() {
        #expect(VerbaRecentChats.isRefusal(APIError.rejected(message: "No access", statusCode: 403)))
        #expect(VerbaRecentChats.isRefusal(APIError.rejected(message: "Not found", statusCode: 404)))
        #expect(!VerbaRecentChats.isRefusal(APIError.http(statusCode: 403)))
        #expect(!VerbaRecentChats.isRefusal(APIError.offline))
    }

    @Test func savedAnswersReadBackAsTheyCame() throws {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let json = #"{"id":5,"body":"Hello","created_at":"2026-12-20T10:00:00Z","reactions":{"👍":[1,2]},"call":{"outcome":"missed","duration_seconds":12.5,"is_video":false,"note":null},"translations":{"7":"Halo"}}"#
        let message = try decoder.decode(VerbaAPIMessage.self, from: Data(json.utf8))
        let copy = try JSONDecoder().decode(VerbaAPIMessage.self, from: JSONEncoder().encode(message))
        #expect(copy == message)
    }

    @Test func theSavedCopyIsSealedAndErasedAtSignOut() async {
        let saved = VerbaSavedChats.shared
        let userID = 987_654
        let message = VerbaAPIMessage(id: 1)
        await saved.keepVerba([message], isWholeChat: true, slack: nil, in: "SAVEDTEST", of: userID, newest: .now, isOpened: true)
        #expect(await saved.chat("SAVEDTEST", of: userID)?.messages == [message])
        #expect(await saved.chat("SAVEDTEST", of: userID + 1) == nil)
        #expect(await saved.isFollowing("SAVEDTEST"))
        var edited = message
        edited.body = "Edited"
        await saved.arrived(verba: edited, in: "SAVEDTEST", of: userID)
        await saved.arrived(verba: VerbaAPIMessage(id: 2, replyTo: VerbaAPIReplyTo(id: 1)), in: "SAVEDTEST", of: userID)
        #expect(await saved.chat("SAVEDTEST", of: userID)?.messages.map(\.body) == ["Edited", nil])
        await saved.removeVerba(1, in: "SAVEDTEST", of: userID)
        let afterDelete = await saved.chat("SAVEDTEST", of: userID)?.messages
        #expect(afterDelete?.map(\.id) == [2])
        #expect(afterDelete?.first?.replyTo == nil)
        await saved.stopFollowingAll()
        #expect(await !saved.isFollowing("SAVEDTEST"))
        await saved.erase()
        #expect(await saved.chat("SAVEDTEST", of: userID) == nil)
        #expect(VerbaSavedChatsKey.existing() == nil)
    }

    private func conversations(_ json: String) throws -> [VerbaAPIConversation] {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode([VerbaAPIConversation].self, from: Data(json.utf8))
    }
}

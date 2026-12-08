import Foundation
import Testing
@testable import Aiku

private actor VerbaCalls {
    var pages: [[VerbaMessage]] = []
    var beforeIDs: [Int?] = []
    var sent: [VerbaOutgoing] = []
    var reads: [String] = []
    var reactions: [(Int, String)] = []
    var starredSaves: [[String]] = []
    var slackSends: [(String, String)] = []
    var slackReads: [String] = []
    var sendFailure: APIError?
    var reactFailure: APIError?
    var starFailure: APIError?
    var slackFailures: [APIError] = []

    init(pages: [[VerbaMessage]] = [], sendFailure: APIError? = nil, reactFailure: APIError? = nil, starFailure: APIError? = nil, slackFailures: [APIError] = []) {
        self.pages = pages
        self.sendFailure = sendFailure
        self.reactFailure = reactFailure
        self.starFailure = starFailure
        self.slackFailures = slackFailures
    }

    func nextPage(_ beforeID: Int?) -> [VerbaMessage] {
        beforeIDs.append(beforeID)
        return pages.isEmpty ? [] : pages.removeFirst()
    }

    func recordSend(_ outgoing: VerbaOutgoing) throws -> VerbaMessage {
        sent.append(outgoing)
        if let sendFailure { throw sendFailure }
        return VerbaMessage(id: 900, conversationUlid: "U1", userId: 1, userName: "Artha", parentId: outgoing.parentID, body: outgoing.body, createdAt: "2026-12-07T10:00:00.000000Z")
    }

    func recordRead(_ ulid: String) { reads.append(ulid) }

    func recordReaction(_ id: Int, _ emoji: String) throws {
        reactions.append((id, emoji))
        if let reactFailure { throw reactFailure }
    }

    func recordStarred(_ starred: [String]) throws -> VerbaSettings {
        starredSaves.append(starred)
        if let starFailure { throw starFailure }
        return VerbaSettings(userId: 1, starred: starred)
    }

    func recordSlackSend(_ text: String, _ key: String) throws {
        slackSends.append((text, key))
        if !slackFailures.isEmpty { throw slackFailures.removeFirst() }
    }

    func recordSlackRead(_ ts: String) { slackReads.append(ts) }
}

private func message(_ id: Int, from userID: Int = 2, body: String? = nil, reactions: [String: [Int]] = [:]) -> VerbaMessage {
    VerbaMessage(id: id, conversationUlid: "U1", userId: userID, userName: userID == 1 ? "Artha" : "Sarah Lee", body: body ?? "Message \(id)", reactions: reactions, createdAt: "2026-12-07T09:\(String(format: "%02d", id % 60)):00.000000Z")
}

private func service(_ calls: VerbaCalls, settings: VerbaSettings = VerbaSettings(userId: 1), conversations: [VerbaConversation] = [], desks: VerbaSlackDesks = VerbaSlackDesks()) -> VerbaService {
    var service = VerbaService.unavailable
    service.settings = { settings }
    service.conversations = { VerbaConversationList(data: conversations) }
    service.slackDesks = { desks }
    service.coworkers = { [VerbaCoworker(id: 2, name: "Sarah Lee", lastActiveAt: Int(Date.now.timeIntervalSince1970))] }
    service.markDelivered = {}
    service.messages = { _, beforeID in await calls.nextPage(beforeID) }
    service.send = { _, outgoing in try await calls.recordSend(outgoing) }
    service.markRead = { await calls.recordRead($0) }
    service.typing = { _ in }
    service.react = { try await calls.recordReaction($0, $1) }
    service.saveStarred = { try await calls.recordStarred($0) }
    service.slackMessages = { channelID, _ in
        VerbaSlackMessagePage(
            channel: VerbaSlackChannelHeader(id: channelID, name: "warehouse", memberCount: 4, write: VerbaSlackWrite(allowed: true)),
            data: [VerbaSlackMessage(id: 2, ts: "1733565600.000200", text: "Second"), VerbaSlackMessage(id: 1, ts: "1733565500.000100", text: "First")]
        )
    }
    service.sendSlack = { _, text, key in try await calls.recordSlackSend(text, key) }
    service.markSlackRead = { _, ts in await calls.recordSlackRead(ts) }
    return service
}

private func decoded<Value: Decodable>(_ type: Value.Type, _ json: String) throws -> Value {
    let decoder = JSONDecoder()
    decoder.keyDecodingStrategy = .convertFromSnakeCase
    return try decoder.decode(type, from: Data(json.utf8))
}

private let direct = VerbaConversation(
    ulid: "U1", type: "dm",
    participants: [VerbaParticipant(id: 1, name: "Artha", handle: "artha"), VerbaParticipant(id: 2, name: "Sarah Lee", handle: "sarah")],
    lastMessageAt: "2026-12-07T09:00:00.000000Z", lastMessage: "Pallet is ready", lastMessageUserId: 2, unreadCount: 2
)

private let team = VerbaConversation(ulid: "U2", type: "group", name: "Packers", participants: [VerbaParticipant(id: 1, name: "Artha"), VerbaParticipant(id: 3, name: "Budi Santoso")], lastMessageAt: "2026-12-06T09:00:00.000000Z", lastMessage: "On it", lastMessageUserId: 3, team: VerbaTeam())

private let desk = VerbaConversation(ulid: "U3", type: "group", name: "Warehouse news", isOpen: true, lastMessageAt: "2026-12-05T09:00:00.000000Z", unreadCount: 1, isMuted: true)

private let ops = VerbaConversation(ulid: "U4", type: "group", contextType: "DeliveryNote", contextId: 77, contextLabel: "AR24811", lastMessageAt: "2026-12-07T08:00:00.000000Z", unreadCount: 3)

private let left = VerbaConversation(ulid: "U5", type: "dm", myLeftAt: "2026-12-01T00:00:00Z", unreadCount: 9)

@MainActor
struct VerbaTests {
    @Test func endpointsUseTheMobileVerbaRoutes() throws {
        #expect(Endpoint.verbaConversations.path == "mobile/verba/conversations")
        #expect(Endpoint.verbaMessages(ulid: "U1", beforeID: 40).queryItems == [URLQueryItem(name: "before_id", value: "40")])
        #expect(Endpoint.verbaMessages(ulid: "U1", beforeID: nil).queryItems.isEmpty)
        #expect(Endpoint.verbaRead(ulid: "U1").path == "mobile/verba/conversations/U1/read")
        #expect(Endpoint.verbaRead(ulid: "U1").method == .post)
        #expect(Endpoint.verbaReact(messageID: 5, emoji: "👍").body.flatMap { String(data: $0, encoding: .utf8) } == #"{"emoji":"👍"}"#)
        #expect(Endpoint.verbaStarred(["dm-U1"]).method == .patch)
        #expect(Endpoint.verbaStarred(["dm-U1"]).body.flatMap { String(data: $0, encoding: .utf8) } == #"{"desk_starred":["dm-U1"]}"#)
        #expect(Endpoint.verbaStartDirect(userID: 2).body.flatMap { String(data: $0, encoding: .utf8) } == #"{"user_ids":[2]}"#)
        let slack = try #require(Endpoint.verbaSlackSend(channelID: 9, text: "Hi", idempotencyKey: "K1").body.flatMap { String(data: $0, encoding: .utf8) })
        #expect(slack.contains(#""idempotency_key":"K1""#))
        #expect(Endpoint.verbaSlackMessages(channelID: 9, cursor: "C2").queryItems == [URLQueryItem(name: "cursor", value: "C2")])
    }

    @Test func sendingIsAMultipartFormWithTheReplyAndAttachments() throws {
        let photo = VerbaUpload(name: "photo-1.jpg", mimeType: "image/jpeg", data: Data([0xFF, 0xD8, 0xFF]))
        let endpoint = Endpoint.verbaSend(ulid: "U1", VerbaOutgoing(body: "Look", parentID: 44, attachments: [photo]))
        let body = try #require(endpoint.body.map { String(decoding: $0, as: UTF8.self) })

        #expect(endpoint.path == "mobile/verba/conversations/U1/messages")
        #expect(endpoint.contentType?.hasPrefix("multipart/form-data; boundary=") == true)
        #expect(body.contains("name=\"body\"\r\n\r\nLook"))
        #expect(body.contains("name=\"parent_id\"\r\n\r\n44"))
        #expect(body.contains("name=\"attachments[]\"; filename=\"photo-1.jpg\""))
        #expect(endpoint.timeout == 120)
        #expect(Endpoint.verbaSend(ulid: "U1", VerbaOutgoing(body: "Hi")).timeout == nil)
    }

    @Test func mediaLinksToTheWebAreReadThroughTheMobileAPI() {
        #expect(VerbaPath.media("https://app.aiku.io/vx/messages/5/attachments/0") == "mobile/verba/messages/5/attachments/0")
        #expect(VerbaPath.media("https://app.aiku.io/vx/messages/5/voice") == "mobile/verba/messages/5/voice")
        #expect(VerbaPath.media("https://media.aiku.io/abc.png") == nil)
    }

    @Test func messagesDecodeWhateverShapeEmptyListsTake() throws {
        let empty = try decoded(VerbaMessage.self, #"{"id":5,"conversation_ulid":"U1","user_id":null,"user_name":"Slack bot","body":"Hi","translations":[],"reactions":[],"attachments":[],"call":null,"created_at":"2026-12-07T09:05:00.000000Z"}"#)
        #expect(empty.userId == 0)
        #expect(empty.reactions.isEmpty)
        #expect(empty.translations.isEmpty)
        #expect(empty.isCallEntry == false)

        let full = try decoded(VerbaMessage.self, #"{"id":6,"user_id":2,"reactions":{"👍":[1,2]},"translations":{"3":"Hola"},"reply_to":{"id":5,"user_id":1,"user_name":"Artha","text":"Hi"},"attachments":[{"id":"6-0","name":"label.pdf","is_image":false,"size":1200,"url":"https://app.aiku.io/vx/messages/6/attachments/0"},{"id":"6-1","name":"shelf.jpg","is_image":true,"url":"u"}],"file":null,"voice":{"url":"v","duration":14.2},"call":{"status":"ended"}}"#)
        #expect(full.reactions == ["👍": [1, 2]])
        #expect(full.translation == "Hola")
        #expect(full.replyTo?.userName == "Artha")
        #expect(full.imageAttachments.map(\.name) == ["shelf.jpg"])
        #expect(full.fileAttachments.map(\.name) == ["label.pdf"])
        #expect(full.voice?.duration == 14.2)
        #expect(full.isCallEntry)

        let listed = try decoded(VerbaMessage.self, #"{"id":7,"translations":["Bonjour"]}"#)
        #expect(listed.translation == "Bonjour")
    }

    @Test func listsAndSettingsDecode() throws {
        let list = try decoded(VerbaConversationList.self, #"{"data":[{"ulid":"U1","type":"dm","participants":[{"id":2,"name":"Sarah","handle":"sarah","avatar":null,"last_read_at":"2026-12-07T09:00:00.123456Z"}],"unread_count":2,"has_mention":true,"team":null}],"avatars":{"2":{"original":"a.png"},"3":null}}"#)
        #expect(list.data.first?.participants.first?.handle == "sarah")
        #expect(list.data.first?.hasMention == true)
        #expect(list.avatars["2"]?.url == "a.png")
        #expect(list.avatars["3"] == nil)

        let settings = try decoded(DataEnvelope<VerbaSettings>.self, #"{"data":{"user_id":1,"chat_name":"Artha","wallpaper":{"stored":{"style":"bubbles","own_side":"right","bubble_colour":"#123456"}},"starred":["dm-U1"],"nicknames":{"2":"Sar"},"join":{"dm":null,"ops":{"x":1},"web_url":"https://app.aiku.io/vx"}}}"#).value
        #expect(settings.isBubbles)
        #expect(settings.isOwnOnRight)
        #expect(settings.nickname(of: 2) == "Sar")
        #expect(settings.join.isPending)

        let desks = try decoded(DataEnvelope<VerbaSlackDesks>.self, #"{"data":{"slack_channels":[{"id":1,"name":"general","in_list":true,"unread_count":4,"unread_mentions":1}],"slack_private_channels":[{"id":1,"name":"general"},{"id":2,"name":"leads"}],"slack_direct_channels":[{"id":3,"name":"Budi","unread_count":1}],"slack_live_channel":"grp.slack.1"}}"#).value
        #expect(desks.everyChannel.map(\.id) == [1, 2])
        #expect(desks.everyChannel.last?.isPrivate == true)
        #expect(desks.directs.first?.isDirect == true)
        #expect(desks.everyChannel.first?.displayName == "#general")
    }

    @Test func slackMessagesFlattenTheirNodesToText() throws {
        let page = try decoded(VerbaSlackMessagePage.self, #"{"channel":{"id":4,"name":"general","write":{"allowed":false,"reason":"Read only"}},"data":[{"id":1,"ts":"1.2","author":{"name":"Budi"},"nodes":[{"type":"paragraph","children":[{"text":"Hi "},{"type":"user","name":"Sarah"},{"type":"emoji","name":"wave","unicode":"👋"}]}],"reactions":[{"name":"thumbsup","unicode":"👍","count":2}]}],"next_cursor":"C2"}"#)
        #expect(page.data.first?.text == "Hi @Sarah👋")
        #expect(page.data.first?.reactions.first?.label == "👍")
        #expect(page.channel?.write.allowed == false)
        #expect(page.nextCursor == "C2")
    }

    @Test func theHubSplitsChatsIntoSectionsAndCountsUnread() async {
        let desks = VerbaSlackDesks(
            channels: [VerbaSlackChannel(id: 10, name: "general", isInList: true, unreadCount: 5, unreadMentions: 1), VerbaSlackChannel(id: 11, name: "hidden", isInList: false)],
            directChannels: [VerbaSlackChannel(id: 12, name: "Budi", unreadCount: 2)]
        )
        let hub = VerbaHubStore(service: service(VerbaCalls(), conversations: [direct, team, desk, ops, left], desks: desks))
        await hub.refresh()

        #expect(hub.opsConversations.map(\.ulid) == ["U4"])
        #expect(hub.verbConversations.map(\.ulid) == ["U1", "U2"])
        #expect(hub.deskConversations.map(\.ulid) == ["U3"])
        #expect(hub.deskChannels.map(\.id) == [10])
        #expect(hub.unreadOps == 1)
        #expect(hub.unreadVerbs == 2)
        #expect(hub.unreadDesks == 2)
        #expect(hub.unreadChats == 5)
        #expect(hub.title(of: direct) == "Sarah Lee")
        #expect(hub.title(of: ops) == "AR24811")
        #expect(hub.existingDirect(with: 2)?.ulid == "U1")
        #expect(hub.existingDirect(with: 3) == nil)

        hub.markedRead("U1")
        #expect(hub.unreadVerbs == 1)
    }

    @Test func starredChatsComeFirstAndAFailedStarIsTakenBack() async {
        let calls = VerbaCalls(starFailure: .offline)
        let hub = VerbaHubStore(service: service(calls, conversations: [direct, team]))
        await hub.refresh()
        #expect(hub.sorted([direct, team]).map(\.ulid) == ["U1", "U2"])

        let result = await hub.toggleStar("dm-U2")
        #expect(result == nil)
        #expect(hub.starred.isEmpty)
        #expect(await calls.starredSaves == [["dm-U2"]])

        let saving = VerbaHubStore(service: service(VerbaCalls(), conversations: [direct, team]))
        await saving.refresh()
        #expect(await saving.toggleStar("dm-U2") == true)
        #expect(saving.sorted([direct, team]).map(\.ulid) == ["U2", "U1"])
    }

    @Test func aFailedRefreshKeepsWhatWasShownAndSignOutForgetsIt() async {
        let hub = VerbaHubStore(service: service(VerbaCalls(), conversations: [direct]))
        await hub.refresh()
        var failing = service(VerbaCalls(), conversations: [direct])
        failing.conversations = { throw APIError.offline }
        let offline = VerbaHubStore(service: failing)
        await offline.refresh()
        #expect(offline.loadError?.message == "Verba needs internet. Check Wi-Fi and try again.")
        #expect(offline.hasLoaded)

        #expect(hub.conversations.count == 1)
        hub.reset()
        #expect(hub.conversations.isEmpty)
        #expect(hub.hasLoaded == false)
        #expect(hub.settings == nil)
    }

    @Test func openingAChatLoadsThePageAndMarksItRead() async {
        let calls = VerbaCalls(pages: [(1...50).map { message($0) }, [message(0)]])
        let store = VerbaChatStore(ulid: "U1", service: service(calls))
        var readIn: [String] = []
        store.onRead = { readIn.append($0) }
        await store.load()

        #expect(store.messages.count == 50)
        #expect(store.hasOlder)
        #expect(await calls.reads == ["U1"])
        #expect(readIn == ["U1"])

        await store.loadOlder()
        #expect(store.messages.first?.id == 0)
        #expect(store.hasOlder == false)
        #expect(await calls.beforeIDs == [nil, 1])
    }

    @Test func sendingCarriesTheReplyAndAttachmentsThenClearsTheComposer() async {
        let calls = VerbaCalls(pages: [[message(1)]])
        let store = VerbaChatStore(ulid: "U1", service: service(calls))
        await store.load()
        store.replyTo = store.messages.first
        store.add([VerbaUpload(name: "shelf.jpg", mimeType: "image/jpeg", data: Data([1]))])
        store.draft = "  Here it is  "
        await store.send()

        let sent = await calls.sent
        #expect(sent.first?.body == "Here it is")
        #expect(sent.first?.parentID == 1)
        #expect(sent.first?.attachments.map(\.name) == ["shelf.jpg"])
        #expect(store.messages.last?.id == 900)
        #expect(store.draft.isEmpty)
        #expect(store.attachments.isEmpty)
        #expect(store.replyTo == nil)
    }

    @Test func aMessageThatCouldNotBeSentStaysInTheComposer() async {
        let offline = VerbaChatStore(ulid: "U1", service: service(VerbaCalls(sendFailure: .offline)))
        offline.draft = "Hello"
        await offline.send()
        #expect(offline.draft == "Hello")
        #expect(offline.sendError == "No connection. Your message is still here, send it again when you have signal.")
        offline.draft = "Hello again"
        #expect(offline.sendError == nil)

        let refused = VerbaChatStore(ulid: "U1", service: service(VerbaCalls(sendFailure: .rejected(message: "You left this chat.", statusCode: 403))))
        refused.draft = "Hi"
        await refused.send()
        #expect(refused.sendError == "You left this chat.")

        let tooLarge = VerbaChatStore(ulid: "U1", service: service(VerbaCalls(sendFailure: .http(statusCode: 413))))
        tooLarge.add([VerbaUpload(name: "big.mov", mimeType: "video/quicktime", data: Data(count: 10))])
        await tooLarge.send()
        #expect(tooLarge.tooBig?.name == "big.mov")
        #expect(tooLarge.attachments.count == 1)
    }

    @Test func attachmentsKeepToTheServerLimits() {
        let store = VerbaChatStore(ulid: "U1", service: service(VerbaCalls()))
        let photos = (1...6).map { VerbaUpload(name: "p\($0).jpg", mimeType: "image/jpeg", data: Data([1])) }
        store.add(photos)
        #expect(store.attachments.count == VerbaUpload.maxCount)
        #expect(store.canAddAttachments == false)

        let other = VerbaChatStore(ulid: "U1", service: service(VerbaCalls()))
        other.add([
            VerbaUpload(name: "huge.pdf", mimeType: "application/pdf", data: Data(count: VerbaUpload.fileMaxBytes + 1)),
            VerbaUpload(name: "tool.exe", mimeType: "application/octet-stream", data: Data([1])),
            VerbaUpload(name: "clip.mov", mimeType: "video/quicktime", data: Data(count: VerbaUpload.fileMaxBytes + 1)),
        ])
        #expect(other.attachments.map(\.name) == ["clip.mov"])
        #expect(other.tooBig?.name == "huge.pdf")
        #expect(other.sendError != nil)
    }

    @Test func aReactionShowsAtOnceAndIsTakenBackWhenRefused() async {
        let calls = VerbaCalls(pages: [[message(1, reactions: ["👍": [2]])]], reactFailure: .offline)
        let store = VerbaChatStore(ulid: "U1", service: service(calls))
        await store.load()
        await store.react(store.messages[0], emoji: "👍", myID: 1)

        #expect(store.messages[0].reactions == ["👍": [2]])
        #expect(await calls.reactions.first?.1 == "👍")
        #expect(VerbaReactions.toggled(["👍": [2]], emoji: "👍", by: 1) == ["👍": [2, 1]])
        #expect(VerbaReactions.toggled(["👍": [1]], emoji: "👍", by: 1).isEmpty)
    }

    @Test func liveMessagesJoinTheChatAndOthersAreMarkedRead() async {
        let calls = VerbaCalls(pages: [[message(1)]])
        let store = VerbaChatStore(ulid: "U1", service: service(calls), sleep: { _ in })
        await store.load()

        let incoming = #"{"id":2,"conversation_ulid":"U1","user_id":2,"user_name":"Sarah","body":"New","reactions":[],"translations":[]}"#
        await store.receive(LiveEvent(channel: "private-grp.personal.1", event: "staff-message", data: incoming), myID: 1)
        #expect(store.messages.map(\.id) == [1, 2])
        #expect(await calls.reads == ["U1", "U1"])

        let elsewhere = #"{"id":3,"conversation_ulid":"U9","user_id":2,"body":"Other"}"#
        await store.receive(LiveEvent(channel: "private-grp.personal.1", event: "staff-message", data: elsewhere), myID: 1)
        #expect(store.messages.map(\.id) == [1, 2])

        await store.receive(LiveEvent(channel: "private-grp.personal.1", event: "staff-typing", data: #"{"conversation_ulid":"U1","user_id":2,"user_name":"Sarah"}"#), myID: 1)
        #expect(store.typists.map(\.userID) == [2])
        await store.receive(LiveEvent(channel: "private-grp.personal.1", event: "staff-typing", data: #"{"conversation_ulid":"U1","user_id":1,"user_name":"Artha"}"#), myID: 1)
        #expect(store.typists.count == 1)
    }

    @Test func mentionsCompleteFromTheChatsParticipants() {
        let people = [VerbaParticipant(id: 2, name: "Sarah Lee", handle: "sarah"), VerbaParticipant(id: 3, name: "Budi", handle: "budi")]
        #expect(VerbaMention.query(in: "Ask @sa") == "sa")
        #expect(VerbaMention.query(in: "Ask sarah") == nil)
        #expect(VerbaMention.query(in: "Line one\n@") == "")
        #expect(VerbaMention.suggestions(for: "lee", in: people).map(\.id) == [2])
        #expect(VerbaMention.suggestions(for: "", in: people).count == 2)
        #expect(VerbaMention.inserting("sarah", into: "Ask @sa") == "Ask @sarah ")
    }

    @Test func readTicksFollowTheOtherPeople() {
        let mine = VerbaMessage(id: 1, userId: 1, createdAt: "2026-12-07T09:00:00.000000Z")
        func chat(read: String?, delivered: String?) -> VerbaConversation {
            VerbaConversation(ulid: "U1", participants: [VerbaParticipant(id: 1), VerbaParticipant(id: 2, lastReadAt: read, lastDeliveredAt: delivered)])
        }
        #expect(VerbaTick.of(mine, in: chat(read: nil, delivered: nil), myID: 1) == .sent)
        #expect(VerbaTick.of(mine, in: chat(read: nil, delivered: "2026-12-07T09:00:01.000000Z"), myID: 1) == .delivered)
        #expect(VerbaTick.of(mine, in: chat(read: "2026-12-07T09:05:00.000000Z", delivered: nil), myID: 1) == .read)
    }

    @Test func aSlackDeskLoadsOldestFirstMarksReadAndRetriesWithTheSameKey() async {
        let calls = VerbaCalls(slackFailures: [.offline])
        let store = VerbaSlackChatStore(channelID: 9, service: service(calls), makeKey: { UUID().uuidString })
        await store.load()

        #expect(store.messages.map(\.text) == ["First", "Second"])
        #expect(store.channel?.title == "#warehouse")
        #expect(await calls.slackReads == ["1733565600.000200"])

        store.draft = "Truck is here"
        await store.send()
        #expect(store.draft == "Truck is here")
        #expect(store.sendError != nil)
        await store.send()
        let sends = await calls.slackSends
        #expect(sends.count == 2)
        #expect(sends[0].1 == sends[1].1)
        #expect(store.draft.isEmpty)
    }

    @Test func datesAndLabels() {
        #expect(VerbaFormat.date("2026-12-07T09:05:00.000000Z") != nil)
        #expect(VerbaFormat.date("2026-12-07T09:05:00+00:00") != nil)
        #expect(VerbaFormat.date("2026-12-07 09:05:00") != nil)
        #expect(VerbaFormat.initials("Sarah Lee") == "SL")
        #expect(VerbaFormat.firstName("Sarah Lee") == "Sarah")
        let utc = TimeZone(identifier: "UTC")!
        let now = VerbaFormat.date("2026-12-07T12:00:00Z")!
        #expect(VerbaFormat.listLabel("2026-12-07T09:05:00.000000Z", now: now, timeZone: utc) == "09:05")
        #expect(VerbaFormat.listLabel("2026-12-06T09:05:00Z", now: now, timeZone: utc) == L10n.text("Yesterday"))
        #expect(VerbaFormat.isSameDay("2026-12-07T01:00:00Z", "2026-12-07T23:00:00Z", timeZone: utc))
        #expect(VerbaFiles.fileExtension(of: Data([0x4F, 0x67, 0x67, 0x53, 0, 0])) == "ogg")
        #expect(VerbaFiles.fileExtension(of: Data([0, 0, 0, 0x20, 0x66, 0x74, 0x79, 0x70, 0x4D])) == "m4a")
    }
}

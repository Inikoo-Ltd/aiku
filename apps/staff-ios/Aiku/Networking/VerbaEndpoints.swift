import Foundation

extension KeyedDecodingContainer {
    func lenient<Value: Decodable>(_ key: Key, or fallback: Value) -> Value {
        lenient(key) ?? fallback
    }

    func lenient<Value: Decodable>(_ key: Key) -> Value? {
        guard let value = try? decodeIfPresent(Value.self, forKey: key) else { return nil }
        return value
    }
}

indirect enum VerbaJSON: Decodable, Equatable, Sendable {
    case text(String)
    case number(Double)
    case flag(Bool)
    case list([VerbaJSON])
    case object([String: VerbaJSON])
    case null

    init(from decoder: Decoder) throws {
        let container = try decoder.singleValueContainer()
        if container.decodeNil() {
            self = .null
        } else if let value = try? container.decode(Bool.self) {
            self = .flag(value)
        } else if let value = try? container.decode(Double.self) {
            self = .number(value)
        } else if let value = try? container.decode(String.self) {
            self = .text(value)
        } else if let value = try? container.decode([VerbaJSON].self) {
            self = .list(value)
        } else {
            self = .object(try container.decode([String: VerbaJSON].self))
        }
    }

    subscript(key: String) -> VerbaJSON? {
        if case .object(let fields) = self { return fields[key] }
        return nil
    }

    var string: String? {
        if case .text(let value) = self { return value }
        return nil
    }

    var plainText: String {
        switch self {
        case .list(let items):
            return items.map(\.plainText).joined()
        case .object:
            let type = self["type"]?.string
            let name = self["name"]?.string
            if let text = self["text"]?.string { return text }
            if let label = self["label"]?.string { return label }
            if let type, Self.mentionTypes.contains(type), let name { return "@\(name)" }
            if type == "emoji" { return self["unicode"]?.string ?? ":\(name ?? ""):" }
            if type == "br" || type == "newline" { return "\n" }
            let children = Self.childKeys.compactMap { self[$0] }.map(\.plainText).joined()
            return children + (type.map(Self.blockTypes.contains) == true ? "\n" : "")
        default:
            return ""
        }
    }

    private static let mentionTypes: Set<String> = ["user", "mention", "channel", "usergroup"]
    private static let blockTypes: Set<String> = ["paragraph", "header", "quote", "list", "item", "context"]
    private static let childKeys = ["children", "elements", "nodes", "content", "items"]
}

struct VerbaAvatar: Decodable, Equatable, Sendable {
    var original: String?
    var original2x: String?

    var url: String? { original2x ?? original }

    private enum CodingKeys: String, CodingKey {
        case original, original2x
    }

    init(original: String? = nil, original2x: String? = nil) {
        self.original = original
        self.original2x = original2x
    }

    init(from decoder: Decoder) throws {
        if let single = try? decoder.singleValueContainer().decode(String.self) {
            original = single
            return
        }
        let container = try decoder.container(keyedBy: CodingKeys.self)
        original = container.lenient(.original)
        original2x = container.lenient(.original2x)
    }
}

struct VerbaParticipant: Decodable, Equatable, Identifiable, Sendable {
    let id: Int
    var name = ""
    var handle: String?
    var avatar: VerbaAvatar?
    var lastReadAt: String?
    var lastDeliveredAt: String?

    private enum CodingKeys: String, CodingKey {
        case id, name, handle, avatar, lastReadAt, lastDeliveredAt
    }

    init(id: Int, name: String = "", handle: String? = nil, avatar: VerbaAvatar? = nil, lastReadAt: String? = nil, lastDeliveredAt: String? = nil) {
        self.id = id
        self.name = name
        self.handle = handle
        self.avatar = avatar
        self.lastReadAt = lastReadAt
        self.lastDeliveredAt = lastDeliveredAt
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        name = container.lenient(.name, or: "")
        handle = container.lenient(.handle)
        avatar = container.lenient(.avatar)
        lastReadAt = container.lenient(.lastReadAt)
        lastDeliveredAt = container.lenient(.lastDeliveredAt)
    }
}

struct VerbaTeamCrest: Decodable, Equatable, Sendable {
    var colour: String?
    var initials: String?
}

struct VerbaTeam: Decodable, Equatable, Sendable {
    var crest: VerbaTeamCrest?
    var logo: VerbaAvatar?
    var isArchived = false

    private enum CodingKeys: String, CodingKey {
        case crest, logo, isArchived
    }

    init(crest: VerbaTeamCrest? = nil, logo: VerbaAvatar? = nil, isArchived: Bool = false) {
        self.crest = crest
        self.logo = logo
        self.isArchived = isArchived
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        crest = container.lenient(.crest)
        logo = container.lenient(.logo)
        isArchived = container.lenient(.isArchived, or: false)
    }
}

struct VerbaConversation: Decodable, Equatable, Identifiable, Sendable {
    let ulid: String
    var type = "dm"
    var name: String?
    var isOpen = false
    var contextType: String?
    var contextId: Int?
    var contextLabel: String?
    var participants: [VerbaParticipant] = []
    var myLeftAt: String?
    var lastMessageAt: String?
    var lastMessage: String?
    var lastMessageIsVoice = false
    var lastMessageUserId: Int?
    var unreadCount = 0
    var hasMention = false
    var isMuted = false
    var team: VerbaTeam?

    var id: String { ulid }
    var isOps: Bool { contextType != nil }
    var isDirect: Bool { type == "dm" }
    var starKey: String { "dm-\(ulid)" }

    private enum CodingKeys: String, CodingKey {
        case ulid, type, name, isOpen, contextType, contextId, contextLabel, participants, myLeftAt
        case lastMessageAt, lastMessage, lastMessageIsVoice, lastMessageUserId, unreadCount, hasMention, isMuted, team
    }

    init(
        ulid: String, type: String = "dm", name: String? = nil, isOpen: Bool = false, contextType: String? = nil, contextId: Int? = nil,
        contextLabel: String? = nil, participants: [VerbaParticipant] = [], myLeftAt: String? = nil, lastMessageAt: String? = nil,
        lastMessage: String? = nil, lastMessageIsVoice: Bool = false, lastMessageUserId: Int? = nil, unreadCount: Int = 0,
        hasMention: Bool = false, isMuted: Bool = false, team: VerbaTeam? = nil
    ) {
        self.ulid = ulid
        self.type = type
        self.name = name
        self.isOpen = isOpen
        self.contextType = contextType
        self.contextId = contextId
        self.contextLabel = contextLabel
        self.participants = participants
        self.myLeftAt = myLeftAt
        self.lastMessageAt = lastMessageAt
        self.lastMessage = lastMessage
        self.lastMessageIsVoice = lastMessageIsVoice
        self.lastMessageUserId = lastMessageUserId
        self.unreadCount = unreadCount
        self.hasMention = hasMention
        self.isMuted = isMuted
        self.team = team
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        ulid = try container.decode(String.self, forKey: .ulid)
        type = container.lenient(.type, or: "dm")
        name = container.lenient(.name)
        isOpen = container.lenient(.isOpen, or: false)
        contextType = container.lenient(.contextType)
        contextId = container.lenient(.contextId)
        contextLabel = container.lenient(.contextLabel)
        participants = container.lenient(.participants, or: [])
        myLeftAt = container.lenient(.myLeftAt)
        lastMessageAt = container.lenient(.lastMessageAt)
        lastMessage = container.lenient(.lastMessage)
        lastMessageIsVoice = container.lenient(.lastMessageIsVoice, or: false)
        lastMessageUserId = container.lenient(.lastMessageUserId)
        unreadCount = container.lenient(.unreadCount, or: 0)
        hasMention = container.lenient(.hasMention, or: false)
        isMuted = container.lenient(.isMuted, or: false)
        team = container.lenient(.team)
    }
}

struct VerbaConversationList: Decodable, Equatable, Sendable {
    var data: [VerbaConversation] = []
    var avatars: [String: VerbaAvatar] = [:]

    private enum CodingKeys: String, CodingKey {
        case data, avatars
    }

    init(data: [VerbaConversation] = [], avatars: [String: VerbaAvatar] = [:]) {
        self.data = data
        self.avatars = avatars
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        data = container.lenient(.data, or: [])
        let optionalAvatars: [String: VerbaAvatar?] = container.lenient(.avatars, or: [:])
        avatars = optionalAvatars.compactMapValues { $0 }
    }
}

struct VerbaReplyTo: Decodable, Equatable, Sendable {
    let id: Int
    var userId: Int?
    var userName: String?
    var text = ""

    private enum CodingKeys: String, CodingKey {
        case id, userId, userName, text
    }

    init(id: Int, userId: Int? = nil, userName: String? = nil, text: String = "") {
        self.id = id
        self.userId = userId
        self.userName = userName
        self.text = text
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        userId = container.lenient(.userId)
        userName = container.lenient(.userName)
        text = container.lenient(.text, or: "")
    }
}

struct VerbaFile: Decodable, Equatable, Identifiable, Sendable {
    var id = ""
    var name = ""
    var type: String?
    var size: Int?
    var isImage = false
    var isVideo = false
    var mime: String?
    var url = ""

    private enum CodingKeys: String, CodingKey {
        case id, name, type, size, isImage, isVideo, mime, url
    }

    init(id: String, name: String, type: String? = nil, size: Int? = nil, isImage: Bool = false, isVideo: Bool = false, mime: String? = nil, url: String = "") {
        self.id = id
        self.name = name
        self.type = type
        self.size = size
        self.isImage = isImage
        self.isVideo = isVideo
        self.mime = mime
        self.url = url
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = (container.lenient(.id) as String?) ?? (container.lenient(.id) as Int?).map(String.init) ?? ""
        name = container.lenient(.name, or: "")
        type = container.lenient(.type)
        size = container.lenient(.size)
        isImage = container.lenient(.isImage, or: false)
        isVideo = container.lenient(.isVideo, or: false)
        mime = container.lenient(.mime)
        url = container.lenient(.url, or: "")
    }
}

struct VerbaVoice: Decodable, Equatable, Sendable {
    var url = ""
    var duration: Double?

    private enum CodingKeys: String, CodingKey {
        case url, duration
    }

    init(url: String, duration: Double? = nil) {
        self.url = url
        self.duration = duration
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        url = container.lenient(.url, or: "")
        duration = container.lenient(.duration)
    }
}

struct VerbaMessage: Decodable, Equatable, Identifiable, Sendable {
    let id: Int
    var conversationUlid = ""
    var userId = 0
    var userName = ""
    var parentId: Int?
    var replyTo: VerbaReplyTo?
    var isImportant = false
    var isForwarded = false
    var body: String?
    var mentions: [Int] = []
    var translations: [String] = []
    var reactions: [String: [Int]] = [:]
    var image: VerbaAvatar?
    var file: VerbaFile?
    var attachments: [VerbaFile] = []
    var voice: VerbaVoice?
    var gifUrl: String?
    var isCallEntry = false
    var createdAt: String?

    private enum CodingKeys: String, CodingKey {
        case id, conversationUlid, userId, userName, parentId, replyTo, isImportant, isForwarded, body, mentions
        case translations, reactions, image, file, attachments, voice, gifUrl, call, createdAt
    }

    init(
        id: Int, conversationUlid: String = "", userId: Int = 0, userName: String = "", parentId: Int? = nil, replyTo: VerbaReplyTo? = nil,
        isImportant: Bool = false, isForwarded: Bool = false, body: String? = nil, mentions: [Int] = [], translations: [String] = [],
        reactions: [String: [Int]] = [:], image: VerbaAvatar? = nil, file: VerbaFile? = nil, attachments: [VerbaFile] = [],
        voice: VerbaVoice? = nil, gifUrl: String? = nil, isCallEntry: Bool = false, createdAt: String? = nil
    ) {
        self.id = id
        self.conversationUlid = conversationUlid
        self.userId = userId
        self.userName = userName
        self.parentId = parentId
        self.replyTo = replyTo
        self.isImportant = isImportant
        self.isForwarded = isForwarded
        self.body = body
        self.mentions = mentions
        self.translations = translations
        self.reactions = reactions
        self.image = image
        self.file = file
        self.attachments = attachments
        self.voice = voice
        self.gifUrl = gifUrl
        self.isCallEntry = isCallEntry
        self.createdAt = createdAt
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        conversationUlid = container.lenient(.conversationUlid, or: "")
        userId = container.lenient(.userId, or: 0)
        userName = container.lenient(.userName, or: "")
        parentId = container.lenient(.parentId)
        replyTo = container.lenient(.replyTo)
        isImportant = container.lenient(.isImportant, or: false)
        isForwarded = container.lenient(.isForwarded, or: false)
        body = container.lenient(.body)
        mentions = container.lenient(.mentions, or: [])
        let translationsByLanguage: [String: String]? = container.lenient(.translations)
        translations = translationsByLanguage.map { $0.sorted { $0.key < $1.key }.map(\.value) } ?? container.lenient(.translations, or: [])
        reactions = container.lenient(.reactions, or: [:])
        image = container.lenient(.image)
        file = container.lenient(.file)
        attachments = container.lenient(.attachments, or: [])
        voice = container.lenient(.voice)
        gifUrl = container.lenient(.gifUrl)
        isCallEntry = container.contains(.call) && (try? container.decodeNil(forKey: .call)) == false
        createdAt = container.lenient(.createdAt)
    }

    var translation: String? { translations.first { !$0.isEmpty } }
    var imageAttachments: [VerbaFile] { attachments.filter(\.isImage) }
    var fileAttachments: [VerbaFile] { [file].compactMap { $0 } + attachments.filter { !$0.isImage } }
}

struct VerbaMessagePage: Decodable, Sendable {
    var data: [VerbaMessage] = []

    private enum CodingKeys: String, CodingKey {
        case data
    }

    init(from decoder: Decoder) throws {
        data = try decoder.container(keyedBy: CodingKeys.self).lenient(.data, or: [])
    }
}

struct VerbaLook: Decodable, Equatable, Sendable {
    var style = "rows"
    var ownSide = "left"
    var bubbleColour = "theme"

    private enum CodingKeys: String, CodingKey {
        case style, ownSide, bubbleColour
    }

    init(style: String = "rows", ownSide: String = "left", bubbleColour: String = "theme") {
        self.style = style
        self.ownSide = ownSide
        self.bubbleColour = bubbleColour
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        style = container.lenient(.style, or: "rows")
        ownSide = container.lenient(.ownSide, or: "left")
        bubbleColour = container.lenient(.bubbleColour, or: "theme")
    }
}

struct VerbaWallpaperCatalogue: Decodable, Equatable, Sendable {
    var stored = VerbaLook()

    private enum CodingKeys: String, CodingKey {
        case stored
    }

    init(stored: VerbaLook = VerbaLook()) {
        self.stored = stored
    }

    init(from decoder: Decoder) throws {
        stored = try decoder.container(keyedBy: CodingKeys.self).lenient(.stored, or: VerbaLook())
    }
}

struct VerbaJoinState: Decodable, Equatable, Sendable {
    var isPending = false
    var webUrl: String?

    private enum CodingKeys: String, CodingKey {
        case dm, ops, webUrl
    }

    init(isPending: Bool = false, webUrl: String? = nil) {
        self.isPending = isPending
        self.webUrl = webUrl
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        let hasDirect = (try? container.decodeNil(forKey: .dm)) == false
        let hasOps = (try? container.decodeNil(forKey: .ops)) == false
        isPending = (container.contains(.dm) && hasDirect) || (container.contains(.ops) && hasOps)
        webUrl = container.lenient(.webUrl)
    }
}

struct VerbaSettings: Decodable, Equatable, Sendable {
    var userId = 0
    var chatName = ""
    var wallpaper = VerbaWallpaperCatalogue()
    var starred: [String] = []
    var nicknames: [String: String] = [:]
    var join = VerbaJoinState()

    var isBubbles: Bool { wallpaper.stored.style == "bubbles" }
    var isOwnOnRight: Bool { wallpaper.stored.ownSide == "right" }

    func isStarred(_ key: String) -> Bool { starred.contains(key) }

    func nickname(of userID: Int) -> String? {
        guard let nickname = nicknames[String(userID)]?.trimmingCharacters(in: .whitespacesAndNewlines), !nickname.isEmpty else { return nil }
        return nickname
    }

    private enum CodingKeys: String, CodingKey {
        case userId, chatName, wallpaper, starred, nicknames, join
    }

    init(userId: Int = 0, chatName: String = "", wallpaper: VerbaWallpaperCatalogue = VerbaWallpaperCatalogue(), starred: [String] = [], nicknames: [String: String] = [:], join: VerbaJoinState = VerbaJoinState()) {
        self.userId = userId
        self.chatName = chatName
        self.wallpaper = wallpaper
        self.starred = starred
        self.nicknames = nicknames
        self.join = join
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        userId = container.lenient(.userId, or: 0)
        chatName = container.lenient(.chatName, or: "")
        wallpaper = container.lenient(.wallpaper, or: VerbaWallpaperCatalogue())
        starred = container.lenient(.starred, or: [])
        nicknames = container.lenient(.nicknames, or: [:])
        join = container.lenient(.join, or: VerbaJoinState())
    }
}

struct VerbaPresenceStatus: Decodable, Equatable, Sendable {
    var emoji: String?
    var text: String?

    var label: String? {
        let joined = [emoji, text].compactMap { $0?.trimmingCharacters(in: .whitespacesAndNewlines) }.filter { !$0.isEmpty }.joined(separator: " ")
        return joined.isEmpty ? nil : joined
    }
}

struct VerbaCoworker: Decodable, Equatable, Identifiable, Sendable {
    static let activeWindow: TimeInterval = 15 * 60

    let id: Int
    var name = ""
    var avatar: VerbaAvatar?
    var lastActiveAt: Int?
    var slackActive = false
    var status: VerbaPresenceStatus?

    func isOnline(at now: Date) -> Bool {
        if slackActive { return true }
        guard let lastActiveAt else { return false }
        return now.timeIntervalSince1970 - TimeInterval(lastActiveAt) < Self.activeWindow
    }

    private enum CodingKeys: String, CodingKey {
        case id, name, avatar, lastActiveAt, slackActive, status
    }

    init(id: Int, name: String = "", avatar: VerbaAvatar? = nil, lastActiveAt: Int? = nil, slackActive: Bool = false, status: VerbaPresenceStatus? = nil) {
        self.id = id
        self.name = name
        self.avatar = avatar
        self.lastActiveAt = lastActiveAt
        self.slackActive = slackActive
        self.status = status
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        name = container.lenient(.name, or: "")
        avatar = container.lenient(.avatar)
        lastActiveAt = container.lenient(.lastActiveAt)
        slackActive = container.lenient(.slackActive, or: false)
        status = container.lenient(.status)
    }
}

struct VerbaCoworkerList: Decodable, Sendable {
    var data: [VerbaCoworker] = []

    private enum CodingKeys: String, CodingKey {
        case data
    }

    init(from decoder: Decoder) throws {
        data = try decoder.container(keyedBy: CodingKeys.self).lenient(.data, or: [])
    }
}

struct VerbaSlackChannel: Decodable, Equatable, Identifiable, Sendable {
    let id: Int
    var name: String?
    var isPrivate = false
    var isInList = true
    var unreadCount = 0
    var unreadMentions = 0
    var otherUserId: Int?
    var lastMessageAt: String?
    var lastMessage: String?
    var directType: String?

    var starKey: String { "slack-\(id)" }
    var isDirect: Bool { directType != nil }
    var displayName: String {
        guard let name else { return "" }
        return isPrivate ? name : "#\(name)"
    }

    private enum CodingKeys: String, CodingKey {
        case id, name, isPrivate, inList, unreadCount, unreadMentions, otherUserId, lastMessageAt, lastMessage, directType
    }

    init(id: Int, name: String? = nil, isPrivate: Bool = false, isInList: Bool = true, unreadCount: Int = 0, unreadMentions: Int = 0, otherUserId: Int? = nil, lastMessageAt: String? = nil, lastMessage: String? = nil, directType: String? = nil) {
        self.id = id
        self.name = name
        self.isPrivate = isPrivate
        self.isInList = isInList
        self.unreadCount = unreadCount
        self.unreadMentions = unreadMentions
        self.otherUserId = otherUserId
        self.lastMessageAt = lastMessageAt
        self.lastMessage = lastMessage
        self.directType = directType
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        name = container.lenient(.name)
        isPrivate = container.lenient(.isPrivate, or: false)
        isInList = container.lenient(.inList, or: true)
        unreadCount = container.lenient(.unreadCount, or: 0)
        unreadMentions = container.lenient(.unreadMentions, or: 0)
        otherUserId = container.lenient(.otherUserId)
        lastMessageAt = container.lenient(.lastMessageAt)
        lastMessage = container.lenient(.lastMessage)
        directType = container.lenient(.directType)
    }
}

struct VerbaSlackDesks: Decodable, Equatable, Sendable {
    var channels: [VerbaSlackChannel] = []
    var privateChannels: [VerbaSlackChannel] = []
    var directChannels: [VerbaSlackChannel] = []
    var liveChannel: String?

    var everyChannel: [VerbaSlackChannel] {
        var seen = Set<Int>()
        return (channels + privateChannels.map { channel in
            var marked = channel
            marked.isPrivate = true
            return marked
        }).filter { seen.insert($0.id).inserted }
    }

    var directs: [VerbaSlackChannel] {
        directChannels.map { channel in
            var marked = channel
            marked.isPrivate = true
            marked.directType = channel.directType ?? "mpim"
            return marked
        }
    }

    private enum CodingKeys: String, CodingKey {
        case slackChannels, slackPrivateChannels, slackDirectChannels, slackLiveChannel
    }

    init(channels: [VerbaSlackChannel] = [], privateChannels: [VerbaSlackChannel] = [], directChannels: [VerbaSlackChannel] = [], liveChannel: String? = nil) {
        self.channels = channels
        self.privateChannels = privateChannels
        self.directChannels = directChannels
        self.liveChannel = liveChannel
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        channels = container.lenient(.slackChannels, or: [])
        privateChannels = container.lenient(.slackPrivateChannels, or: [])
        directChannels = container.lenient(.slackDirectChannels, or: [])
        liveChannel = container.lenient(.slackLiveChannel)
    }
}

struct VerbaSlackWrite: Decodable, Equatable, Sendable {
    var allowed = false
    var reason: String?
}

struct VerbaSlackChannelHeader: Decodable, Equatable, Sendable {
    let id: Int
    var name: String?
    var isDirect = false
    var otherUserId: Int?
    var isPrivate = false
    var liveChannel: String?
    var memberCount = 0
    var write = VerbaSlackWrite()

    var title: String? {
        guard let name else { return nil }
        return isPrivate || isDirect ? name : "#\(name)"
    }

    private enum CodingKeys: String, CodingKey {
        case id, name, isDirect, otherUserId, isPrivate, liveChannel, memberCount, write
    }

    init(id: Int, name: String? = nil, isDirect: Bool = false, otherUserId: Int? = nil, isPrivate: Bool = false, liveChannel: String? = nil, memberCount: Int = 0, write: VerbaSlackWrite = VerbaSlackWrite()) {
        self.id = id
        self.name = name
        self.isDirect = isDirect
        self.otherUserId = otherUserId
        self.isPrivate = isPrivate
        self.liveChannel = liveChannel
        self.memberCount = memberCount
        self.write = write
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        name = container.lenient(.name)
        isDirect = container.lenient(.isDirect, or: false)
        otherUserId = container.lenient(.otherUserId)
        isPrivate = container.lenient(.isPrivate, or: false)
        liveChannel = container.lenient(.liveChannel)
        memberCount = container.lenient(.memberCount, or: 0)
        write = container.lenient(.write, or: VerbaSlackWrite())
    }
}

struct VerbaSlackAuthor: Decodable, Equatable, Sendable {
    var userId: Int?
    var name: String?
    var avatar: VerbaAvatar?
}

struct VerbaSlackReaction: Decodable, Equatable, Sendable {
    var name = ""
    var unicode: String?
    var count = 0

    var label: String { unicode ?? ":\(name):" }
}

struct VerbaSlackMessage: Decodable, Equatable, Identifiable, Sendable {
    let id: Int
    var ts = ""
    var isDeleted = false
    var isSystem = false
    var sentAt: String?
    var replyCount = 0
    var author = VerbaSlackAuthor()
    var text = ""
    var reactions: [VerbaSlackReaction] = []

    var order: Double { Double(ts) ?? 0 }

    private enum CodingKeys: String, CodingKey {
        case id, ts, isDeleted, isSystem, sentAt, replyCount, author, nodes, reactions
    }

    init(id: Int, ts: String = "", isDeleted: Bool = false, isSystem: Bool = false, sentAt: String? = nil, replyCount: Int = 0, author: VerbaSlackAuthor = VerbaSlackAuthor(), text: String = "", reactions: [VerbaSlackReaction] = []) {
        self.id = id
        self.ts = ts
        self.isDeleted = isDeleted
        self.isSystem = isSystem
        self.sentAt = sentAt
        self.replyCount = replyCount
        self.author = author
        self.text = text
        self.reactions = reactions
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        id = try container.decode(Int.self, forKey: .id)
        ts = container.lenient(.ts, or: "")
        isDeleted = container.lenient(.isDeleted, or: false)
        isSystem = container.lenient(.isSystem, or: false)
        sentAt = container.lenient(.sentAt)
        replyCount = container.lenient(.replyCount, or: 0)
        author = container.lenient(.author, or: VerbaSlackAuthor())
        text = (container.lenient(.nodes) as VerbaJSON?)?.plainText.trimmingCharacters(in: .whitespacesAndNewlines) ?? ""
        reactions = container.lenient(.reactions, or: [])
    }
}

struct VerbaSlackMessagePage: Decodable, Sendable {
    var channel: VerbaSlackChannelHeader?
    var data: [VerbaSlackMessage] = []
    var nextCursor: String?

    private enum CodingKeys: String, CodingKey {
        case channel, data, nextCursor
    }

    init(channel: VerbaSlackChannelHeader? = nil, data: [VerbaSlackMessage] = [], nextCursor: String? = nil) {
        self.channel = channel
        self.data = data
        self.nextCursor = nextCursor
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        channel = container.lenient(.channel)
        data = container.lenient(.data, or: [])
        nextCursor = container.lenient(.nextCursor)
    }
}

struct VerbaUpload: Equatable, Identifiable, Sendable {
    static let videoMaxBytes = 100 * 1024 * 1024
    static let fileMaxBytes = 25 * 1024 * 1024
    static let maxCount = 5
    static let videoExtensions: Set<String> = ["mp4", "m4v", "mov", "qt", "webm", "mkv", "avi", "3gp", "3g2", "mpeg", "mpg", "ogv", "wmv", "flv", "ts", "mts", "m2ts"]
    static let allowedExtensions: Set<String> = videoExtensions.union([
        "jpg", "jpeg", "png", "gif", "webp", "avif", "heic",
        "pdf", "doc", "docx", "xls", "xlsx", "csv", "ppt", "pptx", "odt", "ods", "odp", "rtf", "txt", "zip",
    ])

    let id: UUID
    let name: String
    let mimeType: String
    let data: Data

    init(name: String, mimeType: String, data: Data) {
        id = UUID()
        self.name = name
        self.mimeType = mimeType
        self.data = data
    }

    var fileExtension: String { (name as NSString).pathExtension.lowercased() }
    var isImage: Bool { mimeType.hasPrefix("image/") }
    var isVideo: Bool { mimeType.hasPrefix("video/") || Self.videoExtensions.contains(fileExtension) }
    var maxBytes: Int { isVideo ? Self.videoMaxBytes : Self.fileMaxBytes }
    var isTooBig: Bool { data.count > maxBytes }
    var isAllowed: Bool { Self.allowedExtensions.contains(fileExtension) }
}

struct VerbaOutgoing: Equatable, Sendable {
    var body: String?
    var parentID: Int?
    var attachments: [VerbaUpload] = []
}

private struct VerbaStarredBody: Encodable, Sendable {
    let deskStarred: [String]
}

private struct VerbaEmojiBody: Encodable, Sendable {
    let emoji: String
}

private struct VerbaForwardBody: Encodable, Sendable {
    let conversation: String
}

private struct VerbaNewConversationBody: Encodable, Sendable {
    let userIds: [Int]
}

private struct VerbaSlackSendBody: Encodable, Sendable {
    let text: String
    let idempotencyKey: String
}

private struct VerbaSlackReadBody: Encodable, Sendable {
    let ts: String
}

enum VerbaPath {
    static let root = "mobile/verba"

    static func of(_ path: String) -> String {
        "\(root)/\(path)"
    }

    static func media(_ url: String) -> String? {
        guard let range = url.range(of: "/vx/") else { return nil }
        let rest = url[range.upperBound...]
        guard !rest.isEmpty else { return nil }
        return of(String(rest))
    }
}

extension Endpoint {
    static let verbaSettings = Endpoint(path: VerbaPath.of("settings"))
    static let verbaConversations = Endpoint(path: VerbaPath.of("conversations"))
    static let verbaSlackDesks = Endpoint(path: VerbaPath.of("slack-desks"))
    static let verbaCoworkers = Endpoint(path: VerbaPath.of("coworkers"))
    static let verbaDelivered = Endpoint(path: VerbaPath.of("delivered"), method: .post)

    static func verbaStarred(_ starred: [String]) -> Endpoint {
        .jsonBody(VerbaPath.of("settings"), method: .patch, VerbaStarredBody(deskStarred: starred))
    }

    static func verbaMessages(ulid: String, beforeID: Int?) -> Endpoint {
        Endpoint(path: VerbaPath.of("conversations/\(ulid)/messages"), queryItems: beforeID.map { [URLQueryItem(name: "before_id", value: String($0))] } ?? [])
    }

    static func verbaSend(ulid: String, _ outgoing: VerbaOutgoing) -> Endpoint {
        var form = MultipartForm()
        form.add("body", outgoing.body)
        form.add("parent_id", outgoing.parentID.map(String.init))
        form.add(files: outgoing.attachments.map { UploadFile(name: $0.name, mimeType: $0.mimeType, data: $0.data) }, as: "attachments[]")
        var endpoint = form.endpoint(VerbaPath.of("conversations/\(ulid)/messages"))
        endpoint.timeout = outgoing.attachments.isEmpty ? nil : 120
        return endpoint
    }

    static func verbaRead(ulid: String) -> Endpoint {
        Endpoint(path: VerbaPath.of("conversations/\(ulid)/read"), method: .post)
    }

    static func verbaTyping(ulid: String) -> Endpoint {
        Endpoint(path: VerbaPath.of("conversations/\(ulid)/typing"), method: .post)
    }

    static func verbaReact(messageID: Int, emoji: String) -> Endpoint {
        .jsonBody(VerbaPath.of("messages/\(messageID)/reactions"), method: .post, VerbaEmojiBody(emoji: emoji))
    }

    static func verbaForward(messageID: Int, to ulid: String) -> Endpoint {
        .jsonBody(VerbaPath.of("messages/\(messageID)/forward"), method: .post, VerbaForwardBody(conversation: ulid))
    }

    static func verbaStartDirect(userID: Int) -> Endpoint {
        .jsonBody(VerbaPath.of("conversations"), method: .post, VerbaNewConversationBody(userIds: [userID]))
    }

    static func verbaSlackMessages(channelID: Int, cursor: String?) -> Endpoint {
        Endpoint(path: VerbaPath.of("slack/\(channelID)/messages"), queryItems: cursor.map { [URLQueryItem(name: "cursor", value: $0)] } ?? [])
    }

    static func verbaSlackSend(channelID: Int, text: String, idempotencyKey: String) -> Endpoint {
        .jsonBody(VerbaPath.of("slack/\(channelID)/messages"), method: .post, VerbaSlackSendBody(text: text, idempotencyKey: idempotencyKey))
    }

    static func verbaSlackRead(channelID: Int, ts: String) -> Endpoint {
        .jsonBody(VerbaPath.of("slack/\(channelID)/read"), method: .post, VerbaSlackReadBody(ts: ts))
    }
}

extension APIClient {
    func verbaSettings() async throws -> VerbaSettings {
        try await send(.verbaSettings, as: DataEnvelope<VerbaSettings>.self).value
    }

    func saveVerbaStarred(_ starred: [String]) async throws -> VerbaSettings {
        try await send(.verbaStarred(starred), as: DataEnvelope<VerbaSettings>.self).value
    }

    func verbaConversations() async throws -> VerbaConversationList {
        try await send(.verbaConversations, as: VerbaConversationList.self)
    }

    func verbaSlackDesks() async throws -> VerbaSlackDesks {
        try await send(.verbaSlackDesks, as: DataEnvelope<VerbaSlackDesks>.self).value
    }

    func verbaCoworkers() async throws -> [VerbaCoworker] {
        try await send(.verbaCoworkers, as: VerbaCoworkerList.self).data
    }

    func verbaMessages(ulid: String, beforeID: Int?) async throws -> [VerbaMessage] {
        try await send(.verbaMessages(ulid: ulid, beforeID: beforeID), as: VerbaMessagePage.self).data
    }

    func sendVerbaMessage(ulid: String, _ outgoing: VerbaOutgoing) async throws -> VerbaMessage {
        try await send(.verbaSend(ulid: ulid, outgoing), as: DataEnvelope<VerbaMessage>.self).value
    }

    func startVerbaDirect(userID: Int) async throws -> VerbaConversation {
        try await send(.verbaStartDirect(userID: userID), as: DataEnvelope<VerbaConversation>.self).value
    }

    func verbaSlackMessages(channelID: Int, cursor: String?) async throws -> VerbaSlackMessagePage {
        try await send(.verbaSlackMessages(channelID: channelID, cursor: cursor), as: VerbaSlackMessagePage.self)
    }

    func verbaMedia(_ url: String) async throws -> Data {
        guard let path = VerbaPath.media(url) else {
            guard let remote = URL(string: url) else { throw APIError.unexpectedBody }
            do {
                return try await URLSession.shared.data(from: remote).0
            } catch let error as URLError {
                throw APIError.offline.unlessCancelled(error)
            }
        }
        return try await send(Endpoint(path: path, timeout: 120))
    }
}

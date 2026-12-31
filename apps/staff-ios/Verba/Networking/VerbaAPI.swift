import Foundation

enum VerbaJSON: Codable, Hashable, Sendable {
    case string(String)
    case number(Double)
    case bool(Bool)
    case array([VerbaJSON])
    case object([String: VerbaJSON])
    case null

    init(from decoder: Decoder) throws {
        let container = try decoder.singleValueContainer()
        if container.decodeNil() {
            self = .null
        } else if let value = try? container.decode(Bool.self) {
            self = .bool(value)
        } else if let value = try? container.decode(Double.self) {
            self = .number(value)
        } else if let value = try? container.decode(String.self) {
            self = .string(value)
        } else if let value = try? container.decode([VerbaJSON].self) {
            self = .array(value)
        } else {
            self = .object(try container.decode([String: VerbaJSON].self))
        }
    }

    func encode(to encoder: Encoder) throws {
        var container = encoder.singleValueContainer()
        switch self {
        case .string(let value): try container.encode(value)
        case .number(let value): try container.encode(value)
        case .bool(let value): try container.encode(value)
        case .array(let value): try container.encode(value)
        case .object(let value): try container.encode(value)
        case .null: try container.encodeNil()
        }
    }

    var string: String? {
        if case .string(let value) = self { return value }
        return nil
    }

    var int: Int? {
        if case .number(let value) = self { return Int(value) }
        return nil
    }

    var bool: Bool? {
        if case .bool(let value) = self { return value }
        return nil
    }

    var cursorText: String? {
        switch self {
        case .string(let value): value
        case .number(let value): String(Int(value))
        default: nil
        }
    }

    subscript(key: String) -> VerbaJSON? {
        if case .object(let values) = self { return values[key] }
        return nil
    }

    var userIDsByKey: [String: [Int]] {
        guard case .object(let values) = self else { return [:] }
        return values.mapValues { value in
            if case .array(let items) = value { return items.compactMap(\.int) }
            return []
        }
    }

    var plainText: String {
        switch self {
        case .string(let text):
            return text
        case .array(let items):
            return items.map(\.plainText).joined()
        case .object(let values):
            if let text = values["text"]?.string { return text }
            if let label = values["label"]?.string { return label }
            let type = values["type"]?.string
            if let type, Self.mentionTypes.contains(type), let name = values["name"]?.string { return "@\(name)" }
            if type == "emoji" { return values["unicode"]?.string ?? ":\(values["name"]?.string ?? ""):" }
            if type == "br" || type == "newline" { return "\n" }
            if type == "list", case .array(let items)? = values["items"] {
                let isOrdered = values["ordered"]?.bool == true
                let start = values["start"]?.int ?? 1
                return items.enumerated().map { index, item in (isOrdered ? "\(start + index). " : "• ") + item.plainText }.joined(separator: "\n") + "\n"
            }
            let children = Self.childKeys.compactMap { values[$0] }.map(\.plainText).joined()
            return children + (type.map { Self.blockTypes.contains($0) } == true ? "\n" : "")
        default:
            return ""
        }
    }

    private static let mentionTypes: Set<String> = ["user", "mention", "channel", "usergroup"]
    private static let blockTypes: Set<String> = ["paragraph", "header", "quote", "list", "item", "context"]
    private static let childKeys = ["children", "elements", "nodes", "content", "items"]
}

struct VerbaAPIParticipant: Codable, Hashable, Sendable {
    let id: Int
    var name: String?
    var handle: String?
    var lastReadAt: String?
    var lastDeliveredAt: String?
}

struct VerbaAPITeam: Codable, Hashable, Sendable {
    var region: String?
    var isArchived: Bool?
}

struct VerbaAPIConversation: Codable, Hashable, Sendable {
    let ulid: String
    var type: String?
    var name: String?
    var purpose: String?
    var isOpen: Bool?
    var isAlertsFeed: Bool?
    var isBotDirect: Bool?
    var contextType: String?
    var contextLabel: String?
    var contextUrl: String?
    var task: VerbaAPIConversationTask?
    var participants: [VerbaAPIParticipant]?
    var myLeftAt: String?
    var canCall: Bool?
    var canInvite: Bool?
    var canManage: Bool?
    var canLeave: Bool?
    var creatorId: Int?
    var membersCanInvite: Bool?
    var image: VerbaJSON?
    var canAttachSlack: Bool?
    var slackAttached: Bool?
    var lastMessageAt: String?
    var lastMessage: String?
    var lastMessageIsVoice: Bool?
    var lastMessageUserId: Int?
    var unreadCount: Int?
    var badgeCount: Int?
    var hasMention: Bool?
    var isMuted: Bool?
    var isWatching: Bool?
    var pinnedCount: Int?
    var team: VerbaAPITeam?
    var wallpaper: VerbaAPIWallpaper?
    var wallpaperIsSet: Bool?
    var memberEvents: [VerbaAPIMemberEvent]?
}

struct VerbaAPIConversationTask: Codable, Hashable, Sendable {
    var reference: String?
    var isOpen: Bool?
    var statusLabel: String?
    var description: String?
    var modelLabel: String?
    var modelUrl: String?
}

struct VerbaAPIMemberEvent: Codable, Hashable, Sendable {
    var userId: Int?
    var name: String?
    var kind: String?
    var at: String?
    var subjectId: Int?
    var subjectName: String?
}

struct VerbaAPIWallpaper: Codable, Hashable, Sendable {
    var pattern: String?
    var colour: String?
}

struct VerbaAPIWallpaperPattern: Codable, Hashable, Sendable {
    var key: String
    var label: String?
    var isSeasonal: Bool?
    var isNew: Bool?
}

struct VerbaAPIWallpaperColour: Codable, Hashable, Sendable {
    var key: String
    var hex: String
}

struct VerbaAPIWallpaperAnswer: Codable, Sendable {
    var wallpaper: VerbaAPIWallpaper?
    var isSet: Bool?
}

struct VerbaAPIConversationList: Codable, Sendable {
    var data: [VerbaAPIConversation]?
}

struct VerbaAPIDetachPreview: Codable, Sendable {
    struct Counts: Codable, Sendable {
        var messages: Int?
        var files: Int?
        var members: Int?
    }

    struct State: Codable, Sendable {
        var state: String?
        var reason: String?
    }

    var counts: Counts?
    var detach: State?
    var ulid: String?

    var isCopying: Bool {
        detach?.state == "copying"
    }

    var lastProblem: String? {
        detach?.state == "failed" ? detach?.reason : nil
    }
}

struct VerbaAPIConversationEnvelope: Codable, Sendable {
    let data: VerbaAPIConversation
}

struct VerbaAPIInviteAnswer: Codable, Sendable {
    let data: VerbaAPIConversation
    var notInvited: String?
}

struct VerbaAPITaskOption: Codable, Hashable, Sendable {
    let value: String
    let label: String
}

struct VerbaAPITaskOptions: Codable, Sendable {
    var departments: [VerbaAPITaskOption]?
    var myDepartments: [String]?
    var priorities: [VerbaAPITaskOption]?
}

struct VerbaAPIOpenChannel: Codable, Sendable {
    let ulid: String
    var name: String?
    var purpose: String?
    var memberCount: Int?
    var isTeam: Bool?
}

struct VerbaAPIOpenChannels: Codable, Sendable {
    var data: [VerbaAPIOpenChannel]?
}

struct VerbaAPIReplyTo: Codable, Hashable, Sendable {
    var id: Int?
    var userId: Int?
    var userName: String?
    var text: String?
}

struct VerbaAPIFile: Codable, Hashable, Sendable {
    var name: String?
    var type: String?
    var size: Int?
    var isImage: Bool?
    var isVideo: Bool?
    var url: String?
}

struct VerbaAPIVoice: Codable, Hashable, Sendable {
    var duration: Double?
    var url: String?
    var status: String?
}

struct VerbaAPIMessage: Codable, Hashable, Sendable {
    let id: Int
    var conversationUlid: String?
    var userId: Int?
    var userName: String?
    var parentId: Int?
    var replyTo: VerbaAPIReplyTo?
    var isPinned: Bool?
    var isForwarded: Bool?
    var isEdited: Bool?
    var body: String?
    var reactions: VerbaJSON?
    var file: VerbaAPIFile?
    var attachments: [VerbaAPIFile]?
    var image: VerbaJSON?
    var voice: VerbaAPIVoice?
    var gifUrl: String?
    var call: VerbaJSON?
    var approval: VerbaAPIApproval?
    var alert: VerbaAPIAlert?
    var isAlertNote: Bool?
    var question: VerbaAPIQuestion?
    var assistant: VerbaAPIAssistant?
    var translations: VerbaJSON?
    var createdAt: String?
    var isImportant: Bool?

    func translation(into languageID: Int?) -> String? {
        guard let languageID, case .object(let byLanguage) = translations, let text = byLanguage[String(languageID)]?.string else { return nil }
        return text.isEmpty || text == body ? nil : text
    }
}

struct VerbaAPIQuestion: Codable, Hashable, Sendable {
    var route: String?
    var status: String?
    var isPrivate: Bool?
    var isShared: Bool?
    var asker: String?
}

struct VerbaAPIAssistant: Codable, Hashable, Sendable {
    var of: String?
    var share: String?
}

struct VerbaAPIShared: Codable, Sendable {
    var shared: Bool?
}

struct VerbaAPIOption: Codable, Hashable, Sendable {
    var label: String
    var value: String
}

struct VerbaAPIMessageDraft: Codable, Sendable {
    var subject: String?
    var description: String?
    var author: String?
    var isPrivate: Bool?
    var hasThread: Bool?
    var priorities: [VerbaAPIOption]?
    var modules: [VerbaAPIOption]?
    var kinds: [VerbaAPIOption]?
    var types: [VerbaAPIOption]?
}

struct VerbaAPIDeskWeek: Codable, Hashable, Sendable {
    var messages: Int?
    var people: Int?
}

struct VerbaAPIDeskRoom: Codable, Sendable {
    var week: VerbaAPIDeskWeek?
    var creatorId: Int?
}

struct VerbaAPIMeetingEnded: Codable, Sendable {
    var ended: Bool?
}

struct VerbaAPIApproval: Codable, Hashable, Sendable {
    let ulid: String
    var status: String?
    var tool: String?
    var details: String?
}

struct VerbaAPIAlert: Codable, Hashable, Sendable {
    let id: Int
    var status: String?
    var occurrences: Int?
    var lastSeenAt: String?
    var acknowledgedBy: String?
    var acknowledgedAt: String?
    var resolvedBy: String?
    var resolvedAt: String?
    var resolutionNote: String?
}

struct VerbaAPIPinAnswer: Codable, Sendable {
    var pinnedCount: Int?
}

struct VerbaAPIPolish: Codable, Sendable {
    var status: String?
    var text: String?
}

struct VerbaAPIApprovalDecision: Codable, Sendable {
    var status: String?
}

struct VerbaAPIMessages: Codable, Sendable {
    var data: [VerbaAPIMessage]?
}

struct VerbaAPIMessageEnvelope: Codable, Sendable {
    let data: VerbaAPIMessage
}

struct VerbaAPIWallpaperStored: Codable, Hashable, Sendable {
    var pattern: String?
    var colour: String?
    var bubbleColour: String?
    var style: String?
    var ownSide: String?
}

struct VerbaAPIWallpaperCatalogue: Codable, Hashable, Sendable {
    var patterns: [VerbaAPIWallpaperPattern]?
    var colours: [VerbaAPIWallpaperColour]?
    var stored: VerbaAPIWallpaperStored?
}

struct VerbaAPISettings: Codable, Hashable, Sendable {
    let userId: Int
    var chatName: String?
    var starred: [String]?
    var mutedDesks: [Int]?
    var categories: [VerbaChatCategory]?
    var callsEnabled: Bool?
    var wallpaper: VerbaAPIWallpaperCatalogue?
    var nicknames: [String: String]?
    var languageId: Int?
    var chatTheme: String?
    var chatThemes: [String]?
    var chatPush: [String: Bool]?
    var polishButton: String?
    var chatAutoTranslate: Bool?
    var verbaSendOnDrop: Bool?
    var timezone: String?
    var join: VerbaAPIJoin?
}

struct VerbaAPIJoin: Codable, Hashable, Sendable {
    var dm: VerbaJSON?
    var ops: VerbaJSON?
    var deadlinePassed: Bool?
    var webUrl: String?
    var opsDeadline: String?
}

struct VerbaAPINicknames: Codable, Sendable {
    var nicknames: [String: String]?
}

struct VerbaAPIVoiceTranscript: Codable, Sendable {
    var text: String?
}

struct VerbaAPIRecordChip: Codable, Sendable {
    var reference: String
    var statusLabel: String?
    var subject: String?
    var url: String?
    var isTicket: Bool?

    enum CodingKeys: String, CodingKey {
        case reference, subject, url
        case statusLabel = "status_label"
        case isTicket = "is_ticket"
    }
}

struct VerbaAPIRecordLinks: Codable, Sendable {
    var links: [String: [VerbaAPIRecordChip]]?
}

struct VerbaAPIRecordAmount: Codable, Sendable {
    var value: Double
    var currency: String?
}

struct VerbaAPIRecordFigure: Codable, Sendable {
    var label: String
    var value: Double?
}

struct VerbaAPIRecordAction: Codable, Sendable {
    var key: String
    var audience: String?
    var contextType: String?
    var contextId: Int?

    enum CodingKeys: String, CodingKey {
        case key, audience
        case contextType = "context_type"
        case contextId = "context_id"
    }
}

struct VerbaAPIRecordCard: Codable, Sendable {
    var actions: [VerbaAPIRecordAction]?
    var kind: String
    var title: String?
    var subtitle: String?
    var context: String?
    var status: String?
    var amount: VerbaAPIRecordAmount?
    var date: String?
    var figures: [VerbaAPIRecordFigure]?
}

struct VerbaAPIRecordCards: Codable, Sendable {
    var cards: [String: VerbaAPIRecordCard]?
}

struct VerbaAPISettingsEnvelope: Codable, Sendable {
    let data: VerbaAPISettings
}

struct VerbaAPIPresenceStatus: Codable, Hashable, Sendable {
    var emoji: String?
    var text: String?
    var until: String?
}

struct VerbaAPICoworker: Codable, Hashable, Sendable {
    let id: Int
    var name: String?
    var isBot: Bool?
    var lastActiveAt: Double?
    var slackActive: Bool?
    var status: VerbaAPIPresenceStatus?
    var quietUntil: String?
    var leaveUntil: String?
    var inTeam: Bool?

    func isOnline(now: Date) -> Bool {
        if slackActive == true { return true }
        guard let lastActiveAt else { return false }
        return now.timeIntervalSince1970 - lastActiveAt < 15 * 60
    }
}

struct VerbaAPICoworkers: Codable, Sendable {
    var data: [VerbaAPICoworker]?
    var me: VerbaAPIPresence?
}

struct VerbaAPIPresence: Codable, Sendable {
    struct Status: Codable, Sendable {
        var emoji: String?
        var text: String?
        var until: String?
        var clearAfter: String?
    }
    struct QuietHours: Codable, Sendable {
        var from: String?
        var to: String?
    }
    var staffStatus: Status?
    var focusUntil: String?
    var quietHours: QuietHours?
}

struct VerbaAPIPresenceEnvelope: Codable, Sendable {
    var data: VerbaAPIPresence?
}

struct VerbaAPISlackChannel: Codable, Hashable, Sendable {
    let id: Int
    var name: String?
    var isPrivate: Bool?
    var isArchived: Bool?
    var isMember: Bool?
    var inList: Bool?
    var isJoined: Bool?
    var unreadCount: Int?
    var unreadMentions: Int?
    var otherUserId: Int?
    var isClosed: Bool?
    var isHidden: Bool?
    var isMuted: Bool?
    var isNotes: Bool?
    var canLeaveGroup: Bool?
    var workspace: String?
    var countsMentions: Bool?
    var lastMessageAt: String?
    var lastMessage: String?
}

struct VerbaAPILeaverWithChats: Codable, Hashable, Sendable, Identifiable {
    let id: Int
    var name: String
    var username: String?
    var directChats: Int?
    var groupChats: Int?
}

struct VerbaAPILeavers: Codable, Sendable {
    var data: [VerbaAPILeaverWithChats]
}

struct VerbaAPISlackDesks: Codable, Sendable {
    var slackChannels: [VerbaAPISlackChannel]?
    var slackPrivateChannels: [VerbaAPISlackChannel]?
    var slackLiveChannel: String?
    var slackLiveTeamChannels: [String]?
    var isVerbaAdmin: Bool?
    var slackListedChannels: [VerbaAPIListedDesk]?
    var slackDirectChannels: [VerbaAPISlackChannel]?
    var aikuUserId: Int?
}

struct VerbaAPIDirectGaps: Codable, Hashable, Sendable {
    struct Other: Codable, Hashable, Sendable {
        let userId: Int
        var name: String?
        var asked: Bool?
    }

    var workspace: String?
    var mine: Bool?
    var others: [Other]?
}

struct VerbaAPIListedDesk: Codable, Hashable, Sendable {
    let id: Int
    var name: String?
    var memberCount: Int?
    var requested: Bool?
}

struct VerbaAPISlackPerson: Codable, Sendable {
    let slackId: String
    var name: String?
    var userId: Int?
}

struct VerbaAPIConversationHits: Codable, Sendable {
    struct Item: Codable, Sendable {
        let messageId: Int
        var author: String?
        var sentAt: String?
        var text: String?
    }

    var items: [Item]?
}

struct VerbaAPITeamToggle: Codable, Sendable {
    var inTeam: Bool?
}

struct VerbaAPIJoinRequest: Codable, Sendable {
    var requested: Bool?
}

struct VerbaAPIBookmarks: Codable, Sendable {
    var bookmarks: [VerbaAPISlackBookmark]?
}

struct VerbaAPISlackDirectoryDesk: Codable, Hashable, Sendable {
    let id: Int
    var name: String?
    var topic: String?
    var memberCount: Int?
    var isMine: Bool?
}

struct VerbaAPISlackDirectory: Codable, Sendable {
    var data: [VerbaAPISlackDirectoryDesk]?
}

struct VerbaAPICreatedDesk: Codable, Sendable {
    let id: Int
    var warning: String?
}

struct VerbaAPISlackDesksEnvelope: Codable, Sendable {
    let data: VerbaAPISlackDesks
}

struct VerbaAPISlackAuthor: Codable, Hashable, Sendable {
    var userId: Int?
    var name: String?
    var isBot: Bool?
}

struct VerbaAPISlackReaction: Codable, Hashable, Sendable {
    var name: String?
    var unicode: String?
    var count: Int?
    var people: [String]?
}

struct VerbaAPISlackMessage: Codable, Hashable, Sendable {
    let id: Int
    var ts: String?
    var isDeleted: Bool?
    var isSystem: Bool?
    var isGap: Bool?
    var sentAt: String?
    var replyCount: Int?
    var threadTs: String?
    var isBroadcast: Bool?
    var isPinned: Bool?
    var isEdited: Bool?
    var text: String?
    var author: VerbaAPISlackAuthor?
    var nodes: VerbaJSON?
    var reactions: [VerbaAPISlackReaction]?
    var myReactions: [String]?
    var files: [VerbaAPISlackFile]?
    var voiceListenedBy: [Int]?
}

struct VerbaAPIOwnSlackText: Codable, Sendable {
    let text: String
}

struct VerbaAPISlackFile: Codable, Hashable, Sendable {
    var id: String?
    var name: String?
    var type: String?
    var size: Int?
    var state: String?
    var note: String?
    var isImage: Bool?
    var audioType: String?
    var url: String?
    var thumbnailUrl: String?
}

struct VerbaAPISlackWrite: Codable, Hashable, Sendable {
    struct Person: Codable, Hashable, Sendable {
        let id: String
        var label: String?
    }
    var people: [Person]?
    var channels: [Person]?
    var allowed: Bool?
    var reason: String?
    var standIn: Bool?
    var memberCount: Int?
    var maxFileBytes: Int?
    var maxLargeFileBytes: Int?

    var canSend: Bool {
        allowed == true && (reason == nil || standIn == true)
    }
}

struct VerbaAPIDirectSlackChannel: Codable, Hashable, Sendable {
    let id: Int
    var isArchived: Bool?
    var lastReadTs: String?
    var write: VerbaAPISlackWrite?
}

struct VerbaAPIDirectSlackPage: Codable, Sendable {
    var sendsTo: String?
    var channel: VerbaAPIDirectSlackChannel?
    var messages: [VerbaAPISlackMessage]?
    var hasMore: Bool?
}

struct VerbaAPISlackDirectUnread: Codable, Hashable, Sendable {
    var channelId: Int?
    var count: Int?
}

struct VerbaAPISlackDirectUnreadList: Codable, Sendable {
    var people: [String: VerbaAPISlackDirectUnread]?
}

struct VerbaAPIMarkedUnread: Codable, Sendable {
    var unreadCount: Int?
    var hasMention: Bool?
    var unreadMentions: Int?
}

struct VerbaAPIUnreadCounts: Codable, Sendable {
    var unread: Int?
    var callSummaries: Int?
    var missedCalls: Int?
}

struct VerbaAPIRecordingTranslation: Codable, Sendable {
    var text: String?
    var items: [String]?
    var lines: [VerbaAPICallSummary.Line]?

    private enum CodingKeys: String, CodingKey {
        case content
    }

    init(from decoder: Decoder) throws {
        let container = try decoder.container(keyedBy: CodingKeys.self)
        if let text = try? container.decode(String.self, forKey: .content) {
            self.text = text
        } else if let items = try? container.decode([String].self, forKey: .content) {
            self.items = items
        } else {
            lines = try? container.decode([VerbaAPICallSummary.Line].self, forKey: .content)
        }
    }

    func encode(to encoder: Encoder) throws {
        var container = encoder.container(keyedBy: CodingKeys.self)
        if let text {
            try container.encode(text, forKey: .content)
        } else if let items {
            try container.encode(items, forKey: .content)
        } else {
            try container.encodeIfPresent(lines, forKey: .content)
        }
    }
}

struct VerbaAPISlackChannelHeader: Codable, Hashable, Sendable {
    var isListed: Bool?
    var directGaps: VerbaAPIDirectGaps?
    var topic: String?
    var purpose: String?
    var memberCount: Int?
    var lastReadTs: String?
    var write: VerbaAPISlackWrite?
    var bookmarks: [VerbaAPISlackBookmark]?
    var wallpaper: VerbaAPIWallpaper?
    var wallpaperIsSet: Bool?
    var options: VerbaAPISlackDeskOptions?
}

struct VerbaAPISlackDeskOptions: Codable, Hashable, Sendable {
    var canAddPeople: Bool?
    var canChangeTopic: Bool?
    var canRename: Bool?
    var canLeave: Bool?
    var canArchive: Bool?
    var canJoin: Bool?
    var canMoveToVerba: Bool?
}

struct VerbaAPISlackBookmark: Codable, Hashable, Sendable {
    struct Emoji: Codable, Hashable, Sendable {
        var unicode: String?
    }
    let id: Int
    var title: String?
    var url: String?
    var emojiName: String?
    var emoji: Emoji?
}

struct VerbaAPISlackHit: Codable, Hashable, Sendable {
    struct Channel: Codable, Hashable, Sendable {
        let id: Int
        var name: String?
    }

    struct Author: Codable, Hashable, Sendable {
        var name: String?
        var isBot: Bool?
        var userId: Int?
    }

    struct Segment: Codable, Hashable, Sendable {
        var text: String?
    }

    let id: Int
    var ts: String?
    var channel: Channel?
    var author: Author?
    var sentAt: String?
    var segments: [Segment]?
}

struct VerbaAPISlackHits: Codable, Sendable {
    var data: [VerbaAPISlackHit]?
    var nextCursor: String?
}

struct VerbaAPISlackThread: Codable, Sendable {
    var parent: VerbaAPISlackMessage?
    var replies: [VerbaAPISlackMessage]?
    var nextCursor: String?
}

struct VerbaAPISlackMessages: Codable, Sendable {
    var channel: VerbaAPISlackChannelHeader?
    var data: [VerbaAPISlackMessage]?
    var nextCursor: String?
}

struct VerbaAPIActivityItem: Codable, Hashable, Sendable {
    let key: String
    var kind: String?
    var replies: Int?
    var at: String?
    var isUnread: Bool?
    var readKey: String?
    var userId: Int?
    var who: String?
    var `where`: String?
    var text: String?
    var url: String?
}

struct VerbaAPIActivityPage: Codable, Sendable {
    var items: [VerbaAPIActivityItem]?
    var nextBefore: String?
}

struct VerbaAPICallPerson: Codable, Hashable, Sendable {
    var id: Int?
    var name: String?
    var isGuest: Bool?
}

struct VerbaAPICallRow: Codable, Hashable, Sendable {
    let ulid: String
    var direction: String?
    var who: String?
    var otherUserId: Int?
    var kind: String?
    var status: String?
    var startedAt: String?
    var durationSeconds: Int?
    var conversationUlid: String?
    var participants: [VerbaAPICallPerson]?
    var summary: String?
    var summaryPreview: String?
    var actionItemsCount: Int?
    var canCallBack: Bool?
    var canJoin: Bool?
}

struct VerbaAPICallSummary: Codable, Sendable {
    struct Call: Codable, Sendable {
        var title: String?
        var kind: String?
        var startedAt: String?
    }

    struct Written: Codable, Hashable, Sendable {
        var summary: String?
        var decisions: [String]?
        var actionItems: [String]?
    }

    struct Line: Codable, Hashable, Sendable {
        var at: Int?
        var speaker: String?
        var text: String?
    }

    struct Recording: Codable, Hashable, Sendable {
        let ulid: String
        var status: String?
        var startedBy: String?
        var startedAt: String?
        var durationSeconds: Int?
        var summary: Written?
        var transcript: [Line]?
        var audio: String?
        var deleteAudioAt: String?
        var audioUrl: String?
        var missingSpeakers: [String]?
        var people: [VerbaAPICallPerson]?
    }

    var call: Call?
    var recordings: [Recording]?
}

struct VerbaAPIProfileCard: Codable, Sendable {
    struct Organisation: Codable, Hashable, Sendable {
        var code: String?
        var name: String?
    }

    struct Workplace: Codable, Hashable, Sendable {
        var name: String?
        var locality: String?
        var area: String?
        var countryCode: String?
    }

    let id: Int
    var organisations: [Organisation]?
    var timezone: String?
    var workplace: Workplace?
    var isOutsideHours: Bool?
    var leaveUntil: String?
    var lastActiveAt: Double?
}

struct VerbaAPIProfileCardEnvelope: Codable, Sendable {
    let data: VerbaAPIProfileCard
}

struct VerbaAPISlackVersions: Codable, Sendable {
    struct Version: Codable, Sendable {
        let id: Int
        var replacedAt: String?
        var nodes: VerbaJSON?
    }

    var versions: [Version]?
}

struct VerbaAPIPageMeta: Codable, Sendable {
    var lastPage: Int?
}

struct VerbaAPICallPage: Codable, Sendable {
    var data: [VerbaAPICallRow]?
    var meta: VerbaAPIPageMeta?
}

struct VerbaAPICallGuest: Codable, Hashable, Sendable {
    let ulid: String
    var name: String?
}

struct VerbaAPICallInvite: Codable, Hashable, Sendable {
    let userId: Int
    var name: String?
    var invitedByName: String?
    var invitedById: Int?
    var rungAt: String?
    var state: String?
}

struct VerbaAPICall: Codable, Hashable, Sendable {
    let ulid: String
    var conversationUlid: String?
    var conversationType: String?
    var conversationName: String?
    var kind: String?
    var isDirect: Bool?
    var meetingUrl: String?
    var meetingLocked: Bool?
    var meetingMadeByUserId: Int?
    var guestsWaiting: [VerbaAPICallGuest]?
    var guestsIn: [VerbaAPICallGuest]?
    var startedByUserId: Int?
    var startedByName: String?
    var elapsedSeconds: Int?
    var answeredAt: String?
    var endedAt: String?
    var outcome: String?
    var presentUserIds: [Int]?
    var joinedUserIds: [Int]?
    var silencedUserIds: [Int]?
    var invites: [VerbaAPICallInvite]?
    var canRecord: Bool?
    var recordingBy: String?
    var hostUserId: Int?
    var removedUserIds: [Int]?
    var screenShareBlockedIdentities: [String]?
    var micBlockedIdentities: [String]?

    var isVideo: Bool { kind == "video" }
    var isMeeting: Bool { conversationType == "meeting" }

    static func decode(_ text: String) -> VerbaAPICall? {
        guard let data = text.data(using: .utf8) else { return nil }
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try? decoder.decode(VerbaAPICall.self, from: data)
    }
}

struct VerbaRemovedFromMeeting: LocalizedError, Sendable {
    let message: String

    var errorDescription: String? { message }
}

private struct VerbaJoinRefusal: Decodable {
    let message: String?
    let reason: String?
}

struct VerbaAPICallJoin: Codable, Sendable {
    let call: VerbaAPICall
    let token: String
    let url: String
}

struct VerbaAPICallEnvelope: Codable, Sendable {
    let call: VerbaAPICall
}

struct VerbaAPILiveCalls: Codable, Sendable {
    var data: [VerbaAPICall]?
    var pingSeconds: Int?
    var ringSeconds: Int?
}

struct VerbaAPIMeeting: Codable, Sendable {
    let url: String
    let code: String
    var title: String?
}

struct VerbaAPISlackMember: Codable, Sendable {
    var userId: Int?
    var name: String?
    var isBot: Bool?
}

struct VerbaAPISlackUpload: Codable, Sendable {
    let fileId: String
}

struct VerbaUploadFile: Hashable, Sendable {
    static let chunkedVideoExtensions = ["mp4", "m4v", "mov", "webm"]
    static let videoChunkBytes = 8 * 1024 * 1024
    static let slackFileBytes = 95 * 1024 * 1024
    static let slackFileCount = 10
    static let verbaFileCount = 5
    private static let verbaFileBytes = 25 * 1024 * 1024
    private static let wholeVideoBytes = 100 * 1024 * 1024
    private static let chunkedVideoBytes = 1024 * 1024 * 1024
    private static let wholeVideoExtensions = ["qt", "mkv", "avi", "3gp", "3g2", "mpeg", "mpg", "ogv", "wmv", "flv", "ts", "mts", "m2ts"]

    let name: String
    let mimeType: String
    let data: Data
    let uploadID = UUID().uuidString.lowercased()

    private var fileExtension: String {
        (name as NSString).pathExtension.lowercased()
    }

    var isChunkedVideo: Bool {
        Self.chunkedVideoExtensions.contains(fileExtension)
    }

    var verbaByteLimit: Int {
        if isChunkedVideo { return Self.chunkedVideoBytes }
        return Self.wholeVideoExtensions.contains(fileExtension) ? Self.wholeVideoBytes : Self.verbaFileBytes
    }
}

actor VerbaVideoUploadIDs {
    static let shared = VerbaVideoUploadIDs()

    private var replacements: [String: String] = [:]

    func current(for fileUploadID: String) -> String {
        replacements[fileUploadID] ?? fileUploadID
    }

    func allPiecesArrived(for fileUploadID: String) {
        replacements[fileUploadID] = UUID().uuidString.lowercased()
    }
}

private extension APIError {
    var isPassing: Bool {
        switch self {
        case .offline, .invalidResponse: true
        case .http(let statusCode): statusCode >= 500
        default: false
        }
    }
}

struct VerbaAPILargeUpload: Codable, Sendable {
    let upload: String
    let partBytes: Int
    let urls: [String]
}

struct VerbaAPILargeUploadState: Codable, Sendable {
    let state: String
    var fileId: String?
    var error: String?
}

struct VerbaAPIChatStats: Codable, Sendable {
    struct Day: Codable, Sendable {
        var day: String?
        var messages: Int?
    }

    struct Burst: Codable, Sendable {
        var messages: Int?
        var minutes: Int?
    }

    struct Person: Codable, Sendable {
        var name: String?
        var messages: Int?
        var words: Int?
    }

    var messages: Int?
    var words: Int?
    var people: Int?
    var activeDays: Int?
    var busiestDay: Day?
    var streak: Int?
    var bestStreak: Int?
    var longestBurst: Burst?
    var topPeople: [Person]?
    var from: String?
    var to: String?
    var days: [Day]?
    var hours: [[Int]]?
}

struct VerbaAPI: Sendable {
    var client: APIClient = .shared

    private static let base = "mobile/verba"

    private func path(_ tail: String) -> String {
        "\(Self.base)/\(tail)"
    }

    private func json(_ object: [String: Any]) -> Data? {
        try? JSONSerialization.data(withJSONObject: object)
    }

    static func mobileEndpoint(for url: String) -> Endpoint? {
        guard let marker = url.range(of: "/vx/") else { return nil }
        let rest = String(url[marker.upperBound...])
        let parts = rest.split(separator: "?", maxSplits: 1).map(String.init)
        let query = parts.count > 1 ? (URLComponents(string: "?\(parts[1])")?.queryItems ?? []) : []
        return Endpoint(path: "\(base)/\(parts.first ?? "")", queryItems: query, timeout: 60)
    }

    func activity(kind: String = "all", before: String? = nil) async throws -> VerbaAPIActivityPage {
        let query = [URLQueryItem(name: "kind", value: kind)] + (before.map { [URLQueryItem(name: "before", value: $0)] } ?? [])
        return try await client.send(Endpoint(path: path("activity/items"), queryItems: query), as: VerbaAPIActivityPage.self)
    }

    func markActivityRead(key: String) async throws {
        _ = try await client.send(Endpoint(path: path("activity/read"), method: .post, body: json(["key": key])))
    }

    func markActivitySeen() async throws {
        _ = try await client.send(Endpoint(path: path("activity/seen"), method: .post))
    }

    func search(query: String, filters: [URLQueryItem]) async throws -> [VerbaJSON] {
        var items = filters
        if !query.isEmpty {
            items.append(URLQueryItem(name: "q", value: query))
        }
        let data = try await client.send(Endpoint(path: path("search"), queryItems: items))
        let answer = try JSONDecoder().decode(VerbaJSON.self, from: data)
        if case .array(let hits) = answer["items"] ?? .null { return hits }
        return []
    }

    func calls(page: Int = 1, query: String = "", missedOnly: Bool = false) async throws -> VerbaAPICallPage {
        var items = [URLQueryItem(name: "callsPage", value: String(page))]
        if !query.isEmpty {
            items.append(URLQueryItem(name: "filter[global]", value: query))
        }
        if missedOnly {
            items.append(URLQueryItem(name: "filter[missed]", value: "1"))
        }
        return try await client.send(Endpoint(path: path("calls/items"), queryItems: items), as: VerbaAPICallPage.self)
    }

    func liveCalls() async throws -> VerbaAPILiveCalls {
        try await client.send(Endpoint(path: path("calls/live")), as: VerbaAPILiveCalls.self)
    }

    func startCall(ulid: String, isVideo: Bool) async throws -> VerbaAPICallJoin {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/calls"), method: .post, body: json(["kind": isVideo ? "video" : "voice"])), as: VerbaAPICallJoin.self)
    }

    func joinCall(_ callUlid: String) async throws -> VerbaAPICallJoin {
        try await join(Endpoint(path: path("calls/\(callUlid)/join"), method: .post))
    }

    private func join(_ endpoint: Endpoint) async throws -> VerbaAPICallJoin {
        let (data, response) = try await client.perform(endpoint)
        if response.statusCode == 403, let refusal = try? JSONDecoder().decode(VerbaJoinRefusal.self, from: data), refusal.reason == "removed" {
            throw VerbaRemovedFromMeeting(message: refusal.message ?? "")
        }
        try client.check(response, data: data)
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(VerbaAPICallJoin.self, from: data)
    }

    func createMeeting(title: String) async throws -> VerbaAPIMeeting {
        try await client.send(Endpoint(path: path("meetings"), method: .post, body: json(title.isEmpty ? [:] : ["title": title])), as: VerbaAPIMeeting.self)
    }

    func joinMeeting(code: String) async throws -> VerbaAPICallJoin {
        try await join(Endpoint(path: path("meetings/\(code)/join"), method: .post))
    }

    func declineCall(_ callUlid: String) async throws {
        _ = try await client.send(Endpoint(path: path("calls/\(callUlid)/decline"), method: .post))
    }

    func leaveCall(_ callUlid: String, isRingTimeout: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("calls/\(callUlid)/leave"), method: .post, body: json(isRingTimeout ? ["reason": "ring_timeout"] : [:])))
    }

    func pingCall(_ callUlid: String, quality: VerbaCallQualitySample?) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/ping"), method: .post, body: json(quality.map { ["quality": $0.fields] } ?? [:])), as: VerbaAPICallEnvelope.self).call
    }

    func inviteToCall(_ callUlid: String, userIDs: [Int]) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/invite"), method: .post, body: json(["user_ids": userIDs])), as: VerbaAPICallEnvelope.self).call
    }

    func setCallRecording(_ callUlid: String, isOn: Bool, keepAudioMonths: Int = 0) async throws -> VerbaAPICall {
        let endpoint = isOn
            ? Endpoint(path: path("calls/\(callUlid)/recording"), method: .post, body: json(["keep_audio_months": keepAudioMonths]))
            : Endpoint(path: path("calls/\(callUlid)/recording"), method: .delete)
        return try await client.send(endpoint, as: VerbaAPICallEnvelope.self).call
    }

    func lockMeeting(_ callUlid: String, isLocked: Bool) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/lock"), method: .post, body: json(["locked": isLocked])), as: VerbaAPICallEnvelope.self).call
    }

    func decideGuest(_ callUlid: String, guestUlid: String, decision: String) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/guests/\(guestUlid)"), method: .post, body: json(["decision": decision])), as: VerbaAPICallEnvelope.self).call
    }

    func muteInCall(_ callUlid: String, identity: String, isMuted: Bool) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/mute"), method: .post, body: json(["identity": identity, "muted": isMuted])), as: VerbaAPICallEnvelope.self).call
    }

    func muteEveryoneInCall(_ callUlid: String, isMuted: Bool) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/mute-all"), method: .post, body: json(["muted": isMuted])), as: VerbaAPICallEnvelope.self).call
    }

    func removeFromCall(_ callUlid: String, identity: String) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/remove"), method: .post, body: json(["identity": identity])), as: VerbaAPICallEnvelope.self).call
    }

    func setScreenShare(_ callUlid: String, identity: String, isAllowed: Bool) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/screen-share"), method: .post, body: json(["identity": identity, "allowed": isAllowed])), as: VerbaAPICallEnvelope.self).call
    }

    func handOverHost(_ callUlid: String, userID: Int) async throws -> VerbaAPICall {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/host"), method: .post, body: json(["user_id": userID])), as: VerbaAPICallEnvelope.self).call
    }

    func markCallsSeen() async throws {
        _ = try await client.send(Endpoint(path: path("calls/seen"), method: .post))
    }

    func settings() async throws -> VerbaAPISettings {
        try await client.send(Endpoint(path: path("settings")), as: VerbaAPISettingsEnvelope.self).data
    }

    func updateSettings(_ change: VerbaAccountChange) async throws -> VerbaAPISettings {
        try await client.send(Endpoint(path: path("settings"), method: .patch, body: json(change.fields)), as: VerbaAPISettingsEnvelope.self).data
    }

    func registerPushToken(_ token: String, appVersion: String) async throws {
        _ = try await client.send(Endpoint(path: "mobile/push-token", method: .put, body: json(["token": token, "platform": "ios", "app": "verba", "app_version": appVersion])))
    }

    func attachSlack(ulid: String, name: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/slack-channel"), method: .post, body: json(["name": name])))
    }

    func detachPreview(slackChannelID: Int) async throws -> VerbaAPIDetachPreview {
        try await client.send(Endpoint(path: path("slack/\(slackChannelID)/detach")), as: VerbaAPIDetachPreview.self)
    }

    func leaversWithChats() async throws -> [VerbaAPILeaverWithChats] {
        try await client.send(Endpoint(path: path("leavers")), as: VerbaAPILeavers.self).data
    }

    func archiveLeaverChats(userID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("leavers/\(userID)/archive-chats"), method: .post, body: json([:])))
    }

    func detach(slackChannelID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(slackChannelID)/detach"), method: .post))
    }

    func updateCategories(_ categories: [VerbaChatCategory]) async throws -> VerbaAPISettings {
        try await client.send(Endpoint(path: path("settings"), method: .patch, body: json(["chat_categories": categories.map(\.fields)])), as: VerbaAPISettingsEnvelope.self).data
    }

    func updateStarred(_ keys: [String]) async throws {
        _ = try await client.send(Endpoint(path: path("settings"), method: .patch, body: json(["desk_starred": keys])))
    }

    func updateMutedDesks(_ channelIDs: [Int]) async throws {
        _ = try await client.send(Endpoint(path: path("settings"), method: .patch, body: json(["desk_muted": channelIDs])))
    }

    func conversations() async throws -> [VerbaAPIConversation] {
        try await client.send(Endpoint(path: path("conversations")), as: VerbaAPIConversationList.self).data ?? []
    }

    func coworkers() async throws -> VerbaAPICoworkers {
        try await client.send(Endpoint(path: path("coworkers")), as: VerbaAPICoworkers.self)
    }

    func updateStatus(emoji: String?, text: String?, until: Date?, clearAfter: String) async throws -> VerbaAPIPresence? {
        let iso = ISO8601DateFormatter()
        var status: [String: Any] = ["clear_after": clearAfter]
        status["emoji"] = emoji ?? NSNull()
        status["text"] = text ?? NSNull()
        status["until"] = until.map { iso.string(from: $0) } ?? NSNull()
        return try await client.send(Endpoint(path: path("presence"), method: .patch, body: json(["staff_status": status])), as: VerbaAPIPresenceEnvelope.self).data
    }

    func updateFocus(minutes: Int) async throws -> VerbaAPIPresence? {
        try await client.send(Endpoint(path: path("presence"), method: .patch, body: json(["focus_minutes": minutes])), as: VerbaAPIPresenceEnvelope.self).data
    }

    func updateQuietHours(from: String?, to: String?) async throws -> VerbaAPIPresence? {
        let quietHours: Any = from.flatMap { from in to.map { ["from": from, "to": $0] } } ?? NSNull()
        return try await client.send(Endpoint(path: path("presence"), method: .patch, body: json(["quiet_hours": quietHours])), as: VerbaAPIPresenceEnvelope.self).data
    }

    func clearStatus() async throws -> VerbaAPIPresence? {
        try await client.send(Endpoint(path: path("presence"), method: .patch, body: json(["staff_status": NSNull()])), as: VerbaAPIPresenceEnvelope.self).data
    }

    func slackDesks() async throws -> VerbaAPISlackDesks {
        try await client.send(Endpoint(path: path("slack-desks")), as: VerbaAPISlackDesksEnvelope.self).data
    }

    func slackDirectory() async throws -> [VerbaAPISlackDirectoryDesk] {
        try await client.send(Endpoint(path: path("slack-channels")), as: VerbaAPISlackDirectory.self).data ?? []
    }

    func askToBring(channelID: Int, userID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/bring-ask"), method: .post, body: json(["user_id": userID])))
    }

    func toggleTeam(userID: Int) async throws -> Bool {
        try await client.send(Endpoint(path: path("team/toggle"), method: .post, body: json(["user_id": userID])), as: VerbaAPITeamToggle.self).inTeam ?? false
    }

    func setDeskListed(channelID: Int, isListed: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("groups/slack/\(channelID)/listing"), method: .patch, body: json(["is_listed": isListed])))
    }

    func askToJoinDesk(channelID: Int) async throws -> Bool {
        try await client.send(Endpoint(path: path("groups/slack/\(channelID)/join-request"), method: .post), as: VerbaAPIJoinRequest.self).requested ?? false
    }

    func addBookmark(channelID: Int, title: String, link: String, emoji: String?) async throws -> [VerbaAPISlackBookmark] {
        try await client.send(Endpoint(path: path("slack/\(channelID)/bookmarks"), method: .post, body: json(["title": title, "link": link, "emoji": emoji ?? NSNull()])), as: VerbaAPIBookmarks.self).bookmarks ?? []
    }

    func editBookmark(channelID: Int, bookmarkID: Int, title: String, link: String, emoji: String?) async throws -> [VerbaAPISlackBookmark] {
        try await client.send(Endpoint(path: path("slack/\(channelID)/bookmarks/\(bookmarkID)"), method: .patch, body: json(["title": title, "link": link, "emoji": emoji ?? NSNull()])), as: VerbaAPIBookmarks.self).bookmarks ?? []
    }

    func removeBookmark(channelID: Int, bookmarkID: Int) async throws -> [VerbaAPISlackBookmark] {
        try await client.send(Endpoint(path: path("slack/\(channelID)/bookmarks/\(bookmarkID)"), method: .delete), as: VerbaAPIBookmarks.self).bookmarks ?? []
    }

    func updateSlackChannel(_ channelID: Int, operation: String, name: String? = nil, text: String? = nil, slackUserIDs: [String]? = nil) async throws {
        var body: [String: Any] = ["operation": operation]
        if let slackUserIDs { body["slack_user_ids"] = slackUserIDs }
        if let name { body["name"] = name }
        if let text { body["text"] = text }
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/channel"), method: .patch, body: json(body)))
    }

    func createPublicDesk(name: String, description: String?) async throws -> VerbaAPICreatedDesk {
        var body: [String: Any] = ["name": name]
        if let description { body["description"] = description }
        return try await client.send(Endpoint(path: path("slack-channels"), method: .post, body: json(body)), as: VerbaAPICreatedDesk.self)
    }

    func messages(ulid: String, beforeID: Int? = nil, afterID: Int? = nil) async throws -> [VerbaAPIMessage] {
        var query = beforeID.map { [URLQueryItem(name: "before_id", value: String($0))] } ?? []
        if let afterID {
            query.append(URLQueryItem(name: "after_id", value: String(afterID)))
        }
        query.append(URLQueryItem(name: "mark_read", value: "0"))
        return try await client.send(Endpoint(path: path("conversations/\(ulid)/messages"), queryItems: query), as: VerbaAPIMessages.self).data ?? []
    }

    func send(ulid: String, body: String?, parentID: Int?, files: [VerbaUploadFile], key: String) async throws -> VerbaAPIMessage {
        var form = MultipartForm()
        form.add("idempotency_key", key)
        form.add("body", body.flatMap { $0.isEmpty ? nil : $0 })
        form.add("parent_id", parentID.map(String.init))
        form.add(files: files.filter { !$0.isChunkedVideo }.map { UploadFile(name: $0.name, mimeType: $0.mimeType, data: $0.data) }, as: "attachments[]")
        for (index, video) in files.filter(\.isChunkedVideo).enumerated() {
            form.add("uploaded_videos[\(index)][upload_id]", try await uploadVideoInChunks(ulid: ulid, video: video))
            form.add("uploaded_videos[\(index)][name]", video.name)
        }
        var endpoint = form.endpoint(path("conversations/\(ulid)/messages"))
        endpoint.timeout = 120
        return try await client.send(endpoint, as: VerbaAPIMessageEnvelope.self).data
    }

    func sendVoice(ulid: String, voice: VerbaRecordedVoice, parentID: Int?, key: String) async throws -> VerbaAPIMessage {
        var form = MultipartForm()
        form.add("idempotency_key", key)
        form.add("parent_id", parentID.map(String.init))
        form.add("voice_duration", String(format: "%.1f", voice.seconds))
        form.add(files: [UploadFile(name: "voice-note.m4a", mimeType: "audio/mp4", data: voice.data)], as: "voice")
        var endpoint = form.endpoint(path("conversations/\(ulid)/messages"))
        endpoint.timeout = 120
        return try await client.send(endpoint, as: VerbaAPIMessageEnvelope.self).data
    }

    func markSlackVoiceListened(messageID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("slack/messages/\(messageID)/voice/listened"), method: .post))
    }

    func shareCallLink(ulid: String) async throws -> String {
        let data = try await client.send(Endpoint(path: path("calls/\(ulid)/link"), method: .post))
        return (try? JSONDecoder().decode(VerbaJSON.self, from: data))?["url"]?.string ?? ""
    }

    func openContext(type: String, id: Int, audience: String) async throws -> VerbaAPIConversation {
        try await client.send(Endpoint(path: path("context"), method: .post, body: json(["context_type": type, "context_id": id, "audience": audience])), as: VerbaAPIConversationEnvelope.self).data
    }

    func markVoiceListened(messageID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("messages/\(messageID)/voice/listened"), method: .post))
    }

    func markRead(ulid: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/read"), method: .post))
    }

    func markUnread(ulid: String, messageID: Int?) async throws -> VerbaAPIMarkedUnread {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/unread"), method: .post, body: json(messageID.map { ["message_id": $0] } ?? [:])), as: VerbaAPIMarkedUnread.self)
    }

    func markSlackUnread(channelID: Int, ts: String?) async throws -> VerbaAPIMarkedUnread {
        try await client.send(Endpoint(path: path("slack/\(channelID)/unread"), method: .post, body: json(ts.map { ["ts": $0] } ?? [:])), as: VerbaAPIMarkedUnread.self)
    }

    func markDelivered(ulids: [String]) async throws {
        _ = try await client.send(Endpoint(path: path("delivered"), method: .post, body: json(["conversation_ulids": ulids])))
    }

    func openChannels() async throws -> [VerbaAPIOpenChannel] {
        try await client.send(Endpoint(path: path("open-channels")), as: VerbaAPIOpenChannels.self).data ?? []
    }

    func joinOpenChannel(ulid: String) async throws -> VerbaAPIConversation {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/join"), method: .post), as: VerbaAPIConversationEnvelope.self).data
    }

    func leaveConversation(ulid: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/leave"), method: .post))
    }

    func addMembers(ulid: String, userIDs: [Int]) async throws -> VerbaAPIInviteAnswer {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/members"), method: .post, body: json(["user_ids": userIDs])), as: VerbaAPIInviteAnswer.self)
    }

    func setAccess(ulid: String, isOpen: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/access"), method: .patch, body: json(["is_open": isOpen])))
    }

    func removeMember(ulid: String, userID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/members/\(userID)"), method: .delete))
    }

    func setMembersCanInvite(ulid: String, membersCanInvite: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/settings"), method: .patch, body: json(["members_can_invite": membersCanInvite])))
    }

    func setDeskPhoto(ulid: String, photo: UploadFile) async throws {
        var form = MultipartForm()
        form.add(files: [photo], as: "image")
        var endpoint = form.endpoint(path("conversations/\(ulid)/image"))
        endpoint.timeout = 60
        _ = try await client.send(endpoint)
    }

    func removeDeskPhoto(ulid: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/image"), method: .delete))
    }

    func leaveSlackGroup(channelID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/leave"), method: .post))
    }

    func archiveSlackDirect(channelID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/archive"), method: .post))
    }

    func archive(ulid: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/archive"), method: .post))
    }

    func polish(_ text: String) async throws -> VerbaAPIPolish {
        try await client.send(Endpoint(path: path("polish"), method: .post, body: json(["text": text, "channel": "verba"])), as: VerbaAPIPolish.self)
    }

    func acknowledgeAlert(id: Int) async throws -> VerbaAPIAlert {
        try await client.send(Endpoint(path: path("alerts/\(id)/acknowledge"), method: .post), as: VerbaAPIAlert.self)
    }

    func resolveAlert(id: Int) async throws -> VerbaAPIAlert {
        try await client.send(Endpoint(path: path("alerts/\(id)/resolve"), method: .post), as: VerbaAPIAlert.self)
    }

    func decideApproval(ulid: String, approve: Bool) async throws -> String? {
        try await client.send(Endpoint(path: path("approvals/\(ulid)"), method: .post, body: json(["approve": approve])), as: VerbaAPIApprovalDecision.self).status
    }

    func setWatching(ulid: String, isWatching: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/watch"), method: .post, body: json(["is_watching": isWatching])))
    }

    func setMuted(ulid: String, isMuted: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/mute"), method: .post, body: json(["is_muted": isMuted])))
    }

    func react(messageID: Int, emoji: String) async throws {
        _ = try await client.send(Endpoint(path: path("messages/\(messageID)/reactions"), method: .post, body: json(["emoji": emoji])))
    }

    func forward(messageID: Int, to ulid: String, key: String) async throws {
        _ = try await client.send(Endpoint(path: path("messages/\(messageID)/forward"), method: .post, body: json(["conversation": ulid, "idempotency_key": key])))
    }

    func forwardSlack(channelID: Int, ts: String, to ulid: String, key: String) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/forward"), method: .post, body: json(["ts": ts, "conversation": ulid, "idempotency_key": key])))
    }

    func edit(messageID: Int, body: String) async throws {
        _ = try await client.send(Endpoint(path: path("messages/\(messageID)"), method: .patch, body: json(["body": body])))
    }

    func delete(messageID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("messages/\(messageID)"), method: .delete))
    }

    func pin(messageID: Int, pinned: Bool) async throws -> Int? {
        try await client.send(Endpoint(path: path("messages/\(messageID)/pin"), method: .post, body: json(["pinned": pinned])), as: VerbaAPIPinAnswer.self).pinnedCount
    }

    func createPrivateDesk(name: String, purpose: String?, userIDs: [Int]) async throws -> VerbaAPIConversation {
        try await client.send(Endpoint(path: path("conversations"), method: .post, body: json(["name": name, "purpose": purpose ?? NSNull(), "user_ids": userIDs])), as: VerbaAPIConversationEnvelope.self).data
    }

    func startConversation(userIDs: [Int]) async throws -> VerbaAPIConversation {
        try await client.send(Endpoint(path: path("conversations"), method: .post, body: json(["user_ids": userIDs])), as: VerbaAPIConversationEnvelope.self).data
    }

    func messageDraft(source: String, messageID: Int) async throws -> VerbaAPIMessageDraft {
        try await client.send(Endpoint(path: path("message-records/\(source)/\(messageID)/draft")), as: VerbaAPIMessageDraft.self)
    }

    func raiseTicket(source: String, messageID: Int, fields: VerbaTicketFields) async throws -> String {
        var form = MultipartForm()
        for field in fields.formFields {
            form.add(field.name, field.value)
        }
        form.add(files: fields.files.map { UploadFile(name: $0.name, mimeType: $0.mimeType, data: $0.data) }, as: "images[]")
        var endpoint = form.endpoint(path("message-records/\(source)/\(messageID)/ticket"))
        endpoint.timeout = 120
        let data = try await client.send(endpoint)
        return (try? JSONDecoder().decode(VerbaJSON.self, from: data))?["reference"]?.string ?? ""
    }

    func shareAnswer(questionULID: String) async throws -> Bool {
        try await client.send(Endpoint(path: path("questions/\(questionULID)/share"), method: .post), as: VerbaAPIShared.self).shared ?? false
    }

    func setChatWallpaper(conversationULID: String?, slackChannelID: Int?, pattern: String?, colour: String?) async throws -> VerbaAPIWallpaperAnswer {
        var body: [String: Any] = ["pattern": pattern ?? NSNull(), "colour": colour ?? NSNull()]
        if let conversationULID { body["conversation_ulid"] = conversationULID }
        if let slackChannelID { body["slack_channel_id"] = slackChannelID }
        return try await client.send(Endpoint(path: path("wallpaper"), method: .post, body: json(body)), as: VerbaAPIWallpaperAnswer.self)
    }

    func markWallpapersSeen() async throws {
        _ = try await client.send(Endpoint(path: path("wallpaper/seen"), method: .post))
    }

    func deskRoom(ulid: String) async throws -> VerbaAPIDeskRoom {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/desk-room")), as: VerbaAPIDeskRoom.self)
    }

    func endMeeting(code: String) async throws -> Bool {
        try await client.send(Endpoint(path: path("meetings/\(code)"), method: .delete), as: VerbaAPIMeetingEnded.self).ended ?? false
    }

    func taskOptions() async throws -> VerbaAPITaskOptions {
        try await client.send(Endpoint(path: path("tasks/options")), as: VerbaAPITaskOptions.self)
    }

    func createTask(_ fields: [String: Any]) async throws -> String {
        let data = try await client.send(Endpoint(path: path("tasks"), method: .post, body: json(fields)))
        let answer = try? JSONDecoder().decode(VerbaJSON.self, from: data)
        return answer?["data"]?["reference"]?.string ?? answer?["reference"]?.string ?? ""
    }

    func addToTicket(source: String, messageID: Int, reference: String, wholeThread: Bool, confirmsCopy: Bool) async throws -> String {
        var fields: [String: Any] = ["ticket": reference, "whole_thread": wholeThread]
        if confirmsCopy {
            fields["confirm_copy"] = true
        }
        let data = try await client.send(Endpoint(path: path("message-records/\(source)/\(messageID)/ticket-comment"), method: .post, body: json(fields)))
        return (try? JSONDecoder().decode(VerbaJSON.self, from: data))?["reference"]?.string ?? reference
    }

    func searchTickets(_ search: String) async throws -> [VerbaJSON] {
        let data = try await client.send(Endpoint(path: path("tickets/search"), queryItems: [URLQueryItem(name: "search", value: search)]))
        if case .array(let rows) = try JSONDecoder().decode(VerbaJSON.self, from: data) { return rows }
        return []
    }

    func teamRoom(ulid: String) async throws -> VerbaJSON {
        let data = try await client.send(Endpoint(path: path("conversations/\(ulid)/team-room")))
        return try JSONDecoder().decode(VerbaJSON.self, from: data)
    }

    func proposeTeamName(ulid: String, name: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/team-votes"), method: .post, body: json(["kind": "name", "name": name])))
    }

    func addTeamVoteOption(voteID: Int, field: String, value: String) async throws {
        _ = try await client.send(Endpoint(path: path("team-votes/\(voteID)/options"), method: .post, body: json([field: value])))
    }

    func castTeamVote(voteID: Int, optionID: Int) async throws {
        _ = try await client.send(Endpoint(path: path("team-votes/\(voteID)/vote"), method: .post, body: json(["option_id": optionID])))
    }

    func gifs(query: String, page: Int) async throws -> VerbaJSON {
        var items = [URLQueryItem(name: "page", value: String(page))]
        if !query.isEmpty { items.append(URLQueryItem(name: "q", value: query)) }
        let data = try await client.send(Endpoint(path: path("gifs"), queryItems: items))
        return try JSONDecoder().decode(VerbaJSON.self, from: data)
    }

    func remind(messageID: Int, remindAt: String) async throws {
        _ = try await client.send(Endpoint(path: path("messages/\(messageID)/reminders"), method: .post, body: json(["remind_at": remindAt])))
    }

    func remind(slackChannelID: Int, ts: String, remindAt: String) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(slackChannelID)/reminders"), method: .post, body: json(["ts": ts, "remind_at": remindAt])))
    }

    func scheduled() async throws -> VerbaJSON {
        let data = try await client.send(Endpoint(path: path("scheduled")))
        return try JSONDecoder().decode(VerbaJSON.self, from: data)
    }

    func schedule(ulid: String?, slackChannelID: Int?, text: String, sendAt: String, key: String, parentID: Int? = nil, threadTS: String? = nil, alsoToChannel: Bool = false, notifiesEveryone: Bool = false) async throws {
        let base = slackChannelID.map { "slack/\($0)/scheduled" } ?? "conversations/\(ulid ?? "")/scheduled"
        var body: [String: Any] = ["text": text, "send_at": sendAt, "idempotency_key": key]
        if slackChannelID == nil, let parentID {
            body["parent_id"] = parentID
        }
        if slackChannelID != nil {
            if let threadTS {
                body["thread_ts"] = threadTS
                body["also_to_channel"] = alsoToChannel
            }
            if notifiesEveryone {
                body["notify_everyone"] = true
            }
        }
        _ = try await client.send(Endpoint(path: path(base), method: .post, body: json(body)))
    }

    func reschedule(id: Int, sendAt: String, text: String? = nil) async throws {
        var body: [String: Any] = ["send_at": sendAt]
        if let text { body["text"] = text }
        _ = try await client.send(Endpoint(path: path("scheduled/\(id)"), method: .patch, body: json(body)))
    }

    func cancelScheduled(id: Int) async throws {
        _ = try await client.send(Endpoint(path: path("scheduled/\(id)"), method: .delete))
    }

    func sendScheduledNow(id: Int) async throws {
        _ = try await client.send(Endpoint(path: path("scheduled/\(id)/send"), method: .post))
    }

    func home() async throws -> VerbaJSON {
        let data = try await client.send(Endpoint(path: path("home")))
        return try JSONDecoder().decode(VerbaJSON.self, from: data)
    }

    func chatStats(ulid: String?, slackChannelID: Int?, range: String) async throws -> VerbaAPIChatStats {
        let base = slackChannelID.map { "slack/\($0)/stats" } ?? "conversations/\(ulid ?? "")/stats"
        return try await client.send(Endpoint(path: path(base), queryItems: [URLQueryItem(name: "range", value: range)]), as: VerbaAPIChatStats.self)
    }

    func filesAndLinks(ulid: String?, slackChannelID: Int?, kind: String, sort: String, query: String, cursor: String?) async throws -> VerbaJSON {
        let base = slackChannelID.map { "slack/\($0)/files-links" } ?? "conversations/\(ulid ?? "")/files-links"
        var items = [URLQueryItem(name: "kind", value: kind), URLQueryItem(name: "sort", value: sort)]
        if !query.isEmpty { items.append(URLQueryItem(name: "q", value: query)) }
        if let cursor { items.append(URLQueryItem(name: "cursor", value: cursor)) }
        let data = try await client.send(Endpoint(path: path(base), queryItems: items))
        return try JSONDecoder().decode(VerbaJSON.self, from: data)
    }

    func slackMessages(channelID: Int, cursor: String? = nil) async throws -> VerbaAPISlackMessages {
        try await client.send(Endpoint(path: path("slack/\(channelID)/messages"), queryItems: cursor.map { [URLQueryItem(name: "cursor", value: $0)] } ?? []), as: VerbaAPISlackMessages.self)
    }

    func slackMembers(channelID: Int) async throws -> [VerbaAPISlackMember] {
        try await client.send(Endpoint(path: path("slack/\(channelID)/members")), as: [VerbaAPISlackMember].self)
    }

    private func uploadVideoInChunks(ulid: String, video: VerbaUploadFile) async throws -> String {
        let uploadID = await VerbaVideoUploadIDs.shared.current(for: video.uploadID)
        var offset = 0
        repeat {
            let end = min(offset + VerbaUploadFile.videoChunkBytes, video.data.count)
            var form = MultipartForm()
            form.add("upload_id", uploadID)
            form.add("offset", String(offset))
            form.add(files: [UploadFile(name: video.name, mimeType: video.mimeType, data: video.data.subdata(in: offset..<end))], as: "chunk")
            var endpoint = form.endpoint(path("conversations/\(ulid)/video-chunks"))
            endpoint.timeout = 120
            _ = try await client.send(endpoint)
            offset = end
        } while offset < video.data.count
        await VerbaVideoUploadIDs.shared.allPiecesArrived(for: video.uploadID)
        return uploadID
    }

    private func uploadLargeSlackFile(channelID: Int, file: VerbaUploadFile) async throws -> String {
        let started = try await client.send(Endpoint(path: path("slack/\(channelID)/large-files"), method: .post, body: json(["name": file.name, "size": file.data.count, "mime_type": file.mimeType])), as: VerbaAPILargeUpload.self)
        var parts: [[String: Any]] = []
        for (index, link) in started.urls.enumerated() {
            guard let url = URL(string: link) else { throw APIError.rejected(message: L10n.formatInSavedLanguage("The file did not reach storage. Check your connection and try again.")) }
            let start = index * started.partBytes
            let end = min(start + started.partBytes, file.data.count)
            var request = URLRequest(url: url, timeoutInterval: 600)
            request.httpMethod = "PUT"
            let (_, response) = try await URLSession.shared.upload(for: request, from: file.data.subdata(in: start..<end))
            guard let http = response as? HTTPURLResponse, http.statusCode < 300, let etag = http.value(forHTTPHeaderField: "ETag") else {
                throw APIError.rejected(message: L10n.formatInSavedLanguage("The file did not reach storage. Check your connection and try again."))
            }
            parts.append(["part": index + 1, "etag": etag])
        }
        var state = try await client.send(Endpoint(path: path("slack/\(channelID)/large-files/\(started.upload)/complete"), method: .post, body: json(["parts": parts])), as: VerbaAPILargeUploadState.self)
        let giveUpAt = Date().addingTimeInterval(35 * 60)
        while state.state == "relaying" {
            guard Date() < giveUpAt else { throw APIError.rejected(message: L10n.formatInSavedLanguage("Slack is taking too long with this file. Try again.")) }
            try await Task.sleep(for: .seconds(2))
            do {
                state = try await client.send(Endpoint(path: path("slack/\(channelID)/large-files/\(started.upload)")), as: VerbaAPILargeUploadState.self)
            } catch let error as APIError where error.isPassing {
                continue
            }
        }
        guard state.state == "done", let fileID = state.fileId else {
            throw APIError.rejected(message: state.error ?? L10n.formatInSavedLanguage("Slack did not accept this file. Try again."))
        }
        return fileID
    }

    func sendSlackFiles(channelID: Int, text: String, files: [VerbaUploadFile], key: String, threadTS: String? = nil, notifiesEveryone: Bool = false, maxFileBytes: Int? = nil) async throws {
        var fileIDs: [String] = []
        for file in files {
            if file.data.count > (maxFileBytes ?? VerbaUploadFile.slackFileBytes) {
                fileIDs.append(try await uploadLargeSlackFile(channelID: channelID, file: file))
                continue
            }
            var form = MultipartForm()
            form.add(files: [UploadFile(name: file.name, mimeType: file.mimeType, data: file.data)], as: "file")
            var endpoint = form.endpoint(path("slack/\(channelID)/files"))
            endpoint.timeout = 120
            let uploaded = try await client.send(endpoint, as: VerbaAPISlackUpload.self)
            fileIDs.append(uploaded.fileId)
        }
        var body: [String: Any] = ["file_ids": fileIDs, "idempotency_key": key]
        if !text.isEmpty {
            body["text"] = text
        }
        if let threadTS {
            body["thread_ts"] = threadTS
        }
        if notifiesEveryone {
            body["notify_everyone"] = true
        }
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/files/send"), method: .post, body: json(body)))
    }

    func sendSlack(channelID: Int, text: String, key: String, threadTS: String? = nil, alsoToChannel: Bool = false, notifiesEveryone: Bool = false) async throws {
        var body: [String: Any] = ["text": text, "idempotency_key": key]
        if let threadTS {
            body["thread_ts"] = threadTS
            body["also_to_channel"] = alsoToChannel
        }
        if notifiesEveryone {
            body["notify_everyone"] = true
        }
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/messages"), method: .post, body: json(body)))
    }

    func pins(ulid: String) async throws -> [VerbaAPIMessage] {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/pins")), as: VerbaAPIMessages.self).data ?? []
    }

    func callSummary(callUlid: String) async throws -> VerbaAPICallSummary {
        try await client.send(Endpoint(path: path("calls/\(callUlid)/summary")), as: VerbaAPICallSummary.self)
    }

    func translateRecording(ulid: String, part: String, language: String) async throws -> VerbaAPIRecordingTranslation {
        try await client.send(Endpoint(path: path("call-recordings/\(ulid)/translate"), method: .post, body: json(["part": part, "language": language]), timeout: 90), as: VerbaAPIRecordingTranslation.self)
    }

    func unreadCounts() async throws -> VerbaAPIUnreadCounts {
        try await client.send(Endpoint(path: path("activity/unread")), as: VerbaAPIUnreadCounts.self)
    }

    func slackDirectUnread() async throws -> [Int: VerbaAPISlackDirectUnread] {
        let people = try await client.send(Endpoint(path: path("slack-direct-unread")), as: VerbaAPISlackDirectUnreadList.self).people ?? [:]
        return Dictionary(uniqueKeysWithValues: people.compactMap { key, value in Int(key).map { ($0, value) } })
    }

    func directSlackMessages(ulid: String, beforeTS: String? = nil) async throws -> VerbaAPIDirectSlackPage {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/slack-messages"), queryItems: beforeTS.map { [URLQueryItem(name: "before_ts", value: $0)] } ?? []), as: VerbaAPIDirectSlackPage.self)
    }

    func openSlackDirect(ulid: String) async throws -> VerbaAPIDirectSlackPage {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/slack-direct"), method: .post), as: VerbaAPIDirectSlackPage.self)
    }

    func recordLinks(source: String, messageIDs: [Int]) async throws -> [Int: [VerbaAPIRecordChip]] {
        let data = try await client.send(Endpoint(path: path("message-records/\(source)/links"), method: .post, body: json(["ids": messageIDs])))
        let answer = try JSONDecoder().decode(VerbaAPIRecordLinks.self, from: data)
        return Dictionary((answer.links ?? [:]).compactMap { key, chips in Int(key).map { ($0, chips) } }, uniquingKeysWith: { first, _ in first })
    }

    func recordCards(urls: [String]) async throws -> [String: VerbaAPIRecordCard] {
        let data = try await client.send(Endpoint(path: path("record-cards"), method: .post, body: json(["urls": urls])))
        return try JSONDecoder().decode(VerbaAPIRecordCards.self, from: data).cards ?? [:]
    }

    func setNickname(userID: Int, nickname: String?) async throws -> [String: String] {
        let answer = try await client.send(
            Endpoint(path: path("people/\(userID)/nickname"), method: .post, body: json(["nickname": nickname ?? NSNull()])),
            as: VerbaAPINicknames.self
        )
        return answer.nicknames ?? [:]
    }

    func transcribeVoice(_ voice: VerbaRecordedVoice) async throws -> String {
        var form = MultipartForm()
        form.add(files: [UploadFile(name: "voice-note.m4a", mimeType: "audio/mp4", data: voice.data)], as: "voice")
        var endpoint = form.endpoint(path("voice/transcribe"))
        endpoint.timeout = 60
        return try await client.send(endpoint, as: VerbaAPIVoiceTranscript.self).text ?? ""
    }

    func profileCard(userID: Int) async throws -> VerbaAPIProfileCard {
        try await client.send(Endpoint(path: path("people/\(userID)")), as: VerbaAPIProfileCardEnvelope.self).data
    }

    func slackVersions(channelID: Int, ts: String) async throws -> VerbaAPISlackVersions {
        try await client.send(Endpoint(path: path("slack/\(channelID)/versions"), queryItems: [URLQueryItem(name: "ts", value: ts)]), as: VerbaAPISlackVersions.self)
    }

    func slackPins(channelID: Int) async throws -> [VerbaAPISlackMessage] {
        try await client.send(Endpoint(path: path("slack/\(channelID)/pins")), as: [VerbaAPISlackMessage].self)
    }

    func slackThread(channelID: Int, ts: String, cursor: String? = nil) async throws -> VerbaAPISlackThread {
        let query = [URLQueryItem(name: "ts", value: ts)] + (cursor.map { [URLQueryItem(name: "cursor", value: $0)] } ?? [])
        return try await client.send(Endpoint(path: path("slack/\(channelID)/thread"), queryItems: query), as: VerbaAPISlackThread.self)
    }

    func reactSlack(channelID: Int, ts: String, name: String?, emoji: String, add: Bool) async throws {
        var body: [String: Any] = ["ts": ts, "add": add]
        if let name {
            body["name"] = name
        } else {
            body["emoji"] = emoji
        }
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/reactions"), method: .post, body: json(body)))
    }

    func pinSlack(channelID: Int, ts: String, pinned: Bool) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/pin"), method: .post, body: json(["ts": ts, "pinned": pinned])))
    }

    func editSlack(channelID: Int, ts: String, text: String, notifiesEveryone: Bool = false) async throws {
        var body: [String: Any] = ["ts": ts, "text": text, "format": "readable"]
        if notifiesEveryone { body["notify_everyone"] = true }
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/messages"), method: .patch, body: json(body)))
    }

    func ownSlackText(channelID: Int, ts: String) async throws -> String {
        try await client.send(Endpoint(path: path("slack/\(channelID)/messages/own-text"), queryItems: [URLQueryItem(name: "ts", value: ts)]), as: VerbaAPIOwnSlackText.self).text
    }

    func deleteSlack(channelID: Int, ts: String) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/messages"), method: .delete, body: json(["ts": ts])))
    }

    func markAllSlackRead() async throws {
        _ = try await client.send(Endpoint(path: path("slack-read-all"), method: .post))
    }

    func sendTyping(ulid: String) async throws {
        _ = try await client.send(Endpoint(path: path("conversations/\(ulid)/typing"), method: .post))
    }

    func slackSearch(query: String, filters: [URLQueryItem], cursor: String? = nil) async throws -> VerbaAPISlackHits {
        var items = filters + [URLQueryItem(name: "q", value: query)]
        if let cursor { items.append(URLQueryItem(name: "cursor", value: cursor)) }
        return try await client.send(Endpoint(path: path("slack-search"), queryItems: items), as: VerbaAPISlackHits.self)
    }

    func slackPeople() async throws -> [VerbaAPISlackPerson] {
        try await client.send(Endpoint(path: path("slack-search/people")), as: [VerbaAPISlackPerson].self)
    }

    func conversationSearch(ulid: String, query: String) async throws -> [VerbaAPIConversationHits.Item] {
        try await client.send(Endpoint(path: path("conversations/\(ulid)/search"), queryItems: [URLQueryItem(name: "q", value: query)]), as: VerbaAPIConversationHits.self).items ?? []
    }

    func markSlackRead(channelID: Int, ts: String? = nil) async throws {
        _ = try await client.send(Endpoint(path: path("slack/\(channelID)/read"), method: .post, body: json(ts.map { ["ts": $0] } ?? [:])))
    }
}

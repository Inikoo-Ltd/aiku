import Foundation

struct VerbaPerson: Identifiable, Hashable, Sendable {
    let id: Int
    var name: String
    let handle: String
    var statusEmoji: String?
    var statusText: String?
    var isOnline: Bool
    var isApp = false

    var initials: String {
        let words = name.split(separator: " ").prefix(2)
        return words.compactMap { $0.first.map(String.init) }.joined().uppercased()
    }

    var firstName: String {
        name.split(separator: " ").first.map(String.init) ?? name
    }

    var status: String? {
        let parts = [statusEmoji, statusText].compactMap { $0 }
        return parts.isEmpty ? nil : parts.joined(separator: " ")
    }
}

enum VerbaSection: String, CaseIterable, Hashable, Sendable {
    case home
    case ops
    case verbs
    case desks
    case activity
    case calls
    case alerts
}

enum VerbaChatKind: Hashable, Sendable {
    case ops
    case direct(personID: Int)
    case group
    case team
    case desk(isPrivate: Bool)
    case alerts
    case slackDirect
}

struct VerbaChatCategory: Codable, Hashable, Identifiable, Sendable {
    static let nameLength = 40
    static let perSection = 30

    let id: String
    var section: String
    var name: String
    var items: [String]

    var fields: [String: Any] {
        ["id": id, "section": section, "name": name, "items": items]
    }
}

enum VerbaListGroup: Hashable, Sendable {
    case alerts
    case teams
    case starred
    case category(VerbaChatCategory)
    case work
    case verbs
    case groups
    case general
    case privateDesks
}

struct VerbaChat: Identifiable, Hashable, Sendable {
    let id: String
    var title: String
    let kind: VerbaChatKind
    var unread: Int = 0
    var hasMention = false
    var isMuted = false
    var isWatching = false
    var isStarred = false
    var memberIDs: [Int] = []
    var memberCount: Int = 0
    var topic: String?
    var bookmarks: [VerbaBookmark] = []
    var isMember = true
    var isArchived = false
    var ulid: String?
    var canCall = false
    var slackChannelID: Int?
    var pinnedCount = 0
    var canInvite = false
    var canAttachSlack = false
    var isOpenChannel = false
    var wallpaper: VerbaChatWallpaper?

    var isSlack: Bool {
        slackChannelID != nil
    }

    func keepingLoadedDetails(of earlier: VerbaChat) -> VerbaChat {
        var chat = self
        chat.memberCount = earlier.memberCount
        chat.topic = topic ?? earlier.topic
        chat.bookmarks = earlier.bookmarks
        chat.wallpaper = wallpaper ?? earlier.wallpaper
        return chat
    }

    var isDesk: Bool {
        if case .desk = kind { return true }
        return false
    }

    var isPrivateDesk: Bool {
        if case .desk(let isPrivate) = kind { return isPrivate }
        return false
    }

    var directPersonID: Int? {
        if case .direct(let personID) = kind { return personID }
        return nil
    }
}

struct VerbaRecordingTranslation: Hashable, Sendable {
    var summary: String?
    var decisions: [String]
    var actionItems: [String]
    var transcript: [VerbaAPICallSummary.Line]
}

struct VerbaDirectSlack: Hashable, Sendable {
    var channelID: Int?
    var sendsToSlack = false
    var canSend = false
    var writeReason: String?
    var lastReadTS: String?
    var newestTS: String?

    static func messageID(_ slackMessageID: Int) -> Int {
        -1_000_000_000 - slackMessageID
    }
}

enum VerbaDelivery: Hashable, Sendable {
    case sending
    case sent
    case delivered
    case read
    case failed
}

enum VerbaAttachment: Hashable, Sendable {
    case photo(label: String)
    case voice(seconds: Int)
    case file(name: String, kind: String, size: String)
    case gif(name: String)
}

struct VerbaReaction: Hashable, Sendable {
    let emoji: String
    var count: Int
    var isMine: Bool
    var slackName: String?
}

struct VerbaQuote: Hashable, Sendable {
    let author: String
    let text: String
    var messageID: Int?
}

struct VerbaSharedItem: Identifiable, Hashable, Sendable {
    enum Kind: Hashable, Sendable {
        case media
        case file
        case link
    }

    let id: String
    let kind: Kind
    let title: String
    let detail: String
    let url: String
    let previewURL: String?
    let fileName: String?
}

struct VerbaPendingFile: Identifiable, Hashable, Sendable {
    let id = UUID()
    let attachment: VerbaAttachment
    let upload: VerbaUploadFile
}

struct VerbaApproval: Hashable, Sendable {
    enum Status: String, Sendable {
        case pending
        case approved
        case declined
        case expired
    }

    let ulid: String
    var status: Status
    let tool: String
    let details: String?
}

struct VerbaAlertCard: Hashable, Sendable {
    enum Status: String, Sendable {
        case open
        case acknowledged
        case resolved
    }

    let id: Int
    var status: Status
    var occurrences: Int
    var lastSeenAt: Date?
    var acknowledgedBy: String?
    var acknowledgedAt: Date?
    var resolvedBy: String?
    var resolvedAt: Date?
    var resolutionNote: String?
}

struct VerbaChatWallpaper: Hashable, Sendable {
    var pattern: VerbaWallpaperPattern
    var colourHex: UInt32?

    init(pattern: VerbaWallpaperPattern, colourHex: UInt32?) {
        self.pattern = pattern
        self.colourHex = colourHex
    }

    init?(_ wallpaper: VerbaAPIWallpaper?, isSet: Bool?) {
        guard isSet == true, let wallpaper else { return nil }
        pattern = wallpaper.pattern.flatMap(VerbaWallpaperPattern.init) ?? .plain
        colourHex = wallpaper.colour.flatMap(Self.hex)
    }

    static func hex(_ text: String) -> UInt32? {
        UInt32(text.trimmingCharacters(in: CharacterSet(charactersIn: "#")), radix: 16)
    }
}

struct VerbaDeskRoom: Hashable, Sendable {
    var messagesThisWeek: Int
    var peopleThisWeek: Int
    var creatorID: Int?
}

struct VerbaTicketFields: Sendable {
    var subject: String
    var description: String
    var priority: String?
    var module: String?
    var kind: String?
    var type: String?

    var body: [String: Any] {
        var fields: [String: Any] = ["subject": subject, "description": description, "confirm_copy": true]
        if let priority { fields["priority"] = priority }
        if let module { fields["module"] = module }
        if let kind { fields["kind"] = kind }
        if let type { fields["type"] = type }
        return fields
    }
}

struct VerbaAssistantNote: Hashable, Sendable {
    enum Status: Hashable, Sendable {
        case working
        case waitingForAiku
        case waitingForAssistant(of: String)
        case answeredPrivately(to: String)
    }

    var isFromAssistant = false
    var ownerName: String?
    var status: Status?
    var shareULID: String?
}

struct VerbaMessage: Identifiable, Hashable, Sendable {
    let id: Int
    let authorID: Int
    let day: String
    let time: String
    var body: String
    var quote: VerbaQuote?
    var attachment: VerbaAttachment?
    var reactions: [VerbaReaction] = []
    var isForwarded = false
    var translation: String?
    var delivery: VerbaDelivery = .sent
    var note: String?
    var approval: VerbaApproval?
    var alert: VerbaAlertCard?
    var assistant: VerbaAssistantNote?
    var replyCount = 0
    var isPinned = false
    var isEdited = false
    var isDeleted = false
    var earlierVersions: [String] = []
    var readBy: [VerbaReceipt] = []
    var deliveredTo: [VerbaReceipt] = []
    var imageURL: String?
    var fileURL: String?
    var voiceURL: String?
    var isCallEntry = false
    var isSlack = false
    var slackText: String?
    var moreFiles: [VerbaExtraFile] = []

    var editText: String {
        slackText.map(VerbaRemote.slackBoxText) ?? body
    }
}

struct VerbaExtraFile: Hashable, Sendable {
    let name: String
    let kind: String
    let size: String
    let isImage: Bool
    var imageURL: String?
    var fileURL: String?
}

struct VerbaReceipt: Hashable, Sendable {
    let personID: Int
    let time: String
}

enum VerbaActivityKind: Hashable, Sendable {
    case direct
    case mention
    case thread(replies: Int)
    case callSummary
}

struct VerbaActivityItem: Identifiable, Hashable, Sendable {
    var id: Int
    let key: String
    let personID: Int
    let kind: VerbaActivityKind
    let place: String?
    let time: String
    let text: String
    var isUnread: Bool
    let chatID: String
    var who: String?
    var readKey: String?
    var summaryCallUlid: String?
    var messageID: Int?
}

enum VerbaCallOutcome: Hashable, Sendable {
    case live
    case noAnswer
    case missed
    case answered(minutes: Int)
}

struct VerbaCallEntry: Identifiable, Hashable, Sendable {
    var id: Int
    let title: String
    let initials: String
    let colourSeed: Int
    let isVideo: Bool
    let outcome: VerbaCallOutcome
    let time: String
    var people: String?
    var summary: String?
    var isSummaryPending = false
    var hasUnreadSummary = false
    var actionItemsCount = 0
    var callUlid: String?
    var conversationUlid: String?
    var otherPersonID: Int?
}

struct VerbaBookmark: Identifiable, Hashable, Sendable {
    let id: Int
    let title: String
    let url: URL?
}

struct VerbaTypist: Hashable, Sendable {
    let name: String
    let until: Date
}

struct VerbaEditedVersion: Hashable, Sendable {
    let text: String
    let replacedAt: Date?
}

struct VerbaGif: Identifiable, Hashable, Sendable {
    let id: String
    let previewURL: String
    let url: String
}

struct VerbaStory: Identifiable, Hashable, Sendable {
    let id: Int
    let category: String
    let day: String
    let headline: String
    let blurb: String
    let author: String
    let place: String
    var imageURL: String?
    var chatID = ""
}

struct VerbaStatusPreset: Identifiable, Hashable, Sendable {
    var id: String { text }
    let emoji: String
    let text: String
    let clearsAfter: VerbaClearAfter
}

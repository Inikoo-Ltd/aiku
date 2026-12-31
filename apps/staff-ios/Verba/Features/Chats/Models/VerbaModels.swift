import Foundation

struct VerbaPerson: Identifiable, Hashable, Sendable {
    let id: Int
    var name: String
    let handle: String
    var statusEmoji: String?
    var statusText: String?
    var isOnline: Bool
    var isApp = false
    var statusUntil: Date?
    var quietUntil: Date?
    var leaveUntil: String?
    var isGuest = false

    var isQuiet: Bool {
        quietUntil.map { $0 > .now } ?? false
    }

    var isActive: Bool {
        isOnline && !isQuiet
    }

    var leaveEnd: Date? {
        guard let leaveUntil else { return nil }
        let end = leaveUntil.count == 10 ? VerbaRemote.date(leaveUntil + "T23:59:59Z") : VerbaRemote.date(leaveUntil)
        return end.flatMap { $0 >= .now ? $0 : nil }
    }

    @MainActor
    var leaveLabel: String? {
        guard let leaveEnd else { return nil }
        let isPartOfDay = leaveUntil?.count != 10 && Calendar.current.component(.second, from: leaveEnd) == 0
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        if isPartOfDay {
            formatter.dateFormat = "HH:mm"
        } else {
            formatter.timeZone = leaveUntil?.count == 10 ? TimeZone(identifier: "UTC") : .current
            formatter.setLocalizedDateFormatFromTemplate("EEE d MMM")
        }
        return L10n.format("On leave until %@", formatter.string(from: leaveEnd))
    }

    @MainActor
    var shownStatus: String? {
        guard let mark = statusMark else { return nil }
        return [mark.emoji, mark.label].filter { !$0.isEmpty }.joined(separator: " ")
    }

    @MainActor
    var statusMark: VerbaStatusMark? {
        if let leaveLabel {
            return VerbaStatusMark(emoji: "🌴", label: leaveLabel)
        }
        if let statusUntil, statusUntil <= .now { return nil }
        guard statusEmoji != nil || statusText != nil else { return nil }
        let label = [statusText, statusUntil.map { L10n.format("until %@", Self.timeLabel($0)) }].compactMap { $0 }.joined(separator: " · ")
        return VerbaStatusMark(emoji: statusEmoji ?? "💬", label: label)
    }

    @MainActor
    var nameMarks: [VerbaStatusMark] {
        let quiet = isQuiet && leaveEnd == nil ? VerbaStatusMark(emoji: "🧘", label: presenceLabel) : nil
        return [quiet, statusMark].compactMap { $0 }
    }

    @MainActor
    var presenceLabel: String {
        if let quietUntil, isQuiet {
            return Calendar.current.component(.year, from: quietUntil) >= 2099 ? L10n.text("Do not disturb") : L10n.format("Do not disturb until %@", Self.timeLabel(quietUntil))
        }
        return L10n.text(isOnline ? "Active" : "Offline")
    }

    @MainActor
    private static func timeLabel(_ date: Date) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        if Calendar.current.isDateInToday(date) {
            formatter.dateFormat = "HH:mm"
        } else {
            formatter.setLocalizedDateFormatFromTemplate("EEE d MMM HH:mm")
        }
        return formatter.string(from: date)
    }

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

struct VerbaStatusMark: Hashable, Sendable {
    let emoji: String
    let label: String
}

enum VerbaSection: String, CaseIterable, Hashable, Sendable {
    case home
    case ops
    case verbs
    case desks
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

    static func cleanName(_ name: String) -> String {
        shortened(name.trimmingCharacters(in: .whitespacesAndNewlines)).trimmingCharacters(in: .whitespacesAndNewlines)
    }

    /// aiku counts code points, and one letter on screen can be several of them.
    static func shortened(_ name: String) -> String {
        var length = 0
        return String(name.prefix { letter in
            length += letter.unicodeScalars.count
            return length <= nameLength
        })
    }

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
    case notes
    case teams
    case starred
    case category(VerbaChatCategory)
    case work
    case verbs
    case groups
    case joined
    case general
    case privateDesks
    case archived
}

extension VerbaListGroup {
    var foldName: String {
        switch self {
        case .alerts: "alerts"
        case .notes: "notes"
        case .teams: "teams"
        case .starred: "starred"
        case .category(let category): "category-\(category.id)"
        case .work: "work"
        case .verbs: "direct"
        case .groups: "groups"
        case .joined: "joined"
        case .general: "public"
        case .privateDesks: "private"
        case .archived: "archived"
        }
    }

    var isFoldedAtFirst: Bool { self == .archived }
}

enum VerbaFolds {
    static func key(_ group: VerbaListGroup, in section: VerbaSection) -> String {
        "\(section.rawValue):\(group.foldName)"
    }

    static func isFolded(_ group: VerbaListGroup, in section: VerbaSection, changed: Set<String>) -> Bool {
        changed.contains(key(group, in: section)) != group.isFoldedAtFirst
    }

    static func toggled(_ group: VerbaListGroup, in section: VerbaSection, changed: Set<String>) -> Set<String> {
        let key = key(group, in: section)
        return changed.contains(key) ? changed.subtracting([key]) : changed.union([key])
    }

    static func isShown(_ group: VerbaListGroup, in section: VerbaSection, changed: Set<String>, filter: String) -> Bool {
        !filter.trimmingCharacters(in: .whitespaces).isEmpty || !isFolded(group, in: section, changed: changed)
    }
}

enum VerbaOpsFilter: String, CaseIterable, Hashable, Sendable {
    case all, unread, deliveryNotes, picking, orders, tasks, tickets

    var title: String {
        switch self {
        case .all: "All"
        case .unread: "Unread"
        case .deliveryNotes: "Delivery notes"
        case .picking: "Picking"
        case .orders: "Orders"
        case .tasks: "Tasks"
        case .tickets: "Tickets"
        }
    }

    var contextTypes: Set<String>? {
        switch self {
        case .all, .unread: nil
        case .deliveryNotes: ["DeliveryNote"]
        case .picking: ["PickingSession"]
        case .orders: ["Order"]
        case .tasks: ["StaffTask"]
        case .tickets: ["Ticket"]
        }
    }

    func keeps(_ chat: VerbaChat) -> Bool {
        switch self {
        case .all: true
        case .unread: chat.unread > 0 || chat.hasMention
        default: chat.contextType.map { contextTypes?.contains($0) ?? true } ?? false
        }
    }
}

enum VerbaDeskFilter: String, CaseIterable, Hashable, Sendable {
    case all, open, invited

    var title: String {
        switch self {
        case .all: "All"
        case .open: "Public"
        case .invited: "Private"
        }
    }

    func keeps(_ chat: VerbaChat) -> Bool {
        switch self {
        case .all: true
        case .open: chat.kind == .team || (chat.isDesk && !chat.isPrivateDesk)
        case .invited: chat.kind == .team || chat.isPrivateDesk || chat.kind == .group
        }
    }
}

enum VerbaListOrder {
    static func sorted(_ chats: [VerbaChat], isDeskSection: Bool) -> [VerbaChat] {
        let indexed = Array(chats.enumerated())
        let byActivity = indexed.filter { !(isDeskSection && $0.element.isSlack) }.sorted { left, right in
            if left.element.isStarred != right.element.isStarred { return left.element.isStarred }
            let leftDate = left.element.lastMessageAt ?? .distantPast
            let rightDate = right.element.lastMessageAt ?? .distantPast
            if leftDate != rightDate { return leftDate > rightDate }
            return left.offset < right.offset
        }
        let slackDesks = indexed.filter { isDeskSection && $0.element.isSlack }.sorted { left, right in
            if left.element.isStarred != right.element.isStarred { return left.element.isStarred }
            if left.element.badge != right.element.badge { return left.element.badge > right.element.badge }
            if left.element.unread != right.element.unread { return left.element.unread > right.element.unread }
            let byName = left.element.title.localizedCaseInsensitiveCompare(right.element.title)
            if byName != .orderedSame { return byName == .orderedAscending }
            return left.offset < right.offset
        }
        return (byActivity + slackDesks).map(\.element)
    }
}

enum VerbaContextLabel {
    static func key(of contextType: String?) -> String {
        switch contextType {
        case "DeliveryNote": "Delivery note"
        case "PickingSession": "Picking session"
        case "Order": "Order"
        case "StaffTask": "Task"
        case "Ticket": "Ticket"
        case "ChatSession": "Customer chat"
        default: "Record (thing)"
        }
    }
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
    var canManage = false
    var canLeave = false
    var creatorID: Int?
    var membersCanInvite: Bool?
    var imageURL: String?
    var canAttachSlack = false
    var isSlackAttached = false
    var isOpenChannel = false
    var wallpaper: VerbaChatWallpaper?
    var hasHistory = false
    var memberEvents: [VerbaMemberEvent] = []
    var contextURL: URL?
    var task: VerbaChatTask?
    var otherPersonID: Int?
    var isWorkChat = false
    var isColleagueDirect = false
    var badge = 0
    var slackUnread = 0
    var lastMessageAt: Date?
    var isInList = true
    var isJoined: Bool?
    var isHidden = false
    var isNotes = false
    var opensFromRecord = false
    var countsMentions = true
    var contextType: String?
    var lastMessage: String?
    var lastMessageAuthorID: Int?
    var isLastMessageVoice = false

    var canArchive: Bool {
        guard kind != .team, kind != .alerts else { return false }
        return ulid != nil || (kind == .slackDirect && !isNotes)
    }

    var isSlackDesk: Bool { slackChannelID != nil && ulid == nil && isDesk }

    @MainActor var leaveNote: String {
        if isSlackDesk {
            return L10n.text("You leave it in Slack too.")
        }
        if kind == .slackDirect {
            return L10n.text("You stop getting its messages in Verba, but you stay in it in Slack. To come back, write in it from Slack.")
        }
        if opensFromRecord {
            return L10n.text("You stop getting its messages. Open the chat from the record itself to come back.")
        }
        if kind == .ops {
            return L10n.text("You stop getting its messages.")
        }
        if kind == .group && !isNamedGroup {
            return L10n.text("You stop getting its messages. Nobody can add you back.")
        }
        return isOpenChannel || kind == .team
            ? L10n.text("You keep the messages up to now and can join again at any time.")
            : L10n.text("You keep the messages up to now and get back in only if invited again.")
    }

    var badgeCount: Int {
        isMuted || isQuiet || !isMember || (isArchived && !isSlack) ? 0 : badge
    }

    /// A public V-Desk the person neither joined nor starred is there to be read: it shows only what is for them alone,
    /// a mention or a reply in their thread.
    var isQuiet: Bool {
        isJoined == false && !hasMention && isSlack && isDesk && !isPrivateDesk && !isStarred
    }

    var isFollowed: Bool {
        if case .desk(let isPrivate) = kind { return isPrivate || isStarred || !isSlack }
        return true
    }

    var hasNewToFollow: Bool {
        isFollowed && !isMuted && isMember && !isArchived && unread > 0
    }

    var hasFaintNew: Bool {
        !isFollowed && !isQuiet && !isMuted && unread > 0 && !hasMention
    }

    var isNamedGroup: Bool {
        kind == .group && !title.trimmingCharacters(in: .whitespaces).isEmpty
    }

    var countsEveryMessage: Bool {
        directPersonID != nil || kind == .slackDirect || (kind == .group && !isNamedGroup)
    }

    var canMute: Bool {
        ulid != nil && !isSlack
    }

    var canMuteDesk: Bool {
        isSlack && !isArchived && !isNotes && (isDesk || (kind == .slackDirect && ulid == nil))
    }

    var isSlack: Bool {
        slackChannelID != nil
    }

    var isAikuDesk: Bool {
        membersCanInvite != nil
    }

    var sharesSlack: Bool {
        slackChannelID == nil && ulid != nil && kind != .ops && kind != .alerts && (directPersonID != nil || isSlackAttached)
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

struct VerbaSendBlocked: LocalizedError {
    let reason: String?

    var errorDescription: String? {
        reason ?? L10n.formatInSavedLanguage("The message was not sent.")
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
    var personIDs: [Int] = []
    var slackPeople: [String] = []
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
    var sentAt: Date?
    var messageID: Int?

    func sent(at date: Date?) -> VerbaSharedItem {
        var item = self
        item.sentAt = date
        return item
    }

    func from(message id: Int?) -> VerbaSharedItem {
        var item = self
        item.messageID = id
        return item
    }

    static func byMonth(_ items: [VerbaSharedItem], calendar: Calendar = .current) -> [(month: Date?, items: [VerbaSharedItem])] {
        var order: [Date?] = []
        var groups: [Date?: [VerbaSharedItem]] = [:]
        for item in items {
            let month = item.sentAt.flatMap { calendar.dateInterval(of: .month, for: $0)?.start }
            if groups[month] == nil {
                order.append(month)
            }
            groups[month, default: []].append(item)
        }
        return order.map { (month: $0, items: groups[$0] ?? []) }
    }
}

struct VerbaPendingFile: Identifiable, Hashable, Sendable {
    let id = UUID()
    let attachment: VerbaAttachment
    let upload: VerbaUploadFile

    static func == (one: VerbaPendingFile, other: VerbaPendingFile) -> Bool {
        one.id == other.id
    }

    func hash(into hasher: inout Hasher) {
        hasher.combine(id)
    }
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
    var referenceURL: String?
    var confirmsCopy = false
    var isMutedForMe = false
    var files: [VerbaUploadFile] = []

    var formFields: [(name: String, value: String)] {
        var fields: [(name: String, value: String)] = [("subject", subject), ("description", description)]
        if confirmsCopy { fields.append(("confirm_copy", "1")) }
        if let referenceURL { fields.append(("reference_url", referenceURL)) }
        if let priority { fields.append(("priority", priority)) }
        if let module { fields.append(("module", module)) }
        if let kind { fields.append(("kind", kind)) }
        if let type { fields.append(("type", type)) }
        fields.append(("reporter_muted", isMutedForMe ? "1" : "0"))
        return fields
    }
}

enum VerbaTicketFiles {
    static let count = 5
    static let bytes = 50 * 1024 * 1024

    @MainActor
    static func adding(_ picked: [VerbaPendingFile], leftOut: Int, unreadable: Int, to files: [VerbaPendingFile]) -> (files: [VerbaPendingFile], problem: String?) {
        var kept = files
        var problems: [String] = []
        var missing = leftOut
        if unreadable > 0 {
            problems.append(L10n.format("Not added, could not be read: %lld.", unreadable))
        }
        for file in picked {
            if file.upload.data.count > bytes {
                problems.append(L10n.format("%@ is too big to send. The limit is %lld MB.", file.upload.name, bytes / 1_048_576))
            } else if kept.count < count {
                kept.append(file)
            } else {
                missing += 1
            }
        }
        if missing > 0 {
            problems.append(L10n.format("Not added: %lld. A message takes up to %lld files.", missing, count))
        }
        return (kept, problems.isEmpty ? nil : problems.joined(separator: " "))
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
    var sentAt: Date?
    var isCallEntry = false
    var callCard: VerbaCallEntryCard?
    var threadParentTS: String?
    var isSlack = false
    var slackText: String?
    var slackNodes: VerbaJSON?
    var moreFiles: [VerbaExtraFile] = []
    var isChangeable = true
    var isGap = false
    var isSystem = false
    var hasAudioFile = false
    var isImportant = false

    var editText: String {
        slackText.map(VerbaRemote.slackBoxText) ?? body
    }
}

struct VerbaCallEntryCard: Hashable, Sendable {
    enum Kind: String, Sendable {
        case voice, video, screen
    }

    enum Outcome: String, Sendable {
        case answered, declined, missed, cancelled
    }

    let kind: Kind
    let outcome: Outcome
    let isStartedByMe: Bool
    let durationSeconds: Int

    init(kind: Kind, outcome: Outcome, isStartedByMe: Bool, durationSeconds: Int) {
        self.kind = kind
        self.outcome = outcome
        self.isStartedByMe = isStartedByMe
        self.durationSeconds = durationSeconds
    }

    init(_ call: VerbaJSON, myUserID: Int?) {
        kind = Kind(rawValue: call["kind"]?.string ?? "") ?? .voice
        outcome = Outcome(rawValue: call["outcome"]?.string ?? "") ?? .answered
        isStartedByMe = myUserID != nil && call["started_by_user_id"]?.int == myUserID
        durationSeconds = call["duration_seconds"]?.int ?? 0
    }

    var callsByVideo: Bool { kind == .video }

    var titleKey: String {
        switch (kind, outcome) {
        case (.screen, .answered): "Screen share"
        case (.screen, .declined): "Screen share declined"
        case (.screen, .missed): isStartedByMe ? "Screen share not answered" : "Missed screen share"
        case (.screen, .cancelled): "Screen share cancelled"
        case (.video, .answered): "Video call"
        case (_, .answered): "Voice call"
        case (_, .declined): "Call declined"
        case (_, .missed): isStartedByMe ? "No answer" : "Missed call"
        case (_, .cancelled): "Call cancelled"
        }
    }

    var actionKey: String { isStartedByMe ? "Call again" : "Call back" }

    var systemImage: String {
        guard outcome == .answered else { return "phone.down.fill" }
        return switch kind {
        case .screen: "display"
        case .video: "video.fill"
        case .voice: "phone.fill"
        }
    }

    var actionImage: String { callsByVideo ? "video.fill" : "phone.fill" }

    @MainActor func detail(callerName: String) -> String {
        if outcome == .answered, durationSeconds > 0 {
            if durationSeconds < 60 { return L10n.format("%lld s", durationSeconds) }
            if durationSeconds < 3600 { return L10n.format("%lld min", Int((Double(durationSeconds) / 60).rounded())) }
            return L10n.format("%1$lld h %2$lld min", durationSeconds / 3600, Int((Double(durationSeconds % 3600) / 60).rounded()))
        }
        return isStartedByMe ? L10n.text("You called") : L10n.format("%@ called you", callerName)
    }
}

struct VerbaMemberEvent: Hashable, Sendable {
    let who: String?
    let kind: String
    let at: Date?
    let subject: String?
    var whoID: Int?
    var subjectID: Int?

    var what: String? {
        switch kind {
        case "created": "Created it"
        case "invited": "Invited"
        case "joined": "Joined it"
        case "left": "Left it"
        case "removed": "Removed, no longer works here"
        case "kicked": "Removed"
        case "opened": "Made it open"
        case "made_private": "Made it private"
        case "members_invite": "Let every member invite people"
        case "creator_invites": "Let only the creator invite people"
        case "photo_changed": "Changed the photo"
        case "photo_removed": "Removed the photo"
        default: nil
        }
    }

    var lineTemplate: String? {
        switch kind {
        case "created": "%@ created this V·Desk"
        case "invited": "%1$@ invited %2$@"
        case "joined": "%@ joined"
        case "left": "%@ left"
        case "removed": "%1$@ removed %2$@, who no longer works here"
        case "kicked": "%1$@ removed %2$@"
        case "opened": "%@ made this V·Desk open: anyone in aiku can join"
        case "made_private": "%@ made this V·Desk private"
        case "members_invite": "%@ let every member invite people"
        case "creator_invites": "%@ let only the creator invite people"
        case "photo_changed": "%@ changed the photo of this V·Desk"
        case "photo_removed": "%@ removed the photo of this V·Desk"
        default: nil
        }
    }

    var hasSubject: Bool {
        kind == "invited" || kind == "removed" || kind == "kicked"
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
    case declined
    case cancelled
    case answered(minutes: Int)

    var isBad: Bool {
        self == .missed || self == .noAnswer || self == .declined
    }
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
    var isIncoming = true
    var canCallBack = false
    var canJoin = false
}

struct VerbaBookmark: Identifiable, Hashable, Sendable {
    let id: Int
    let title: String
    let url: URL?
    var emojiName: String?
    var emoji: String?

    init(_ bookmark: VerbaAPISlackBookmark) {
        id = bookmark.id
        title = bookmark.title ?? ""
        url = bookmark.url.flatMap(URL.init(string:))
        emojiName = bookmark.emojiName
        emoji = bookmark.emoji?.unicode
    }
}

struct VerbaSlackInvitee: Identifiable, Hashable, Sendable {
    let id: String
    let name: String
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
    var importance = 0
    var url: String?

    var isCelebration: Bool { category == "Celebrations" }

    func celebratedPersonID(among people: [VerbaPerson]) -> Int? {
        let text = "\(headline) \(blurb)"
        if let named = people.first(where: { !$0.name.isEmpty && text.localizedCaseInsensitiveContains($0.name) }) {
            return named.id
        }
        return people.first { person in
            let first = person.firstName
            return first.count > 2 && text.localizedCaseInsensitiveContains(first)
        }?.id
    }
    var isImportant: Bool { !isCelebration && importance >= 4 }
}

enum VerbaLinkTarget: Hashable, Sendable {
    case chat(ulid: String, messageID: Int?)
    case slack(channelID: Int)
    case callSummary(callUlid: String)
    case meeting(code: String)

    static func of(_ url: String?) -> VerbaLinkTarget? {
        guard let url else { return nil }
        if let code = firstMatch(#"^https?://[^/?#]+/meet/([A-Za-z0-9]{24})(?:[/?#]|$)"#, in: url, ignoringCase: true) {
            return .meeting(code: code)
        }
        if let ulid = firstMatch(#"[?&]summary=([0-9A-Za-z]{26})"#, in: url) {
            return .callSummary(callUlid: ulid)
        }
        if let ulid = firstMatch(#"/vx/(?:ops/|groups/)?c/([0-9A-Za-z]{26})"#, in: url) {
            return .chat(ulid: ulid, messageID: firstMatch(#"[?&]message=(\d+)"#, in: url).flatMap { Int($0) })
        }
        if let id = firstMatch(#"/vx/(?:groups/slack|d/slack|slack)/(\d+)"#, in: url).flatMap({ Int($0) }) {
            return .slack(channelID: id)
        }
        return nil
    }

    private static func firstMatch(_ pattern: String, in text: String, ignoringCase: Bool = false) -> String? {
        guard let expression = try? NSRegularExpression(pattern: pattern, options: ignoringCase ? [.caseInsensitive] : []),
              let match = expression.firstMatch(in: text, range: NSRange(text.startIndex..., in: text)),
              match.numberOfRanges > 1,
              let range = Range(match.range(at: 1), in: text) else { return nil }
        return String(text[range])
    }
}

struct VerbaStatusPreset: Identifiable, Hashable, Sendable {
    var id: String { text }
    let emoji: String
    let text: String
    let clearsAfter: VerbaClearAfter
}

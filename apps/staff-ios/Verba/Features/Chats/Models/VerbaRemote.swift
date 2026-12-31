import Foundation

struct VerbaRemoteIdentity: Sendable {
    let myUserID: Int
    var languageID: Int?

    func local(_ userID: Int?) -> Int {
        guard let userID else { return VerbaStore.unknownID }
        return userID == myUserID ? VerbaStore.meID : userID
    }

    func remote(_ personID: Int) -> Int {
        personID == VerbaStore.meID ? myUserID : personID
    }
}

enum VerbaRemote {
    static func date(_ text: String?) -> Date? {
        guard let text, !text.isEmpty else { return nil }
        if let date = ServerInstant.date(text) { return date }
        return ServerInstant.date(text.replacingOccurrences(of: #"\.\d+"#, with: "", options: .regularExpression))
    }

    static func dayLabel(_ date: Date?, now: Date = Date()) -> String {
        guard let date else { return "Today" }
        let calendar = Calendar.current
        if calendar.isDate(date, inSameDayAs: now) { return "Today" }
        if let yesterday = calendar.date(byAdding: .day, value: -1, to: now), calendar.isDate(date, inSameDayAs: yesterday) { return "Yesterday" }
        return DateTexts.text(date, pattern: "EEEE d MMMM", locale: Locale(identifier: "en_GB"))
    }

    static func dayTitle(_ day: String) -> String {
        if day == "Today" || day == "Yesterday" { return L10n.formatInSavedLanguage(day) }
        let locale = L10n.formatLocale
        guard locale.language.languageCode?.identifier != "en" else { return day }
        let parser = DateFormatter()
        parser.locale = Locale(identifier: "en_GB")
        parser.dateFormat = "EEEE d MMMM"
        parser.defaultDate = Date()
        guard let date = parser.date(from: day) else { return day }
        let formatter = DateFormatter()
        formatter.locale = locale
        formatter.dateFormat = L10n.datePattern("EEEE d MMMM", locale: locale)
        return formatter.string(from: date)
    }

    static func callNote(_ call: VerbaJSON, fallback: String, myUserID: Int?) -> String {
        guard let outcome = call["outcome"]?.string else { return fallback }
        let isScreen = call["kind"]?.string == "screen"
        switch outcome {
        case "answered":
            let seconds = call["duration_seconds"]?.int ?? 0
            let duration = seconds < 60
                ? L10n.formatInSavedLanguage("%lld s", seconds)
                : L10n.formatInSavedLanguage("%lld min", Int((Double(seconds) / 60).rounded()))
            return L10n.formatInSavedLanguage(isScreen ? "Screen share, %@" : "Call, %@", duration)
        case "declined":
            return L10n.formatInSavedLanguage(isScreen ? "Screen share declined" : "Call declined")
        case "missed":
            if !isScreen, let myUserID, call["started_by_user_id"]?.int == myUserID { return L10n.formatInSavedLanguage("No answer") }
            return L10n.formatInSavedLanguage(isScreen ? "Missed screen share" : "Missed call")
        case "cancelled":
            return L10n.formatInSavedLanguage(isScreen ? "Screen share cancelled" : "Call cancelled")
        default:
            return fallback
        }
    }

    static func dayText(_ date: Date?, now: Date = Date()) -> String {
        dayTitle(dayLabel(date, now: now))
    }

    static func receiptTime(_ date: Date, now: Date = Date()) -> String {
        "\(dayText(date, now: now)) \(time(date))"
    }

    static func listTime(_ date: Date?, now: Date = Date()) -> String {
        guard let date else { return "" }
        let calendar = Calendar.current
        if calendar.isDate(date, inSameDayAs: now) { return time(date) }
        if let yesterday = calendar.date(byAdding: .day, value: -1, to: now), calendar.isDate(date, inSameDayAs: yesterday) {
            return L10n.formatInSavedLanguage("Yesterday")
        }
        if let weekAgo = calendar.date(byAdding: .day, value: -6, to: calendar.startOfDay(for: now)), date >= weekAgo {
            return DateTexts.text(date, pattern: "EEE", locale: L10n.formatLocale)
        }
        return DateTexts.text(date, pattern: L10n.datePattern("d MMM"), locale: L10n.formatLocale)
    }

    static func time(_ date: Date?) -> String {
        guard let date else { return "" }
        return DateTexts.text(date, pattern: "HH:mm", locale: L10n.formatLocale)
    }

    static func person(_ coworker: VerbaAPICoworker, now: Date) -> VerbaPerson {
        let name = coworker.name ?? ""
        return VerbaPerson(
            id: coworker.id,
            name: name,
            handle: handle(of: name),
            statusEmoji: coworker.status?.emoji,
            statusText: coworker.status?.text,
            isOnline: coworker.isOnline(now: now),
            isApp: coworker.isBot == true,
            statusUntil: date(coworker.status?.until),
            quietUntil: date(coworker.quietUntil),
            leaveUntil: coworker.leaveUntil
        )
    }

    static func person(_ participant: VerbaAPIParticipant, identity: VerbaRemoteIdentity) -> VerbaPerson {
        let name = participant.name ?? ""
        return VerbaPerson(id: identity.local(participant.id), name: name, handle: participant.handle ?? handle(of: name), isOnline: false)
    }

    static func handle(of name: String) -> String {
        name.split(separator: " ").first.map { $0.lowercased() } ?? ""
    }

    static func chat(_ conversation: VerbaAPIConversation, identity: VerbaRemoteIdentity, starred: Set<String>) -> VerbaChat? {
        guard conversation.myLeftAt == nil else { return nil }
        let members = (conversation.participants ?? []).map { identity.local($0.id) }
        let kind: VerbaChatKind
        var id = conversation.ulid
        if conversation.isAlertsFeed == true {
            kind = .alerts
            id = VerbaStore.alertsChatID
        } else if conversation.contextType != nil {
            kind = .ops
        } else if conversation.team != nil {
            kind = .team
        } else if conversation.type == "dm" {
            kind = .direct(personID: members.first { $0 != VerbaStore.meID } ?? VerbaStore.meID)
        } else if conversation.isOpen == true {
            kind = .desk(isPrivate: false)
        } else {
            kind = .group
        }
        var chat = VerbaChat(
            id: id,
            title: conversation.contextLabel ?? conversation.name ?? "",
            kind: kind,
            unread: conversation.unreadCount ?? 0,
            hasMention: conversation.hasMention ?? false,
            isMuted: conversation.isMuted ?? false,
            isWatching: conversation.isWatching ?? false,
            isStarred: starred.contains(starKey(ulid: conversation.ulid)),
            memberIDs: members,
            memberCount: members.count,
            topic: conversation.purpose,
            ulid: conversation.ulid,
            canCall: conversation.canCall ?? false,
            pinnedCount: conversation.pinnedCount ?? 0,
            canInvite: conversation.canInvite ?? false,
            canManage: conversation.canManage ?? false,
            canLeave: conversation.canLeave ?? false,
            creatorID: conversation.creatorId.map(identity.local),
            membersCanInvite: conversation.membersCanInvite,
            imageURL: conversation.image?["original_2x"]?.string ?? conversation.image?["original"]?.string,
            canAttachSlack: conversation.canAttachSlack ?? false,
            isSlackAttached: conversation.slackAttached ?? false,
            isOpenChannel: conversation.isOpen ?? false,
            wallpaper: VerbaChatWallpaper(conversation.wallpaper, isSet: conversation.wallpaperIsSet),
            hasHistory: conversation.type == "group" && conversation.name?.isEmpty == false && conversation.team == nil && conversation.contextType == nil && conversation.isAlertsFeed != true,
            memberEvents: (conversation.memberEvents ?? []).reversed().map { VerbaMemberEvent(who: $0.name, kind: $0.kind ?? "", at: date($0.at), subject: $0.subjectName, whoID: $0.userId.map(identity.local), subjectID: $0.subjectId.map(identity.local)) },
            contextURL: conversation.contextUrl.flatMap(URL.init(string:)),
            task: conversation.task.flatMap { task in
                task.reference.map {
                    VerbaChatTask(reference: $0, isOpen: task.isOpen ?? true, statusLabel: task.statusLabel, description: task.description, recordLabel: task.modelLabel, recordURL: task.modelUrl.flatMap(URL.init(string:)))
                }
            }
        )
        chat.opensFromRecord = conversation.contextType.map { VerbaOpsJoin.recordsThatOpenTheirChat.contains($0) } ?? false
        chat.isWorkChat = conversation.contextType.map { VerbaOpsJoin.workContexts.contains($0) } ?? false
        chat.isColleagueDirect = conversation.type == "dm" && conversation.isBotDirect == false
        chat.badge = conversation.badgeCount ?? (chat.countsEveryMessage ? chat.unread : chat.hasMention ? 1 : 0)
        chat.lastMessageAt = date(conversation.lastMessageAt)
        chat.isInList = conversation.team?.isArchived != true
        chat.contextType = conversation.contextType
        chat.lastMessage = conversation.lastMessage
        chat.lastMessageAuthorID = conversation.lastMessageUserId.map(identity.local)
        chat.isLastMessageVoice = conversation.lastMessageIsVoice ?? false
        return chat
    }

    static func chat(_ channel: VerbaAPISlackChannel, isPrivate: Bool, starred: Set<String>) -> VerbaChat {
        VerbaChat(
            id: "slack-\(channel.id)",
            title: channel.name ?? "",
            kind: .desk(isPrivate: isPrivate || channel.isPrivate == true),
            unread: channel.unreadCount ?? 0,
            hasMention: (channel.unreadMentions ?? 0) > 0,
            isMuted: channel.isMuted ?? false,
            isStarred: starred.contains("slack-\(channel.id)"),
            isMember: channel.isMember ?? true,
            isArchived: channel.isArchived ?? false,
            slackChannelID: channel.id,
            badge: channel.unreadMentions ?? 0,
            lastMessageAt: date(channel.lastMessageAt),
            isInList: channel.inList != false,
            isJoined: channel.isJoined,
            countsMentions: channel.countsMentions ?? true,
            lastMessage: channel.lastMessage
        )
    }

    static func directChat(_ channel: VerbaAPISlackChannel, identity: VerbaRemoteIdentity, starred: Set<String>) -> VerbaChat {
        VerbaChat(
            id: "slack-\(channel.id)",
            title: channel.name ?? "",
            kind: .slackDirect,
            unread: channel.unreadCount ?? 0,
            hasMention: (channel.unreadMentions ?? 0) > 0,
            isMuted: channel.isMuted ?? false,
            isStarred: starred.contains("slack-\(channel.id)"),
            topic: channel.workspace,
            slackChannelID: channel.id,
            canLeave: channel.canLeaveGroup ?? false,
            otherPersonID: channel.otherUserId.map(identity.local),
            badge: channel.unreadCount ?? 0,
            lastMessageAt: date(channel.lastMessageAt),
            isInList: channel.isClosed != true,
            isHidden: channel.isHidden ?? false,
            isNotes: channel.isNotes ?? false,
            lastMessage: channel.lastMessage
        )
    }

    static func starKey(ulid: String) -> String {
        "dm-\(ulid)"
    }

    static func message(_ message: VerbaAPIMessage, identity: VerbaRemoteIdentity, participants: [VerbaAPIParticipant]) -> VerbaMessage {
        let created = date(message.createdAt)
        let mine = identity.local(message.userId) == VerbaStore.meID
        let others = participants.filter { identity.local($0.id) != VerbaStore.meID }
        let readers = mine ? receipts(others, at: created, of: \.lastReadAt, identity: identity) : []
        let receivers = mine ? receipts(others, at: created, of: \.lastDeliveredAt, identity: identity) : []
        var delivery = VerbaDelivery.sent
        if mine, !others.isEmpty {
            let readerIDs = Set(readers.map(\.personID))
            let reachedIDs = readerIDs.union(receivers.map(\.personID))
            if readerIDs.count == others.count {
                delivery = .read
            } else if reachedIDs.count == others.count {
                delivery = .delivered
            }
        }
        let myID = identity.myUserID
        let reactions = (message.reactions?.userIDsByKey ?? [:])
            .filter { !$0.value.isEmpty }
            .sorted { $0.key < $1.key }
            .map { VerbaReaction(emoji: $0.key, count: $0.value.count, isMine: $0.value.contains(myID), personIDs: $0.value.map(identity.local)) }
        var mapped = VerbaMessage(
            id: message.id,
            authorID: identity.local(message.userId),
            day: dayLabel(created),
            time: time(created),
            body: message.gifUrl == nil && message.call == nil ? (message.body ?? "") : "",
            quote: message.replyTo.map { VerbaQuote(author: $0.userName ?? "", text: $0.text ?? "", messageID: $0.id) },
            attachment: attachment(of: message),
            reactions: reactions,
            isForwarded: message.isForwarded ?? false,
            delivery: delivery,
            note: message.call.map { callNote($0, fallback: message.body ?? "", myUserID: identity.myUserID) },
            isPinned: message.isPinned ?? false,
            isEdited: message.isEdited ?? false,
            readBy: readers,
            deliveredTo: receivers,
            imageURL: imageURL(of: message)
        )
        mapped.fileURL = (message.attachments?.first ?? message.file)?.url
        mapped.moreFiles = (message.attachments ?? []).dropFirst().map { file in
            VerbaExtraFile(name: file.name ?? "", kind: file.type ?? "", size: size(file.size), isImage: file.isImage == true, imageURL: file.isImage == true ? file.url : nil, fileURL: file.url)
        }
        mapped.voiceURL = message.voice?.url
        mapped.sentAt = created
        mapped.isCallEntry = message.call != nil
        mapped.callCard = message.call.flatMap { $0["outcome"]?.string == nil ? nil : VerbaCallEntryCard($0, myUserID: identity.myUserID) }
        mapped.approval = message.approval.map(approval)
        mapped.alert = message.alert.map(alert)
        mapped.assistant = assistantNote(of: message)
        mapped.translation = mine ? nil : message.translation(into: identity.languageID)
        mapped.isChangeable = message.call == nil && message.voice == nil && message.question == nil && message.isAlertNote != true
        mapped.isImportant = message.isImportant ?? false
        return mapped
    }

    static func assistantNote(of message: VerbaAPIMessage) -> VerbaAssistantNote? {
        let asker = message.question?.asker ?? ""
        let status: VerbaAssistantNote.Status? = switch (message.question?.status, message.question?.route) {
        case ("working", _): .working
        case ("waiting", "own_assistant"): .waitingForAssistant(of: asker)
        case ("waiting", _): .waitingForAiku
        case ("answered", _) where message.question?.isPrivate == true && message.question?.isShared != true: .answeredPrivately(to: asker)
        default: nil
        }
        guard message.assistant != nil || status != nil else { return nil }
        return VerbaAssistantNote(isFromAssistant: message.assistant != nil, ownerName: message.assistant?.of, status: status, shareULID: message.assistant?.share)
    }

    static func approval(_ approval: VerbaAPIApproval) -> VerbaApproval {
        VerbaApproval(ulid: approval.ulid, status: VerbaApproval.Status(rawValue: approval.status ?? "") ?? .expired, tool: approval.tool ?? "", details: approval.details)
    }

    static func alert(_ alert: VerbaAPIAlert) -> VerbaAlertCard {
        VerbaAlertCard(
            id: alert.id,
            status: VerbaAlertCard.Status(rawValue: alert.status ?? "") ?? .open,
            occurrences: alert.occurrences ?? 1,
            lastSeenAt: date(alert.lastSeenAt),
            acknowledgedBy: alert.acknowledgedBy,
            acknowledgedAt: date(alert.acknowledgedAt),
            resolvedBy: alert.resolvedBy,
            resolvedAt: date(alert.resolvedAt),
            resolutionNote: alert.resolutionNote
        )
    }

    private static func imageURL(of message: VerbaAPIMessage) -> String? {
        if let gif = message.gifUrl { return gif }
        if let file = (message.attachments ?? []).first(where: { $0.isImage == true }) ?? message.file.flatMap({ $0.isImage == true ? $0 : nil }) {
            return file.url
        }
        return message.image?["original2x"]?.string ?? message.image?["original_2x"]?.string ?? message.image?["original"]?.string
    }

    static func chatID(fromURL url: String?, ulidToChatID: [String: String]) -> String {
        guard let url, let components = URLComponents(string: url) else { return "" }
        let segments = components.path.split(separator: "/").map(String.init)
        if let index = segments.firstIndex(of: "slack"), index + 1 < segments.count, let id = Int(segments[index + 1]) {
            return "slack-\(id)"
        }
        for segment in segments.reversed() where segment.count == 26 {
            return ulidToChatID[segment] ?? segment
        }
        return ""
    }

    static func relativeTime(_ date: Date?, now: Date = Date()) -> String {
        guard let date else { return "" }
        let minutes = Int(now.timeIntervalSince(date) / 60)
        if minutes < 1 { return L10n.formatInSavedLanguage("now") }
        if minutes < 60 { return L10n.formatInSavedLanguage("%lld min", minutes) }
        if Calendar.current.isDate(date, inSameDayAs: now) { return time(date) }
        return "\(dayText(date, now: now)) \(time(date))"
    }

    static func activity(_ item: VerbaAPIActivityItem, index: Int, identity: VerbaRemoteIdentity, ulidToChatID: [String: String]) -> VerbaActivityItem {
        let kind: VerbaActivityKind = switch item.kind {
        case "mention": .mention
        case "thread": .thread(replies: item.replies ?? 0)
        case "summary": .callSummary
        default: .direct
        }
        return VerbaActivityItem(
            id: index,
            key: item.key,
            personID: item.userId.map(identity.local) ?? VerbaStore.unknownID,
            kind: kind,
            place: item.where,
            time: relativeTime(date(item.at)),
            text: item.text ?? "",
            isUnread: item.isUnread ?? false,
            chatID: kind == .callSummary ? "" : chatID(fromURL: item.url, ulidToChatID: ulidToChatID),
            who: item.who,
            readKey: item.readKey,
            summaryCallUlid: kind == .callSummary ? item.url.flatMap { URLComponents(string: $0) }?.queryItems?.first { $0.name == "summary" }?.value : nil,
            messageID: item.url.flatMap { URLComponents(string: $0) }?.queryItems?.first { $0.name == "message" }?.value.flatMap(Int.init)
        )
    }

    static func call(_ row: VerbaAPICallRow, index: Int, identity: VerbaRemoteIdentity, nicknames: [Int: String]) -> VerbaCallEntry {
        let title = row.otherUserId.flatMap { nicknames[$0] } ?? row.who ?? ""
        let outcome: VerbaCallOutcome = switch row.status {
        case "live": .live
        case "missed": .missed
        case "declined": .declined
        case "no_answer": .noAnswer
        case "cancelled": .cancelled
        default: .answered(minutes: max(1, ((row.durationSeconds ?? 0) + 59) / 60))
        }
        let others = (row.participants ?? []).filter { identity.local($0.id) != VerbaStore.meID }.compactMap { person in person.id.flatMap { nicknames[$0] } ?? person.name }
        let started = date(row.startedAt)
        return VerbaCallEntry(
            id: index,
            title: title,
            initials: VerbaPerson(id: 0, name: title, handle: "", isOnline: false).initials,
            colourSeed: row.otherUserId ?? abs(row.ulid.hashValue % 8),
            isVideo: row.kind != nil && row.kind != "voice",
            outcome: outcome,
            time: "\(dayText(started)) \(time(started))",
            people: others.count > 1 ? others.joined(separator: ", ") : nil,
            summary: row.summaryPreview,
            isSummaryPending: row.summary == "pending",
            hasUnreadSummary: row.summary == "unread",
            actionItemsCount: row.actionItemsCount ?? 0,
            callUlid: row.ulid,
            conversationUlid: row.conversationUlid,
            otherPersonID: row.otherUserId.map(identity.local),
            isIncoming: row.direction != "outgoing",
            canCallBack: row.canCallBack ?? false,
            canJoin: row.canJoin ?? false
        )
    }

    static func searchHit(_ item: VerbaJSON, identity: VerbaRemoteIdentity, ulidToChatID: [String: String]) -> (chatID: String, message: VerbaMessage)? {
        guard let id = item["message_id"]?.int, let ulid = item["conversation_ulid"]?.string else { return nil }
        let sent = date(item["sent_at"]?.string)
        let message = VerbaMessage(
            id: id,
            authorID: identity.local(item["user_id"]?.int),
            day: dayLabel(sent),
            time: time(sent),
            body: item["text"]?.plainText ?? ""
        )
        return (ulidToChatID[ulid] ?? ulid, message)
    }

    private static func receipts(_ participants: [VerbaAPIParticipant], at created: Date?, of keyPath: KeyPath<VerbaAPIParticipant, String?>, identity: VerbaRemoteIdentity) -> [VerbaReceipt] {
        guard let created else { return [] }
        return participants.compactMap { participant in
            guard let seen = date(participant[keyPath: keyPath]), seen >= created else { return nil }
            return VerbaReceipt(personID: identity.local(participant.id), time: receiptTime(seen))
        }
    }

    private static func attachment(of message: VerbaAPIMessage) -> VerbaAttachment? {
        if let gif = message.gifUrl {
            return .gif(name: URL(string: gif)?.lastPathComponent ?? "GIF")
        }
        if let seconds = message.voice?.duration {
            return .voice(seconds: Int(seconds.rounded()))
        }
        if let file = message.attachments?.first ?? message.file {
            if file.isImage == true {
                return .photo(label: file.name ?? "")
            }
            return .file(name: file.name ?? "", kind: file.type ?? "", size: size(file.size))
        }
        if message.image != nil, message.image != .null {
            return .photo(label: "")
        }
        return nil
    }

    static func scheduled(_ item: VerbaJSON, ulidToChatID: [String: String]) -> VerbaScheduledMessage? {
        guard let id = item["id"]?.int, let sendAt = date(item["send_at"]?.string) else { return nil }
        let failed = item["state"]?.string == "failed"
        return VerbaScheduledMessage(
            id: id,
            chatID: chatID(fromURL: item["target"]?["url"]?.string, ulidToChatID: ulidToChatID),
            place: item["target"]?["name"]?.string ?? "",
            body: item["text"]?.string ?? "",
            sendAt: sendAt,
            failure: failed ? (item["failure_reason"]?.string ?? L10n.formatInSavedLanguage("The message was not sent.")) : nil,
            hasMentions: item["has_mentions"]?.bool ?? false
        )
    }

    static func storyCategory(_ key: String?) -> String {
        switch key {
        case "celebration": "Celebrations"
        case "product": "Product"
        case "people": "People"
        case "announcement": "Announcements"
        case "ops": "Operations"
        case "sales": "Sales"
        default: "Other"
        }
    }

    static func story(_ item: VerbaJSON, ulidToChatID: [String: String]) -> VerbaStory? {
        guard let id = item["id"]?.int, let headline = item["headline"]?.string else { return nil }
        let image = item["image"]
        return VerbaStory(
            id: id,
            category: storyCategory(item["category"]?.string),
            day: dayLabel(date(item["happened_at"]?.string)),
            headline: headline,
            blurb: item["blurb"]?.string ?? "",
            author: item["author"]?.string ?? "",
            place: item["where"]?.string ?? "",
            imageURL: image?.string ?? image?["original"]?.string,
            chatID: chatID(fromURL: item["url"]?.string, ulidToChatID: ulidToChatID),
            importance: item["importance"]?.int ?? 0,
            url: item["url"]?.string
        )
    }

    static func shared(_ item: VerbaJSON, sharedBy by: String) -> VerbaSharedItem? {
        sharedItem(item, sharedBy: by)?.from(message: item["message_id"]?.int)
    }

    private static func sharedItem(_ item: VerbaJSON, sharedBy by: String) -> VerbaSharedItem? {
        guard let key = item["key"]?.string, let kind = item["kind"]?.string else { return nil }
        let sent = date(item["sent_at"]?.string)
        let when = dayText(sent)
        switch kind {
        case "link":
            guard let url = item["link"]?["url"]?.string else { return nil }
            let host = URL(string: url)?.host() ?? url
            return VerbaSharedItem(id: key, kind: .link, title: item["link"]?["text"]?.string ?? url, detail: [host, by, when].filter { !$0.isEmpty }.joined(separator: " · "), url: url, previewURL: nil, fileName: nil).sent(at: sent)
        case "media" where item["media"] != nil:
            let media = item["media"]
            let full = media?["gif_url"]?.string ?? media?["image"]?["original"]?.string
            let thumb = media?["thumbnail"]?["original_2x"]?.string ?? media?["thumbnail"]?["original"]?.string ?? full
            guard let full else { return nil }
            return VerbaSharedItem(id: key, kind: .media, title: media?["name"]?.string ?? "", detail: [by, when].filter { !$0.isEmpty }.joined(separator: " · "), url: full, previewURL: thumb, fileName: nil).sent(at: sent)
        default:
            guard let file = item["file"], let url = file["url"]?.string else { return nil }
            let name = file["name"]?.string ?? ""
            let isMedia = kind == "media"
            let preview = isMedia && file["is_video"]?.bool != true ? (file["thumbnail_url"]?.string ?? url) : nil
            return VerbaSharedItem(id: key, kind: isMedia ? .media : .file, title: name, detail: [by, when, size(file["size"]?.int)].filter { !$0.isEmpty }.joined(separator: " · "), url: url, previewURL: preview, fileName: name).sent(at: sent)
        }
    }

    static func size(_ bytes: Int?) -> String {
        guard let bytes else { return "" }
        return ByteCountFormatter.string(fromByteCount: Int64(bytes), countStyle: .file)
    }

    static func slackBoxText(_ stored: String) -> String {
        var box = ""
        var rest = Substring(stored)
        while let open = rest.firstIndex(of: "<") {
            guard let close = rest[open...].firstIndex(of: ">"), !rest[rest.index(after: open)..<close].contains("<") else {
                box += readable(rest[...open])
                rest = rest[rest.index(after: open)...]
                continue
            }
            box += readable(rest[..<open]) + rest[open...close]
            rest = rest[rest.index(after: close)...]
        }
        return box + readable(rest)
    }

    private static func readable(_ part: Substring) -> String {
        part.replacingOccurrences(of: "&lt;", with: "<").replacingOccurrences(of: "&gt;", with: ">").replacingOccurrences(of: "&amp;", with: "&")
    }

    static func gifAddress(_ text: String) -> String? {
        text.range(of: #"^https://static\.klipy\.com/\S+\.(gif|webp)$"#, options: [.regularExpression, .caseInsensitive]) == nil ? nil : text
    }

    static func threadParentTS(of message: VerbaAPISlackMessage) -> String? {
        guard let threadTS = message.threadTs, threadTS != message.ts, message.isBroadcast ?? true else { return nil }
        return threadTS
    }

    static func threadPreview(_ text: String) -> String {
        let line = text.split(whereSeparator: \.isWhitespace).joined(separator: " ")
        return line.count > 90 ? "\(line.prefix(90))…" : line
    }

    static func slackMessage(_ message: VerbaAPISlackMessage, identity: VerbaRemoteIdentity, people: inout [Int: VerbaPerson]) -> VerbaMessage? {
        guard message.isDeleted != true else { return nil }
        let sent = date(message.sentAt)
        let author = message.author
        let authorID: Int
        if let userID = author?.userId {
            authorID = identity.local(userID)
            if people[authorID] == nil, let name = author?.name, !name.isEmpty {
                people[authorID] = VerbaPerson(id: authorID, name: name, handle: handle(of: name), isOnline: false, isApp: author?.isBot == true)
            }
        } else {
            authorID = VerbaStore.slackGuestID(for: author?.name ?? "")
            if people[authorID] == nil {
                let name = author?.name ?? "Slack"
                people[authorID] = VerbaPerson(id: authorID, name: name, handle: handle(of: name), isOnline: false, isApp: author?.isBot == true)
            }
        }
        let mine = Set(message.myReactions ?? [])
        let file = message.files?.first
        var mapped = VerbaMessage(
            id: message.id,
            authorID: authorID,
            day: dayLabel(sent),
            time: time(sent),
            body: message.nodes?.plainText.trimmingCharacters(in: .whitespacesAndNewlines) ?? "",
            reactions: (message.reactions ?? []).compactMap { reaction in
                guard let name = reaction.name else { return nil }
                return VerbaReaction(emoji: reaction.unicode ?? ":\(name):", count: reaction.count ?? 1, isMine: mine.contains(name), slackName: name, slackPeople: reaction.people ?? [])
            },
            replyCount: message.replyCount ?? 0,
            isPinned: message.isPinned ?? false,
            isEdited: message.isEdited ?? false
        )
        mapped.isSlack = true
        mapped.threadParentTS = threadParentTS(of: message)
        mapped.slackText = message.text
        mapped.slackNodes = message.nodes
        mapped.isGap = message.isGap ?? false
        mapped.isChangeable = message.isGap != true && message.isSystem != true && author?.isBot != true
        mapped.isSystem = message.isSystem == true
        mapped.hasAudioFile = message.files?.contains { $0.audioType != nil } == true
        if let gif = gifAddress(mapped.body), file == nil {
            mapped.body = ""
            mapped.slackNodes = nil
            mapped.attachment = .gif(name: URL(string: gif)?.lastPathComponent ?? "GIF")
            mapped.imageURL = gif
        }
        mapped.moreFiles = (message.files ?? []).dropFirst().filter { $0.audioType == nil }.map { file in
            VerbaExtraFile(name: file.name ?? "", kind: file.type ?? "", size: size(file.size), isImage: file.isImage == true && file.url != nil, imageURL: file.isImage == true ? file.thumbnailUrl ?? file.url : nil, fileURL: file.url)
        }
        if let file {
            if file.audioType != nil, let url = file.url {
                mapped.attachment = .voice(seconds: 0)
                mapped.voiceURL = url
            } else if file.isImage == true, let url = file.url {
                mapped.attachment = .photo(label: file.name ?? "")
                mapped.imageURL = file.thumbnailUrl ?? url
                mapped.fileURL = url
            } else {
                mapped.attachment = .file(name: file.name ?? "", kind: file.type ?? "", size: size(file.size))
                mapped.fileURL = file.url
                if file.url == nil {
                    mapped.note = file.note
                }
            }
        }
        return mapped
    }
}

import Foundation
import Observation

@MainActor
@Observable
final class VerbaStore {
    static let shared = VerbaStore()

    static let meID = 0
    static let aikuID = 90
    static let alertsChatID = "alerts"

    var people: [VerbaPerson]
    var chats: [VerbaChat]
    var messages: [String: [VerbaMessage]]
    var threadReplies: [Int: [VerbaMessage]]
    var activity: [VerbaActivityItem]
    var calls: [VerbaCallEntry]
    var stories: [VerbaStory]
    var updates: [VerbaUpdate]
    var scheduled: [VerbaScheduledMessage]
    var reminders: [VerbaReminder] = []
    var teamPolls: [String: [VerbaTeamPoll]] = VerbaTeamPollSample.polls()
    var tickets = [
        VerbaTicket(id: "HELP-1038", subject: "Label printer at packing 2 skips lines"),
        VerbaTicket(id: "HELP-1041", subject: "AR24811 stuck in picking"),
        VerbaTicket(id: "HELP-1044", subject: "Returns scanner does not pair"),
    ]
    private var nextTicketNumber = 1045
    var myStatusEmoji: String? = "🏡"
    var myStatusText: String? = "Working from home"
    var notificationsPausedUntil: String?
    private var nextMessageID = 1000

    init() {
        people = VerbaSample.people
        chats = VerbaSample.chats
        messages = VerbaSample.messages
        threadReplies = VerbaSample.threadReplies
        activity = VerbaSample.activity
        calls = VerbaSample.calls
        stories = VerbaSample.stories
        updates = VerbaSample.updates
        scheduled = [
            VerbaScheduledMessage(id: 1, chatID: "dm-sarah", body: "Reminder: pickup moved to 15:30.", sendAt: VerbaSchedule.tomorrowAtNine()),
            VerbaScheduledMessage(id: 2, chatID: "warehouse", body: "Last pickup today is 17:30.", sendAt: VerbaSchedule.todayAt(hour: 17), failure: "Not sent: the V·Desk is archived"),
        ]
    }

    func setMe(name: String) {
        guard !name.isEmpty, let index = people.firstIndex(where: { $0.id == Self.meID }) else { return }
        people[index].name = name
        people[index].statusEmoji = myStatusEmoji
        people[index].statusText = myStatusText
    }

    func person(_ id: Int) -> VerbaPerson? {
        people.first { $0.id == id }
    }

    var me: VerbaPerson {
        person(Self.meID) ?? VerbaSample.people[0]
    }

    var coworkers: [VerbaPerson] {
        people.filter { $0.id != Self.meID && !$0.isApp }
    }

    func chat(_ id: String) -> VerbaChat? {
        chats.first { $0.id == id }
    }

    func chats(in section: VerbaSection) -> [VerbaChat] {
        chats.filter { chat in
            guard chat.isMember, !chat.isArchived else { return false }
            return switch (section, chat.kind) {
            case (.ops, .ops): true
            case (.verbs, .direct), (.verbs, .group), (.verbs, .team), (.verbs, .alerts): true
            case (.desks, .desk): true
            default: false
            }
        }
    }

    func groups(in section: VerbaSection, filter: String) -> [(group: VerbaListGroup, chats: [VerbaChat])] {
        let query = filter.trimmingCharacters(in: .whitespaces)
        let shown = chats(in: section).filter { query.isEmpty || title(of: $0).localizedCaseInsensitiveContains(query) }
        let starred = shown.filter(\.isStarred)
        let rest = shown.filter { !$0.isStarred }
        var result: [(VerbaListGroup, [VerbaChat])] = []
        switch section {
        case .ops:
            result = [(.starred, starred), (.work, rest)]
        case .verbs:
            result = [
                (.alerts, rest.filter { $0.kind == .alerts }),
                (.teams, rest.filter { $0.kind == .team }),
                (.starred, starred),
                (.verbs, rest.filter { $0.directPersonID != nil }),
                (.groups, rest.filter { $0.kind == .group }),
            ]
        case .desks:
            result = [
                (.starred, starred),
                (.general, rest.filter { $0.isDesk && !$0.isPrivateDesk }),
                (.privateDesks, rest.filter(\.isPrivateDesk)),
            ]
        default:
            break
        }
        return result.filter { !$0.1.isEmpty }.map { (group: $0.0, chats: $0.1) }
    }

    func unreadCount(in section: VerbaSection) -> Int {
        switch section {
        case .ops, .verbs, .desks:
            chats(in: section).filter { $0.unread > 0 && !$0.isMuted && $0.kind != .alerts }.count
        case .activity:
            activity.filter(\.isUnread).count
        case .calls:
            calls.filter { $0.outcome == .missed }.count
        case .alerts:
            chat(Self.alertsChatID)?.unread ?? 0
        case .home:
            0
        }
    }

    func title(of chat: VerbaChat) -> String {
        if let personID = chat.directPersonID, let person = person(personID) {
            return person.name
        }
        return chat.title
    }

    func toggleStar(_ chatID: String) {
        update(chatID) { $0.isStarred.toggle() }
    }

    func toggleMute(_ chatID: String) {
        update(chatID) { $0.isMuted.toggle() }
    }

    func markRead(_ chatID: String) {
        update(chatID) {
            $0.unread = 0
            $0.hasMention = false
        }
    }

    func archive(_ chatID: String) {
        update(chatID) { $0.isArchived = true }
    }

    func unarchive(_ chatID: String) {
        update(chatID) { $0.isArchived = false }
    }

    var archivedDesks: [VerbaChat] {
        chats.filter { $0.isDesk && $0.isArchived && $0.isMember }
    }

    var publicDesks: [VerbaChat] {
        chats.filter { $0.isDesk && !$0.isPrivateDesk && !$0.isArchived }
            .sorted { $0.memberCount > $1.memberCount }
    }

    func join(_ chatID: String) {
        update(chatID) {
            $0.isMember = true
            $0.memberCount += 1
            if !$0.memberIDs.contains(Self.meID) {
                $0.memberIDs.append(Self.meID)
            }
        }
    }

    func leave(_ chatID: String) {
        update(chatID) {
            $0.isMember = false
            $0.isStarred = false
            $0.memberCount = max(0, $0.memberCount - 1)
            $0.memberIDs.removeAll { $0 == Self.meID }
        }
    }

    func rename(_ chatID: String, to title: String) {
        let trimmed = Self.deskName(title)
        guard !trimmed.isEmpty else { return }
        update(chatID) { $0.title = trimmed }
    }

    func changeTopic(_ chatID: String, to topic: String) {
        let trimmed = topic.trimmingCharacters(in: .whitespacesAndNewlines)
        update(chatID) { $0.topic = trimmed.isEmpty ? nil : trimmed }
    }

    func createDesk(name: String, topic: String, isPrivate: Bool) -> String? {
        let title = Self.deskName(name)
        guard !title.isEmpty else { return nil }
        let trimmedTopic = topic.trimmingCharacters(in: .whitespacesAndNewlines)
        let id = "desk-\(title)-\(nextMessageID)"
        nextMessageID += 1
        chats.append(VerbaChat(id: id, title: title, kind: .desk(isPrivate: isPrivate), memberIDs: [Self.meID], memberCount: 1, topic: trimmedTopic.isEmpty ? nil : trimmedTopic))
        return id
    }

    func isDeskNameTaken(_ name: String) -> Bool {
        let title = Self.deskName(name)
        return chats.contains { $0.isDesk && $0.title == title }
    }

    static func deskName(_ name: String) -> String {
        name.trimmingCharacters(in: .whitespacesAndNewlines)
            .lowercased()
            .replacingOccurrences(of: "#", with: "")
            .split(whereSeparator: { $0.isWhitespace })
            .joined(separator: "-")
    }

    func edit(_ messageID: Int, in chatID: String, to text: String) {
        let body = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !body.isEmpty, var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }), list[index].body != body else { return }
        list[index].earlierVersions.insert(list[index].body, at: 0)
        list[index].body = body
        list[index].isEdited = true
        list[index].translation = nil
        messages[chatID] = list
    }

    func delete(_ messageID: Int, in chatID: String) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        list[index].isDeleted = true
        list[index].body = ""
        list[index].attachment = nil
        list[index].reactions = []
        list[index].isPinned = false
        messages[chatID] = list
    }

    func togglePin(_ messageID: Int, in chatID: String) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        list[index].isPinned.toggle()
        messages[chatID] = list
    }

    func pinned(in chatID: String) -> [VerbaMessage] {
        (messages[chatID] ?? []).filter { $0.isPinned && !$0.isDeleted }
    }

    func markAllActivityRead() {
        for index in activity.indices {
            activity[index].isUnread = false
        }
    }

    func openActivity(_ itemID: Int) {
        guard let index = activity.firstIndex(where: { $0.id == itemID }) else { return }
        activity[index].isUnread = false
    }

    func send(_ text: String, to chatID: String, quote: VerbaQuote?) {
        let body = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !body.isEmpty else { return }
        nextMessageID += 1
        let message = VerbaMessage(id: nextMessageID, authorID: Self.meID, day: "Today", time: Self.nowTime(), body: body, quote: quote, delivery: .sent)
        messages[chatID, default: []].append(message)
    }

    func send(_ attachment: VerbaAttachment, to chatID: String) {
        nextMessageID += 1
        let message = VerbaMessage(id: nextMessageID, authorID: Self.meID, day: "Today", time: Self.nowTime(), body: "", attachment: attachment, delivery: .sent)
        messages[chatID, default: []].append(message)
    }

    func remind(about messageID: Int, in chatID: String, at date: Date) {
        nextMessageID += 1
        reminders.append(VerbaReminder(id: nextMessageID, chatID: chatID, messageID: messageID, remindAt: date))
    }

    func raiseTicket(subject: String, from messageID: Int) -> String {
        let reference = "HELP-\(nextTicketNumber)"
        nextTicketNumber += 1
        tickets.append(VerbaTicket(id: reference, subject: subject, messageIDs: [messageID]))
        return reference
    }

    func addToTicket(_ reference: String, messageID: Int) {
        guard let index = tickets.firstIndex(where: { $0.id == reference }) else { return }
        if !tickets[index].messageIDs.contains(messageID) {
            tickets[index].messageIDs.append(messageID)
        }
    }

    func takeAlert(_ messageID: Int, in chatID: String) {
        updateAlert(messageID, in: chatID, to: .taken(by: me.firstName))
    }

    func resolveAlert(_ messageID: Int, in chatID: String) {
        updateAlert(messageID, in: chatID, to: .resolved(by: me.firstName))
    }

    private func updateAlert(_ messageID: Int, in chatID: String, to state: VerbaAlertCard.State) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }), let alert = list[index].alert else { return }
        list[index].alert = VerbaAlertCard(state: state, lastSeen: alert.lastSeen, text: alert.text)
        messages[chatID] = list
    }

    func place(of chatID: String) -> String {
        guard let chat = chat(chatID) else { return "" }
        return chat.isDesk ? "#\(chat.title)" : title(of: chat)
    }

    private static let recentChatIDs = ["dm-rina", "dispatch-team", "returns-team", "warehouse", "dm-marco", "ar24811", "dm-sarah"]

    var forwardTargets: [VerbaChat] {
        let recent = Self.recentChatIDs.compactMap(chat)
        let rest = chats.filter { $0.kind != .alerts && !Self.recentChatIDs.contains($0.id) }
        return recent + rest
    }

    func forward(_ message: VerbaMessage, to chatID: String) {
        nextMessageID += 1
        let copy = VerbaMessage(id: nextMessageID, authorID: Self.meID, day: "Today", time: Self.nowTime(), body: message.body, attachment: message.attachment, isForwarded: true, delivery: .sent)
        messages[chatID, default: []].append(copy)
    }

    func schedule(_ text: String, to chatID: String, at date: Date) {
        let body = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !body.isEmpty else { return }
        nextMessageID += 1
        scheduled.append(VerbaScheduledMessage(id: nextMessageID, chatID: chatID, body: body, sendAt: date))
    }

    func scheduledMessage(_ id: Int) -> VerbaScheduledMessage? {
        scheduled.first { $0.id == id }
    }

    var scheduledByTime: [VerbaScheduledMessage] {
        scheduled.sorted { $0.sendAt < $1.sendAt }
    }

    func nextScheduled(in chatID: String) -> VerbaScheduledMessage? {
        scheduledByTime.first { $0.chatID == chatID && $0.failure == nil }
    }

    func sendScheduledNow(_ id: Int) {
        guard let item = scheduledMessage(id) else { return }
        scheduled.removeAll { $0.id == id }
        send(item.body, to: item.chatID, quote: nil)
    }

    func reschedule(_ id: Int, to date: Date) {
        guard let index = scheduled.firstIndex(where: { $0.id == id }) else { return }
        scheduled[index].sendAt = date
        scheduled[index].failure = nil
    }

    func deleteScheduled(_ id: Int) {
        scheduled.removeAll { $0.id == id }
    }

    func polls(in chatID: String) -> [VerbaTeamPoll] {
        teamPolls[chatID] ?? []
    }

    func vote(for optionName: String, in pollID: Int, chatID: String) {
        guard var polls = teamPolls[chatID], let pollIndex = polls.firstIndex(where: { $0.id == pollID }), polls[pollIndex].stage == .voting else { return }
        var poll = polls[pollIndex]
        guard poll.myVote != optionName else { return }
        if let previous = poll.myVote, let index = poll.options.firstIndex(where: { $0.name == previous }) {
            poll.options[index].votes = max(0, poll.options[index].votes - 1)
        }
        if let index = poll.options.firstIndex(where: { $0.name == optionName }) {
            poll.options[index].votes += 1
            poll.myVote = optionName
        }
        polls[pollIndex] = poll
        teamPolls[chatID] = polls
    }

    func isOptionTaken(_ name: String, in pollID: Int, chatID: String) -> Bool {
        let wanted = name.trimmingCharacters(in: .whitespacesAndNewlines).lowercased()
        return polls(in: chatID).first { $0.id == pollID }?.options.contains { $0.name.lowercased() == wanted } ?? false
    }

    func addOption(_ name: String, to pollID: Int, chatID: String) {
        let trimmed = name.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty, !isOptionTaken(trimmed, in: pollID, chatID: chatID),
              var polls = teamPolls[chatID], let index = polls.firstIndex(where: { $0.id == pollID }), polls[index].stage == .collecting else { return }
        polls[index].options.append(VerbaTeamPollOption(name: trimmed, votes: 0))
        teamPolls[chatID] = polls
    }

    func isNameVoteRunning(in chatID: String) -> Bool {
        polls(in: chatID).contains { $0.topic == .name }
    }

    func proposeTeamName(_ name: String, in chatID: String) {
        let trimmed = name.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty, !isNameVoteRunning(in: chatID) else { return }
        nextMessageID += 1
        let until = Calendar.current.date(byAdding: .day, value: 1, to: Date()) ?? Date()
        let poll = VerbaTeamPoll(
            id: nextMessageID,
            topic: .name,
            organisationName: "Ancient Wisdom",
            stage: .collecting,
            until: until,
            options: [VerbaTeamPollOption(name: VerbaTeamPoll.keepAsItIs, votes: 0), VerbaTeamPollOption(name: trimmed, votes: 0)]
        )
        teamPolls[chatID, default: []].insert(poll, at: 0)
    }

    func message(_ messageID: Int, in chatID: String) -> VerbaMessage? {
        messages[chatID]?.first { $0.id == messageID }
    }

    func replies(to messageID: Int) -> [VerbaMessage] {
        threadReplies[messageID] ?? []
    }

    func reply(_ text: String, to messageID: Int, in chatID: String, alsoSendToChannel: Bool) {
        let body = text.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !body.isEmpty, var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        nextMessageID += 1
        let reply = VerbaMessage(id: nextMessageID, authorID: Self.meID, day: "Today", time: Self.nowTime(), body: body, delivery: .sent)
        threadReplies[messageID, default: []].append(reply)
        list[index].replyCount += 1
        messages[chatID] = list
        if alsoSendToChannel {
            let parent = list[index]
            send(body, to: chatID, quote: VerbaQuote(author: person(parent.authorID)?.name ?? "", text: parent.body))
        }
    }

    func directChatID(with personID: Int) -> String {
        if let existing = chats.first(where: { $0.directPersonID == personID }) {
            return existing.id
        }
        let id = "dm-\(personID)"
        chats.append(VerbaChat(id: id, title: person(personID)?.name ?? "", kind: .direct(personID: personID), memberIDs: [Self.meID, personID], memberCount: 2))
        return id
    }

    private static func nowTime() -> String {
        Date.now.formatted(.dateTime.hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
    }

    func toggleReaction(_ emoji: String, on messageID: Int, in chatID: String) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        list[index].reactions = Self.toggled(emoji, in: list[index].reactions)
        messages[chatID] = list
    }

    func toggleReplyReaction(_ emoji: String, on replyID: Int, parentID: Int) {
        guard var list = threadReplies[parentID], let index = list.firstIndex(where: { $0.id == replyID }) else { return }
        list[index].reactions = Self.toggled(emoji, in: list[index].reactions)
        threadReplies[parentID] = list
    }

    private static func toggled(_ emoji: String, in current: [VerbaReaction]) -> [VerbaReaction] {
        var reactions = current
        if let existing = reactions.firstIndex(where: { $0.emoji == emoji }) {
            if reactions[existing].isMine {
                reactions[existing].count -= 1
                reactions[existing].isMine = false
                if reactions[existing].count <= 0 {
                    reactions.remove(at: existing)
                }
            } else {
                reactions[existing].count += 1
                reactions[existing].isMine = true
            }
        } else {
            reactions.append(VerbaReaction(emoji: emoji, count: 1, isMine: true))
        }
        return reactions
    }

    func answerApproval(of messageID: Int, in chatID: String) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        list[index].approval?.isAnswered = true
        messages[chatID] = list
    }

    func setStatus(emoji: String?, text: String?) {
        myStatusEmoji = emoji
        myStatusText = text
        guard let index = people.firstIndex(where: { $0.id == Self.meID }) else { return }
        people[index].statusEmoji = emoji
        people[index].statusText = text
    }

    private func update(_ chatID: String, _ change: (inout VerbaChat) -> Void) {
        guard let index = chats.firstIndex(where: { $0.id == chatID }) else { return }
        change(&chats[index])
    }
}

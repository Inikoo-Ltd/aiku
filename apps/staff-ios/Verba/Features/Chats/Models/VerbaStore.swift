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
    var activity: [VerbaActivityItem]
    var calls: [VerbaCallEntry]
    var stories: [VerbaStory]
    var updates: [VerbaUpdate]
    var myStatusEmoji: String? = "🏡"
    var myStatusText: String? = "Working from home"
    var notificationsPausedUntil: String?
    private var nextMessageID = 1000

    init() {
        people = VerbaSample.people
        chats = VerbaSample.chats
        messages = VerbaSample.messages
        activity = VerbaSample.activity
        calls = VerbaSample.calls
        stories = VerbaSample.stories
        updates = VerbaSample.updates
    }

    func setMe(name: String) {
        guard !name.isEmpty, let index = people.firstIndex(where: { $0.id == Self.meID }) else { return }
        people[index] = VerbaPerson(id: Self.meID, name: name, handle: people[index].handle, statusEmoji: myStatusEmoji, statusText: myStatusText, isOnline: true)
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
            switch (section, chat.kind) {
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
        chats.removeAll { $0.id == chatID }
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
        let time = Date.now.formatted(.dateTime.hour(.twoDigits(amPM: .omitted)).minute(.twoDigits))
        let message = VerbaMessage(id: nextMessageID, authorID: Self.meID, day: "Today", time: time, body: body, quote: quote, delivery: .sent)
        messages[chatID, default: []].append(message)
    }

    func toggleReaction(_ emoji: String, on messageID: Int, in chatID: String) {
        guard var list = messages[chatID], let index = list.firstIndex(where: { $0.id == messageID }) else { return }
        var reactions = list[index].reactions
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
        list[index].reactions = reactions
        messages[chatID] = list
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

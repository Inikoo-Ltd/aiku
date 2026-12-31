import Foundation
import Testing
@testable import Verba

struct VerbaListOrderTests {
    private func chat(_ id: String, starred: Bool = false, at seconds: TimeInterval? = nil) -> VerbaChat {
        var chat = VerbaChat(id: id, title: id, kind: .group)
        chat.isStarred = starred
        chat.lastMessageAt = seconds.map { Date(timeIntervalSince1970: $0) }
        return chat
    }

    private func desk(_ name: String, starred: Bool = false, mentions: Int = 0, unread: Int = 0, isPrivate: Bool = false) -> VerbaChat {
        VerbaChat(id: "slack-\(name)", title: name, kind: .desk(isPrivate: isPrivate), unread: unread, isStarred: starred, slackChannelID: name.count, badge: mentions)
    }

    @Test func chatsGoStarredFirstThenNewestActivity() {
        let sorted = VerbaListOrder.sorted([chat("old", at: 10), chat("new", at: 30), chat("star", starred: true, at: 1)], isDeskSection: false)
        #expect(sorted.map(\.id) == ["star", "new", "old"])
    }

    @Test func slackDesksGoByStarMentionsUnreadThenName() {
        let sorted = VerbaListOrder.sorted([desk("zeta"), desk("alpha"), desk("unread", unread: 3), desk("mention", mentions: 1), desk("star", starred: true)], isDeskSection: true)
        #expect(sorted.map(\.title) == ["star", "mention", "unread", "alpha", "zeta"])
    }

    @Test func deskFilterKeepsTeamsAndSplitsPublicFromPrivate() {
        let team = VerbaChat(id: "team", title: "team", kind: .team)
        let open = desk("open")
        let closed = desk("closed", isPrivate: true)
        #expect(VerbaDeskFilter.open.keeps(team) && VerbaDeskFilter.invited.keeps(team))
        #expect(VerbaDeskFilter.open.keeps(open) && !VerbaDeskFilter.open.keeps(closed))
        #expect(VerbaDeskFilter.invited.keeps(closed) && !VerbaDeskFilter.invited.keeps(open))
        #expect(VerbaDeskFilter.all.keeps(closed))
    }

    @Test func contextLabelsNameTheRecord() {
        #expect(VerbaContextLabel.key(of: "DeliveryNote") == "Delivery note")
        #expect(VerbaContextLabel.key(of: "ChatSession") == "Customer chat")
        #expect(VerbaContextLabel.key(of: "Supplier") == "Record (thing)")
    }

    @Test func groupsStartOpenExceptArchivedAndFoldPerSection() {
        var changed: Set<String> = []
        #expect(!VerbaFolds.isFolded(.joined, in: .desks, changed: changed))
        #expect(VerbaFolds.isFolded(.archived, in: .desks, changed: changed))
        changed = VerbaFolds.toggled(.starred, in: .desks, changed: changed)
        changed = VerbaFolds.toggled(.archived, in: .desks, changed: changed)
        #expect(VerbaFolds.isFolded(.starred, in: .desks, changed: changed))
        #expect(!VerbaFolds.isFolded(.starred, in: .verbs, changed: changed))
        #expect(!VerbaFolds.isFolded(.archived, in: .desks, changed: changed))
        #expect(changed == ["desks:starred", "desks:archived"])
        changed = VerbaFolds.toggled(.starred, in: .desks, changed: changed)
        #expect(!VerbaFolds.isFolded(.starred, in: .desks, changed: changed))
    }

    @Test func aSearchShowsWhatIsInsideAFoldedGroup() {
        let changed = VerbaFolds.toggled(.verbs, in: .verbs, changed: [])
        #expect(!VerbaFolds.isShown(.verbs, in: .verbs, changed: changed, filter: ""))
        #expect(!VerbaFolds.isShown(.archived, in: .desks, changed: [], filter: "  "))
        #expect(VerbaFolds.isShown(.verbs, in: .verbs, changed: changed, filter: "eka"))
        #expect(VerbaFolds.isShown(.archived, in: .desks, changed: [], filter: "old"))
    }

    @MainActor @Test func foldsStayOnThePhoneUntilSignOut() {
        let defaults = UserDefaults(suiteName: "verba.folds.\(UUID().uuidString)")!
        let settings = VerbaSettings(defaults: defaults)
        #expect(settings.changedChatFolds.isEmpty)
        let category = VerbaChatCategory(id: "c1", section: "verbs", name: "Team", items: [])
        settings.changedChatFolds = VerbaFolds.toggled(.category(category), in: .verbs, changed: settings.changedChatFolds)
        #expect(VerbaSettings(defaults: defaults).changedChatFolds == ["verbs:category-c1"])
        settings.forgetAccount()
        #expect(VerbaSettings(defaults: defaults).changedChatFolds.isEmpty)
    }
}

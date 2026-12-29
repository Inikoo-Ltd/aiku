import Testing
@testable import Verba

@MainActor
struct VerbaDraftMarkTests {
    private let direct = VerbaChat(id: "01DIRECT", title: "", kind: .direct(personID: 7))
    private let slackDirect = VerbaChat(id: "slack-55", title: "", kind: .slackDirect, slackChannelID: 55, otherPersonID: 8)
    private let desk = VerbaChat(id: "slack-90", title: "", kind: .desk(isPrivate: false), slackChannelID: 90)

    @Test func aChatWithTextLeftInItsBoxShowsThePencil() {
        let store = VerbaStore()
        store.keepUnsentWork(VerbaUnsentWork(text: "Hello"), in: .chat(direct.id))

        #expect(store.hasDraft(in: direct))
        #expect(!store.hasDraft(in: desk))
    }

    @Test func clearingTheTextTakesThePencilAway() {
        let store = VerbaStore()
        store.keepUnsentWork(VerbaUnsentWork(text: "Hello"), in: .chat(desk.id))
        store.keepUnsentWork(VerbaUnsentWork(), in: .chat(desk.id))

        #expect(!store.hasDraft(in: desk))
    }

    @Test func spacesAloneAreNoDraft() {
        let store = VerbaStore()
        store.keepUnsentWork(VerbaUnsentWork(text: "   \n"), in: .chat(direct.id))

        #expect(!store.hasDraft(in: direct))
    }

    @Test func textLeftInAThreadMarksItsChat() {
        let store = VerbaStore()
        store.keepUnsentWork(VerbaUnsentWork(text: "Reply"), in: .thread(chatID: desk.id, messageID: 12))

        #expect(store.hasDraft(in: desk))
        #expect(!store.hasDraft(in: VerbaChat(id: "slack-9", title: "", kind: .desk(isPrivate: false), slackChannelID: 9)))
    }

    @Test func homeMarksThePeopleOfDirectChatsWithADraft() {
        let store = VerbaStore()
        store.chats = [direct, slackDirect, desk]
        store.keepUnsentWork(VerbaUnsentWork(text: "Hi"), in: .chat(direct.id))
        store.keepUnsentWork(VerbaUnsentWork(text: "Hi"), in: .chat(slackDirect.id))
        store.keepUnsentWork(VerbaUnsentWork(text: "Hi"), in: .chat(desk.id))

        #expect(store.peopleWithDraft == [7, 8])
    }
}

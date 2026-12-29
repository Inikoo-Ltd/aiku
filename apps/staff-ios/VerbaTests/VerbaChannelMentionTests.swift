import Testing
@testable import Verba

struct VerbaChannelMentionTests {
    private let mark = "\u{E000}"
    private let general = VerbaMentionable(id: "#C0GENERAL", label: "general")
    private let aromaTeam = VerbaMentionable(id: "#C0AROMA", label: "aroma-team")
    private let generalPerson = VerbaMentionable(id: "U0GENERAL", label: "general")

    @Test func aChosenVDeskIsSentAsSlacksChannelToken() {
        let sent = VerbaSlackMentions.encoded("See #general now", chosen: [general])

        #expect(sent == "See \(mark)#C0GENERAL\(mark) now")
    }

    @Test func aHashNotChosenFromTheListStaysAsTyped() {
        #expect(VerbaSlackMentions.encoded("Ticket #general and #42", chosen: []) == "Ticket #general and #42")
    }

    @Test func aPersonAndAVDeskWithTheSameNameKeepTheirOwnSign() {
        let sent = VerbaSlackMentions.encoded("@general in #general", chosen: [generalPerson, general])

        #expect(sent == "\(mark)@U0GENERAL\(mark) in \(mark)#C0GENERAL\(mark)")
    }

    @Test func vDesksMatchFromTheStartOfTheNameOrOfAnyWord() {
        let channels = [general, aromaTeam]

        #expect(VerbaSlackMentions.matchingChannels("gen", in: channels) == [general])
        #expect(VerbaSlackMentions.matchingChannels("team", in: channels) == [aromaTeam])
        #expect(VerbaSlackMentions.matchingChannels("", in: channels) == channels)
        #expect(VerbaSlackMentions.matchingChannels("eral", in: channels).isEmpty)
    }

    @Test func aVDeskRemovedFromTheTextIsNoLongerChosen() {
        #expect(VerbaSlackMentions.stillChosen([general, generalPerson], in: "Hi @general") == [generalPerson])
        #expect(VerbaSlackMentions.typed(general) == "#general")
    }

    @Test func editingAMessageShowsItsVDeskByName() {
        let box = VerbaSlackMentions.boxText("Moved to <#C0GENERAL>", people: [general])

        #expect(box.text == "Moved to #general")
        #expect(box.chosen == [general])
    }
}

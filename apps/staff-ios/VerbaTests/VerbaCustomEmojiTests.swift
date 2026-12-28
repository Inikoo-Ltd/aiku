import Foundation
import Testing
@testable import Verba

@MainActor
struct VerbaCustomEmojiTests {
    private func nodes(_ json: String) throws -> VerbaJSON {
        try JSONDecoder().decode(VerbaJSON.self, from: Data(json.utf8))
    }

    private func markedNames(_ styled: AttributedString) -> [String] {
        VerbaMessageText.customEmojiNames(in: styled)
    }

    @Test func onlyDesktopsTwoPicturesAreCustom() {
        #expect(VerbaCustomEmoji.pictureName(of: ":catjam:") == "catjam")
        #expect(VerbaCustomEmoji.pictureName(of: ":cat-roomba:") == "cat-roomba")
        #expect(VerbaCustomEmoji.pictureName(of: ":partyparrot:") == nil)
        #expect(VerbaCustomEmoji.pictureName(of: "👍") == nil)
    }

    @Test func bothPicturesAreInTheApp() {
        #expect(VerbaCustomEmoji.names.allSatisfy { VerbaCustomEmojiImages.picture($0) != nil })
    }

    @Test func aPictureCodeInAVerbaMessageIsMarkedAndAnyOtherStaysText() {
        let styled = VerbaMessageText.styled("Nice :catjam: and :partyparrot:", marks: true)

        #expect(markedNames(styled) == ["catjam"])
        #expect(String(styled.characters) == "Nice :catjam: and :partyparrot:")
    }

    @Test func aCodeJoinedToAWordOrALinkStaysAsWritten() {
        #expect(markedNames(VerbaMessageText.styled("word:catjam:", marks: true)).isEmpty)
        #expect(markedNames(VerbaMessageText.styled("path/:catjam:", marks: true)).isEmpty)
        #expect(markedNames(VerbaMessageText.styled("(:catjam:)", marks: true)) == ["catjam"])
    }

    @Test func aCodeInsideCodeStaysAsWritten() {
        #expect(markedNames(VerbaMessageText.styled("Type `:catjam:` to dance", marks: true)).isEmpty)
    }

    @Test func twoOfTheSameSideBySideStayTwoPictures() {
        #expect(markedNames(VerbaMessageText.styled(":catjam: :catjam:", marks: true)).count == 2)
        #expect(VerbaMessageText.styled(":cat-roomba::cat-roomba:", marks: true).runs.filter { $0[VerbaCustomEmojiAttribute.self] != nil }.count == 2)
    }

    @Test func aSlackEmojiNodeOfAPictureIsMarkedAndOtherCustomOnesStayText() throws {
        let styled = VerbaMessageText.slackStyled(try nodes(#"[{"type":"paragraph","children":[{"type":"emoji","name":"catjam","unicode":null},{"type":"text","text":" "},{"type":"emoji","name":"partyparrot","unicode":null,"url":"https://media.example/parrot.gif"},{"type":"text","text":" "},{"type":"emoji","name":"thumbsup","unicode":"👍"}]}]"#))

        #expect(markedNames(styled) == ["catjam"])
        #expect(String(styled.characters) == ":catjam: :partyparrot: 👍")
    }

    @Test func theComposerSuggestsThePicturesByName() {
        #expect(VerbaCustomEmoji.matching("cat") == ["catjam", "cat-roomba"])
        #expect(VerbaCustomEmoji.matching("roo") == ["cat-roomba"])
        #expect(VerbaCustomEmoji.matching("c").isEmpty)
    }

    @Test func aPickedPictureIsKeptApartFromTheWordBeforeIt() {
        #expect(VerbaCustomEmoji.joined(":catjam:", after: "nice") == "nice :catjam:")
        #expect(VerbaCustomEmoji.joined(":catjam:", after: "nice ") == "nice :catjam:")
        #expect(VerbaCustomEmoji.joined(":catjam:", after: "") == ":catjam:")
        #expect(VerbaCustomEmoji.joined("👍", after: "nice") == "nice👍")
    }
}

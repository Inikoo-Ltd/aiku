import Foundation
import Testing
@testable import Verba

struct VerbaEmojiCatalogueTests {
    @Test func theBundledListHasEveryCategory() {
        let groups = Set(VerbaEmojiCatalogue.entries.map(\.group))
        #expect(VerbaEmojiCatalogue.entries.count > 1500)
        #expect(groups == Set(VerbaEmojiCatalogue.categories.map(\.id)))
    }

    @Test func emojiNewerThanThePhoneCanDrawAreLeftOut() {
        let data = Data(#"[["😀","grinning face",0,"grinning","smile","",1,"grinning"],["🫩","face with bags under eyes",0,"","tired","",16,""]]"#.utf8)
        #expect(VerbaEmojiCatalogue.entries(from: data, newestVersion: 15.1).map(\.emoji) == ["😀"])
        #expect(VerbaEmojiCatalogue.entries(from: data, newestVersion: 16).count == 2)
    }

    @Test func searchPutsAnExactSlackNameFirst() {
        #expect(VerbaEmojiCatalogue.find("+1").first?.emoji == "👍")
        #expect(VerbaEmojiCatalogue.find(":tada:").first?.emoji == "🎉")
        #expect(VerbaEmojiCatalogue.find("thumbs").contains { $0.emoji == "👍" })
        #expect(VerbaEmojiCatalogue.find("zzqqxx").isEmpty)
    }

    @Test func aSkinToneGoesToSlackWithItsTone() throws {
        let thumbs = try #require(VerbaEmojiCatalogue.lookUp("👍")?.entry)
        let medium = thumbs.withTone(3)
        #expect(medium == "👍🏽")
        #expect(VerbaEmojiCatalogue.slackName(of: medium) == "+1::skin-tone-4")
        #expect(VerbaEmojiCatalogue.slackName(of: "👍") == "+1")
        #expect(try #require(VerbaEmojiCatalogue.lookUp("😀")?.entry).withTone(3) == "😀")
    }

    @Test func recentlyUsedKeepsTheBaseFormNewestFirst() {
        var recent = VerbaEmojiCatalogue.remembering("🎉", in: [])
        recent = VerbaEmojiCatalogue.remembering("👍🏽", in: recent)
        recent = VerbaEmojiCatalogue.remembering("🎉", in: recent)
        #expect(recent == ["🎉", "👍"])
        let full = (0..<40).map { "x\($0)" }
        #expect(VerbaEmojiCatalogue.remembering("🎉", in: full).count == VerbaEmojiCatalogue.recentLimit)
    }
}

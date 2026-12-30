import Foundation
import Testing
@testable import Verba

struct VerbaHomeLinkTests {
    @Test func chatLinksOpenTheChatAtTheMessage() {
        #expect(VerbaLinkTarget.of("https://aiku.io/vx/c/01JABCDEFGHJKMNPQRSTVWXYZ0?message=42") == .chat(ulid: "01JABCDEFGHJKMNPQRSTVWXYZ0", messageID: 42))
        #expect(VerbaLinkTarget.of("https://aiku.io/vx/ops/c/01JABCDEFGHJKMNPQRSTVWXYZ0") == .chat(ulid: "01JABCDEFGHJKMNPQRSTVWXYZ0", messageID: nil))
    }

    @Test func slackSummaryAndMeetingLinksAreRecognised() {
        #expect(VerbaLinkTarget.of("https://aiku.io/vx/groups/slack/77") == .slack(channelID: 77))
        #expect(VerbaLinkTarget.of("https://aiku.io/vx/calls?summary=01JABCDEFGHJKMNPQRSTVWXYZ0") == .callSummary(callUlid: "01JABCDEFGHJKMNPQRSTVWXYZ0"))
        #expect(VerbaLinkTarget.of("https://aiku.io/meet/abcdefghijklmnopqrstuvwx") == .meeting(code: "abcdefghijklmnopqrstuvwx"))
    }

    @Test func otherLinksAreLeftToTheBrowser() {
        #expect(VerbaLinkTarget.of("https://example.com/news") == nil)
        #expect(VerbaLinkTarget.of(nil) == nil)
    }

    @Test func wishesGoToTheCoworkerNamedInTheStory() {
        let people = [VerbaPerson(id: 1, name: "Ana Lopez", handle: "ana", isOnline: false), VerbaPerson(id: 2, name: "Raul Perez", handle: "raul", isOnline: false)]
        let story = VerbaStory(id: 1, category: "Celebrations", day: "Today", headline: "Happy birthday Raul!", blurb: "", author: "", place: "")
        let nobody = VerbaStory(id: 2, category: "Celebrations", day: "Today", headline: "Ten years of aiku", blurb: "", author: "", place: "")
        #expect(story.celebratedPersonID(among: people) == 2)
        #expect(nobody.celebratedPersonID(among: people) == nil)
    }
}

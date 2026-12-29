import Foundation
import Testing
@testable import Verba

@MainActor
struct VerbaChatParityTests {
    private func opsChat(context: String?, unread: Int = 0) -> VerbaChat {
        var chat = VerbaChat(id: "ops-1", title: "DN-1", kind: .ops, unread: unread)
        chat.contextType = context
        return chat
    }

    @Test func opsFiltersKeepTheirOwnRecords() {
        #expect(VerbaOpsFilter.all.keeps(opsChat(context: "Order")))
        #expect(VerbaOpsFilter.deliveryNotes.keeps(opsChat(context: "DeliveryNote")))
        #expect(!VerbaOpsFilter.deliveryNotes.keeps(opsChat(context: "Order")))
        #expect(VerbaOpsFilter.tasks.keeps(opsChat(context: "StaffTask")))
        #expect(!VerbaOpsFilter.tickets.keeps(opsChat(context: nil)))
    }

    @Test func unreadFilterKeepsOnlyUnreadChats() {
        #expect(VerbaOpsFilter.unread.keeps(opsChat(context: "Order", unread: 2)))
        #expect(!VerbaOpsFilter.unread.keeps(opsChat(context: "Order")))
    }

    @Test func swipePastTheThresholdRepliesOrForwards() {
        #expect(VerbaSwipe.action(offset: 80, threshold: 72) == .reply)
        #expect(VerbaSwipe.action(offset: -80, threshold: 72) == .forward)
        #expect(VerbaSwipe.action(offset: 40, threshold: 72) == nil)
    }

    @Test func mentionStartsWithASpaceAfterAWord() {
        #expect(VerbaComposerFormat.mentionStart(in: "") == "@")
        #expect(VerbaComposerFormat.mentionStart(in: "Hi ") == "Hi @")
        #expect(VerbaComposerFormat.mentionStart(in: "Hi") == "Hi @")
    }

    @Test func bulletLinesUseADash() {
        #expect(VerbaComposerFormat.togglingPrefix("- ", in: "milk") == "- milk")
        #expect(VerbaComposerFormat.togglingPrefix("- ", in: "- milk") == "milk")
    }

    @Test func bubbleHexIsNormalised() {
        #expect(VerbaSettings.normalisedHex("#DCFCE7") == 0xDCFCE7)
        #expect(VerbaSettings.normalisedHex("dcfce7") == 0xDCFCE7)
        #expect(VerbaSettings.normalisedHex("#DCFCE") == nil)
        #expect(VerbaSettings.normalisedHex("#GGGGGG") == nil)
        #expect(VerbaSettings.hexText(0xDCFCE7) == "#DCFCE7")
    }

    @Test func pushOnThisPhoneIsOnUntilTurnedOff() {
        let defaults = UserDefaults(suiteName: "verba.parity.\(UUID().uuidString)")!
        let settings = VerbaSettings(defaults: defaults)
        #expect(settings.showsPushOnThisPhone)
        settings.showsPushOnThisPhone = false
        #expect(defaults.object(forKey: "verba.settings.pushOnThisPhone") as? Bool == false)
        #expect(!VerbaSettings(defaults: defaults).showsPushOnThisPhone)
    }

    @Test func searchNeedsThreeLetters() {
        #expect(VerbaSearchWords.isTooShort("ab"))
        #expect(!VerbaSearchWords.isTooShort("abc"))
        #expect(!VerbaSearchWords.isTooShort(""))
    }

    @Test func directHitsSayWhoTheVerbsAreWith() {
        #expect(VerbaSearchWords.place(isDirect: true, isMine: true, otherName: "Dava") == .verbsWith("Dava"))
        #expect(VerbaSearchWords.place(isDirect: true, isMine: false, otherName: "Dava") == .verbsWithYou)
        #expect(VerbaSearchWords.place(isDirect: false, isMine: true, otherName: "Dava") == .named)
    }

    @Test func lastSeenRoundsToMinutesHoursAndDays() {
        #expect(VerbaLastSeen(seconds: 20) == .minutes(1))
        #expect(VerbaLastSeen(seconds: 600) == .minutes(10))
        #expect(VerbaLastSeen(seconds: 7200) == .hours(2))
        #expect(VerbaLastSeen(seconds: 3 * 86400) == .days(3))
    }

    @Test func aPauseUntil2099MeansUntilTurnedBackOn() {
        let far = DateComponents(calendar: Calendar(identifier: .gregorian), year: 2099, month: 1, day: 1).date!
        #expect(VerbaMeLines.isUntilTurnedOff(far))
        #expect(VerbaMeLines.moment(far) == nil)
        #expect(!VerbaMeLines.isUntilTurnedOff(Date()))
    }

    @Test func receiptsSayTheDay() {
        let now = Date()
        #expect(VerbaRemote.receiptTime(now, now: now).hasSuffix(VerbaRemote.time(now)))
    }
}

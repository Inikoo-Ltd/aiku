import CryptoKit
import Foundation
import Testing
@testable import Verba

struct VerbaChatMediaTests {
    @Test func videosAreKnownByExtensionOrType() {
        #expect(VerbaVideo.isVideo(name: "clip.MOV", kind: ""))
        #expect(VerbaVideo.isVideo(name: "clip", kind: "video/mp4"))
        #expect(!VerbaVideo.isVideo(name: "report.pdf", kind: "application/pdf"))
    }

    @Test func videoLengthReadsLikeAClock() {
        #expect(VerbaVideo.clock(65) == "1:05")
        #expect(VerbaVideo.clock(3725) == "1:02:05")
    }

    @Test func sendingNoteNamesVoiceBeforeFiles() {
        #expect(VerbaSendingNote.key(sending: [.voice(seconds: 3), .file(name: "a.pdf", kind: "PDF", size: "1 MB")]) == "Sending voice note…")
        #expect(VerbaSendingNote.key(sending: [.photo(label: "a.jpg")]) == "Sending… big files can take a minute")
        #expect(VerbaSendingNote.key(sending: [.gif(name: "cat")]) == nil)
    }

    @Test func sharedItemsGroupByMonthInTheirOrder() {
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = TimeZone(identifier: "UTC")!
        let december = Date(timeIntervalSince1970: 1_798_000_000)
        let november = Date(timeIntervalSince1970: 1_795_000_000)
        let items = [december, december, november].enumerated().map { index, date in
            VerbaSharedItem(id: "\(index)", kind: .link, title: "", detail: "", url: "", previewURL: nil, fileName: nil).sent(at: date)
        }
        let groups = VerbaSharedItem.byMonth(items, calendar: calendar)
        #expect(groups.count == 2)
        #expect(groups.first?.items.count == 2)
    }

    @Test func aSharedItemKnowsItsMessageForShowInChat() throws {
        let link = try JSONDecoder().decode(VerbaJSON.self, from: Data(#"{"key":"link-7-0","kind":"link","message_id":7,"ts":"1798000000.000100","link":{"url":"https://aiku.io"}}"#.utf8))
        let older = try JSONDecoder().decode(VerbaJSON.self, from: Data(#"{"key":"link-8-0","kind":"link","link":{"url":"https://aiku.io"}}"#.utf8))
        #expect(VerbaRemote.shared(link, sharedBy: "Eka")?.messageID == 7)
        #expect(VerbaRemote.shared(older, sharedBy: "Eka")?.messageID == nil)
    }

    @Test func pastedFilesKeepANameWithTheirExtension() {
        #expect(VerbaPastedFiles.fileName(suggested: "Invoice", type: .pdf) == "Invoice.pdf")
        #expect(VerbaPastedFiles.fileName(suggested: "a/b.pdf", type: .pdf) == "a-b.pdf")
        #expect(VerbaPastedFiles.fileName(suggested: nil, type: .pdf) == "pasted.pdf")
        #expect(VerbaPastedFiles.pictureName(at: Date(timeIntervalSince1970: 100), number: 2) == "pasted-100-2.jpg")
    }

    @Test func pastedTextIsNotAFile() {
        let provider = NSItemProvider(object: "hello" as NSString)
        #expect(VerbaPastedFiles.type(of: provider) == nil)
    }

    @Test func aCallEntryCardNamesTheOutcomeAndOffersTheRightCall() throws {
        let missed = try JSONDecoder().decode(VerbaJSON.self, from: Data(#"{"kind":"video","outcome":"missed","started_by_user_id":291}"#.utf8))
        let mineMissed = VerbaCallEntryCard(missed, myUserID: 291)
        #expect(mineMissed.titleKey == "No answer")
        #expect(mineMissed.actionKey == "Call again")
        #expect(mineMissed.callsByVideo)
        let theirsMissed = VerbaCallEntryCard(missed, myUserID: 7)
        #expect(theirsMissed.titleKey == "Missed call")
        #expect(theirsMissed.actionKey == "Call back")
        #expect(VerbaCallEntryCard(kind: .screen, outcome: .answered, isStartedByMe: false, durationSeconds: 30).titleKey == "Screen share")
        #expect(!VerbaCallEntryCard(kind: .screen, outcome: .answered, isStartedByMe: false, durationSeconds: 30).callsByVideo)
    }

    @MainActor @Test func aCallEntryCardSaysHowLongOrWhoCalled() {
        #expect(VerbaCallEntryCard(kind: .voice, outcome: .answered, isStartedByMe: true, durationSeconds: 3_900).detail(callerName: "Eka") == "1 h 5 min")
        #expect(VerbaCallEntryCard(kind: .voice, outcome: .declined, isStartedByMe: false, durationSeconds: 0).detail(callerName: "Eka") == "Eka called you")
    }

    @Test func onlyAThreadReplySentToTheChannelPointsToItsThread() {
        #expect(VerbaRemote.threadParentTS(of: VerbaAPISlackMessage(id: 1, ts: "2.0", threadTs: "1.0", isBroadcast: true)) == "1.0")
        #expect(VerbaRemote.threadParentTS(of: VerbaAPISlackMessage(id: 1, ts: "2.0", threadTs: "1.0")) == "1.0")
        #expect(VerbaRemote.threadParentTS(of: VerbaAPISlackMessage(id: 1, ts: "1.0", threadTs: "1.0", isBroadcast: false)) == nil)
        #expect(VerbaRemote.threadParentTS(of: VerbaAPISlackMessage(id: 1, ts: "2.0", threadTs: "1.0", isBroadcast: false)) == nil)
        #expect(VerbaRemote.threadParentTS(of: VerbaAPISlackMessage(id: 1, ts: "2.0")) == nil)
    }

    @Test func aThreadPreviewIsOneLineOf90Characters() {
        #expect(VerbaRemote.threadPreview("Stock count\n  on Monday") == "Stock count on Monday")
        #expect(VerbaRemote.threadPreview(String(repeating: "a", count: 100)) == String(repeating: "a", count: 90) + "…")
    }

    @Test func callConnectionKeepsPingsLossAndJitterAsOnDesktop() {
        var connection = VerbaCallConnection(url: "wss://calls.aiku.io:7880/rtc")
        #expect(connection.server == "calls.aiku.io")
        #expect(connection.pingNow == nil)
        connection.record(VerbaCallMicReading(roundTrip: 0.04, packetsSent: 100, packetsLost: 0, jitter: 0.0123))
        connection.record(VerbaCallMicReading(roundTrip: 0.06, packetsSent: 190, packetsLost: 10, jitter: nil))
        #expect(connection.lastPing == 60)
        #expect(connection.averagePing == 50)
        #expect(connection.packetLoss == 10)
        #expect(connection.jitter == 12)
        #expect(connection.chartTop == 100)
    }

    @Test func aSealedDraftOpensOnlyWithItsKey() throws {
        let key = SymmetricKey(size: .bits256)
        let other = SymmetricKey(size: .bits256)
        let sealed = try #require(VerbaDraftSeal.seal(Data("Hello".utf8), with: key))
        #expect(VerbaDraftSeal.open(sealed, with: key) == Data("Hello".utf8))
        #expect(VerbaDraftSeal.open(sealed, with: other) == nil)
        #expect(sealed != Data("Hello".utf8))
    }
}

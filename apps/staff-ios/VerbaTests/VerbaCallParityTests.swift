import CoreGraphics
import Foundation
import Testing
@testable import Verba

struct VerbaCallParityTests {
    @Test func aRefusedMeetingLinkSaysTheMeetingHasEnded() {
        #expect(VerbaCallCenter.meetingJoinFailure(statusCode: 403) == "This meeting has ended, or you cannot join it.")
        #expect(VerbaCallCenter.meetingJoinFailure(statusCode: 404) == "This meeting has ended, or you cannot join it.")
        #expect(VerbaCallCenter.meetingJoinFailure(statusCode: 500) == "Could not join the meeting. Try again.")
        #expect(VerbaCallCenter.meetingJoinFailure(statusCode: nil) == "Could not join the meeting. Try again.")
    }

    @Test func signalBarsShowOnlyWhenTheConnectionIsNotExcellent() {
        #expect(!VerbaCallSignal.excellent.showsOnTile)
        #expect(VerbaCallSignal.good.showsOnTile)
        #expect(VerbaCallSignal.weak.showsOnTile)
        #expect(VerbaCallSignal.lost.showsOnTile)
        #expect(VerbaCallSignal.good.bars == 2)
        #expect(VerbaCallSignal.weak.label == "Connection: weak")
        #expect(VerbaCallSignal.lost.label == "Connection lost")
    }

    @Test func invitesShowRingingDeclinedOrNoAnswer() {
        #expect(VerbaRingState.of(inviteState: "ringing") == .ringing)
        #expect(VerbaRingState.of(inviteState: "declined") == .declined)
        #expect(VerbaRingState.of(inviteState: "missed") == .noAnswer)
        #expect(VerbaRingState.of(inviteState: nil) == .noAnswer)
    }

    @Test func theLayoutCanBeChosenFromThreePeopleWithoutAScreen() {
        #expect(!VerbaCallLayout.canChoose(people: 2, hasSharedScreen: false))
        #expect(VerbaCallLayout.canChoose(people: 3, hasSharedScreen: false))
        #expect(!VerbaCallLayout.canChoose(people: 5, hasSharedScreen: true))
    }

    @Test func chatSendingAllowsABurstOfFiveThenOnePerSecond() {
        var limiter = VerbaCallChat.sendLimiter()
        for _ in 0..<5 {
            let allowed1 = limiter.allow("7", now: 100)
            #expect(allowed1)
        }
        let allowed2 = limiter.allow("7", now: 100)
        #expect(!allowed2)
        let allowed3 = limiter.allow("7", now: 101)
        #expect(allowed3)
        let allowed4 = limiter.allow("7", now: 101)
        #expect(!allowed4)
        let allowed5 = limiter.allow("8", now: 101)
        #expect(allowed5)
    }

    @Test func chatReceivingAllowsABurstOfTwenty() {
        var limiter = VerbaCallChat.receiveLimiter()
        for _ in 0..<20 {
            let allowed6 = limiter.allow("guest-a", now: 5)
            #expect(allowed6)
        }
        let allowed7 = limiter.allow("guest-a", now: 5)
        #expect(!allowed7)
        let allowed8 = limiter.allow("guest-a", now: 5.5)
        #expect(allowed8)
    }

    @Test func anAuthorKeepsTheSameColour() {
        let first = VerbaCallChat.colourIndex(of: "42", count: 8)
        #expect(first == VerbaCallChat.colourIndex(of: "42", count: 8))
        #expect((0..<8).contains(first))
        #expect(VerbaCallChat.colourIndex(of: "", count: 8) == 0)
        #expect(VerbaCallChat.isGuest("guest-01J"))
        #expect(!VerbaCallChat.isGuest("12"))
    }

    @Test func chatLinesFromOnePersonWithinFiveMinutesGroup() {
        let start = Date(timeIntervalSince1970: 1_000)
        let lines = [
            VerbaCallChatLine(id: 1, authorName: "Ana", isMine: false, text: "a", identity: "1", sentAt: start),
            VerbaCallChatLine(id: 2, authorName: "Ana", isMine: false, text: "b", identity: "1", sentAt: start.addingTimeInterval(60)),
            VerbaCallChatLine(id: 3, authorName: "Ana", isMine: false, text: "c", identity: "1", sentAt: start.addingTimeInterval(600)),
            VerbaCallChatLine(id: 4, authorName: "Bo", isMine: false, text: "d", identity: "2", sentAt: start.addingTimeInterval(601)),
        ]
        #expect(!VerbaCallChat.continuesPrevious(lines, at: 0))
        #expect(VerbaCallChat.continuesPrevious(lines, at: 1))
        #expect(!VerbaCallChat.continuesPrevious(lines, at: 2))
        #expect(!VerbaCallChat.continuesPrevious(lines, at: 3))
    }

    @Test func theRecordingBannerReadsWhoStartedItFromTheRoom() {
        #expect(VerbaCallRoom.recordingStarter(fromMetadata: #"{"recording":{"by":"Ana Lee"}}"#) == "Ana Lee")
        #expect(VerbaCallRoom.recordingStarter(fromMetadata: #"{"recording":{"by":"  "}}"#) == nil)
        #expect(VerbaCallRoom.recordingStarter(fromMetadata: #"{"recording":null}"#) == nil)
        #expect(VerbaCallRoom.recordingStarter(fromMetadata: "not json") == nil)
        #expect(VerbaCallRoom.recordingStarter(fromMetadata: nil) == nil)
    }

    @Test func mobileDataOrLowDataSendsSmallerVideo() {
        #expect(VerbaCallRoom.capturesLow(.auto, isMetered: true))
        #expect(VerbaCallRoom.capturesLow(.low, isMetered: false))
        #expect(!VerbaCallRoom.capturesLow(.auto, isMetered: false))
    }

    @Test func theGridPagesAtFourInPortraitAndSixInLandscape() {
        #expect(VerbaCallGrid.perPage(isLandscape: false) == 4)
        #expect(VerbaCallGrid.perPage(isLandscape: true) == 6)
        #expect(VerbaCallGrid.pageCount(people: 5, perPage: 4) == 2)
        #expect(VerbaCallGrid.pageCount(people: 4, perPage: 4) == 1)
        #expect(VerbaCallGrid.pageCount(people: 0, perPage: 4) == 1)
        #expect(VerbaCallGrid.columns(people: 2, isLandscape: false) == 1)
        #expect(VerbaCallGrid.columns(people: 3, isLandscape: false) == 2)
        #expect(VerbaCallGrid.columns(people: 5, isLandscape: true) == 3)
        #expect(VerbaCallGrid.page(1, of: [1, 2, 3, 4, 5], perPage: 4) == [5])
    }

    @Test func zoomStaysBetweenOneAndFiveAndInsideThePicture() {
        let size = CGSize(width: 200, height: 100)
        let zoomed = VerbaCallZoom().zoomed(by: 10, pan: CGSize(width: 1_000, height: -1_000), in: size)
        #expect(zoomed.scale == 5)
        #expect(zoomed.offset == CGSize(width: 400, height: -200))
        #expect(VerbaCallZoom(scale: 2).zoomed(by: 0.1, pan: .zero, in: size) == VerbaCallZoom())
        #expect(VerbaCallZoom().doubleTapped().scale == 2.5)
        #expect(VerbaCallZoom(scale: 3).doubleTapped() == VerbaCallZoom())
    }

    @Test func moreThanTwoAudioRoutesOpenAChoiceAndTwoSwitch() {
        let phone = VerbaAudioOption(route: .phone)
        let speaker = VerbaAudioOption(route: .speaker)
        let headset = VerbaAudioOption(route: .bluetooth, name: "AirPods")
        #expect(!VerbaCallAudioRules.needsRouteChoice([phone, speaker]))
        #expect(VerbaCallAudioRules.needsRouteChoice([phone, speaker, headset]))
        #expect(VerbaCallAudioRules.quickSwitch([phone, speaker], current: .phone) == speaker)
        #expect(VerbaCallAudioRules.quickSwitch([phone, speaker], current: .speaker) == phone)
        #expect(VerbaCallAudioRules.quickSwitch([phone, speaker, headset], current: .phone) == nil)
    }

    @Test func callRowsSplitIntoDayAndClock() {
        let today = VerbaCallDay.split("Today 09:41")
        #expect(today.day == "Today")
        #expect(today.clock == "09:41")
        let older = VerbaCallDay.split("Monday 3 March 14:05")
        #expect(older.day == "Monday 3 March")
        #expect(older.clock == "14:05")
        #expect(VerbaCallDay.split("Today").day == "Today")
        #expect(VerbaCallDay.clock(seconds: 125) == "2:05")
        #expect(VerbaCallDay.firstName(of: "Ana Lee") == "Ana")
    }
}

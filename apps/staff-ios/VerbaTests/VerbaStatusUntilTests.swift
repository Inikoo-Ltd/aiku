import Foundation
import Testing
@testable import Verba

struct VerbaStatusUntilTests {
    private let now = Date(timeIntervalSince1970: 1_800_000_000)
    private var inTwentyMinutes: Date { now.addingTimeInterval(20 * 60) }

    @Test func changingOnlyTheTextKeepsTheEndTime() {
        #expect(VerbaClearAfter.oneHour.statusUntil(isDurationPicked: false, currentUntil: inTwentyMinutes, pickedUntil: nil, now: now) == inTwentyMinutes)
        #expect(VerbaClearAfter.today.statusUntil(isDurationPicked: false, currentUntil: inTwentyMinutes, pickedUntil: nil, now: now) == inTwentyMinutes)
    }

    @Test func choosingADurationCountsFromNowEvenWhenItIsTheSameOne() {
        #expect(VerbaClearAfter.oneHour.statusUntil(isDurationPicked: true, currentUntil: inTwentyMinutes, pickedUntil: nil, now: now) == now.addingTimeInterval(3600))
        #expect(VerbaClearAfter.thirtyMinutes.statusUntil(isDurationPicked: true, currentUntil: inTwentyMinutes, pickedUntil: nil, now: now) == now.addingTimeInterval(1800))
    }

    @Test func anEndedStatusIsNeverGivenItsPastTimeAgain() {
        let tenMinutesAgo = now.addingTimeInterval(-600)

        #expect(VerbaClearAfter.oneHour.statusUntil(isDurationPicked: false, currentUntil: tenMinutesAgo, pickedUntil: nil, now: now) == now.addingTimeInterval(3600))
    }

    @Test func aStatusWithoutAnEndGetsOneFromItsDuration() {
        #expect(VerbaClearAfter.fourHours.statusUntil(isDurationPicked: false, currentUntil: nil, pickedUntil: nil, now: now) == now.addingTimeInterval(4 * 3600))
    }

    @Test func dontClearAndAPickedTimeAreSentAsChosen() {
        let picked = now.addingTimeInterval(5 * 3600)

        #expect(VerbaClearAfter.never.statusUntil(isDurationPicked: false, currentUntil: inTwentyMinutes, pickedUntil: nil, now: now) == nil)
        #expect(VerbaClearAfter.pick.statusUntil(isDurationPicked: false, currentUntil: inTwentyMinutes, pickedUntil: picked, now: now) == picked)
    }
}

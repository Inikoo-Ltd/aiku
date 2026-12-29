import Testing
@testable import Pika

@Suite struct HardwareScanDetectorTests {
    private var detector = HardwareScanDetector(maxKeyGapMillis: 40, minCodeLength: 3)

    private mutating func type(_ text: String, startAt: Int, gapMillis: Int) -> Int {
        var at = startAt
        for character in text {
            #expect(detector.onKey(.typed(character), atMillis: at).isConsumed)
            at += gapMillis
        }
        return at - gapMillis
    }

    @Test mutating func aFastBurstEndingInEnterIsAScan() {
        let lastKeyAt = type("AR24811", startAt: 1_000, gapMillis: 8)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 10) == ScanKeyResult(isConsumed: true, code: "AR24811"))
    }

    @Test mutating func slowTypingFollowedByEnterIsNotAScan() {
        let lastKeyAt = type("A-01", startAt: 1_000, gapMillis: 180)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 150) == .passed)
    }

    @Test mutating func aPauseRestartsTheBurstSoOnlyTheFastPartCounts() {
        let typedAt = type("ab", startAt: 1_000, gapMillis: 200)
        let lastKeyAt = type("5060123456789", startAt: typedAt + 500, gapMillis: 5)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 5).code == "5060123456789")
    }

    @Test mutating func aBurstShorterThanTheMinimumIsNotAScan() {
        let lastKeyAt = type("A1", startAt: 1_000, gapMillis: 5)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 5) == .passed)
    }

    @Test mutating func enterThatComesLateAfterAFastBurstIsRefused() {
        let lastKeyAt = type("A-03-02", startAt: 1_000, gapMillis: 5)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 400) == .cutShort)
    }

    @Test mutating func enterPressedLongAfterTheBurstPassesThrough() {
        let lastKeyAt = type("A-03-02", startAt: 1_000, gapMillis: 5)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 1_500) == .passed)
    }

    @Test mutating func aShortPauseInsideAScanKeepsTheWholeCode() {
        let pausedAt = type("GB5", startAt: 1_000, gapMillis: 8)
        let lastKeyAt = type("92548", startAt: pausedAt + 220, gapMillis: 8)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 8).code == "GB592548")
    }

    @Test mutating func aPauseAfterTheFirstCharacterKeepsTheWholeCode() {
        let pausedAt = type("G", startAt: 1_000, gapMillis: 0)
        let lastKeyAt = type("B592548", startAt: pausedAt + 120, gapMillis: 8)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 8).code == "GB592548")
    }

    @Test mutating func aScanThatLostItsStartIsRefusedAndTheNextScanWorks() {
        let pausedAt = type("GB5", startAt: 1_000, gapMillis: 8)
        let lastKeyAt = type("92548", startAt: pausedAt + 600, gapMillis: 8)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 8) == .cutShort)
        let nextKeyAt = type("GB592548", startAt: lastKeyAt + 700, gapMillis: 8)
        #expect(detector.onKey(.enter, atMillis: nextKeyAt + 8).code == "GB592548")
    }

    @Test mutating func aScanThatLostAllButItsLastCharacterIsRefused() {
        let pausedAt = type("GB59254", startAt: 1_000, gapMillis: 8)
        let lastKeyAt = type("8", startAt: pausedAt + 600, gapMillis: 0)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 8) == .cutShort)
    }

    @Test mutating func enterOnItsOwnPassesThroughAndTheNextScanStillWorks() {
        #expect(detector.onKey(.enter, atMillis: 1_000) == .passed)
        let lastKeyAt = type("SKO-1", startAt: 2_000, gapMillis: 10)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 10).code == "SKO-1")
    }

    @Test mutating func shiftBetweenCharactersDoesNotBreakABurst() {
        #expect(detector.onKey(.typed("a"), atMillis: 1_000).isConsumed)
        #expect(!detector.onKey(.modifier, atMillis: 1_004).isConsumed)
        #expect(detector.onKey(.typed("W"), atMillis: 1_008).isConsumed)
        #expect(detector.onKey(.typed("O"), atMillis: 1_016).isConsumed)
        #expect(detector.onKey(.enter, atMillis: 1_020).code == "aWO")
    }

    @Test mutating func anotherKeyInTheMiddleDropsTheBurst() {
        let lastKeyAt = type("AR2", startAt: 1_000, gapMillis: 5)
        #expect(!detector.onKey(.other, atMillis: lastKeyAt + 5).isConsumed)
        let nextKeyAt = type("4", startAt: lastKeyAt + 10, gapMillis: 5)
        #expect(detector.onKey(.enter, atMillis: nextKeyAt + 5).code == nil)
    }

    @Test mutating func aSpaceOnlyCountsInsideABurst() {
        #expect(detector.onKey(.typed(" "), atMillis: 1_000) == .passed)
        let lastKeyAt = type("PAL 0042", startAt: 2_000, gapMillis: 6)
        #expect(detector.onKey(.enter, atMillis: lastKeyAt + 6).code == "PAL 0042")
    }

    @Test func theSameCodeWithinTwoSecondsIsARepeat() {
        var filter = RepeatedScanFilter()
        #expect(filter.accepts("AR24811", atMillis: 1_000))
        #expect(!filter.accepts("AR24811", atMillis: 2_500))
        #expect(filter.accepts("AR24812", atMillis: 2_600))
        #expect(filter.accepts("AR24811", atMillis: 5_000))
    }
}

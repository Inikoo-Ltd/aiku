import Foundation
import Testing
@testable import Pika

@MainActor
struct ShellScanTabTests {
    private let start = Date(timeIntervalSince1970: 1_000)

    @Test func theSameCodeWithinTwoSecondsIsIgnoredLikeAndroid() {
        var filter = RepeatedScanFilter()
        func accepts(_ code: String, at date: Date) -> Bool { filter.accepts(code, at: date) }

        #expect(accepts("SKO-1", at: start))
        #expect(!accepts("SKO-1", at: start.addingTimeInterval(1.5)))
        #expect(!accepts("SKO-1", at: start.addingTimeInterval(3)))
        #expect(accepts("SKO-1", at: start.addingTimeInterval(5.5)))
        #expect(accepts("L-01", at: start.addingTimeInterval(5.6)))
    }

    @Test func theStatusPillListensLooksUpAndSaysWhyALookupFailed() {
        #expect(ShellScanStatus.resolve(lookingUpCode: nil, outcome: nil) == .listening)
        #expect(ShellScanStatus.resolve(lookingUpCode: "A1", outcome: .notFound(code: "B2")) == .lookingUp(code: "A1"))
        #expect(ShellScanStatus.resolve(lookingUpCode: nil, outcome: .notFound(code: "B2")) == .listening)
        #expect(ShellScanStatus.resolve(lookingUpCode: nil, outcome: .failed(code: "B2", problem: LoadProblem("x", code: .unreachable))) == .offline(code: "B2"))
        #expect(ShellScanStatus.resolve(lookingUpCode: nil, outcome: .failed(code: "B2", problem: LoadProblem("x", code: .noAccess))) == .forbidden(code: "B2"))
        #expect(ShellScanStatus.resolve(lookingUpCode: nil, outcome: .failed(code: "B2", problem: LoadProblem("x"))) == .serverTrouble(code: "B2"))
        #expect(ShellScanStatus.offline(code: "B2").isFailed)
        #expect(!ShellScanStatus.listening.isFailed)
        #expect(ShellScanStatus.listening.text == "Listening · camera or scanner device")
        #expect(ShellScanStatus.offline(code: "B2").text == "Couldn’t look up B2 · no connection")
    }

    @Test func theViewfinderSitsAboveTheMiddleLikeAndroid() {
        #expect(ShellScanBrackets.width == 280)
        #expect(ShellScanBrackets.height == 200)
        #expect(ShellScanBrackets.centreY(in: 600) == 260.0)
    }
}

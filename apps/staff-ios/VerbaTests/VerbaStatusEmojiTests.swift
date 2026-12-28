import Foundation
import Testing
@testable import Verba

@MainActor
struct VerbaStatusEmojiTests {
    private func person(status: String? = nil, statusUntil: Date? = nil, quietUntil: Date? = nil, leaveUntil: String? = nil) -> VerbaPerson {
        VerbaPerson(id: 7, name: "Ana Lee", handle: "ana", statusEmoji: status, statusText: status == nil ? nil : "Busy", isOnline: true, statusUntil: statusUntil, quietUntil: quietUntil, leaveUntil: leaveUntil)
    }

    @Test func doNotDisturbShowsTheMeditatorBeforeTheStatus() {
        let marks = person(status: "📅", quietUntil: .now.addingTimeInterval(3600)).nameMarks

        #expect(marks.map(\.emoji) == ["🧘", "📅"])
    }

    @Test func doNotDisturbAloneShowsOnlyTheMeditator() {
        #expect(person(quietUntil: .now.addingTimeInterval(3600)).nameMarks.map(\.emoji) == ["🧘"])
    }

    @Test func leaveShowsThePalmTreeInsteadOfTheMeditatorAndTheStatus() {
        let tomorrow = ISO8601DateFormatter().string(from: .now.addingTimeInterval(86_400)).prefix(10)
        let marks = person(status: "📅", quietUntil: .now.addingTimeInterval(3600), leaveUntil: String(tomorrow)).nameMarks

        #expect(marks.map(\.emoji) == ["🌴"])
    }

    @Test func endedDoNotDisturbAndEndedStatusShowNothing() {
        let marks = person(status: "📅", statusUntil: .now.addingTimeInterval(-60), quietUntil: .now.addingTimeInterval(-60)).nameMarks

        #expect(marks.isEmpty)
    }

    @Test func aStatusWithoutAnEmojiShowsASpeechBubble() {
        var someone = person()
        someone.statusText = "Back at 3"

        #expect(someone.nameMarks.map(\.emoji) == ["💬"])
    }
}

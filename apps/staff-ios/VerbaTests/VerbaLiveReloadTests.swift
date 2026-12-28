import Testing
@testable import Verba

@MainActor
struct VerbaLiveReloadTests {
    @Test func anEventDuringAReloadRunsAnotherReloadAndCancelsNothing() async {
        let (hints, hint) = AsyncStream.makeStream(of: Void.self, bufferingPolicy: .bufferingNewest(1))
        var finished = 0
        var cancelled = 0
        hint.yield()

        for await _ in VerbaLiveSettle.settled(hints, sleep: { _ in }) {
            let isFirst = finished + cancelled == 0
            if isFirst {
                hint.yield()
            }
            try? await Task.sleep(for: .milliseconds(50))
            if Task.isCancelled {
                cancelled += 1
            } else {
                finished += 1
            }
            if !isFirst {
                hint.finish()
            }
        }

        #expect(finished == 2)
        #expect(cancelled == 0)
    }

    @Test func aBurstOfEventsIsOneReload() async {
        let (hints, hint) = AsyncStream.makeStream(of: Void.self, bufferingPolicy: .bufferingNewest(1))
        var reloads = 0
        Task {
            for _ in 0..<5 {
                hint.yield()
                await Task.yield()
            }
        }

        for await _ in VerbaLiveSettle.settled(hints, after: .milliseconds(300)) {
            reloads += 1
            hint.finish()
        }

        #expect(reloads == 1)
    }
}

struct VerbaDeskFollowTests {
    @Test func aPublicDeskCountsOnTheTabOnlyWhenStarred() {
        var general = VerbaChat(id: "slack-1", title: "general", kind: .desk(isPrivate: false))
        general.slackChannelID = 1
        general.unread = 4
        #expect(general.hasFaintNew)
        #expect(!general.hasNewToFollow)

        general.isStarred = true
        #expect(!general.hasFaintNew)
        #expect(general.hasNewToFollow)

        var team = VerbaChat(id: "slack-2", title: "team", kind: .desk(isPrivate: true))
        team.unread = 1
        #expect(team.hasNewToFollow)
        team.isMuted = true
        #expect(!team.hasNewToFollow)

        var openInVerba = VerbaChat(id: "c-3", title: "open desk", kind: .desk(isPrivate: false))
        openInVerba.unread = 2
        #expect(openInVerba.hasNewToFollow)
        #expect(!openInVerba.hasFaintNew)
    }
}

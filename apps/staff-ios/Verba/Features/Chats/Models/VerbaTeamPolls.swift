import Foundation

struct VerbaTeamPoll: Identifiable, Hashable, Sendable {
    enum Topic: String, Hashable, Sendable {
        case name = "Team name"
        case crest = "Team crest"
    }

    enum Stage: Hashable, Sendable {
        case collecting
        case voting
    }

    let id: Int
    let topic: Topic
    let organisationName: String
    var stage: Stage
    var until: Date
    var options: [VerbaTeamPollOption]
    var myVote: String?

    static let keepAsItIs = "Keep as it is"
}

struct VerbaTeamPollOption: Identifiable, Hashable, Sendable {
    var id: String { name }
    let name: String
    var votes: Int
}

enum VerbaTeamPollSample {
    static func polls(now: Date = Date()) -> [String: [VerbaTeamPoll]] {
        let calendar = Calendar.current
        let tomorrow = calendar.date(byAdding: .day, value: 1, to: now) ?? now
        let dayAfter = calendar.date(byAdding: .day, value: 2, to: now) ?? now
        return [
            "dispatch-team": [
                VerbaTeamPoll(
                    id: 1,
                    topic: .name,
                    organisationName: "Ancient Wisdom",
                    stage: .voting,
                    until: tomorrow,
                    options: [
                        VerbaTeamPollOption(name: VerbaTeamPoll.keepAsItIs, votes: 3),
                        VerbaTeamPollOption(name: "Night Owls", votes: 5),
                        VerbaTeamPollOption(name: "Van Fans", votes: 1),
                    ],
                    myVote: "Night Owls"
                ),
                VerbaTeamPoll(
                    id: 2,
                    topic: .crest,
                    organisationName: "Ancient Wisdom",
                    stage: .collecting,
                    until: dayAfter,
                    options: []
                ),
            ],
        ]
    }
}

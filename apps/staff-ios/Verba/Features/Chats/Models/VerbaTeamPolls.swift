import Foundation

struct VerbaTeamRoom: Sendable {
    var canProposeName: Bool
    var votes: [VerbaTeamVote]

    init(_ json: VerbaJSON) {
        canProposeName = json["can_propose"]?["name"]?.bool ?? false
        if case .array(let rows) = json["referendums"] {
            votes = rows.map(VerbaTeamVote.init)
        } else {
            votes = []
        }
    }
}

struct VerbaTeamVote: Identifiable, Sendable {
    enum Kind: String, Sendable {
        case name, crest, independence
    }

    enum Phase: String, Sendable {
        case options, voting, counting, decided
    }

    let id: Int
    let kind: Kind
    let organisation: String?
    let proposer: String?
    let phase: Phase
    let proposalsCloseAt: Date?
    let votesCloseAt: Date?
    let outcome: String?
    let winningOptionID: Int?
    let mayVote: Bool
    let canAddOption: Bool
    let myOptionID: Int?
    let options: [VerbaTeamVoteOption]

    init(_ json: VerbaJSON) {
        id = json["id"]?.int ?? 0
        kind = Kind(rawValue: json["kind"]?.string ?? "") ?? .name
        organisation = json["organisation"]?.string
        proposer = json["proposer"]?.string
        phase = Phase(rawValue: json["phase"]?.string ?? "") ?? .counting
        proposalsCloseAt = Self.date(json["proposals_close_at"]?.string)
        votesCloseAt = Self.date(json["votes_close_at"]?.string)
        outcome = json["outcome"]?.string
        winningOptionID = json["winning_option_id"]?.int
        mayVote = json["may_vote"]?.bool ?? false
        canAddOption = json["can_add_option"]?.bool ?? false
        myOptionID = json["my_option_id"]?.int
        if case .array(let rows) = json["options"] {
            options = rows.map(VerbaTeamVoteOption.init)
        } else {
            options = []
        }
    }

    private static func date(_ text: String?) -> Date? {
        text.flatMap { ISO8601DateFormatter().date(from: $0) }
    }
}

struct VerbaTeamVoteOption: Identifiable, Sendable {
    let id: Int
    let isKeep: Bool
    let name: String?
    let region: String?
    let crestColour: String?
    let crestIcon: String?
    let crestInitials: String?
    let logoURL: String?
    let votes: Int

    init(_ json: VerbaJSON) {
        id = json["id"]?.int ?? 0
        isKeep = json["is_keep"]?.bool ?? false
        name = json["name"]?.string
        region = json["region"]?.string
        crestColour = json["crest"]?["colour"]?.string
        crestIcon = json["crest"]?["icon"]?.string
        crestInitials = json["crest"]?["initials"]?.string
        logoURL = json["logo"]?["original_2x"]?.string ?? json["logo"]?["original"]?.string
        votes = json["votes"]?.int ?? 0
    }
}

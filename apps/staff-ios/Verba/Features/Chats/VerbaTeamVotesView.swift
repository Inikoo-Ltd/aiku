import SwiftUI

struct VerbaTeamVotesView: View {
    let chatID: String
    @Environment(ToastCenter.self) private var toasts
    @State private var room: VerbaTeamRoom?
    @State private var problem: String?
    @State private var proposesName = false
    @State private var suggestions: [Int: String] = [:]
    @State private var workingVoteID: Int?
    private let store = VerbaStore.shared

    var body: some View {
        ScrollView {
            VStack(alignment: .leading, spacing: 12) {
                Text("Team votes")
                    .font(.system(size: 15, weight: .black))
                    .foregroundStyle(VerbaColor.text)
                Text("Options are added for a day, then voting runs for a day. Most votes wins; a tie changes nothing.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
                    .fixedSize(horizontal: false, vertical: true)
                if let room {
                    if room.canProposeName {
                        VerbaSecondaryButton(title: "Propose a new name") { proposesName = true }
                    }
                    if room.votes.isEmpty {
                        Text("No votes running.")
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.muted)
                    }
                    ForEach(room.votes) { vote in
                        voteCard(vote)
                    }
                } else if let problem {
                    VerbaLoadProblem(message: problem) {
                        Task { await load() }
                    }
                } else {
                    ProgressView().frame(maxWidth: .infinity).padding(40)
                }
            }
            .padding(16)
        }
        .refreshable { await load() }
        .task { await load() }
        .verbaSheet(isPresented: $proposesName) {
            VerbaTextEditSheet(title: "Propose a new name", label: "Name", initial: "", maxLength: 64, onSave: { name in
                proposesName = false
                proposeName(name)
            }, onClose: { proposesName = false })
        }
    }

    private func voteCard(_ vote: VerbaTeamVote) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(verbatim: [title(of: vote), vote.organisation, phaseText(vote)].compactMap { $0 }.joined(separator: " · "))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            if let proposer = vote.proposer {
                Text(L10n.format("Proposed by %@", proposer))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.faint)
            }
            ForEach(vote.options) { option in
                optionRow(option, in: vote)
            }
            if vote.canAddOption, vote.kind != .crest {
                suggestRow(vote)
            }
            if vote.phase == .options, !vote.mayVote {
                Text("Only the people this vote is for can take part.")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.faint)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
        .opacity(workingVoteID == vote.id ? 0.6 : 1)
    }

    private func optionRow(_ option: VerbaTeamVoteOption, in vote: VerbaTeamVote) -> some View {
        HStack(spacing: 10) {
            if vote.kind == .crest, !option.isKeep {
                crest(option)
            }
            optionLabel(option, in: vote)
                .font(.system(size: 14, weight: vote.winningOptionID == option.id ? .bold : .regular))
                .foregroundStyle(VerbaColor.text)
            Spacer(minLength: 6)
            if vote.phase != .options {
                Text(option.votes == 1 ? L10n.text("1 vote") : L10n.format("%lld votes", option.votes))
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
            }
            if vote.phase == .voting, vote.mayVote {
                if vote.myOptionID == option.id {
                    VerbaPrimaryButton(title: "Your vote", isCompact: true) {}
                        .allowsHitTesting(false)
                        .accessibilityAddTraits(.isSelected)
                } else {
                    VerbaSecondaryButton(title: "Vote") { cast(option, in: vote) }
                        .disabled(workingVoteID != nil)
                }
            }
        }
        .frame(minHeight: 44)
    }

    @ViewBuilder
    private func optionLabel(_ option: VerbaTeamVoteOption, in vote: VerbaTeamVote) -> some View {
        if option.isKeep {
            Text(vote.kind == .independence ? "Stay together" : "Keep as it is")
        } else if let text = option.name ?? option.region {
            Text(verbatim: text)
        } else {
            Text("New crest")
        }
    }

    @ViewBuilder
    private func crest(_ option: VerbaTeamVoteOption) -> some View {
        if let logo = option.logoURL {
            VerbaRemoteImage(url: logo)
                .frame(width: 32, height: 32)
                .clipShape(RoundedRectangle(cornerRadius: 7))
        } else {
            RoundedRectangle(cornerRadius: 7)
                .fill(Self.colour(option.crestColour))
                .frame(width: 32, height: 32)
                .overlay {
                    if let initials = option.crestInitials, !initials.isEmpty {
                        Text(verbatim: initials).font(.system(size: 12, weight: .bold)).foregroundStyle(.white)
                    } else {
                        Image(systemName: Self.symbol(option.crestIcon)).font(.system(size: 14)).foregroundStyle(.white)
                    }
                }
        }
    }

    private func suggestRow(_ vote: VerbaTeamVote) -> some View {
        let limit = vote.kind == .independence ? 12 : 64
        let text = Binding(
            get: { suggestions[vote.id] ?? "" },
            set: { suggestions[vote.id] = String($0.prefix(limit)) }
        )
        let trimmed = text.wrappedValue.trimmingCharacters(in: .whitespacesAndNewlines)
        return HStack(spacing: 8) {
            TextField("", text: text, prompt: Text(vote.kind == .independence ? "Suggest a region" : "Suggest a name").foregroundStyle(VerbaColor.faint))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
                .padding(.horizontal, 10)
                .frame(minHeight: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .submitLabel(.done)
                .onSubmit { add(trimmed, to: vote) }
            VerbaSecondaryButton(title: "Add") { add(trimmed, to: vote) }
                .disabled(trimmed.isEmpty || workingVoteID != nil)
        }
    }

    private func load() async {
        guard let ulid = store.chat(chatID)?.ulid else { return }
        do {
            room = VerbaTeamRoom(try await VerbaAPI().teamRoom(ulid: ulid))
            problem = nil
        } catch where error.isCancellation {
            return
        } catch {
            if room == nil { problem = error.localizedDescription }
        }
    }

    private func proposeName(_ name: String) {
        let trimmed = name.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty, let ulid = store.chat(chatID)?.ulid else { return }
        Task {
            do {
                try await VerbaAPI().proposeTeamName(ulid: ulid, name: trimmed)
                toasts.show("Name proposed. Others can add theirs for a day.")
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
            await load()
        }
    }

    private func add(_ text: String, to vote: VerbaTeamVote) {
        guard !text.isEmpty, workingVoteID == nil else { return }
        workingVoteID = vote.id
        Task {
            do {
                try await VerbaAPI().addTeamVoteOption(voteID: vote.id, field: vote.kind == .independence ? "region" : "name", value: text)
                suggestions[vote.id] = ""
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
            await load()
            workingVoteID = nil
        }
    }

    private func cast(_ option: VerbaTeamVoteOption, in vote: VerbaTeamVote) {
        guard workingVoteID == nil else { return }
        workingVoteID = vote.id
        Task {
            do {
                try await VerbaAPI().castTeamVote(voteID: vote.id, optionID: option.id)
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
            await load()
            workingVoteID = nil
        }
    }

    private func title(of vote: VerbaTeamVote) -> String {
        switch vote.kind {
        case .name: L10n.text("Team name")
        case .crest: L10n.text("Team crest")
        case .independence: L10n.text("Independence")
        }
    }

    private func phaseText(_ vote: VerbaTeamVote) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.dateFormat = L10n.datePattern("EEE d MMM HH:mm")
        switch vote.phase {
        case .options:
            return vote.proposalsCloseAt.map { L10n.format("Collecting options until %@", formatter.string(from: $0)) } ?? L10n.text("Collecting options")
        case .voting:
            return vote.votesCloseAt.map { L10n.format("Voting until %@", formatter.string(from: $0)) } ?? L10n.text("Voting")
        case .counting:
            return L10n.text("Counting the votes")
        case .decided:
            switch vote.outcome {
            case "tie": return L10n.text("A tie, nothing changes")
            case "no_votes": return L10n.text("Nobody voted, nothing changes")
            case "kept": return L10n.text("Kept as it is")
            case "refused": return L10n.text("Won, but could not be applied")
            default: return L10n.text("Decided")
            }
        }
    }

    private static func colour(_ hex: String?) -> Color {
        guard let hex, hex.count == 7, let value = Int(hex.dropFirst(), radix: 16) else { return VerbaColor.accent }
        return Color(red: Double((value >> 16) & 0xFF) / 255, green: Double((value >> 8) & 0xFF) / 255, blue: Double(value & 0xFF) / 255)
    }

    private static func symbol(_ icon: String?) -> String {
        switch icon {
        case "headset": "headphones"
        case "truck": "truck.box"
        case "shopping-cart": "cart"
        case "calculator": "plus.forwardslash.minus"
        case "crown": "crown"
        case "box": "shippingbox"
        case "users": "person.3"
        case "star": "star"
        case "globe": "globe"
        case "heart": "heart"
        case "bolt": "bolt"
        case "futbol": "soccerball"
        case "industry": "building.2"
        case "store": "storefront"
        default: "shield"
        }
    }
}

import SwiftUI

struct VerbaTeamVotesView: View {
    let chatID: String
    @Environment(ToastCenter.self) private var toasts
    @State private var proposesName = false
    @State private var suggestions: [Int: String] = [:]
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
                VerbaSecondaryButton(title: "Propose a new name") {
                    if store.isNameVoteRunning(in: chatID) {
                        toasts.show("A vote on the team name is already running.", tone: .warn)
                    } else {
                        proposesName = true
                    }
                }
                ForEach(store.polls(in: chatID)) { poll in
                    pollCard(poll)
                }
            }
            .padding(16)
        }
        .verbaSheet(isPresented: $proposesName) {
            VerbaTextEditSheet(title: "Propose a new name", label: "Name", initial: "", onSave: { name in
                store.proposeTeamName(name, in: chatID)
                proposesName = false
                toasts.show("Name proposed. Others can add theirs for a day.")
            }, onClose: { proposesName = false })
        }
    }

    private func pollCard(_ poll: VerbaTeamPoll) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            Text(verbatim: "\(L10n.text(poll.topic.rawValue)) · \(poll.organisationName) · \(stageText(poll))")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            ForEach(poll.options) { option in
                optionRow(option, in: poll)
            }
            if poll.stage == .collecting {
                suggestRow(poll)
            }
        }
        .padding(12)
        .frame(maxWidth: .infinity, alignment: .leading)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private func optionRow(_ option: VerbaTeamPollOption, in poll: VerbaTeamPoll) -> some View {
        HStack(spacing: 10) {
            Group {
                if option.name == VerbaTeamPoll.keepAsItIs {
                    Text(L10n.text(option.name))
                } else {
                    Text(verbatim: option.name)
                }
            }
            .font(.system(size: 14))
            .foregroundStyle(VerbaColor.text)
            Spacer(minLength: 6)
            if poll.stage == .voting {
                Text(option.votes == 1 ? L10n.text("1 vote") : L10n.format("%lld votes", option.votes))
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
                if poll.myVote == option.name {
                    VerbaPrimaryButton(title: "Your vote", isCompact: true) {}
                        .allowsHitTesting(false)
                        .accessibilityAddTraits(.isSelected)
                } else {
                    VerbaSecondaryButton(title: "Vote") {
                        store.vote(for: option.name, in: poll.id, chatID: chatID)
                    }
                }
            }
        }
        .frame(minHeight: 44)
    }

    private func suggestRow(_ poll: VerbaTeamPoll) -> some View {
        let text = Binding(
            get: { suggestions[poll.id] ?? "" },
            set: { suggestions[poll.id] = $0 }
        )
        let trimmed = text.wrappedValue.trimmingCharacters(in: .whitespacesAndNewlines)
        return HStack(spacing: 8) {
            TextField("", text: text, prompt: Text("Suggest a name").foregroundStyle(VerbaColor.faint))
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
                .padding(.horizontal, 10)
                .frame(minHeight: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .submitLabel(.done)
                .onSubmit { add(trimmed, to: poll) }
            VerbaSecondaryButton(title: "Add") {
                add(trimmed, to: poll)
            }
            .disabled(trimmed.isEmpty)
        }
    }

    private func add(_ name: String, to poll: VerbaTeamPoll) {
        guard !name.isEmpty else { return }
        guard !store.isOptionTaken(name, in: poll.id, chatID: chatID) else {
            toasts.show("That name is already an option.", tone: .warn)
            return
        }
        store.addOption(name, to: poll.id, chatID: chatID)
        suggestions[poll.id] = ""
    }

    private func stageText(_ poll: VerbaTeamPoll) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.dateFormat = L10n.datePattern("EEE d MMM")
        let day = formatter.string(from: poll.until)
        switch poll.stage {
        case .voting: return L10n.format("Voting until %@", day)
        case .collecting: return L10n.format("Collecting options until %@", day)
        }
    }
}

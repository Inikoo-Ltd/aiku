import SwiftUI
import UIKit

struct VerbaNewMeetingSheet: View {
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var name = ""
    @State private var query = ""
    @State private var invitedIDs: [Int] = []
    @State private var isCreatingLink = false
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet(title: "New meeting") {
            Text("Name it, add people, then start now or share a link.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .padding(.bottom, 12)
            VerbaFieldLabel(title: "Meeting name")
            TextField(L10n.text("Supplier catch-up"), text: $name)
                .font(.system(size: 15))
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                .accessibilityIdentifier("verba.meeting.name")
                .padding(.bottom, 12)
            VerbaFieldLabel(title: "People to ring")
            peopleField
                .padding(.bottom, 10)
            if !suggestions.isEmpty {
                Text("SUGGESTIONS")
                    .font(.system(size: 11, weight: .bold))
                    .foregroundStyle(VerbaColor.muted)
                ForEach(suggestions) { person in
                    suggestionRow(person)
                }
            }
            Text(invitedIDs.isEmpty ? L10n.text("Nobody will be rung. Share the link instead.") : L10n.format("%lld people will be rung when the meeting starts.", invitedIDs.count))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.textSoft)
                .padding(.vertical, 10)
            HStack(spacing: 10) {
                Button(action: copyLink) {
                    Label(L10n.text("Copy link"), systemImage: "link")
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                }
                .buttonStyle(.plain)
                Button(action: start) {
                    Label(L10n.text("Start meeting"), systemImage: "video")
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(.white)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .background(VerbaColor.primary, in: RoundedRectangle(cornerRadius: 8))
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("verba.meeting.start")
            }
        }
    }

    private var meetingTitle: String {
        let trimmed = name.trimmingCharacters(in: .whitespacesAndNewlines)
        return trimmed.isEmpty ? L10n.text("Meeting") : trimmed
    }

    private var suggestions: [VerbaPerson] {
        let needle = query.trimmingCharacters(in: .whitespaces).lowercased()
        return store.coworkers
            .filter { !invitedIDs.contains($0.id) }
            .filter { needle.isEmpty || $0.name.lowercased().contains(needle) }
            .prefix(4)
            .map { $0 }
    }

    private var peopleField: some View {
        ScrollView(.horizontal, showsIndicators: false) {
            HStack(spacing: 6) {
                ForEach(invitedIDs, id: \.self) { id in
                    if let person = store.person(id) {
                        chip(person)
                    }
                }
                TextField(L10n.text("Add someone else…"), text: $query)
                    .font(.system(size: 14))
                    .frame(minWidth: 130)
                    .onSubmit {
                        if let first = suggestions.first {
                            add(first)
                        }
                    }
            }
            .padding(.horizontal, 8)
        }
        .frame(height: 44)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
    }

    private func chip(_ person: VerbaPerson) -> some View {
        HStack(spacing: 5) {
            VerbaAvatar(person, size: 18, showsPresence: false)
            Text(verbatim: person.name)
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
            Button {
                invitedIDs.removeAll { $0 == person.id }
            } label: {
                Image(systemName: "xmark")
                    .font(.system(size: 10, weight: .semibold))
                    .foregroundStyle(VerbaColor.muted)
                    .frame(width: 22, height: 28)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel(L10n.format("Remove %@", person.name))
        }
        .padding(.leading, 5)
        .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 6))
    }

    private func suggestionRow(_ person: VerbaPerson) -> some View {
        HStack(spacing: 12) {
            VerbaAvatar(person, size: 36, showsPresence: false)
            VStack(alignment: .leading, spacing: 1) {
                Text(verbatim: person.name)
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                Text(person.isOnline ? L10n.text("Active") : L10n.text("Offline"))
                    .font(.system(size: 13))
                    .foregroundStyle(person.isOnline ? VerbaColor.online : VerbaColor.muted)
            }
            Spacer()
            VerbaSecondaryButton(title: "Add") { add(person) }
                .accessibilityLabel(L10n.format("Add %@", person.name))
        }
        .padding(.vertical, 6)
    }

    private func add(_ person: VerbaPerson) {
        invitedIDs.append(person.id)
        query = ""
    }

    private func copyLink() {
        guard !isCreatingLink else { return }
        isCreatingLink = true
        Task {
            let link = await calls.meetingLink(title: meetingTitle)
            isCreatingLink = false
            if let link {
                UIPasteboard.general.string = link
                toasts.show("Link copied")
            } else {
                toasts.show("Couldn't create the meeting link", tone: .danger)
            }
        }
    }

    private func start() {
        onClose()
        calls.startMeeting(title: meetingTitle, ringing: invitedIDs)
    }
}

struct VerbaJoinMeetingSheet: View {
    let onClose: () -> Void
    @State private var link = ""
    @State private var showsError = false
    @FocusState private var isFocused: Bool
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet(title: "Join a meeting") {
            HStack(spacing: 2) {
                VerbaFieldLabel(title: "Meeting link")
                Text(verbatim: "*").foregroundStyle(VerbaColor.badge)
            }
            TextField(L10n.text("Paste the meeting link"), text: $link)
                .font(.system(size: 15))
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
                .keyboardType(.URL)
                .focused($isFocused)
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(showsError ? VerbaColor.badge : (isFocused ? VerbaColor.accent : VerbaColor.lineStrong), lineWidth: isFocused || showsError ? 1.5 : 1))
                .onChange(of: link) { showsError = false }
                .onSubmit(join)
                .accessibilityIdentifier("verba.meeting.link")
            if showsError {
                Text("Paste a meeting link that ends in /meet/ and its code")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 10) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: "Join", isCompact: true, action: join)
                    .accessibilityIdentifier("verba.meeting.join")
            }
            .padding(.top, 14)
        }
        .onAppear { isFocused = true }
    }

    private func join() {
        guard let code = VerbaCallCenter.meetingCode(in: link) else {
            showsError = true
            return
        }
        onClose()
        calls.joinMeeting(code: code)
    }
}

struct VerbaCallSummarySheet: View {
    let call: VerbaCallEntry
    let onClose: () -> Void
    @State private var recordings: [VerbaAPICallSummary.Recording] = []
    @State private var problem: String?
    @State private var isLoading = true
    @State private var openTranscripts: Set<String> = []

    var body: some View {
        VerbaSheet(title: call.title) {
            Text(verbatim: subtitle)
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            if isLoading, recordings.isEmpty {
                ProgressView()
                    .frame(maxWidth: .infinity, minHeight: 80)
            } else if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.badge)
                    .padding(.top, 12)
            }
            ForEach(recordings, id: \.ulid) { recording in
                recordingView(recording)
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Close", action: onClose)
            }
            .padding(.top, 8)
        }
        .task { await load() }
    }

    @ViewBuilder
    private func recordingView(_ recording: VerbaAPICallSummary.Recording) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            if recordings.count > 1, let startedBy = recording.startedBy {
                Text(L10n.format("Recorded by %@", startedBy))
                    .font(.system(size: 12, weight: .semibold))
                    .foregroundStyle(VerbaColor.muted)
            }
            switch recording.status {
            case "done":
                if let summary = recording.summary?.summary {
                    heading("Summary")
                    Text(verbatim: summary)
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.text)
                }
                list("Decisions", items: recording.summary?.decisions ?? [])
                list("Action items", items: recording.summary?.actionItems ?? [])
                transcript(recording)
            case "failed":
                Text("The summary could not be written.")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.badge)
            default:
                Text("Summary being written")
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.muted)
            }
        }
        .padding(.top, 12)
    }

    private func heading(_ title: String) -> some View {
        Text(L10n.text(title))
            .font(.system(size: 14, weight: .bold))
            .foregroundStyle(VerbaColor.text)
    }

    @ViewBuilder
    private func list(_ title: String, items: [String]) -> some View {
        if !items.isEmpty {
            heading(title)
                .padding(.top, 4)
            ForEach(Array(items.enumerated()), id: \.offset) { _, item in
                HStack(alignment: .firstTextBaseline, spacing: 6) {
                    Text(verbatim: "•")
                    Text(verbatim: item)
                }
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
            }
        }
    }

    @ViewBuilder
    private func transcript(_ recording: VerbaAPICallSummary.Recording) -> some View {
        let isOpen = openTranscripts.contains(recording.ulid)
        Button {
            withAnimation {
                if isOpen {
                    openTranscripts.remove(recording.ulid)
                } else {
                    openTranscripts.insert(recording.ulid)
                }
            }
        } label: {
            HStack(spacing: 6) {
                Image(systemName: isOpen ? "chevron.down" : "chevron.right")
                    .font(.system(size: 11, weight: .semibold))
                Text("Transcript")
                    .font(.system(size: 14, weight: .semibold))
            }
            .foregroundStyle(VerbaColor.textSoft)
            .frame(minHeight: 36)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .padding(.top, 4)
        if isOpen {
            let lines = recording.transcript ?? []
            if lines.isEmpty {
                Text("No transcript for this call.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            ForEach(Array(lines.enumerated()), id: \.offset) { _, line in
                VStack(alignment: .leading, spacing: 2) {
                    HStack(spacing: 6) {
                        Text(verbatim: line.speaker ?? "").font(.system(size: 13, weight: .bold))
                        Text(verbatim: clock(line.at ?? 0)).font(.system(size: 12).monospacedDigit()).foregroundStyle(VerbaColor.muted)
                    }
                    Text(verbatim: line.text ?? "").font(.system(size: 13))
                }
                .foregroundStyle(VerbaColor.text)
                .padding(.vertical, 4)
            }
        }
    }

    private func clock(_ seconds: Int) -> String {
        String(format: "%d:%02d", seconds / 60, seconds % 60)
    }

    private func load() async {
        guard let ulid = call.callUlid else {
            problem = L10n.text("This call has no summary.")
            isLoading = false
            return
        }
        do {
            recordings = try await VerbaStore.shared.callSummary(callUlid: ulid)
            problem = recordings.isEmpty ? L10n.text("This call has no summary.") : nil
        } catch {
            problem = error.localizedDescription
        }
        isLoading = false
    }

    private var subtitle: String {
        if case .answered(let minutes) = call.outcome {
            return "\(call.time) · \(L10n.format("%lld min", minutes))"
        }
        return call.time
    }
}

struct VerbaFieldLabel: View {
    let title: String

    var body: some View {
        Text(L10n.text(title))
            .font(.system(size: 13, weight: .bold))
            .foregroundStyle(VerbaColor.text)
            .padding(.bottom, 4)
    }
}

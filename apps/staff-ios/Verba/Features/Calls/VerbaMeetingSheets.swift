import SwiftUI
import UIKit

struct VerbaNewMeetingSheet: View {
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var name = ""
    @State private var query = ""
    @State private var invitedIDs: [Int] = []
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
        let slug = meetingTitle.lowercased().split(whereSeparator: { !$0.isLetter && !$0.isNumber }).joined(separator: "-")
        UIPasteboard.general.string = "https://aiku.io/vx/meet/\(slug)"
        toasts.show("Link copied")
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
    private let prefix = "https://aiku.io/vx/meet/"

    var body: some View {
        VerbaSheet(title: "Join a meeting") {
            HStack(spacing: 2) {
                VerbaFieldLabel(title: "Meeting link")
                Text(verbatim: "*").foregroundStyle(VerbaColor.badge)
            }
            TextField(prefix + "…", text: $link)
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
                Text(L10n.format("Paste a meeting link that starts with %@", prefix))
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

    private var meetingSlug: String? {
        let trimmed = link.trimmingCharacters(in: .whitespacesAndNewlines)
        guard trimmed.hasPrefix(prefix) else { return nil }
        let slug = trimmed.dropFirst(prefix.count).split(separator: "/").first.map(String.init) ?? ""
        return slug.isEmpty ? nil : slug
    }

    private func join() {
        guard let slug = meetingSlug else {
            showsError = true
            return
        }
        let words = slug.split(separator: "-").joined(separator: " ")
        onClose()
        calls.joinSampleMeeting(title: words.prefix(1).uppercased() + words.dropFirst())
    }
}

struct VerbaCallSummarySheet: View {
    let call: VerbaCallEntry
    let onClose: () -> Void
    @State private var showsTranscript = false

    var body: some View {
        VerbaSheet(title: call.title) {
            Text(verbatim: subtitle)
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            Text("Summary")
                .font(.system(size: 14, weight: .bold))
                .foregroundStyle(VerbaColor.text)
                .padding(.top, 12)
            Text(verbatim: call.summary ?? "")
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.text)
            Button {
                withAnimation { showsTranscript.toggle() }
            } label: {
                HStack(spacing: 6) {
                    Image(systemName: showsTranscript ? "chevron.down" : "chevron.right")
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
            if showsTranscript {
                if call.transcript.isEmpty {
                    Text("No transcript for this call.")
                        .font(.system(size: 13))
                        .foregroundStyle(VerbaColor.muted)
                }
                ForEach(call.transcript, id: \.self) { line in
                    VStack(alignment: .leading, spacing: 2) {
                        HStack(spacing: 6) {
                            Text(verbatim: line.speaker).font(.system(size: 13, weight: .bold))
                            Text(verbatim: line.time).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                        }
                        Text(verbatim: line.text).font(.system(size: 13))
                    }
                    .foregroundStyle(VerbaColor.text)
                    .padding(.vertical, 4)
                }
            }
            HStack {
                Spacer()
                VerbaSecondaryButton(title: "Close", action: onClose)
            }
            .padding(.top, 8)
        }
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

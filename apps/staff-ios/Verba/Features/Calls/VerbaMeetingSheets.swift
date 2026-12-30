import SwiftUI
import UIKit

struct VerbaNewMeetingSheet: View {
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var name = ""
    @State private var query = ""
    @State private var invitedIDs: [Int] = []
    @State private var meeting: VerbaAPIMeeting?
    @State private var busyStep: VerbaNewMeetingStep?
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
                .onChange(of: name) { _, typed in
                    if typed.count > VerbaNewMeetingStep.nameLength {
                        name = String(typed.prefix(VerbaNewMeetingStep.nameLength))
                    }
                }
                .disabled(meeting != nil)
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
                    stepLabel(.link, title: "Copy link", systemImage: "link")
                        .font(.system(size: 15, weight: .semibold))
                        .foregroundStyle(VerbaColor.text)
                        .frame(maxWidth: .infinity, minHeight: 44)
                        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                }
                .buttonStyle(.plain)
                Button(action: start) {
                    stepLabel(.start, title: "Start meeting", systemImage: "video")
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

    @ViewBuilder
    private func stepLabel(_ step: VerbaNewMeetingStep, title: String, systemImage: String) -> some View {
        if busyStep == step {
            ProgressView()
        } else {
            Label(L10n.text(title), systemImage: systemImage)
        }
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
        run(.link) { created in
            UIPasteboard.general.string = created.url
            toasts.show("Meeting link copied")
        }
    }

    private func start() {
        let invited = invitedIDs
        let title = meetingTitle
        run(.start) { created in
            onClose()
            calls.startMeeting(created, title: title, ringing: invited)
        }
    }

    private func run(_ step: VerbaNewMeetingStep, then action: @escaping @MainActor (VerbaAPIMeeting) -> Void) {
        guard busyStep == nil else { return }
        busyStep = step
        Task {
            let created: VerbaAPIMeeting?
            if let meeting {
                created = meeting
            } else {
                created = await calls.createMeeting(title: name.trimmingCharacters(in: .whitespacesAndNewlines))
                meeting = created
            }
            busyStep = nil
            guard let created else {
                toasts.show("Couldn't create the meeting. Try again.", tone: .danger)
                return
            }
            action(created)
        }
    }
}

enum VerbaNewMeetingStep: Hashable, Sendable {
    case link
    case start

    static let nameLength = 120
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
    @State private var translations: [String: VerbaRecordingTranslation] = [:]
    @State private var showsOriginal: Set<String> = []
    @State private var translatingUlid: String?
    @State private var translateProblems: [String: String] = [:]
    private let player = VerbaVoicePlayer.shared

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
        .onDisappear {
            if recordings.contains(where: { playerID(of: $0) == player.currentID }) {
                player.stop()
            }
        }
    }

    @MainActor
    static func peopleNames(_ recording: VerbaAPICallSummary.Recording) -> String {
        let store = VerbaStore.shared
        return (recording.people ?? []).compactMap { person in
            if person.isGuest != true, let id = person.id, let known = store.person(store.identity?.local(id) ?? id) {
                return known.name
            }
            return person.name.map { person.isGuest == true ? $0 : store.shownName(for: $0) }
        }
        .filter { !$0.isEmpty }
        .joined(separator: ", ")
    }

    @ViewBuilder
    private func recordingView(_ recording: VerbaAPICallSummary.Recording) -> some View {
        VStack(alignment: .leading, spacing: 6) {
            if recordings.count > 1, let startedBy = recording.startedBy {
                Text(L10n.format("Recorded by %@", VerbaStore.shared.shownName(for: startedBy)))
                    .font(.system(size: 12, weight: .semibold))
                    .foregroundStyle(VerbaColor.muted)
            }
            switch recording.status {
            case "done":
                let translation = showsOriginal.contains(recording.ulid) ? nil : translations[recording.ulid]
                audio(recording)
                if let missing = recording.missingSpeakers, !missing.isEmpty {
                    Text(L10n.format("Could not record %@, so what they said is not in the transcript or the summary.", missing.joined(separator: ", ")))
                        .font(.system(size: 13))
                        .foregroundStyle(Color(hex: 0x92400E))
                        .padding(10)
                        .frame(maxWidth: .infinity, alignment: .leading)
                        .background(Color(hex: 0xFEF3C7), in: RoundedRectangle(cornerRadius: 8))
                }
                if let summary = translation?.summary ?? recording.summary?.summary {
                    heading("Summary")
                    Text(verbatim: summary)
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.text)
                }
                list("Decisions", items: translation?.decisions ?? recording.summary?.decisions ?? [])
                list("Action items", items: translation?.actionItems ?? recording.summary?.actionItems ?? [])
                if languageID != "en" {
                    translateButton(recording)
                }
                let people = Self.peopleNames(recording)
                if !people.isEmpty {
                    heading("People")
                    Text(verbatim: people)
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.text)
                }
                transcript(recording, lines: translation?.transcript ?? recording.transcript ?? [])
                if recording.audio == "deleted" {
                    Text("The audio was deleted once the transcript was saved.")
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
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
    private func audio(_ recording: VerbaAPICallSummary.Recording) -> some View {
        if let url = recording.audioUrl {
            let id = playerID(of: recording)
            let isCurrent = player.isCurrent(id)
            VStack(alignment: .leading, spacing: 6) {
                HStack(spacing: 10) {
                    Button {
                        Task { _ = await player.toggle(id, url: url) }
                    } label: {
                        Group {
                            if player.loadingID == id {
                                ProgressView()
                            } else {
                                Image(systemName: isCurrent && player.isPlaying ? "pause.fill" : "play.fill")
                                    .font(.system(size: 15, weight: .semibold))
                            }
                        }
                        .foregroundStyle(.white)
                        .frame(width: 36, height: 36)
                        .background(VerbaColor.accent, in: Circle())
                        .frame(width: 44, height: 44)
                    }
                    .buttonStyle(.plain)
                    .accessibilityLabel(L10n.text(isCurrent && player.isPlaying ? "Pause" : "Play"))
                    ProgressView(value: isCurrent ? player.progress : 0)
                        .tint(VerbaColor.accent)
                    if let seconds = recording.durationSeconds {
                        Text(verbatim: clock(seconds))
                            .font(.system(size: 12).monospacedDigit())
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                if player.failedID == id {
                    Text("The audio could not be played.")
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.badge)
                }
                if let until = VerbaRemote.date(recording.deleteAudioAt) {
                    Text(L10n.format("The audio is kept until %@, then deleted.", dayAndTime(until)))
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
            }
            .padding(10)
            .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
        }
    }

    @ViewBuilder
    private func translateButton(_ recording: VerbaAPICallSummary.Recording) -> some View {
        let isTranslated = translations[recording.ulid] != nil
        let isShowingTranslation = isTranslated && !showsOriginal.contains(recording.ulid)
        Button {
            if isTranslated {
                if isShowingTranslation {
                    showsOriginal.insert(recording.ulid)
                } else {
                    showsOriginal.remove(recording.ulid)
                }
            } else {
                Task { await translate(recording) }
            }
        } label: {
            HStack(spacing: 6) {
                if translatingUlid == recording.ulid {
                    ProgressView().controlSize(.small)
                } else {
                    Image(systemName: "character.bubble")
                        .font(.system(size: 13, weight: .semibold))
                }
                Text(verbatim: isShowingTranslation ? L10n.text("Show original") : L10n.format("Translate into %@", languageName))
                    .font(.system(size: 14, weight: .semibold))
            }
            .foregroundStyle(VerbaColor.link)
            .frame(minHeight: 36)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(translatingUlid != nil)
        .padding(.top, 4)
        if let problem = translateProblems[recording.ulid] {
            Text(verbatim: problem)
                .font(.system(size: 12))
                .foregroundStyle(VerbaColor.badge)
        }
    }

    private func translate(_ recording: VerbaAPICallSummary.Recording) async {
        translatingUlid = recording.ulid
        translateProblems[recording.ulid] = nil
        do {
            translations[recording.ulid] = try await VerbaStore.shared.translateRecording(recording, into: languageID)
            showsOriginal.remove(recording.ulid)
        } catch {
            translateProblems[recording.ulid] = error.localizedDescription
        }
        translatingUlid = nil
    }

    private var languageID: String {
        LanguageStore.shared.languageID
    }

    private var languageName: String {
        AppLanguages.language(id: languageID).name(in: L10n.formatLocale)
    }

    private func playerID(of recording: VerbaAPICallSummary.Recording) -> Int {
        -2_000_000_000 - Int(recording.ulid.unicodeScalars.reduce(UInt32(17)) { ($0 &* 31) &+ $1.value } % 1_000_000_000)
    }

    private func dayAndTime(_ date: Date) -> String {
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.setLocalizedDateFormatFromTemplate("d MMM yyyy HH:mm")
        return formatter.string(from: date)
    }

    @ViewBuilder
    private func transcript(_ recording: VerbaAPICallSummary.Recording, lines: [VerbaAPICallSummary.Line]) -> some View {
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
            if lines.isEmpty {
                Text("No transcript for this call.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
            }
            ForEach(Array(lines.enumerated()), id: \.offset) { _, line in
                VStack(alignment: .leading, spacing: 2) {
                    HStack(spacing: 6) {
                        Text(verbatim: VerbaStore.shared.shownName(for: line.speaker ?? "")).font(.system(size: 13, weight: .bold))
                        if let url = recording.audioUrl {
                            Button {
                                Task { await player.play(playerID(of: recording), url: url, from: Double(line.at ?? 0)) }
                            } label: {
                                Text(verbatim: clock(line.at ?? 0)).font(.system(size: 12).monospacedDigit()).foregroundStyle(VerbaColor.link)
                                    .frame(minWidth: 44, minHeight: 28, alignment: .leading)
                                    .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityLabel(L10n.text("Play from here"))
                        } else {
                            Text(verbatim: clock(line.at ?? 0)).font(.system(size: 12).monospacedDigit()).foregroundStyle(VerbaColor.muted)
                        }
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

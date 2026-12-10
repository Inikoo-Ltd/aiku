import SwiftUI
import UIKit

struct VerbaInCallView: View {
    private enum Panel: String, Identifiable {
        case people
        case chat
        case settings

        var id: String { rawValue }
    }

    @Environment(ToastCenter.self) private var toasts
    @State private var panel: Panel?
    @State private var note: String?
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        if let call = calls.active {
            VStack(spacing: 0) {
                header(call)
                if let guest = call.guestWaiting {
                    guestBanner(guest)
                }
                stage(call)
                    .padding(12)
                if let note {
                    Text(L10n.text(note))
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.callPositive)
                        .padding(.bottom, 8)
                        .transition(.opacity)
                }
                controls(call)
            }
            .background(VerbaColor.callStage.ignoresSafeArea())
            .environment(\.colorScheme, .dark)
            .verbaSheet(item: $panel, isDark: true) { panel in
                switch panel {
                case .people: VerbaCallPeoplePanel()
                case .chat: VerbaCallChatPanel()
                case .settings: VerbaCallSettingsPanel(onClearDrawings: { showNote("Drawings cleared.") })
                }
            }
        }
    }

    private func header(_ call: VerbaActiveCall) -> some View {
        VStack(alignment: .leading, spacing: 10) {
            HStack {
                Text(verbatim: call.title)
                    .font(.system(size: 17, weight: .bold))
                    .foregroundStyle(.white)
                    .lineLimit(1)
                    .accessibilityAddTraits(.isHeader)
                Spacer()
                if call.isRecording {
                    HStack(spacing: 6) {
                        Circle().fill(VerbaColor.callRecording).frame(width: 7, height: 7)
                        Text("Recording")
                    }
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.callRecording)
                }
            }
            HStack(spacing: 8) {
                Text(call.dataUse == .auto ? L10n.text("Good connection") : L10n.text(call.dataUse.rawValue))
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.callPositive)
                Spacer(minLength: 4)
                pill(title: "Copy meeting link", systemImage: "link") {
                    UIPasteboard.general.string = calls.meetingLink
                    showNote("Link copied.")
                }
                pill(title: call.isLocked ? "Unlock" : "Lock", systemImage: call.isLocked ? "lock.fill" : "lock.open") {
                    calls.toggleLock()
                    showNote(call.isLocked ? "Meeting unlocked." : "Meeting locked. New people wait to be let in.")
                }
            }
            pill(title: "Minimise", systemImage: "arrow.down.right.and.arrow.up.left") {
                calls.minimise()
            }
            .accessibilityIdentifier("verba.call.minimise")
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .overlay(alignment: .bottom) {
            Rectangle().fill(Color.white.opacity(0.08)).frame(height: 1)
        }
    }

    private func guestBanner(_ guest: String) -> some View {
        HStack(spacing: 8) {
            (Text(verbatim: guest).bold() + Text(verbatim: " ") + Text("(guest) wants to join"))
                .font(.system(size: 14))
                .foregroundStyle(.white)
            Spacer()
            smallButton(title: "Admit", colour: VerbaColor.primary) {
                calls.admitGuest()
                showNote("Guest admitted.")
            }
            smallButton(title: "Deny", colour: VerbaColor.callControl) {
                calls.denyGuest()
            }
        }
        .padding(.horizontal, 14)
        .frame(minHeight: 50)
        .overlay(alignment: .bottom) {
            Rectangle().fill(Color.white.opacity(0.08)).frame(height: 1)
        }
    }

    @ViewBuilder
    private func stage(_ call: VerbaActiveCall) -> some View {
        let others = call.participantIDs.compactMap { store.person($0) }
        if others.isEmpty {
            VStack(spacing: 10) {
                tile(person: store.me, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: false)
                    .frame(maxHeight: .infinity)
                Text(ringingLine(call))
                    .font(.system(size: 14))
                    .foregroundStyle(.white.opacity(0.7))
            }
        } else if call.layout == .focus, let speaker = others.first {
            VStack(spacing: 10) {
                tile(person: speaker, label: speaker.name, isMuted: call.mutedIDs.contains(speaker.id), isSpeaking: true, avatarSize: 92)
                    .frame(maxHeight: .infinity)
                LazyVGrid(columns: [GridItem(.flexible(), spacing: 10), GridItem(.flexible(), spacing: 10)], spacing: 10) {
                    ForEach(others.dropFirst()) { person in
                        tile(person: person, label: person.name, isMuted: call.mutedIDs.contains(person.id), isSpeaking: false)
                            .frame(height: 124)
                    }
                    tile(person: store.me, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: false)
                        .frame(height: 124)
                }
            }
        } else {
            LazyVGrid(columns: [GridItem(.flexible(), spacing: 10), GridItem(.flexible(), spacing: 10)], spacing: 10) {
                ForEach(others) { person in
                    tile(person: person, label: person.name, isMuted: call.mutedIDs.contains(person.id), isSpeaking: person.id == call.speakerID)
                        .frame(height: 160)
                }
                tile(person: store.me, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: false)
                    .frame(height: 160)
            }
            .frame(maxHeight: .infinity, alignment: .top)
        }
    }

    private func ringingLine(_ call: VerbaActiveCall) -> String {
        let ringing = call.ringing.filter { $0.value == .ringing }.keys.compactMap { store.person($0)?.name }.sorted()
        if !ringing.isEmpty {
            return L10n.format("Ringing: %@", ringing.joined(separator: ", "))
        }
        return call.ringing.isEmpty ? L10n.text("Waiting for others to join") : L10n.text("No answer")
    }

    private func tile(person: VerbaPerson, label: String, isMuted: Bool, isSpeaking: Bool, avatarSize: CGFloat = 54) -> some View {
        ZStack {
            RoundedRectangle(cornerRadius: 10).fill(VerbaColor.callTile)
            Text(verbatim: person.initials)
                .font(.system(size: avatarSize * 0.36, weight: .bold))
                .foregroundStyle(.white)
                .frame(width: avatarSize, height: avatarSize)
                .background(VerbaColor.avatarColour(for: person.id), in: Circle())
        }
        .overlay(alignment: .bottomLeading) {
            Text(verbatim: label)
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 7)
                .padding(.vertical, 4)
                .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 5))
                .padding(8)
        }
        .overlay(alignment: .bottomTrailing) {
            if isMuted {
                Image(systemName: "mic.slash")
                    .font(.system(size: 11))
                    .foregroundStyle(.white)
                    .frame(width: 22, height: 22)
                    .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 5))
                    .padding(8)
            }
        }
        .overlay {
            if isSpeaking {
                RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.callPositive, lineWidth: 2)
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(isMuted ? L10n.format("%@, muted", label) : label)
    }

    private func controls(_ call: VerbaActiveCall) -> some View {
        LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 8), count: 4), spacing: 8) {
            control(title: call.isMuted ? "Unmute" : "Mute", systemImage: call.isMuted ? "mic.slash" : "mic", tint: call.isMuted ? VerbaColor.callRecording : .white, background: call.isMuted ? VerbaColor.badge.opacity(0.18) : VerbaColor.callControl) {
                calls.toggleMute()
            }
            control(title: "Camera", systemImage: call.isCameraOn ? "video" : "video.slash", tint: call.isCameraOn ? .white : VerbaColor.callRecording, background: call.isCameraOn ? VerbaColor.callControl : VerbaColor.badge.opacity(0.18)) {
                calls.toggleCamera()
            }
            control(title: call.isSharingScreen ? "Stop sharing" : "Share screen", systemImage: "rectangle.on.rectangle", tint: .white, background: call.isSharingScreen ? VerbaColor.primary.opacity(0.4) : VerbaColor.callControl) {
                calls.toggleScreenShare()
            }
            control(title: call.isRecording ? "Stop recording" : "Record", systemImage: "record.circle", tint: call.isRecording ? Color(hex: 0xC9B8FF) : .white, background: call.isRecording ? VerbaColor.accent.opacity(0.28) : VerbaColor.callControl) {
                calls.toggleRecording()
            }
            control(title: "People", systemImage: "person.badge.plus", tint: .white, background: VerbaColor.callControl) {
                panel = .people
            }
            control(title: call.chat.isEmpty ? L10n.text("Chat") : L10n.format("Chat (%lld)", call.chat.count), systemImage: "bubble.left", tint: .white, background: VerbaColor.callControl) {
                panel = .chat
            }
            control(title: "Settings", systemImage: "ellipsis", tint: .white, background: VerbaColor.callControl) {
                panel = .settings
            }
            Button {
                calls.hangUp()
            } label: {
                Label(L10n.text("Hang up"), systemImage: "phone.down.fill")
                    .font(.system(size: 13, weight: .bold))
                    .foregroundStyle(.white)
                    .lineLimit(1)
                    .minimumScaleFactor(0.8)
                    .frame(maxWidth: .infinity, minHeight: 56)
                    .background(VerbaColor.badge, in: RoundedRectangle(cornerRadius: 8))
            }
            .buttonStyle(.plain)
            .accessibilityIdentifier("verba.call.hangUp")
        }
        .padding(.horizontal, 12)
        .padding(.top, 10)
        .padding(.bottom, 8)
        .overlay(alignment: .top) {
            Rectangle().fill(Color.white.opacity(0.08)).frame(height: 1)
        }
    }

    private func control(title: String, systemImage: String, tint: Color, background: Color, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            VStack(spacing: 5) {
                Image(systemName: systemImage)
                    .font(.system(size: 17))
                Text(L10n.text(title))
                    .font(.system(size: 11, weight: .semibold))
                    .lineLimit(1)
                    .minimumScaleFactor(0.75)
            }
            .foregroundStyle(tint)
            .frame(maxWidth: .infinity, minHeight: 56)
            .background(background, in: RoundedRectangle(cornerRadius: 8))
            .contentShape(RoundedRectangle(cornerRadius: 8))
        }
        .buttonStyle(.plain)
    }

    private func pill(title: String, systemImage: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Label(L10n.text(title), systemImage: systemImage)
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 10)
                .frame(minHeight: 32)
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(Color.white.opacity(0.2)))
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func smallButton(title: String, colour: Color, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(L10n.text(title))
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 10)
                .frame(minHeight: 30)
                .background(colour, in: RoundedRectangle(cornerRadius: 6))
        }
        .buttonStyle(.plain)
    }

    private func showNote(_ text: String) {
        withAnimation { note = text }
        Task {
            try? await Task.sleep(for: .seconds(2.5))
            if note == text {
                withAnimation { note = nil }
            }
        }
    }
}

struct VerbaCallPeoplePanel: View {
    @State private var query = ""
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        if let call = calls.active {
            VerbaSheet {
                Text(L10n.format("People in the call · %lld", call.participantIDs.count + 1))
                    .font(.system(size: 16, weight: .bold))
                    .padding(.bottom, 6)
                personLine(name: L10n.text("You"), isMuted: call.isMuted)
                ForEach(call.participantIDs, id: \.self) { id in
                    if let person = store.person(id) {
                        personLine(name: person.name, isMuted: call.mutedIDs.contains(id))
                    }
                }
                Text("Add people")
                    .font(.system(size: 14, weight: .bold))
                    .padding(.top, 12)
                TextField(L10n.text("Find someone"), text: $query)
                    .font(.system(size: 15))
                    .padding(.horizontal, 12)
                    .frame(height: 44)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(Color.white.opacity(0.2)))
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 8) {
                        ForEach(candidates(call)) { person in
                            Button {
                                calls.ringIntoCall(person.id)
                            } label: {
                                Text(L10n.format("Ring %@", person.name))
                                    .font(.system(size: 13, weight: .semibold))
                                    .padding(.horizontal, 10)
                                    .frame(minHeight: 34)
                                    .background(VerbaColor.callControl, in: RoundedRectangle(cornerRadius: 6))
                            }
                            .buttonStyle(.plain)
                        }
                    }
                }
                .padding(.vertical, 6)
                ForEach(call.ringing.keys.sorted(), id: \.self) { id in
                    if let person = store.person(id), let state = call.ringing[id] {
                        Text(state == .ringing ? L10n.format("%@: Ringing…", person.name) : L10n.format("%@: No answer", person.name))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.muted)
                            .padding(.vertical, 2)
                    }
                }
            }
            .foregroundStyle(VerbaColor.text)
        }
    }

    private func candidates(_ call: VerbaActiveCall) -> [VerbaPerson] {
        let needle = query.trimmingCharacters(in: .whitespaces).lowercased()
        return store.coworkers.filter {
            !call.participantIDs.contains($0.id) && call.ringing[$0.id] != .ringing && (needle.isEmpty || $0.name.lowercased().contains(needle))
        }
    }

    private func personLine(name: String, isMuted: Bool) -> some View {
        HStack(spacing: 6) {
            Text(verbatim: name).font(.system(size: 15, weight: .semibold))
            if isMuted {
                Image(systemName: "mic.slash")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .accessibilityLabel(L10n.text("Muted"))
            }
        }
        .frame(minHeight: 36)
    }
}

struct VerbaCallChatPanel: View {
    @State private var text = ""
    @FocusState private var isFocused: Bool
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet {
            Text("Meeting chat")
                .font(.system(size: 16, weight: .bold))
            Text("Not saved after the call.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .padding(.bottom, 6)
            ForEach(calls.active?.chat ?? []) { line in
                (Text(verbatim: author(of: line)).bold() + Text(verbatim: " " + line.text))
                    .font(.system(size: 14))
                    .padding(.vertical, 3)
            }
            TextField(L10n.text("Message everyone"), text: $text)
                .font(.system(size: 15))
                .focused($isFocused)
                .submitLabel(.send)
                .onSubmit {
                    calls.sendChat(text)
                    text = ""
                    isFocused = true
                }
                .padding(.horizontal, 12)
                .frame(height: 44)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(Color.white.opacity(0.2)))
                .padding(.top, 8)
        }
        .foregroundStyle(VerbaColor.text)
    }

    private func author(of line: VerbaCallChatLine) -> String {
        line.authorID == store.me.id ? L10n.text("You") : (store.person(line.authorID)?.name ?? "")
    }
}

struct VerbaCallSettingsPanel: View {
    let onClearDrawings: () -> Void
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet {
            sectionTitle("LAYOUT")
            option(title: "Grid view", systemImage: "square.grid.2x2", isOn: calls.active?.layout == .grid) {
                calls.setLayout(.grid)
            }
            option(title: "Focus on who is talking", systemImage: "arrow.up.left.and.arrow.down.right", isOn: calls.active?.layout == .focus) {
                calls.setLayout(.focus)
            }
            sectionTitle("DATA USE")
            ForEach(VerbaCallDataUse.allCases, id: \.self) { dataUse in
                option(title: dataUse.rawValue, systemImage: nil, isOn: calls.active?.dataUse == dataUse) {
                    calls.setDataUse(dataUse)
                }
            }
            Rectangle().fill(Color.white.opacity(0.12)).frame(height: 1).padding(.vertical, 6)
            option(title: "Blur background", systemImage: nil, isOn: calls.active?.isBackgroundBlurred == true) {
                calls.toggleBackgroundBlur()
            }
            option(title: "Clear drawings", systemImage: nil, isOn: false, action: onClearDrawings)
        }
        .foregroundStyle(VerbaColor.text)
    }

    private func sectionTitle(_ title: String) -> some View {
        Text(L10n.text(title))
            .font(.system(size: 11, weight: .bold))
            .foregroundStyle(VerbaColor.muted)
            .padding(.top, 6)
    }

    private func option(title: String, systemImage: String?, isOn: Bool, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            HStack(spacing: 10) {
                if let systemImage {
                    Image(systemName: systemImage)
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.muted)
                        .frame(width: 20)
                }
                Text(L10n.text(title))
                    .font(.system(size: 15, weight: isOn ? .bold : .regular))
                if isOn {
                    Image(systemName: "checkmark")
                        .font(.system(size: 12, weight: .bold))
                }
                Spacer()
            }
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }
}

struct VerbaCallScreen: View {
    private let calls = VerbaCallCenter.shared

    var body: some View {
        Group {
            if let incoming = calls.incoming {
                VerbaIncomingCallView(call: incoming)
            } else if calls.active != nil {
                VerbaInCallView()
            } else {
                VerbaColor.callStage.ignoresSafeArea()
            }
        }
        .preferredColorScheme(.dark)
    }
}

struct VerbaMinimisedCallBar: View {
    private let calls = VerbaCallCenter.shared

    var body: some View {
        if let call = calls.active, calls.isMinimised {
            Button {
                calls.restore()
            } label: {
                HStack(spacing: 8) {
                    Circle().fill(VerbaColor.online).frame(width: 8, height: 8)
                    Text(verbatim: "\(call.title) · \(L10n.format("%lld in the call", call.participantIDs.count + 1)) · \(L10n.text("Back to the call"))")
                        .font(.system(size: 13, weight: .semibold))
                        .lineLimit(1)
                }
                .foregroundStyle(.white)
                .padding(.horizontal, 14)
                .frame(minHeight: 36)
                .background(Color.black.opacity(0.85), in: Capsule())
                .shadow(color: .black.opacity(0.25), radius: 6, y: 2)
            }
            .buttonStyle(.plain)
            .padding(.horizontal, 16)
            .accessibilityIdentifier("verba.call.restore")
        }
    }
}

import LiveKit
import SwiftUI
import UIKit

struct VerbaInCallView: View {
    private enum Panel: String, Identifiable {
        case people
        case chat
        case settings
        case record

        var id: String { rawValue }
    }

    @State private var panel: Panel?
    @State private var note: String?
    @State private var confirmsEndLink = false
    @State private var pinnedTileID: String?
    @State private var removing: VerbaCallTile?
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        if let call = calls.active {
            VStack(spacing: 0) {
                header(call)
                if let starter = call.recordingBy {
                    recordingBanner(starter)
                }
                if let reason = call.lostReason {
                    lostConnection(reason, isRejoining: call.isRejoining)
                } else {
                    ForEach(call.guestsWaiting, id: \.ulid) { guest in
                        guestBanner(guest)
                    }
                    stage(call)
                        .padding(12)
                }
                if let note {
                    Text(L10n.text(note))
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.callPositive)
                        .multilineTextAlignment(.center)
                        .padding(.horizontal, 16)
                        .padding(.bottom, 8)
                        .transition(.opacity)
                }
                if let problem = calls.cameraProblem {
                    cameraProblem(problem)
                }
                if !call.isLost {
                    controls(call)
                }
            }
            .background(VerbaColor.callStage.ignoresSafeArea())
            .environment(\.colorScheme, .dark)
            .onChange(of: call.isLost) { _, isLost in
                if isLost {
                    panel = nil
                }
            }
            .onChange(of: call.isMeHost) { _, isHost in
                if !isHost {
                    removing = nil
                }
            }
            .confirmationDialog(removing.map { L10n.format("Remove %@ from the meeting?", $0.name) } ?? "", isPresented: Binding(get: { removing != nil }, set: { if !$0 { removing = nil } }), titleVisibility: .visible, presenting: removing) { tile in
                Button(L10n.text("Remove"), role: .destructive) {
                    runHostAction(.remove, on: tile)
                }
                Button(L10n.text("Cancel"), role: .cancel) {}
            }
            .verbaSheet(item: $panel, isDark: true) { panel in
                switch panel {
                case .people: VerbaCallPeoplePanel()
                case .chat: VerbaCallChatPanel()
                case .settings: VerbaCallSettingsPanel()
                case .record: VerbaCallRecordPanel { self.panel = nil }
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
            }
            HStack(spacing: 8) {
                statusLine(call)
                Spacer(minLength: 4)
                if call.ulid != nil, !call.isLost {
                    pill(title: "Copy meeting link", systemImage: "link") {
                        Task {
                            if let link = await calls.shareLink() {
                                UIPasteboard.general.string = link
                                showNote("Link copied.")
                            } else {
                                showNote("Couldn't make a link. Try again.")
                            }
                        }
                    }
                }
                if call.meetingURL != nil, call.mayLock, !call.isLost {
                    pill(title: call.isLocked ? "Unlock" : "Lock", systemImage: call.isLocked ? "lock.fill" : "lock.open") {
                        Task {
                            switch await calls.toggleLock() {
                            case .some(true): showNote("Meeting locked. Guests who were waiting are turned away and nobody new can ask to join. Colleagues can still join.", seconds: 7)
                            case .some(false): showNote("Meeting unlocked.")
                            case .none: showNote("Couldn't update the call")
                            }
                        }
                    }
                }
            }
            HStack(spacing: 8) {
                pill(title: "Minimise", systemImage: "arrow.down.right.and.arrow.up.left") {
                    calls.minimise()
                }
                .accessibilityIdentifier("verba.call.minimise")
                if call.canEndLink, !call.isLost {
                    pill(title: "End meeting link", systemImage: "link.badge.plus") {
                        confirmsEndLink = true
                    }
                    .accessibilityIdentifier("verba.call.endLink")
                }
            }
            .confirmationDialog(L10n.text("End this meeting link for good?"), isPresented: $confirmsEndLink, titleVisibility: .visible) {
                Button(L10n.text("End meeting link"), role: .destructive) {
                    Task {
                        if let problem = await calls.endMeetingLink() {
                            showNote(problem)
                        }
                    }
                }
                Button(L10n.text("Cancel"), role: .cancel) {}
            } message: {
                Text("The call ends for everyone and the link only shows that the meeting has ended.")
            }
        }
        .padding(.horizontal, 14)
        .padding(.vertical, 10)
        .overlay(alignment: .bottom) {
            Rectangle().fill(Color.white.opacity(0.08)).frame(height: 1)
        }
    }

    @ViewBuilder
    private func statusLine(_ call: VerbaActiveCall) -> some View {
        if call.isLost {
            statusText("Connection lost", colour: VerbaColor.callRecording)
        } else if call.isReconnecting {
            statusText("Reconnecting…", colour: VerbaColor.callRecording)
        } else if call.phase == .connecting {
            statusText("Connecting…", colour: .white.opacity(0.7))
        } else if call.phase == .ringing {
            statusText("Ringing…", colour: .white.opacity(0.7))
        } else {
            if let connectedAt = call.connectedAt {
                Text(connectedAt, style: .timer)
                    .font(.system(size: 13).monospacedDigit())
                    .foregroundStyle(VerbaColor.callPositive)
            }
        }
    }

    private func statusText(_ text: String, colour: Color) -> some View {
        Text(L10n.text(text))
            .font(.system(size: 13))
            .foregroundStyle(colour)
    }

    private func recordingBanner(_ starter: String) -> some View {
        HStack(alignment: .top, spacing: 8) {
            Circle().fill(.white).frame(width: 8, height: 8).padding(.top, 5)
                .accessibilityHidden(true)
            Text(L10n.format("Recording, started by %@. Everyone in the call gets the transcript and a summary.", starter))
                .font(.system(size: 13, weight: .semibold))
                .fixedSize(horizontal: false, vertical: true)
            Spacer(minLength: 0)
        }
        .foregroundStyle(.white)
        .padding(.horizontal, 14)
        .padding(.vertical, 8)
        .background(VerbaColor.badge)
        .accessibilityIdentifier("verba.call.recordingBanner")
    }

    private func lostConnection(_ reason: String, isRejoining: Bool) -> some View {
        VStack(spacing: 16) {
            Spacer()
            Image(systemName: "wifi.slash")
                .font(.system(size: 34))
                .foregroundStyle(.white.opacity(0.7))
                .accessibilityHidden(true)
            Text(L10n.text(reason))
                .font(.system(size: 16, weight: .semibold))
                .foregroundStyle(.white)
                .multilineTextAlignment(.center)
                .fixedSize(horizontal: false, vertical: true)
                .accessibilityIdentifier("verba.call.lostReason")
            if isRejoining {
                ProgressView().tint(.white)
            }
            Spacer()
            HStack(spacing: 10) {
                Button {
                    calls.hangUp()
                } label: {
                    Label(L10n.text("Leave (chat)"), systemImage: "phone.down.fill")
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(.white)
                        .frame(maxWidth: .infinity, minHeight: 50)
                        .background(VerbaColor.badge, in: RoundedRectangle(cornerRadius: 10))
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("verba.call.leaveDropped")
                Button {
                    calls.rejoinDropped()
                } label: {
                    Label(L10n.text("Rejoin"), systemImage: "phone.fill")
                        .font(.system(size: 15, weight: .bold))
                        .foregroundStyle(.white)
                        .frame(maxWidth: .infinity, minHeight: 50)
                        .background(VerbaColor.primary.opacity(isRejoining ? 0.5 : 1), in: RoundedRectangle(cornerRadius: 10))
                }
                .buttonStyle(.plain)
                .disabled(isRejoining)
                .accessibilityIdentifier("verba.call.rejoinDropped")
            }
        }
        .frame(maxWidth: .infinity, maxHeight: .infinity)
        .padding(20)
    }

    private func guestBanner(_ guest: VerbaAPICallGuest) -> some View {
        HStack(spacing: 8) {
            (Text(verbatim: guest.name ?? "").bold() + Text(verbatim: " ") + Text("(guest) wants to join"))
                .font(.system(size: 14))
                .foregroundStyle(.white)
            Spacer()
            smallButton(title: "Admit", colour: VerbaColor.primary) {
                calls.admitGuest(guest)
                showNote("Guest admitted.")
            }
            smallButton(title: "Deny", colour: VerbaColor.callControl) {
                calls.denyGuest(guest)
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
        let others = call.others
        if others.isEmpty {
            VStack(spacing: 10) {
                VerbaCallTileView(tile: call.me, fallbackName: store.me.name, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: false, isHost: call.isMeHost, isHostMuted: call.isMicBlockedByHost)
                    .frame(maxHeight: .infinity)
                Text(waitingLine(call))
                    .font(.system(size: 14))
                    .foregroundStyle(.white.opacity(0.7))
            }
        } else if let presenter = call.presenter, let screen = presenter.screen {
            VStack(spacing: 10) {
                VerbaScreenShareView(screen: screen, presenterName: presenter.name, marks: calls.marks)
                    .frame(maxHeight: .infinity)
                    .overlay(alignment: .bottomTrailing) {
                        drawingButtons(presenterName: presenter.name)
                    }
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 10) {
                        ForEach(others) { tile in
                            VerbaCallTileView(tile: tile, label: tile.name, isMuted: tile.isMuted, isSpeaking: tile.isSpeaking, avatarSize: 40, isHost: call.isHost(tile), isHostMuted: call.isMicBlocked(tile))
                                .frame(width: 120, height: 96)
                                .modifier(VerbaHostPersonMenu(tile: tile, call: call, choose: { chooseHostAction($0, on: $1) }))
                        }
                        VerbaCallTileView(tile: call.me, fallbackName: store.me.name, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: call.me?.isSpeaking ?? false, avatarSize: 40, isHost: call.isMeHost, isHostMuted: call.isMicBlockedByHost)
                            .frame(width: 120, height: 96)
                    }
                }
                .frame(height: 96)
            }
        } else if call.layout == .focus, let speaker = others.first(where: { $0.id == pinnedTileID }) ?? others.first(where: \.isSpeaking) ?? others.first {
            VStack(spacing: 10) {
                VerbaCallTileView(tile: speaker, label: speaker.name, isMuted: speaker.isMuted, isSpeaking: speaker.isSpeaking, avatarSize: 92, isHost: call.isHost(speaker), isHostMuted: call.isMicBlocked(speaker))
                    .frame(maxHeight: .infinity)
                    .modifier(VerbaHostPersonMenu(tile: speaker, call: call, choose: { chooseHostAction($0, on: $1) }))
                    .overlay(alignment: .topTrailing) {
                        if speaker.id == pinnedTileID {
                            Button {
                                pinnedTileID = nil
                            } label: {
                                Image(systemName: "pin.fill")
                                    .font(.system(size: 14, weight: .semibold))
                                    .foregroundStyle(.white)
                                    .frame(width: 44, height: 44)
                                    .background(.black.opacity(0.45), in: Circle())
                            }
                            .buttonStyle(.plain)
                            .padding(8)
                            .accessibilityLabel(Text(L10n.format("Unpin %@", speaker.name)))
                            .accessibilityIdentifier("verba.call.unpin")
                        }
                    }
                LazyVGrid(columns: [GridItem(.flexible(), spacing: 10), GridItem(.flexible(), spacing: 10)], spacing: 10) {
                    ForEach(others.filter { $0.id != speaker.id }) { tile in
                        Button {
                            pinnedTileID = tile.id
                        } label: {
                            VerbaCallTileView(tile: tile, label: tile.name, isMuted: tile.isMuted, isSpeaking: tile.isSpeaking, isHost: call.isHost(tile), isHostMuted: call.isMicBlocked(tile))
                                .frame(height: 124)
                        }
                        .buttonStyle(.plain)
                        .accessibilityLabel(Text(L10n.format("Pin %@", tile.name)))
                        .modifier(VerbaHostPersonMenu(tile: tile, call: call, choose: { chooseHostAction($0, on: $1) }))
                    }
                    VerbaCallTileView(tile: call.me, fallbackName: store.me.name, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: call.me?.isSpeaking ?? false, isHost: call.isMeHost, isHostMuted: call.isMicBlockedByHost)
                        .frame(height: 124)
                }
            }
        } else {
            ScrollView {
                LazyVGrid(columns: [GridItem(.flexible(), spacing: 10), GridItem(.flexible(), spacing: 10)], spacing: 10) {
                    ForEach(others) { tile in
                        VerbaCallTileView(tile: tile, label: tile.name, isMuted: tile.isMuted, isSpeaking: tile.isSpeaking, isHost: call.isHost(tile), isHostMuted: call.isMicBlocked(tile))
                            .frame(height: 160)
                            .modifier(VerbaHostPersonMenu(tile: tile, call: call, choose: { chooseHostAction($0, on: $1) }))
                    }
                    VerbaCallTileView(tile: call.me, fallbackName: store.me.name, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: call.me?.isSpeaking ?? false, isHost: call.isMeHost, isHostMuted: call.isMicBlockedByHost)
                        .frame(height: 160)
                }
            }
            .frame(maxHeight: .infinity, alignment: .top)
        }
    }

    @ViewBuilder
    private func drawingButtons(presenterName: String) -> some View {
        if calls.marks.isDrawingOff {
            Label(L10n.format("%@ switched drawing off", presenterName), systemImage: "pencil.slash")
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 8)
                .padding(.vertical, 5)
                .background(VerbaColor.callControl, in: RoundedRectangle(cornerRadius: 6))
                .padding(8)
        } else {
            HStack(spacing: 8) {
                if calls.marks.isDrawing {
                    drawingButton(systemImage: "eraser", background: VerbaColor.callControl) {
                        calls.marks.clearMine()
                    }
                    .accessibilityLabel(Text(L10n.text("Clear my drawings")))
                    .accessibilityIdentifier("verba.call.clearDrawings")
                }
                drawingButton(systemImage: "pencil", background: calls.marks.isDrawing ? VerbaColor.accent : VerbaColor.callControl) {
                    calls.marks.hasPencil.toggle()
                }
                .accessibilityLabel(Text(L10n.text("Draw and point")))
                .accessibilityAddTraits(calls.marks.isDrawing ? .isSelected : [])
                .accessibilityIdentifier("verba.call.draw")
            }
            .padding(8)
        }
    }

    private func drawingButton(systemImage: String, background: Color, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Image(systemName: systemImage)
                .font(.system(size: 16, weight: .semibold))
                .foregroundStyle(.white)
                .frame(width: 44, height: 44)
                .background(background, in: RoundedRectangle(cornerRadius: 8))
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func chooseHostAction(_ request: VerbaHostRequest, on tile: VerbaCallTile) {
        if request == .remove {
            removing = tile
        } else {
            runHostAction(request, on: tile)
        }
    }

    private func runHostAction(_ request: VerbaHostRequest, on tile: VerbaCallTile) {
        Task {
            if let problem = await calls.host(request, identity: tile.id) {
                showNote(problem)
            }
        }
    }

    private func waitingLine(_ call: VerbaActiveCall) -> String {
        if call.phase == .connecting {
            return L10n.text("Connecting…")
        }
        if call.isWaitingForReturn {
            return L10n.format("Waiting for %@ to come back…", call.title)
        }
        let ringing = call.ringing.filter { $0.value == .ringing }.keys.compactMap { call.ringingNames[$0] }.sorted()
        if !ringing.isEmpty {
            return L10n.format("Ringing: %@", ringing.joined(separator: ", "))
        }
        if call.phase == .ringing {
            return L10n.format("Ringing: %@", call.title)
        }
        return call.ringing.isEmpty ? L10n.text("Waiting for others to join") : L10n.text("No answer")
    }

    private func controls(_ call: VerbaActiveCall) -> some View {
        LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 8), count: 4), spacing: 8) {
            if call.isMicBlockedByHost {
                hostMutedControl()
                    .accessibilityIdentifier("verba.call.mute")
            } else {
                control(title: call.isMuted ? "Unmute" : "Mute", systemImage: call.isMuted ? "mic.slash" : "mic", tint: call.isMuted ? VerbaColor.callRecording : .white, background: call.isMuted ? VerbaColor.badge.opacity(0.18) : VerbaColor.callControl) {
                    calls.toggleMute()
                }
                .accessibilityIdentifier("verba.call.mute")
            }
            control(title: "Camera", systemImage: call.isCameraOn ? "video" : "video.slash", tint: call.isCameraOn ? .white : VerbaColor.callRecording, background: call.isCameraOn ? VerbaColor.callControl : VerbaColor.badge.opacity(0.18)) {
                calls.toggleCamera()
            }
            .disabled(call.dataMode == .audio)
            .opacity(call.dataMode == .audio ? 0.5 : 1)
            if call.isCameraOn {
                control(title: "Switch camera", systemImage: "arrow.triangle.2.circlepath.camera", tint: .white, background: VerbaColor.callControl) {
                    calls.switchCamera()
                }
            }
            control(title: "Speaker", systemImage: call.isSpeakerOn ? "speaker.wave.2.fill" : "speaker", tint: .white, background: call.isSpeakerOn ? VerbaColor.primary.opacity(0.4) : VerbaColor.callControl) {
                calls.toggleSpeaker()
            }
            if call.canRecord {
                control(title: call.isRecording ? "Stop recording" : "Record", systemImage: "record.circle", tint: call.isRecording ? Color(hex: 0xC9B8FF) : .white, background: call.isRecording ? VerbaColor.accent.opacity(0.28) : VerbaColor.callControl) {
                    if call.isRecording {
                        calls.stopRecording()
                    } else {
                        panel = .record
                    }
                }
            }
            control(title: "People", systemImage: "person.badge.plus", tint: .white, background: VerbaColor.callControl) {
                panel = .people
            }
            if !call.isDirect {
                control(title: call.chat.isEmpty ? L10n.text("Chat") : L10n.format("Chat (%lld)", call.chat.count), systemImage: "bubble.left", tint: .white, background: VerbaColor.callControl) {
                    panel = .chat
                }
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

    private func hostMutedControl() -> some View {
        Button {
            calls.toggleMute()
        } label: {
            VStack(spacing: 5) {
                VerbaHostMutedMicImage(size: 17, halo: VerbaColor.callStage)
                Text(L10n.text("Unmute"))
                    .font(.system(size: 11, weight: .semibold))
                    .lineLimit(1)
                    .minimumScaleFactor(0.75)
            }
            .foregroundStyle(VerbaColor.callHostMuted)
            .frame(maxWidth: .infinity, minHeight: 56)
            .background(VerbaColor.callHostMuted.opacity(0.14), in: RoundedRectangle(cornerRadius: 8))
            .opacity(0.6)
            .contentShape(RoundedRectangle(cornerRadius: 8))
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(L10n.text("Unmute")))
        .accessibilityValue(Text(L10n.text("The host muted you.")))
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

    private func cameraProblem(_ text: String) -> some View {
        HStack(alignment: .top, spacing: 8) {
            Text(L10n.text(text))
                .font(.system(size: 13, weight: .semibold))
                .fixedSize(horizontal: false, vertical: true)
            Spacer(minLength: 0)
            Button {
                calls.cameraProblem = nil
            } label: {
                Image(systemName: "xmark")
                    .font(.system(size: 12, weight: .bold))
                    .frame(width: 44, height: 32)
                    .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel(Text(L10n.text("Close")))
        }
        .foregroundStyle(VerbaColor.callRecording)
        .padding(.horizontal, 16)
        .padding(.bottom, 8)
    }

    private func showNote(_ text: String, seconds: Double = 2.5) {
        withAnimation { note = text }
        Task {
            try? await Task.sleep(for: .seconds(seconds))
            if note == text {
                withAnimation { note = nil }
            }
        }
    }
}

struct VerbaScreenShareView: View {
    let screen: VideoTrack
    let presenterName: String
    let marks: VerbaCallMarks

    var body: some View {
        ZStack {
            RoundedRectangle(cornerRadius: 10).fill(Color.black)
            SwiftUIVideoView(screen, layoutMode: .fit, mirrorMode: .off)
                .clipShape(RoundedRectangle(cornerRadius: 10))
            VerbaCallMarksCanvas(marks: marks, screen: screen)
        }
        .overlay(alignment: .topLeading) {
            Label(L10n.format("%@ is sharing their screen", presenterName), systemImage: "rectangle.on.rectangle")
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 8)
                .padding(.vertical, 5)
                .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 6))
                .padding(8)
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(L10n.format("%@ is sharing their screen", presenterName))
    }
}

struct VerbaCallTileView: View {
    let tile: VerbaCallTile?
    var fallbackName = ""
    let label: String
    let isMuted: Bool
    let isSpeaking: Bool
    var avatarSize: CGFloat = 54
    var isHost = false
    var isHostMuted = false

    var body: some View {
        ZStack {
            RoundedRectangle(cornerRadius: 10).fill(VerbaColor.callTile)
            if let video = tile?.video {
                SwiftUIVideoView(video, layoutMode: .fill, mirrorMode: tile?.isLocal == true ? .mirror : .auto)
                    .clipShape(RoundedRectangle(cornerRadius: 10))
            } else {
                Text(verbatim: initials)
                    .font(.system(size: avatarSize * 0.36, weight: .bold))
                    .foregroundStyle(.white)
                    .frame(width: avatarSize, height: avatarSize)
                    .background(VerbaColor.avatarColour(for: tile?.personID ?? VerbaStore.meID), in: Circle())
            }
        }
        .overlay(alignment: .bottomLeading) {
            HStack(spacing: 5) {
                Text(verbatim: label)
                    .lineLimit(1)
                if isHost {
                    Text(L10n.text("Host"))
                        .font(.system(size: 10, weight: .bold))
                        .textCase(.uppercase)
                        .padding(.horizontal, 4)
                        .padding(.vertical, 1)
                        .background(Color.white.opacity(0.2), in: RoundedRectangle(cornerRadius: 3))
                }
            }
            .font(.system(size: 12, weight: .semibold))
            .foregroundStyle(.white)
            .padding(.horizontal, 7)
            .padding(.vertical, 4)
            .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 5))
            .padding(8)
        }
        .overlay(alignment: .bottomTrailing) {
            if isHostMuted {
                VerbaHostMutedMicImage(size: 10, halo: VerbaColor.callHostMuted)
                    .foregroundStyle(VerbaColor.callHostMutedInk)
                    .frame(width: 22, height: 22)
                    .background(VerbaColor.callHostMuted, in: RoundedRectangle(cornerRadius: 5))
                    .padding(8)
            } else if isMuted {
                Image(systemName: "mic.slash.fill")
                    .font(.system(size: 11))
                    .foregroundStyle(.white)
                    .frame(width: 22, height: 22)
                    .background(VerbaColor.callSelfMuted, in: RoundedRectangle(cornerRadius: 5))
                    .padding(8)
            }
        }
        .overlay {
            if isSpeaking {
                RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.callPositive, lineWidth: 2)
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(accessibilityText)
    }

    private var accessibilityText: String {
        let named = isHost ? "\(label), \(L10n.text("Host"))" : label
        if isHostMuted {
            return "\(named), \(L10n.text("Muted by the host"))"
        }
        return isMuted ? L10n.format("%@, muted", named) : named
    }

    private var initials: String {
        let name = tile.map { $0.isLocal ? fallbackName : $0.name } ?? fallbackName
        return VerbaPerson(id: 0, name: name, handle: "", isOnline: false).initials
    }
}

struct VerbaCallPeoplePanel: View {
    @State private var query = ""
    @State private var removing: VerbaCallTile?
    @State private var isWorking = false
    @State private var problem: String?
    private let store = VerbaStore.shared
    private let calls = VerbaCallCenter.shared

    var body: some View {
        if let call = calls.active {
            VerbaSheet {
                HStack(spacing: 8) {
                    Text(L10n.format("People in the call · %lld", call.peopleCount))
                        .font(.system(size: 16, weight: .bold))
                    Spacer(minLength: 4)
                    if call.isMeHost, !call.others.isEmpty {
                        muteEveryoneButton(call)
                    }
                }
                .padding(.bottom, 6)
                if let problem {
                    Text(L10n.text(problem))
                        .font(.system(size: 13, weight: .semibold))
                        .foregroundStyle(VerbaColor.callRecording)
                        .fixedSize(horizontal: false, vertical: true)
                        .accessibilityIdentifier("verba.call.hostProblem")
                }
                HStack(spacing: 8) {
                    personLine(name: L10n.text("You"), isMuted: call.isMuted, isHostMuted: call.isMicBlockedByHost)
                    if call.isMeHost {
                        badge("Host")
                    }
                }
                ForEach(call.others) { tile in
                    HStack(spacing: 8) {
                        personLine(name: tile.name, isMuted: tile.isMuted, isHostMuted: call.isMicBlocked(tile))
                        if tile.id.hasPrefix("guest-") {
                            badge("Guest")
                        }
                        if call.isHost(tile) {
                            badge("Host")
                        }
                        Spacer()
                        if call.isMeHost {
                            hostActions(for: tile, in: call)
                        }
                    }
                    .contentShape(Rectangle())
                    .modifier(VerbaHostPersonMenu(tile: tile, call: call, choose: { choose($0, on: $1) }))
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
                    if let name = call.ringingNames[id], let state = call.ringing[id] {
                        Text(state == .ringing ? L10n.format("%@: Ringing…", name) : L10n.format("%@: No answer", name))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.muted)
                            .padding(.vertical, 2)
                    }
                }
            }
            .foregroundStyle(VerbaColor.text)
            .confirmationDialog(removing.map { L10n.format("Remove %@ from the meeting?", $0.name) } ?? "", isPresented: Binding(get: { removing != nil }, set: { if !$0 { removing = nil } }), titleVisibility: .visible, presenting: removing) { tile in
                Button(L10n.text("Remove"), role: .destructive) {
                    perform(.remove, on: tile.id)
                }
                Button(L10n.text("Cancel"), role: .cancel) {}
            }
            .onChange(of: call.isMeHost) { _, isHost in
                if !isHost {
                    removing = nil
                }
            }
        }
    }

    private func muteEveryoneButton(_ call: VerbaActiveCall) -> some View {
        let isEveryoneMuted = call.isEveryoneElseMicBlocked
        return Button {
            muteEveryone(!isEveryoneMuted)
        } label: {
            Label(L10n.text(isEveryoneMuted ? "Let everyone speak" : "Mute all"), systemImage: isEveryoneMuted ? "mic" : "mic.slash")
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(.white)
                .lineLimit(1)
                .padding(.horizontal, 10)
                .frame(minHeight: 32)
                .background(VerbaColor.callControl, in: RoundedRectangle(cornerRadius: 6))
                .frame(minHeight: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .disabled(isWorking)
        .opacity(isWorking ? 0.5 : 1)
        .accessibilityIdentifier("verba.call.muteAll")
    }

    private func muteEveryone(_ isMuted: Bool) {
        guard !isWorking else { return }
        isWorking = true
        problem = nil
        Task {
            problem = await calls.hostMuteEveryone(isMuted)
            isWorking = false
        }
    }

    private func choose(_ request: VerbaHostRequest, on tile: VerbaCallTile) {
        if request == .remove {
            removing = tile
        } else {
            perform(request, on: tile.id)
        }
    }

    private func hostActions(for tile: VerbaCallTile, in call: VerbaActiveCall) -> some View {
        Menu {
            VerbaHostMenuItems(tile: tile, call: call) { choose($0, on: tile) }
        } label: {
            Image(systemName: "ellipsis")
                .font(.system(size: 15, weight: .semibold))
                .foregroundStyle(VerbaColor.text)
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .disabled(isWorking)
        .opacity(isWorking ? 0.5 : 1)
        .accessibilityLabel(Text(L10n.format("More for %@", tile.name)))
        .accessibilityIdentifier("verba.call.hostActions")
    }

    private func perform(_ request: VerbaHostRequest, on identity: String) {
        guard !isWorking else { return }
        isWorking = true
        problem = nil
        Task {
            problem = await calls.host(request, identity: identity)
            isWorking = false
        }
    }

    private func badge(_ title: String) -> some View {
        Text(L10n.text(title))
            .font(.system(size: 10, weight: .bold))
            .textCase(.uppercase)
            .padding(.horizontal, 5)
            .padding(.vertical, 2)
            .background(Color.white.opacity(0.2), in: RoundedRectangle(cornerRadius: 4))
    }

    private func candidates(_ call: VerbaActiveCall) -> [VerbaPerson] {
        let needle = query.trimmingCharacters(in: .whitespaces).lowercased()
        let inCall = Set(call.others.compactMap(\.personID) + call.presentIDs)
        return store.coworkers.filter {
            !inCall.contains($0.id) && call.ringing[$0.id] != .ringing && (needle.isEmpty || $0.name.lowercased().contains(needle))
        }
    }

    private func personLine(name: String, isMuted: Bool, isHostMuted: Bool) -> some View {
        HStack(spacing: 6) {
            Text(verbatim: name).font(.system(size: 15, weight: .semibold))
            if isHostMuted {
                VerbaHostMutedMicImage(size: 12, halo: VerbaColor.callSheet)
                    .foregroundStyle(VerbaColor.callHostMuted)
                    .accessibilityElement(children: .ignore)
                    .accessibilityLabel(L10n.text("Muted by the host"))
            } else if isMuted {
                Image(systemName: "mic.slash.fill")
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.callSelfMuted)
                    .accessibilityLabel(L10n.text("Muted"))
            }
        }
        .frame(minHeight: 36)
    }
}

struct VerbaHostMenuItems: View {
    let tile: VerbaCallTile
    let call: VerbaActiveCall
    let choose: @MainActor (VerbaHostRequest) -> Void

    var body: some View {
        if call.isMicBlocked(tile) {
            Button {
                choose(.letSpeak)
            } label: {
                Label(L10n.text("Let speak"), systemImage: "mic")
            }
        } else {
            Button {
                choose(.mute)
            } label: {
                Label(L10n.text("Mute"), systemImage: "mic.slash")
            }
        }
        if tile.screen != nil {
            Button {
                choose(.stopScreenShare)
            } label: {
                Label(L10n.text("Stop screen share"), systemImage: "rectangle.on.rectangle.slash")
            }
        } else if call.screenShareBlocked.contains(tile.id) {
            Button {
                choose(.allowScreenShare)
            } label: {
                Label(L10n.text("Allow screen share"), systemImage: "rectangle.on.rectangle")
            }
        }
        if Int(tile.id) != nil {
            Button {
                choose(.makeHost)
            } label: {
                Label(L10n.text("Make host"), systemImage: "person.crop.circle.badge.checkmark")
            }
        }
        Button(role: .destructive) {
            choose(.remove)
        } label: {
            Label(L10n.text("Remove from meeting"), systemImage: "person.badge.minus")
        }
    }
}

struct VerbaHostPersonMenu: ViewModifier {
    let tile: VerbaCallTile
    let call: VerbaActiveCall
    let choose: @MainActor (VerbaHostRequest, VerbaCallTile) -> Void

    @ViewBuilder
    func body(content: Content) -> some View {
        if call.isMeHost, !tile.isLocal {
            content.contextMenu {
                VerbaHostMenuItems(tile: tile, call: call) { choose($0, tile) }
            }
        } else {
            content
        }
    }
}

struct VerbaHostMutedMicImage: View {
    let size: CGFloat
    let halo: Color

    var body: some View {
        Image(systemName: "mic.fill")
            .font(.system(size: size, weight: .semibold))
            .overlay(alignment: .bottomTrailing) {
                Image(systemName: "lock.fill")
                    .font(.system(size: size * 0.6, weight: .bold))
                    .padding(1)
                    .background(halo, in: RoundedRectangle(cornerRadius: size * 0.15))
                    .offset(x: size * 0.45, y: size * 0.2)
            }
            .padding(.trailing, size * 0.4)
    }
}

struct VerbaCallChatPanel: View {
    @State private var text = ""
    @FocusState private var isFocused: Bool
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
                (Text(verbatim: line.isMine ? L10n.text("You") : line.authorName).bold() + Text(verbatim: " " + line.text))
                    .font(.system(size: 14))
                    .padding(.vertical, 3)
            }
            if let error = calls.active?.chatError {
                Text(verbatim: error)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.badge)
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
}

struct VerbaCallSettingsPanel: View {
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
            ForEach(VerbaCallDataMode.allCases, id: \.self) { mode in
                option(title: mode.title, systemImage: nil, isOn: calls.active?.dataMode == mode) {
                    calls.setDataMode(mode)
                }
            }
            if let mode = calls.active?.dataMode {
                Text(L10n.text(mode.hint))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .fixedSize(horizontal: false, vertical: true)
            }
            sectionTitle("Microphone")
            ForEach(VerbaMicrophoneCleaning.Part.allCases, id: \.self) { part in
                cleaningSwitch(part)
            }
            sectionTitle("BACKGROUND")
            VerbaCallBackgroundPicker()
        }
        .foregroundStyle(VerbaColor.text)
    }

    private func cleaningSwitch(_ part: VerbaMicrophoneCleaning.Part) -> some View {
        let cleaning = calls.active?.microphoneCleaning ?? VerbaMicrophoneCleaning.remembered
        return Toggle(isOn: Binding(
            get: { cleaning[part] },
            set: { isOn in
                var changed = cleaning
                changed[part] = isOn
                calls.setMicrophoneCleaning(changed)
            }
        )) {
            Text(L10n.text(part.title))
                .font(.system(size: 15))
        }
        .tint(VerbaColor.accent)
        .frame(minHeight: 44)
    }

    private func sectionTitle(_ title: String) -> some View {
        Text(L10n.text(title))
            .font(.system(size: 11, weight: .bold))
            .textCase(.uppercase)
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

struct VerbaCallRecordPanel: View {
    let onClose: () -> Void
    @State private var keepAudioMonths = 0
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet(title: "Record") {
            Text("Everyone in the call sees that it is being recorded. The transcript and summary go to the people in the call.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .fixedSize(horizontal: false, vertical: true)
            ForEach([0, 1, 3, 6, 12], id: \.self) { months in
                Button {
                    keepAudioMonths = months
                } label: {
                    HStack(spacing: 10) {
                        Text(verbatim: Self.title(months))
                            .font(.system(size: 15, weight: keepAudioMonths == months ? .bold : .regular))
                            .multilineTextAlignment(.leading)
                        Spacer()
                        if keepAudioMonths == months {
                            Image(systemName: "checkmark").font(.system(size: 12, weight: .bold))
                        }
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(keepAudioMonths == months ? .isSelected : [])
            }
            Button {
                calls.startRecording(keepAudioMonths: keepAudioMonths)
                onClose()
            } label: {
                Label(L10n.text("Start recording"), systemImage: "record.circle")
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(.white)
                    .frame(maxWidth: .infinity, minHeight: 46)
                    .background(VerbaColor.badge, in: RoundedRectangle(cornerRadius: 8))
            }
            .buttonStyle(.plain)
            .padding(.top, 8)
        }
        .foregroundStyle(VerbaColor.text)
    }

    static func title(_ months: Int) -> String {
        switch months {
        case 0: L10n.text("Delete the audio once the summary is written")
        case 1: L10n.text("Keep the audio for 1 month")
        case 3: L10n.text("Keep the audio for 3 months")
        case 6: L10n.text("Keep the audio for 6 months")
        default: L10n.text("Keep the audio for 12 months")
        }
    }
}

struct VerbaCallLiveBanner: View {
    let call: VerbaAPICall
    private let calls = VerbaCallCenter.shared

    var body: some View {
        HStack(spacing: 8) {
            Image(systemName: "phone")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.accent)
            Text(L10n.format(call.kind == "screen" ? "%@ is sharing their screen" : "%@ started a call", calls.starterName(of: call)))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.text)
                .lineLimit(1)
            Spacer()
            Button {
                calls.join(call)
            } label: {
                Text("Join")
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(.white)
                    .padding(.horizontal, 14)
                    .frame(minHeight: 32)
                    .background(VerbaColor.primary, in: RoundedRectangle(cornerRadius: 6))
                    .frame(minHeight: 44)
            }
            .buttonStyle(.plain)
            .disabled(calls.active != nil)
        }
        .padding(.horizontal, 14)
        .background(VerbaColor.accent.opacity(0.1))
    }
}

struct VerbaCallScreen: View {
    @Environment(ToastCenter.self) private var toasts
    private let calls = VerbaCallCenter.shared

    var body: some View {
        Group {
            if let check = calls.cameraCheck {
                VerbaCameraCheckView(check: check)
                    .id(check.id)
            } else if let incoming = calls.incoming {
                VerbaIncomingCallView(call: incoming)
            } else if calls.active != nil {
                VerbaInCallView()
            } else {
                VerbaColor.callStage.ignoresSafeArea()
            }
        }
        .overlay(alignment: .top) {
            VStack(spacing: 8) {
                if let toast = toasts.current {
                    ToastView(message: toast, onAction: toasts.performAction, onDismiss: toasts.dismiss)
                        .padding(.horizontal, 16)
                }
                VerbaCallCards()
            }
            .padding(.top, 8)
        }
        .preferredColorScheme(.dark)
        .onAppear { UIApplication.shared.isIdleTimerDisabled = true }
        .onDisappear { UIApplication.shared.isIdleTimerDisabled = false }
    }
}

struct VerbaMinimisedCallBar: View {
    private let calls = VerbaCallCenter.shared

    private func state(of call: VerbaActiveCall) -> String {
        if call.isLost { return L10n.text("Connection lost") }
        if call.isReconnecting { return L10n.text("Reconnecting…") }
        return L10n.format("%lld in the call", call.peopleCount)
    }

    var body: some View {
        if let call = calls.active, calls.isMinimised {
            Button {
                calls.restore()
            } label: {
                HStack(spacing: 8) {
                    Circle().fill(call.isLost || call.isReconnecting ? VerbaColor.badge : VerbaColor.online).frame(width: 8, height: 8)
                    Text(verbatim: "\(call.title) · \(state(of: call)) · \(L10n.text("Back to the call"))")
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

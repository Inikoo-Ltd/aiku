import LiveKit
import SwiftUI
import UIKit

struct VerbaInCallView: View {
    private enum Panel: String, Identifiable {
        case people
        case chat
        case settings
        case record
        case audio
        case connection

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
                if let starter = call.shownRecordingBy {
                    recordingBanner(starter)
                }
                if let reason = call.lostReason {
                    lostConnection(reason, isRejoining: call.isRejoining)
                } else {
                    ForEach(call.guestsWaiting, id: \.ulid) { guest in
                        guestBanner(guest)
                    }
                    if VerbaCallLayout.canChoose(people: call.tiles.count, hasSharedScreen: call.presenter != nil) {
                        layoutPill(call)
                            .padding(.top, 8)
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
                case .audio: VerbaCallAudioPanel { self.panel = nil }
                case .connection: VerbaCallConnectionPanel()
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
                if !call.isLost {
                    connectionButton(call.connection, signal: call.me?.signal)
                }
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
            if call.showsMobileDataNote {
                Text(L10n.text("On mobile data, video is lower quality to save data"))
                    .font(.system(size: 12))
                    .foregroundStyle(.white.opacity(0.7))
                    .fixedSize(horizontal: false, vertical: true)
                    .accessibilityIdentifier("verba.call.mobileData")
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

    private func connectionButton(_ connection: VerbaCallConnection?, signal: VerbaCallSignal?) -> some View {
        Button {
            panel = .connection
        } label: {
            HStack(spacing: 5) {
                if let signal {
                    VerbaSignalBars(signal: signal)
                }
                Text(verbatim: connection?.pingNow.map { L10n.format("%lld ms", $0) } ?? "…")
                    .font(.system(size: 12, weight: .semibold).monospacedDigit())
                    .foregroundStyle(.white.opacity(0.8))
            }
            .padding(.horizontal, 8)
            .frame(minHeight: 28)
            .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(Color.white.opacity(0.2)))
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(L10n.text("Connection")))
        .accessibilityValue(Text(verbatim: [signal.map { L10n.text($0.label) }, connection?.pingNow.map { L10n.format("%lld ms", $0) }].compactMap { $0 }.joined(separator: ", ")))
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
                    .id(presenter.id)
                    .frame(maxHeight: .infinity)
                    .overlay(alignment: .bottomTrailing) {
                        drawingButtons(presenterName: presenter.name)
                    }
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 10) {
                        ForEach(call.tiles) { tile in
                            tileView(tile, in: call, avatarSize: 40)
                                .frame(width: 120, height: 96)
                        }
                    }
                }
                .frame(height: 96)
            }
        } else if call.layout == .focus, VerbaCallLayout.canChoose(people: call.tiles.count, hasSharedScreen: false), let speaker = others.first(where: { $0.id == pinnedTileID }) ?? others.first(where: \.isSpeaking) ?? others.first {
            VStack(spacing: 10) {
                tileView(speaker, in: call, avatarSize: 92)
                    .frame(maxHeight: .infinity)
                    .overlay(alignment: .topLeading) {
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
                ScrollView(.horizontal, showsIndicators: false) {
                    HStack(spacing: 10) {
                        ForEach(call.tiles.filter { $0.id != speaker.id || $0.isLocal }) { tile in
                            if tile.isLocal {
                                tileView(tile, in: call, avatarSize: 40)
                                    .frame(width: 120, height: 96)
                            } else {
                                Button {
                                    pinnedTileID = tile.id
                                } label: {
                                    tileView(tile, in: call, avatarSize: 40)
                                        .frame(width: 120, height: 96)
                                }
                                .buttonStyle(.plain)
                                .accessibilityLabel(Text(L10n.format("Pin %@", tile.name)))
                            }
                        }
                    }
                }
                .frame(height: 96)
            }
        } else {
            VerbaCallPagedGrid(tiles: call.tiles) { tile, height in
                tileView(tile, in: call, avatarSize: min(72, height * 0.4))
                    .frame(height: height)
            }
        }
    }

    private func tileView(_ tile: VerbaCallTile, in call: VerbaActiveCall, avatarSize: CGFloat) -> some View {
        Group {
            if tile.isLocal {
                VerbaCallTileView(tile: tile, fallbackName: store.me.name, label: L10n.text("You"), isMuted: call.isMuted, isSpeaking: tile.isSpeaking, avatarSize: avatarSize, isHost: call.isMeHost, isHostMuted: call.isMicBlockedByHost)
            } else {
                VerbaCallTileView(tile: tile, label: tile.name, isMuted: tile.isMuted, isSpeaking: tile.isSpeaking, avatarSize: avatarSize, isHost: call.isHost(tile), isHostMuted: call.isMicBlocked(tile))
                    .modifier(VerbaHostPersonMenu(tile: tile, call: call, choose: { chooseHostAction($0, on: $1) }))
            }
        }
    }

    private func layoutPill(_ call: VerbaActiveCall) -> some View {
        let isFocus = call.layout == .focus
        return Button {
            calls.setLayout(isFocus ? .grid : .focus)
        } label: {
            Label(L10n.text(isFocus ? "Grid" : "Focus"), systemImage: isFocus ? "square.grid.2x2" : "pin")
                .font(.system(size: 13, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 12)
                .frame(minHeight: 36)
                .background(VerbaColor.callControl, in: Capsule())
                .frame(minHeight: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityIdentifier("verba.call.layout")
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
            control(title: call.audioRoute?.title ?? "Audio", systemImage: call.audioRoute?.systemImage ?? "speaker", tint: .white, background: call.audioRoute == nil || call.audioRoute == .phone ? VerbaColor.callControl : VerbaColor.primary.opacity(0.4)) {
                if VerbaCallAudioRules.needsRouteChoice(call.audioOptions) {
                    panel = .audio
                } else if VerbaCallAudioRules.quickSwitch(call.audioOptions, current: call.audioRoute) != nil {
                    calls.switchAudio()
                } else {
                    calls.toggleSpeaker()
                }
            }
            .accessibilityIdentifier("verba.call.audio")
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
                control(title: "Chat", systemImage: "bubble.left", tint: .white, background: VerbaColor.callControl) {
                    panel = .chat
                }
                .overlay(alignment: .topTrailing) {
                    if call.chatUnread > 0 {
                        VerbaCountBadge(count: call.chatUnread)
                            .padding(4)
                            .accessibilityHidden(true)
                    }
                }
                .accessibilityLabel(call.chatUnread > 0 ? L10n.format("%1$@, %2$lld new", L10n.text("Chat"), call.chatUnread) : L10n.text("Chat"))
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
    @State private var zoom = VerbaCallZoom()
    @State private var settledZoom = VerbaCallZoom()

    var body: some View {
        GeometryReader { geometry in
            ZStack {
                RoundedRectangle(cornerRadius: 10).fill(Color.black)
                ZStack {
                    SwiftUIVideoView(screen, layoutMode: .fit, mirrorMode: .off)
                    VerbaCallMarksCanvas(marks: marks, screen: screen)
                }
                .scaleEffect(zoom.scale)
                .offset(zoom.offset)
                .clipShape(RoundedRectangle(cornerRadius: 10))
            }
            .contentShape(Rectangle())
            .gesture(zoomGesture(in: geometry.size), including: marks.isDrawing ? .subviews : .all)
            .simultaneousGesture(panGesture(in: geometry.size), including: !marks.isDrawing && zoom.isZoomed ? .all : .subviews)
            .onTapGesture(count: 2) {
                guard !marks.isDrawing else { return }
                withAnimation(.easeOut(duration: 0.2)) { zoom = zoom.doubleTapped() }
                settledZoom = zoom
            }
        }
        .overlay(alignment: .topLeading) {
            Label(L10n.format("%@ is sharing their screen", presenterName), systemImage: "rectangle.on.rectangle")
                .font(.system(size: 12, weight: .semibold))
                .foregroundStyle(.white)
                .padding(.horizontal, 8)
                .padding(.vertical, 5)
                .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 6))
                .padding(8)
                .allowsHitTesting(false)
        }
        .overlay(alignment: .bottom) {
            if !zoom.isZoomed, !marks.isDrawing {
                Text(L10n.text("Pinch or double tap to zoom"))
                    .font(.system(size: 12))
                    .foregroundStyle(.white)
                    .padding(.horizontal, 8)
                    .padding(.vertical, 3)
                    .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 8))
                    .padding(8)
                    .allowsHitTesting(false)
            }
        }
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(L10n.format("%@ is sharing their screen", presenterName))
    }

    private func zoomGesture(in size: CGSize) -> some Gesture {
        MagnifyGesture()
            .onChanged { value in
                zoom = settledZoom.zoomed(by: value.magnification, pan: .zero, in: size)
            }
            .onEnded { _ in
                settledZoom = zoom
            }
    }

    private func panGesture(in size: CGSize) -> some Gesture {
        DragGesture(minimumDistance: 10)
            .onChanged { value in
                zoom = settledZoom.zoomed(by: 1, pan: value.translation, in: size)
            }
            .onEnded { _ in
                settledZoom = zoom
            }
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
                SwiftUIVideoView(video, layoutMode: .fill, mirrorMode: tile?.isLocal == true ? (VerbaCallCenter.shared.isFrontCamera ? .mirror : .off) : .auto)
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
        .overlay(alignment: .topTrailing) {
            if let signal = tile?.signal, signal.showsOnTile {
                VerbaSignalBars(signal: signal)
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
        let shownName = tile?.signal.flatMap { $0.showsOnTile ? "\(label), \(L10n.text($0.label))" : nil } ?? label
        let named = isHost ? "\(shownName), \(L10n.text("Host"))" : shownName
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
                if !call.guestsWaiting.isEmpty {
                    sectionTitle("Waiting to join")
                    ForEach(call.guestsWaiting, id: \.ulid) { guest in
                        HStack(spacing: 8) {
                            VStack(alignment: .leading, spacing: 1) {
                                Text(verbatim: guest.name ?? "").font(.system(size: 15, weight: .semibold))
                                Text(L10n.text("Guest")).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                            }
                            Spacer()
                            sheetLink("Deny", tint: VerbaColor.callRecording) { calls.denyGuest(guest) }
                            sheetLink("Admit", tint: VerbaColor.callPositive) { calls.admitGuest(guest) }
                        }
                        .frame(minHeight: 44)
                    }
                }
                sectionTitle(L10n.format("In the call (%1$lld)", call.peopleCount))
                HStack(spacing: 8) {
                    personLine(name: L10n.text("You"), isMuted: call.isMuted, isHostMuted: call.isMicBlockedByHost, signal: call.me?.signal)
                    if call.isMeHost {
                        badge("Host")
                    }
                }
                ForEach(call.others) { tile in
                    HStack(spacing: 8) {
                        personLine(name: tile.name, isMuted: tile.isMuted, isHostMuted: call.isMicBlocked(tile), signal: tile.signal)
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
                if !call.ringing.isEmpty {
                    sectionTitle("Invited")
                    ForEach(call.ringing.keys.sorted(), id: \.self) { id in
                        if let name = call.ringingNames[id], let state = call.ringing[id] {
                            HStack(spacing: 8) {
                                VStack(alignment: .leading, spacing: 1) {
                                    Text(verbatim: name).font(.system(size: 15, weight: .semibold))
                                    Text(L10n.text(Self.inviteLabel(state))).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                                }
                                Spacer()
                                if state != .ringing {
                                    sheetLink("Ring again", tint: VerbaColor.link) { calls.ringIntoCall(id) }
                                }
                            }
                            .frame(minHeight: 44)
                        }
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

    static func inviteLabel(_ state: VerbaRingState) -> String {
        switch state {
        case .ringing: "Ringing…"
        case .declined: "Declined"
        case .noAnswer: "Didn't answer"
        }
    }

    private func sectionTitle(_ title: String) -> some View {
        Text(L10n.text(title))
            .font(.system(size: 14, weight: .bold))
            .padding(.top, 10)
    }

    private func sheetLink(_ title: String, tint: Color, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Text(L10n.text(title))
                .font(.system(size: 14, weight: .semibold))
                .foregroundStyle(tint)
                .padding(.horizontal, 8)
                .frame(minHeight: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private func personLine(name: String, isMuted: Bool, isHostMuted: Bool, signal: VerbaCallSignal? = nil) -> some View {
        HStack(spacing: 6) {
            VStack(alignment: .leading, spacing: 1) {
                Text(verbatim: name).font(.system(size: 15, weight: .semibold))
                if let signal {
                    Text(L10n.text(signal.label))
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
            }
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
            let lines = calls.active?.chat ?? []
            if lines.isEmpty {
                Text("Messages here are seen by everyone in the call and are not kept after it ends.")
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
                    .fixedSize(horizontal: false, vertical: true)
            }
            ForEach(Array(lines.enumerated()), id: \.element.id) { index, line in
                VStack(alignment: .leading, spacing: 1) {
                    if !VerbaCallChat.continuesPrevious(lines, at: index) {
                        Text(verbatim: authorTitle(of: line))
                            .font(.system(size: 12, weight: .bold))
                            .foregroundStyle(line.isMine ? VerbaColor.muted : Color(hex: VerbaCallChat.authorColour(of: line.identity)))
                            .lineLimit(1)
                            .padding(.top, 6)
                    }
                    Text(Self.linked(line.text))
                        .font(.system(size: 15))
                        .tint(VerbaColor.link)
                }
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
        .onAppear { calls.setChatOpen(true) }
        .onDisappear { calls.setChatOpen(false) }
    }

    private func authorTitle(of line: VerbaCallChatLine) -> String {
        if line.isMine { return L10n.text("You") }
        guard VerbaCallChat.isGuest(line.identity) else { return line.authorName }
        let guest = L10n.text("Guest")
        return "\(line.authorName.isEmpty ? guest : line.authorName) · \(guest)"
    }

    static func linked(_ text: String) -> AttributedString {
        var attributed = AttributedString(text)
        guard let detector = try? NSDataDetector(types: NSTextCheckingResult.CheckingType.link.rawValue) else { return attributed }
        let whole = NSRange(text.startIndex..., in: text)
        for match in detector.matches(in: text, range: whole) {
            guard let url = match.url, ["http", "https"].contains(url.scheme?.lowercased() ?? ""),
                  let range = Range(match.range, in: text),
                  let start = AttributedString.Index(range.lowerBound, within: attributed),
                  let end = AttributedString.Index(range.upperBound, within: attributed)
            else { continue }
            attributed[start..<end].link = url
            attributed[start..<end].underlineStyle = .single
        }
        return attributed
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
        .verbaCallPermissionAlert(isActive: true)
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
            HStack(spacing: 4) {
                Button {
                    calls.restore()
                } label: {
                    HStack(spacing: 8) {
                        Circle().fill(call.isLost || call.isReconnecting ? VerbaColor.badge : VerbaColor.online).frame(width: 8, height: 8)
                            .opacity(call.isLost ? 0 : 1)
                        VStack(alignment: .leading, spacing: 1) {
                            Text(L10n.text("Back to the call"))
                                .font(.system(size: 13, weight: .bold))
                            Text(verbatim: "\(call.title) · \(state(of: call))")
                                .font(.system(size: 12))
                        }
                        .lineLimit(1)
                        Spacer(minLength: 0)
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityIdentifier("verba.call.restore")
                if !call.isLost {
                    barButton(systemImage: call.isMuted ? "mic.slash.fill" : "mic.fill", label: call.isMuted ? "Unmute" : "Mute") {
                        calls.toggleMute()
                    }
                    .accessibilityIdentifier("verba.call.bar.mute")
                }
                barButton(systemImage: "phone.down.fill", label: call.isLost ? "Leave" : "Hang up") {
                    calls.hangUp()
                }
                .accessibilityIdentifier("verba.call.bar.hangUp")
            }
            .foregroundStyle(.white)
            .padding(.leading, 14)
            .padding(.trailing, 4)
            .background(call.isLost ? VerbaColor.badge : Color.black.opacity(0.85), in: Capsule())
            .shadow(color: .black.opacity(0.25), radius: 6, y: 2)
            .padding(.horizontal, 16)
        }
    }

    private func barButton(systemImage: String, label: String, action: @escaping () -> Void) -> some View {
        Button(action: action) {
            Image(systemName: systemImage)
                .font(.system(size: 16, weight: .semibold))
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(label))
    }
}

struct VerbaCallAudioPanel: View {
    let onClose: () -> Void
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet(title: "Play the call through") {
            ForEach(calls.active?.audioOptions ?? [], id: \.self) { option in
                Button {
                    calls.chooseAudio(option)
                    onClose()
                } label: {
                    HStack(spacing: 10) {
                        Image(systemName: option.route.systemImage)
                            .font(.system(size: 15))
                            .foregroundStyle(VerbaColor.muted)
                            .frame(width: 22)
                        Text(verbatim: option.route == .bluetooth && !option.name.isEmpty ? option.name : L10n.text(option.route.title))
                            .font(.system(size: 15, weight: isChosen(option) ? .bold : .regular))
                        Spacer()
                        if isChosen(option) {
                            Image(systemName: "checkmark").font(.system(size: 12, weight: .bold))
                        }
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(isChosen(option) ? .isSelected : [])
            }
        }
        .foregroundStyle(VerbaColor.text)
    }

    private func isChosen(_ option: VerbaAudioOption) -> Bool {
        calls.active?.audioRoute == option.route
    }
}

struct VerbaCallPagedGrid<Tile: View>: View {
    let tiles: [VerbaCallTile]
    @ViewBuilder let tile: (VerbaCallTile, CGFloat) -> Tile
    @State private var page = 0

    var body: some View {
        GeometryReader { geometry in
            let isLandscape = geometry.size.width > geometry.size.height
            let perPage = VerbaCallGrid.perPage(isLandscape: isLandscape)
            let pageCount = VerbaCallGrid.pageCount(people: tiles.count, perPage: perPage)
            let columns = VerbaCallGrid.columns(people: tiles.count, isLandscape: isLandscape)
            let dotsHeight: CGFloat = pageCount > 1 ? 22 : 0
            let rows = max(1, Int((Double(min(tiles.count, perPage)) / Double(columns)).rounded(.up)))
            let height = max(60, (geometry.size.height - dotsHeight - CGFloat(rows - 1) * 10) / CGFloat(rows))
            VStack(spacing: 0) {
                TabView(selection: $page) {
                    ForEach(0..<pageCount, id: \.self) { index in
                        LazyVGrid(columns: Array(repeating: GridItem(.flexible(), spacing: 10), count: columns), spacing: 10) {
                            ForEach(VerbaCallGrid.page(index, of: tiles, perPage: perPage)) { person in
                                tile(person, height)
                            }
                        }
                        .frame(maxHeight: .infinity, alignment: .top)
                        .tag(index)
                    }
                }
                .tabViewStyle(.page(indexDisplayMode: .never))
                if pageCount > 1 {
                    HStack(spacing: 6) {
                        ForEach(0..<pageCount, id: \.self) { index in
                            Circle()
                                .fill(Color.white.opacity(index == page ? 1 : 0.35))
                                .frame(width: 7, height: 7)
                        }
                    }
                    .frame(height: dotsHeight)
                    .accessibilityElement(children: .ignore)
                    .accessibilityLabel(L10n.format("Page %1$lld of %2$lld", page + 1, pageCount))
                }
            }
            .onChange(of: pageCount) { _, count in
                if page >= count {
                    page = max(0, count - 1)
                }
            }
        }
    }
}

struct VerbaSignalBars: View {
    let signal: VerbaCallSignal

    var body: some View {
        HStack(alignment: .bottom, spacing: 2) {
            ForEach(1...3, id: \.self) { bar in
                RoundedRectangle(cornerRadius: 1)
                    .fill(bar <= signal.bars ? tint : Color.white.opacity(0.3))
                    .frame(width: 3, height: CGFloat(4 + bar * 3))
            }
        }
        .padding(.horizontal, 5)
        .padding(.vertical, 4)
        .background(Color.black.opacity(0.7), in: RoundedRectangle(cornerRadius: 6))
        .accessibilityElement(children: .ignore)
        .accessibilityLabel(L10n.text(signal.label))
    }

    private var tint: Color {
        switch signal {
        case .excellent, .good: VerbaColor.callPositive
        case .weak: VerbaColor.callHostMuted
        case .lost: VerbaColor.callSelfMuted
        }
    }
}

private struct VerbaCallPermissionAlert: ViewModifier {
    let isActive: Bool
    private let calls = VerbaCallCenter.shared

    func body(content: Content) -> some View {
        let prompt = calls.permissionPrompt
        content.alert(
            L10n.text(prompt?.title ?? ""),
            isPresented: Binding(get: { isActive && calls.permissionPrompt != nil }, set: { _ in }),
            presenting: prompt
        ) { shown in
            Button(L10n.text(shown.confirmTitle)) { calls.answerPermissionPrompt(true) }
            Button(L10n.text("Not now"), role: .cancel) { calls.answerPermissionPrompt(false) }
        } message: { shown in
            Text(L10n.text(shown.message))
        }
    }
}

extension View {
    func verbaCallPermissionAlert(isActive: Bool) -> some View {
        modifier(VerbaCallPermissionAlert(isActive: isActive))
    }
}

struct VerbaCallConnectionPanel: View {
    private static let waiting: VerbaCallConnection? = VerbaCallConnection(url: "…")
    private let calls = VerbaCallCenter.shared

    var body: some View {
        VerbaSheet(title: "Connection") {
            if let connection = calls.active?.connection ?? Self.waiting {
                chart(connection)
                VStack(spacing: 0) {
                    numberRow("Call server", value: connection.server)
                    numberRow("Average ping", value: milliseconds(connection.averagePing))
                    numberRow("Last ping", value: milliseconds(connection.lastPing))
                    numberRow("Packet loss", value: connection.packetLoss.map { String(format: "%.1f%%", $0) } ?? "…")
                    numberRow("Jitter", value: milliseconds(connection.jitter))
                }
                Text(L10n.text("Voices can arrive late from 250 ms ping, and sound robotic above 10% packet loss. If that lasts, leave the call and join again."))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .fixedSize(horizontal: false, vertical: true)
            }
        }
        .foregroundStyle(VerbaColor.text)
    }

    private func milliseconds(_ value: Int?) -> String {
        value.map { L10n.format("%lld ms", $0) } ?? "…"
    }

    private func numberRow(_ title: String, value: String) -> some View {
        HStack {
            Text(L10n.text(title))
                .foregroundStyle(VerbaColor.muted)
            Spacer()
            Text(verbatim: value)
                .monospacedDigit()
                .lineLimit(1)
                .truncationMode(.middle)
        }
        .font(.system(size: 14))
        .frame(minHeight: 34)
        .accessibilityElement(children: .combine)
    }

    private func chart(_ connection: VerbaCallConnection) -> some View {
        let pings = connection.chartPings
        let top = connection.chartTop
        return VStack(alignment: .leading, spacing: 4) {
            Text(L10n.format("%lld ms", top))
                .font(.system(size: 11).monospacedDigit())
                .foregroundStyle(VerbaColor.muted)
            Canvas { context, size in
                var middle = Path()
                middle.move(to: CGPoint(x: 0, y: size.height / 2))
                middle.addLine(to: CGPoint(x: size.width, y: size.height / 2))
                context.stroke(middle, with: .color(VerbaColor.line), style: StrokeStyle(lineWidth: 1, dash: [4, 4]))
                guard !pings.isEmpty else { return }
                var line = Path()
                for (index, ping) in pings.enumerated() {
                    let x = pings.count > 1 ? CGFloat(index) / CGFloat(pings.count - 1) * size.width : 0
                    let y = size.height - CGFloat(ping.ms) / CGFloat(top) * size.height * 0.94
                    if index == 0 { line.move(to: CGPoint(x: x, y: y)) } else { line.addLine(to: CGPoint(x: x, y: y)) }
                }
                context.stroke(line, with: .color(VerbaColor.callPositive), lineWidth: 2)
            }
            .frame(height: 70)
            .accessibilityHidden(true)
            HStack {
                Text(verbatim: pings.first.map { VerbaRemote.time($0.at) } ?? "")
                Spacer()
                Text(verbatim: pings.last.map { VerbaRemote.time($0.at) } ?? "")
            }
            .font(.system(size: 11).monospacedDigit())
            .foregroundStyle(VerbaColor.muted)
        }
    }
}

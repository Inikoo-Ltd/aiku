import SwiftUI

struct ClockingScanFlow: View {
    let canAddNote: Bool
    let onScan: (String, Bool) async -> ClockingScanOutcome
    let onSaveNote: (ClockingEvent, String) async -> ClockingNoteOutcome
    let onClose: () -> Void
    let onFailure: (ClockingRoute) -> Void
    @State private var event: ClockingEvent?
    @State private var isSending = false
    @State private var isTypingCode = false
    @State private var typedCode = ""
    @State private var savedScan: SavedScan?
    var scanCamera = ScanCameraState()

    private struct SavedScan {
        let code: String
        let clocking: ClockingEvent

        var isClockedIn: Bool { clocking.kind == .clockIn }

        @MainActor
        var nextTitle: String { isClockedIn ? L10n.text("Clock out") : L10n.text("Clock in") }

        @MainActor
        var message: String {
            let time = ClockingFormat.shortTime(clocking.time)
            return isClockedIn ? L10n.format("Clocked in since %@", time) : L10n.format("Last clock out %@", time)
        }
    }

    private var isAskingAboutSavedScan: Binding<Bool> {
        Binding { savedScan != nil } set: { if !$0 { savedScan = nil } }
    }

    var body: some View {
        if let event {
            ClockingScanSuccessView(event: event, canAddNote: canAddNote, onSaveNote: { note in
                await onSaveNote(event, note)
            }, onClose: onClose)
            .transition(.opacity)
        } else {
            scanner
        }
    }

    private var scanner: some View {
        ZStack {
            if scanCamera.showsCameraBlocked {
                cameraBlocked
            } else {
                scannerContent
            }
        }
        .accessibilityIdentifier("scan.camera")
        .hardwareScanner(isEnabled: !isSending && !isTypingCode && savedScan == nil) { code in handle(code) }
        .task(id: scanCamera.isOn) {
            await scanCamera.askForCameraAccess()
        }
        .alert("Type the clocking code", isPresented: $isTypingCode) {
            TextField("Code or link on the machine", text: $typedCode)
                .textInputAutocapitalization(.never)
                .autocorrectionDisabled()
            Button("Cancel", role: .cancel) {}
            Button("Clock") { handle(typedCode) }
        } message: {
            Text("Use this when the QR code can’t be scanned.")
        }
        .alert(savedScan?.nextTitle ?? "", isPresented: isAskingAboutSavedScan, presenting: savedScan) { saved in
            Button("Cancel", role: .cancel, action: onClose)
            Button(saved.nextTitle) { send(saved.code, isConfirmed: true) }
        } message: { saved in
            Text(verbatim: saved.message)
        }
    }

    private var cameraBlocked: some View {
        ZStack {
            AikuColor.bg.ignoresSafeArea()
            VStack(spacing: 16) {
                Spacer(minLength: 0)
                AppIcon.camera.image
                    .font(.system(size: 30))
                    .foregroundStyle(AikuColor.text3)
                    .frame(width: 72, height: 72)
                    .background(AikuColor.surface, in: Circle())
                    .accessibilityHidden(true)
                CameraBlockedNotice()
                AikuButton("Back to clocking", kind: .tertiary, action: onClose)
                    .padding(.horizontal, 24)
                    .accessibilityIdentifier("clocking.cameraBlocked.back")
                Spacer(minLength: 0)
            }
        }
    }

    private var scannerContent: some View {
        ZStack {
            if scanCamera.runsCamera {
                QRCodeScanner(isTorchOn: scanCamera.isTorchOn) { code in handle(code) }
                    .ignoresSafeArea()
            } else {
                RadialGradient(colors: [Color(hex: 0x374151), Color(hex: 0x111827)], center: UnitPoint(x: 0.5, y: 0.35), startRadius: 10, endRadius: 520)
                    .ignoresSafeArea()
            }
            VStack(spacing: 16) {
                topBar
                Spacer(minLength: 0)
                if let reason = scanCamera.scannerReady {
                    ScannerReadyNotice(reason: reason) { scanCamera.useCamera() }
                } else {
                    ScanViewfinder()
                    Text(hint)
                        .font(.aiku(14))
                        .foregroundStyle(.white)
                        .multilineTextAlignment(.center)
                        .padding(.horizontal, 24)
                }
                Spacer(minLength: 0)
                Button {
                    typedCode = ""
                    isTypingCode = true
                } label: {
                    HStack(spacing: 8) {
                        AppIcon.keyboard.image
                        Text("Type code")
                    }
                    .font(.aiku(15, .semibold))
                    .foregroundStyle(.white)
                    .frame(maxWidth: .infinity, minHeight: 48)
                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(Color.white.opacity(0.6)))
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .disabled(isSending)
                .padding(.horizontal, 24)
                .padding(.bottom, 12)
                .accessibilityIdentifier("clocking.scan.typeCode")
            }
            if isSending {
                Color.black.opacity(0.45).ignoresSafeArea()
                VStack(spacing: 12) {
                    ProgressView().tint(.white).scaleEffect(1.3)
                    Text("Clocking…").font(.aiku(16, .semibold)).foregroundStyle(.white)
                }
            }
        }
    }

    private var hint: String {
        if scanCamera.cannotScanBarcodes { return L10n.text("This device can’t scan QR codes. Type the code instead.") }
        return L10n.text("Align QR code inside the frame")
    }

    private var topBar: some View {
        HStack(spacing: 8) {
            Button(action: onClose) {
                AppIcon.close.image
                    .font(.system(size: 18, weight: .semibold))
                    .foregroundStyle(.white)
                    .frame(width: 44, height: 44)
                    .background(Color(hex: 0x111827, opacity: 0.6), in: Circle())
            }
            .buttonStyle(.plain)
            .accessibilityLabel("Close scanner")
            VStack(spacing: 0) {
                Text("Clocking · QR Code").font(.aiku(12)).foregroundStyle(Color(hex: 0xD1D5DB))
                Text("Scan QR Code").font(.aiku(16, .bold)).foregroundStyle(.white)
            }
            .frame(maxWidth: .infinity)
            if scanCamera.offersTorch {
                ScanTorchButton(isOn: scanCamera.isTorchOn) { scanCamera.toggleTorch() }
            } else {
                Color.clear.frame(width: 44, height: 44)
            }
        }
        .padding(.horizontal, 16)
        .padding(.top, 8)
    }

    private func handle(_ code: String) {
        let trimmed = code.trimmingCharacters(in: .whitespacesAndNewlines)
        guard !trimmed.isEmpty, !isSending, savedScan == nil else { return }
        send(trimmed, isConfirmed: false)
    }

    private func send(_ code: String, isConfirmed: Bool) {
        isSending = true
        Task {
            let outcome = await onScan(code, isConfirmed)
            isSending = false
            switch outcome {
            case .success(let recorded):
                withAnimation(.easeOut(duration: 0.2)) {
                    event = recorded
                }
            case .alreadySaved(let clocking):
                savedScan = SavedScan(code: code, clocking: clocking)
            case .rejected:
                onFailure(.qrInvalid)
            case .locationNeeded:
                onFailure(.locationBlocked)
            case .offline:
                onFailure(.noConnection)
            }
        }
    }
}

struct ClockingScanSuccessView: View {
    let event: ClockingEvent
    var canAddNote = true
    let onSaveNote: (String) async -> ClockingNoteOutcome
    let onClose: () -> Void
    @State private var note = ""
    @State private var isSaving = false
    @State private var noteProblem: ClockingNoteOutcome?
    @FocusState private var isNoteFocused: Bool

    private let green = Color(hex: 0x15803D)
    private let paleGreen = Color(hex: 0xDCFCE7)

    var body: some View {
        ZStack {
            green.ignoresSafeArea()
            ScrollView {
                VStack(spacing: 14) {
                    AppIcon.check.image
                        .font(.system(size: 72, weight: .semibold))
                        .frame(width: 88, height: 88)
                        .accessibilityHidden(true)
                    Text(event.kind == .clockIn ? "Clocked in" : "Clocked out")
                        .font(.aiku(34, .bold))
                        .accessibilityAddTraits(.isHeader)
                    Text(ClockingFormat.time(event.time))
                        .font(.aiku(44, .bold))
                        .monospacedDigit()
                    if event.isVisiting {
                        Text("Hey, you’re in the wrong office — but we don’t mind!")
                            .font(.aiku(16))
                            .padding(.horizontal, 14)
                            .padding(.vertical, 10)
                            .frame(maxWidth: 300)
                            .background(Color.white.opacity(0.16), in: RoundedRectangle(cornerRadius: 10))
                            .accessibilityIdentifier("clocking.success.visiting")
                    }
                    if let workingHours = event.workingHours {
                        Text(L10n.format("Working hours: %@", workingHours))
                            .font(.aiku(16))
                            .foregroundStyle(paleGreen)
                    }
                    VStack(spacing: 10) {
                        if canAddNote {
                            TextField("Add a note (optional)", text: $note)
                                .font(.aiku(15))
                                .foregroundStyle(Color(hex: 0x111827))
                                .focused($isNoteFocused)
                                .padding(.horizontal, 14)
                                .frame(height: 48)
                                .background(Color.white, in: RoundedRectangle(cornerRadius: 8))
                                .accessibilityLabel("Note")
                                .onChange(of: note) { _, text in
                                    if text.count > ClockingNoteOutcome.maxLength { note = String(text.prefix(ClockingNoteOutcome.maxLength)) }
                                }
                            if note.count > ClockingNoteOutcome.maxLength * 4 / 5 {
                                Text(verbatim: "\(note.count) / \(ClockingNoteOutcome.maxLength)")
                                    .font(.aiku(12))
                                    .monospacedDigit()
                                    .foregroundStyle(paleGreen)
                                    .frame(maxWidth: .infinity, alignment: .trailing)
                            }
                        }
                        HStack(spacing: 10) {
                            Button(action: onClose) {
                                Text("Close")
                                    .font(.aiku(15, .semibold))
                                    .foregroundStyle(Color.white)
                                    .frame(maxWidth: .infinity, minHeight: 48)
                                    .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(Color.white.opacity(0.6)))
                                    .contentShape(Rectangle())
                            }
                            .buttonStyle(.plain)
                            .accessibilityIdentifier("clocking.success.close")
                            if canAddNote {
                                Button(action: saveNote) {
                                    Group {
                                        if isSaving {
                                            ProgressView().tint(green)
                                        } else {
                                            Text("Save note").font(.aiku(15, .bold))
                                        }
                                    }
                                    .foregroundStyle(green)
                                    .frame(maxWidth: .infinity, minHeight: 48)
                                    .background(Color.white, in: RoundedRectangle(cornerRadius: 8))
                                    .contentShape(Rectangle())
                                }
                                .buttonStyle(.plain)
                                .disabled(isSaving)
                                .accessibilityIdentifier("clocking.success.saveNote")
                            }
                        }
                        if let noteProblem {
                            Text(L10n.text(noteProblem.message))
                                .font(.aiku(13, .semibold))
                                .padding(.horizontal, 12)
                                .padding(.vertical, 8)
                                .frame(maxWidth: .infinity)
                                .background(Color.black.opacity(0.18), in: RoundedRectangle(cornerRadius: 8))
                                .accessibilityIdentifier("clocking.success.noteProblem")
                        }
                        Text("Closes by itself in a few seconds")
                            .font(.aiku(12))
                            .foregroundStyle(paleGreen)
                            .opacity(isCountingDown ? 1 : 0)
                    }
                    .frame(maxWidth: 320)
                    .padding(.top, 12)
                }
                .foregroundStyle(Color.white)
                .multilineTextAlignment(.center)
                .padding(24)
                .frame(maxWidth: .infinity)
                .containerRelativeFrame(.vertical, alignment: .center) { length, _ in length }
            }
            .scrollBounceBehavior(.basedOnSize)
        }
        .task(id: isCountingDown) {
            guard isCountingDown else { return }
            try? await Task.sleep(for: .seconds(6))
            guard !Task.isCancelled, isCountingDown else { return }
            onClose()
        }
    }

    private var isCountingDown: Bool { note.isEmpty && !isNoteFocused && !isSaving && noteProblem == nil }

    private func saveNote() {
        guard !note.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty else {
            onClose()
            return
        }
        isSaving = true
        noteProblem = nil
        Task {
            let outcome = await onSaveNote(note)
            isSaving = false
            if outcome == .saved {
                onClose()
            } else {
                noteProblem = outcome
            }
        }
    }
}

import SwiftUI

struct VerbaNotesView: View {
    @Environment(AppRouter.self) private var router
    @Environment(\.scenePhase) private var scenePhase
    @Environment(\.isSceneCaptured) private var isSceneCaptured
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    var body: some View {
        VStack(spacing: 0) {
            header
            content
        }
        .background(VerbaColor.canvas)
        .background(VerbaNotesActivity { store.touch() })
        .overlay {
            if scenePhase != .active || isSceneCaptured {
                VerbaColor.canvas.ignoresSafeArea()
                    .overlay {
                        Image(systemName: "lock.fill")
                            .font(.system(size: 34))
                            .foregroundStyle(VerbaColor.muted)
                    }
            }
        }
        .verbaStatusBar(onDarkHeader: true)
        .verbaReconnect { await store.refresh() }
        .task(id: store.screen == .loading && !store.isBusy) {
            if store.screen == .loading && !store.isBusy {
                Task { await store.load() }
            }
        }
        .onAppear {
            if store.isUnlocked {
                Task { await store.refresh() }
            }
        }
        .onDisappear { store.closeNote() }
        .alert(L10n.text("Open My notes with Face ID or your device code next time?"), isPresented: Binding(get: { store.offersToKeep && scenePhase == .active }, set: { _ in })) {
            Button(L10n.text("Yes")) { store.keepOnDevice() }
            Button(L10n.text("Not now"), role: .cancel) { store.declineToKeep() }
        }
    }

    private var header: some View {
        VerbaHeaderBar {
            HStack(spacing: 4) {
                VerbaIconButton(systemName: "chevron.left", label: "Back") {
                    if store.openNote != nil {
                        store.closeNote()
                    } else {
                        router.back()
                    }
                }
                Text(L10n.text("My notes"))
                    .font(.system(size: 18, weight: .bold))
                    .foregroundStyle(VerbaColor.sidebarStrong)
                    .accessibilityAddTraits(.isHeader)
            }
        } trailing: {
            if store.isUnlocked, store.screen == .list {
                Menu {
                    Button(L10n.text("Lock now"), systemImage: "lock") { store.lock() }
                    Button(L10n.text("Change passphrase"), systemImage: "key") { store.changePassphraseFromMenu() }
                    Button(L10n.text("Reset my notes key"), systemImage: "arrow.triangle.2.circlepath") { Task { await store.resetFromMenu() } }
                    Button(L10n.text("Start over"), systemImage: "trash", role: .destructive) { store.askStartOver() }
                } label: {
                    Image(systemName: "ellipsis.circle")
                        .font(.system(size: 18))
                        .foregroundStyle(VerbaColor.sidebarText)
                        .frame(width: 44, height: 44)
                }
                .accessibilityLabel(L10n.text("Menu"))
            }
        }
    }

    @ViewBuilder
    private var content: some View {
        switch store.screen {
        case .loading:
            ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity)
        case .list:
            if let note = store.openNote {
                VerbaNoteView(item: note)
                    .id(note.id)
            } else {
                VerbaNotesList()
            }
        default:
            ScrollView {
                VStack(alignment: .leading, spacing: 14) {
                    step
                    if let problem = store.problem {
                        Text(verbatim: problem)
                            .font(.system(size: 14))
                            .foregroundStyle(VerbaColor.badge)
                    }
                    if store.isBusy {
                        ProgressView().frame(maxWidth: .infinity)
                    }
                }
                .padding(20)
                .frame(maxWidth: .infinity, alignment: .leading)
                .disabled(store.isBusy)
            }
            .scrollDismissesKeyboard(.interactively)
        }
    }

    @ViewBuilder
    private var step: some View {
        switch store.screen {
        case .failed:
            VerbaPrimaryButton(title: "Try again") { Task { await store.cancelStep() } }
        case .intro:
            VerbaNotesTitle("My notes")
            VerbaNotesBody("Notes and checklists only you can read. They are encrypted on your device, so nobody at work can open them, not even the engineers.")
            VerbaPrimaryButton(title: "Set up") { Task { await store.setUp() } }
        case .keyGone:
            VerbaNotesBody("Your notes key changed. If you did not do this, tell the engineers.")
            VerbaPrimaryButton(title: "I did this myself") { store.acceptKeyGone() }
        case .locked:
            VerbaNotesLocked()
        case .password:
            VerbaNotesSecretStep(title: "Confirm it is you", field: "Your aiku password", button: "Continue") { password in
                Task { await store.confirm(password: password) }
            }
            cancel
        case .choose:
            VerbaNotesChoose()
            cancel
        case .recovery:
            VerbaNotesRecovery()
            cancel
        case .askSecret:
            if store.purpose == .change {
                VerbaNotesBody("If somebody else may know your passphrase, use Reset my notes key instead.")
            }
            VerbaNotesUnlockFields(button: "Continue") { secret in
                Task { await store.verify(secret) }
            }
            cancel
        case .offerPassphrase:
            VerbaNotesTitle("Choose a new passphrase")
            VerbaPrimaryButton(title: "Choose a new passphrase") { store.chooseNewPassphrase() }
            VerbaSecondaryButton(title: "Not now") { store.showList() }
        case .startOver:
            VerbaNotesStartOver()
            cancel
        case .loading, .list:
            EmptyView()
        }
    }

    private var cancel: some View {
        VerbaSecondaryButton(title: "Cancel") { Task { await store.cancelStep() } }
    }
}

struct VerbaNotesTitle: View {
    let text: String

    init(_ text: String) {
        self.text = text
    }

    var body: some View {
        Text(L10n.text(text))
            .font(.system(size: 22, weight: .heavy))
            .foregroundStyle(VerbaColor.text)
    }
}

struct VerbaNotesBody: View {
    let text: String

    init(_ text: String) {
        self.text = text
    }

    var body: some View {
        Text(L10n.text(text))
            .font(.system(size: 15))
            .foregroundStyle(VerbaColor.textSoft)
    }
}

struct VerbaNotesSecretField: View {
    let title: String
    @Binding var value: String
    var contentType: UITextContentType = .password

    var body: some View {
        SecureField(L10n.text(title), text: $value)
            .textContentType(contentType)
            .textInputAutocapitalization(.never)
            .autocorrectionDisabled()
            .padding(.horizontal, 12)
            .frame(height: 44)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
    }
}

struct VerbaNotesSecretStep: View {
    let title: String
    let field: String
    let button: String
    let action: (String) -> Void
    @State private var value = ""

    var body: some View {
        VerbaNotesTitle(title)
        VerbaNotesSecretField(title: field, value: $value)
            .onSubmit(submit)
        VerbaPrimaryButton(title: button, action: submit)
    }

    private func submit() {
        if !value.isEmpty {
            action(value)
        }
    }
}

struct VerbaNotesUnlockFields: View {
    let button: String
    let action: (VerbaNoteSecret) -> Void
    @State private var value = ""
    @State private var usesRecoveryKey = false

    var body: some View {
        VerbaNotesTitle(usesRecoveryKey ? "Your recovery key" : "Your notes passphrase")
        VerbaNotesSecretField(title: usesRecoveryKey ? "Recovery key" : "Passphrase", value: $value)
            .onSubmit(submit)
        VerbaPrimaryButton(title: button, action: submit)
        VerbaSecondaryButton(title: usesRecoveryKey ? "Use the passphrase" : "Use the recovery key") {
            usesRecoveryKey.toggle()
            value = ""
        }
    }

    private func submit() {
        if !value.isEmpty {
            action(usesRecoveryKey ? .recoveryKey(value) : .passphrase(value))
        }
    }
}

struct VerbaNotesLocked: View {
    @State private var usesSecret = false
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    var body: some View {
        if store.hasKeyChanged {
            VerbaNotesBody("Your notes key changed. If you did not do this, tell the engineers.")
        }
        if store.canUseDeviceUnlock, !usesSecret {
            VerbaNotesTitle("My notes")
            VerbaPrimaryButton(title: "Unlock", systemImage: "faceid") { Task { await store.unlockWithDevice() } }
            VerbaSecondaryButton(title: "Use the passphrase") { usesSecret = true }
        } else {
            VerbaNotesUnlockFields(button: "Unlock") { secret in
                Task { await store.unlock(with: secret) }
            }
        }
        Button(L10n.text("I lost both")) { store.askStartOver() }
            .font(.system(size: 14))
            .foregroundStyle(VerbaColor.muted)
            .frame(minHeight: 44)
    }
}

struct VerbaNotesChoose: View {
    @State private var words = VerbaPassphrase.sevenWords()
    @State private var typed = ""
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    var body: some View {
        VerbaNotesTitle("Your notes passphrase")
        if store.purpose == .change {
            VerbaNotesBody("If somebody else may know your passphrase, use Reset my notes key instead.")
        }
        VerbaNotesBody("You need it on every new device. aiku cannot reset it.")
        Text(verbatim: words)
            .font(.system(size: 20, weight: .semibold, design: .monospaced))
            .foregroundStyle(VerbaColor.text)
            .padding(12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
        VerbaSecondaryButton(title: "New words", systemImage: "arrow.clockwise") {
            words = VerbaPassphrase.sevenWords()
            typed = ""
        }
        VerbaNotesSecretField(title: "Type it once more", value: $typed, contentType: .newPassword)
            .onSubmit(submit)
        VerbaPrimaryButton(title: "Continue", action: submit)
    }

    private func submit() {
        if !typed.isEmpty {
            Task { await store.choose(words, typed: typed) }
        }
    }
}

struct VerbaNotesRecovery: View {
    @State private var hasSaved = false
    @State private var signsOutOtherApps = false
    private var store: VerbaNotesStore { VerbaNotesStore.shared }

    var body: some View {
        VerbaNotesTitle("Your recovery key")
        Text(verbatim: store.recoveryKey)
            .font(.system(size: 17, weight: .semibold, design: .monospaced))
            .foregroundStyle(VerbaColor.text)
            .padding(12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
        VerbaSecondaryButton(title: "Copy", systemImage: "doc.on.doc") { VerbaNotesClipboard.copy(store.recoveryKey) }
        VerbaNotesBody("If you forget the passphrase, this key is the only way back. If you lose both, your notes are gone for everyone.")
        if store.purpose == .reset {
            VerbaNotesBody("Change any passwords you kept in your notes, because a thief may have read them.")
            Toggle(L10n.text("Sign out my other apps"), isOn: $signsOutOtherApps)
            VerbaNotesBody("Web browsers stay signed in.")
        }
        Toggle(L10n.text("I have saved it somewhere safe"), isOn: $hasSaved)
        VerbaPrimaryButton(title: "Done") {
            Task { await store.finishRecovery(signOutOtherApps: signsOutOtherApps) }
        }
        .disabled(!hasSaved)
        .opacity(hasSaved ? 1 : 0.5)
    }
}

struct VerbaNotesStartOver: View {
    @State private var typed = ""
    private var store: VerbaNotesStore { VerbaNotesStore.shared }
    private var isConfirmed: Bool { typed.trimmingCharacters(in: .whitespaces) == "DELETE" }

    var body: some View {
        VerbaNotesTitle("Start over")
        VerbaNotesBody("Every note is deleted for good. Type DELETE to go on.")
        TextField(text: $typed, prompt: Text(verbatim: "DELETE")) { Text(verbatim: "DELETE") }
            .textInputAutocapitalization(.characters)
            .autocorrectionDisabled()
            .padding(.horizontal, 12)
            .frame(height: 44)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        VerbaPrimaryButton(title: "Start over") { Task { await store.startOver() } }
            .disabled(!isConfirmed)
            .opacity(isConfirmed ? 1 : 0.5)
    }
}

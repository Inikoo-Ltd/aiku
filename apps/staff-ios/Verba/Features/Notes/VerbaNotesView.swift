import SwiftUI

struct VerbaNotesView: View {
    @Environment(AppRouter.self) private var router
    @Environment(AuthStore.self) private var authStore
    @Environment(ToastCenter.self) private var toasts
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
        .verbaReconnect { await store.refreshAll() }
        .task(id: needsFolder) {
            if needsFolder {
                Task { await store.load() }
            }
        }
        .task(id: scenePhase == .active ? authStore.userID : nil) {
            guard scenePhase == .active, let userID = authStore.userID else { return }
            Task { await store.start(userID: userID) }
        }
        .onChange(of: store.categories.problem) { _, problem in
            if let problem {
                toasts.show(problem.text, tone: .danger)
            }
        }
        .onDisappear { store.leave() }
    }

    private var needsFolder: Bool {
        store.isInHidden && store.screen == .loading && !store.isBusy
    }

    private var header: some View {
        VerbaHeaderBar {
            HStack(spacing: 4) {
                VerbaIconButton(systemName: "chevron.left", label: "Back") {
                    if store.openNote != nil {
                        store.closeNote()
                    } else if store.isInHidden {
                        Task { await store.leaveHidden() }
                    } else {
                        router.back()
                    }
                }
                Text(L10n.text(store.isInHidden ? "Hidden" : "My notes"))
                    .font(.system(size: 18, weight: .bold))
                    .foregroundStyle(VerbaColor.sidebarStrong)
                    .accessibilityAddTraits(.isHeader)
            }
        } trailing: {
            if store.isInHidden, store.isUnlocked, store.screen == .list {
                Menu {
                    Button(L10n.text("Lock now"), systemImage: "lock") { store.lock() }
                    Button(L10n.text(store.hasOnlyThisPhone ? "Save my 7 words" : "Change passphrase"), systemImage: "key") { Task { await store.changePassphraseFromMenu() } }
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
        if let note = store.openNote {
            VerbaNoteView(item: note)
                .id(note.id)
        } else if !store.isInHidden || store.screen == .list {
            VerbaNotesList()
                .id(store.isInHidden)
        } else if store.screen == .loading {
            ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity)
        } else {
            ScrollView {
                VStack(alignment: .leading, spacing: 14) {
                    if store.toHide != nil {
                        VerbaNotesBody("Open the Hidden folder to put your note in it.")
                    }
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
            VerbaNotesTitle("My notes could not be loaded")
            VerbaPrimaryButton(title: "Try again") { Task { await store.cancelStep() } }
        case .intro:
            VerbaNotesTitle("Hidden")
            VerbaNotesBody("A locked folder for passwords and other secrets. Its notes are encrypted on your device, so nobody at work can open them, not even the engineers.")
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
            VerbaNotesTitle("Hidden")
            VerbaPrimaryButton(title: "Unlock", systemImage: "faceid") { Task { await store.unlockWithDevice() } }
            if !store.hasOnlyThisPhone {
                VerbaSecondaryButton(title: "Use the passphrase") { usesSecret = true }
            }
        } else {
            VerbaNotesBody("Did you set up Hidden on your phone? Open it there and tap Save my 7 words.")
            VerbaNotesUnlockFields(button: "Unlock") { secret in
                Task { await store.unlock(with: secret) }
            }
        }
        if !store.hasOnlyThisPhone {
            Button(L10n.text("I lost both")) { store.askStartOver() }
                .font(.system(size: 14))
                .foregroundStyle(VerbaColor.muted)
                .frame(minHeight: 44)
        }
    }
}

struct VerbaNotesChoose: View {
    @State private var typed = ""
    private var store: VerbaNotesStore { VerbaNotesStore.shared }
    private var isBackup: Bool { store.isBackup }

    var body: some View {
        VerbaNotesTitle(isBackup ? "Save my 7 words" : "Your notes passphrase")
        if store.purpose == .change, !store.hasOnlyThisPhone {
            VerbaNotesBody("If somebody else may know your passphrase, use Reset my notes key instead.")
        }
        VerbaNotesBody(isBackup ? "With these words you can open Hidden on another device. Keep them somewhere safe." : "You need it on every new device. aiku cannot reset it.")
        Text(verbatim: store.words)
            .font(.system(size: 20, weight: .semibold, design: .monospaced))
            .foregroundStyle(VerbaColor.text)
            .padding(12)
            .frame(maxWidth: .infinity, alignment: .leading)
            .background(VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
        if isBackup {
            VerbaSecondaryButton(title: "Copy", systemImage: "doc.on.doc") { VerbaNotesClipboard.copy(store.words) }
            VerbaPrimaryButton(title: "I have saved them") { Task { await store.saveWords() } }
        } else {
            VerbaSecondaryButton(title: "New words", systemImage: "arrow.clockwise") {
                store.makeNewWords()
                typed = ""
            }
            VerbaNotesSecretField(title: "Type it once more", value: $typed, contentType: .newPassword)
                .onSubmit(submit)
            VerbaPrimaryButton(title: "Continue", action: submit)
        }
    }

    private func submit() {
        if !typed.isEmpty {
            Task { await store.choose(typed: typed) }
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
        VerbaNotesBody("If you forget the passphrase, this key is the only way back. If you lose both, your hidden notes are gone for everyone.")
        if store.purpose == .reset {
            VerbaNotesBody("Change any passwords you kept in your hidden notes, because a thief may have read them.")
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
        VerbaNotesBody("Every hidden note is deleted for good. Type DELETE to go on.")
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

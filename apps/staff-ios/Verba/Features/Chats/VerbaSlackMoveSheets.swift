import SwiftUI

struct VerbaAttachSlackSheet: View {
    let chat: VerbaChat
    let onClose: () -> Void
    @Environment(ToastCenter.self) private var toasts
    @State private var name = ""
    @State private var problem: String?
    @State private var isBusy = false
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet {
            Text(verbatim: L10n.format("Connect %@ to Slack?", store.title(of: chat)))
                .font(.system(size: 18, weight: .bold))
                .foregroundStyle(VerbaColor.text)
                .padding(.bottom, 8)
            Text(L10n.text(chat.isOpenChannel ? "A public Slack channel is created as you, with the people here who are on Slack." : "A private Slack channel is created as you, with the people here who are on Slack."))
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
            Text("Earlier messages stay in Verba. From now on, what is written here goes to Slack; people who cannot write in Slack keep writing in Verba only.")
                .font(.system(size: 13))
                .foregroundStyle(VerbaColor.muted)
                .padding(.bottom, 4)
            VerbaFieldLabel(title: "Slack channel name")
            TextField(L10n.text("Slack channel name"), text: $name)
                .font(.system(size: 15))
                .autocorrectionDisabled()
                .textInputAutocapitalization(.never)
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(problem == nil ? VerbaColor.lineStrong : VerbaColor.badge))
                .onChange(of: name) { _, newValue in
                    let cleaned = Self.typed(newValue)
                    if cleaned != newValue {
                        name = cleaned
                    }
                }
                .accessibilityIdentifier("verba.attach.name")
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: "Cancel", action: onClose)
                VerbaPrimaryButton(title: isBusy ? "Connecting…" : "Connect to Slack", systemImage: "link", isCompact: true, action: attach)
                    .disabled(name.isEmpty || isBusy)
                    .opacity(name.isEmpty || isBusy ? 0.5 : 1)
                    .accessibilityIdentifier("verba.attach.confirm")
            }
            .padding(.top, 10)
        }
        .onAppear { name = VerbaStore.slackChannelName(chat.title) }
    }

    private static func typed(_ text: String) -> String {
        let plain = text.folding(options: .diacriticInsensitive, locale: nil).lowercased()
        return String(plain.replacingOccurrences(of: "[^a-z0-9_-]+", with: "-", options: .regularExpression).prefix(80))
    }

    private func attach() {
        isBusy = true
        problem = nil
        Task {
            let refusal = await store.attachToSlack(chat.id, name: VerbaStore.slackChannelName(name))
            isBusy = false
            if let refusal {
                problem = refusal
            } else {
                toasts.show(L10n.text("Connected to Slack"), tone: .success)
                onClose()
            }
        }
    }
}

struct VerbaDetachSlackSheet: View {
    let chat: VerbaChat
    let onClose: () -> Void
    @State private var preview: VerbaAPIDetachPreview?
    @State private var problem: String?
    @State private var isBusy = false
    @State private var hasStarted = false
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet {
            Text(verbatim: L10n.format("Move #%@ to Verba?", chat.title))
                .font(.system(size: 18, weight: .bold))
                .foregroundStyle(VerbaColor.text)
                .padding(.bottom, 8)
            if hasStarted {
                note("Copying now. The V·Desk opens for its people when the copy is done, and the channel is archived in Slack.")
            } else if let counts = preview?.counts {
                Text(verbatim: L10n.format("It becomes an open V·Desk in Verba. %lld messages and %lld files are copied, and the %lld people in it who use aiku join it.", counts.messages ?? 0, counts.files ?? 0, counts.members ?? 0))
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.muted)
                note("Then a note pointing here is posted in Slack, as you, and the channel is archived there. This cannot be undone.")
                if let reason = preview?.lastProblem {
                    Text(verbatim: L10n.format("The last try stopped: %@. Moving it again carries on from there.", reason))
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.badge)
                }
            } else if problem == nil {
                note("Counting…")
            }
            if let problem {
                Text(verbatim: problem).font(.system(size: 13)).foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 8) {
                Spacer()
                VerbaSecondaryButton(title: hasStarted ? "Close" : "Cancel", action: onClose)
                if !hasStarted {
                    VerbaPrimaryButton(title: isBusy ? "Moving…" : "Move to Verba", systemImage: "arrow.right", isCompact: true, action: detach)
                        .disabled(preview?.counts == nil || isBusy)
                        .opacity(preview?.counts == nil || isBusy ? 0.5 : 1)
                        .accessibilityIdentifier("verba.detach.confirm")
                }
            }
            .padding(.top, 10)
        }
        .task {
            do {
                let loaded = try await store.detachPreview(chat.id)
                preview = loaded
                hasStarted = loaded.isCopying
            } catch {
                problem = L10n.text("Could not read this channel. Try again later")
            }
        }
    }

    private func note(_ key: String) -> some View {
        Text(L10n.text(key))
            .font(.system(size: 13))
            .foregroundStyle(VerbaColor.muted)
    }

    private func detach() {
        isBusy = true
        problem = nil
        Task {
            let refusal = await store.detachFromSlack(chat.id)
            isBusy = false
            if let refusal {
                problem = refusal
            } else {
                hasStarted = true
            }
        }
    }
}

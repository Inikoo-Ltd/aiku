import SwiftUI

struct VerbaMeMenu: View {
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(AuthStore.self) private var authStore
    @Environment(ToastCenter.self) private var toasts
    @State private var showsPause = false
    private let store = VerbaStore.shared
    private let theme = ThemeStore.shared
    private let settings = VerbaSettings.shared
    private let pauseOptions: [(choice: VerbaDoNotDisturb, title: String)] = [
        (.thirtyMinutes, "For 30 minutes"), (.oneHour, "For 1 hour"), (.fourHours, "For 4 hours"), (.eightHours, "For 8 hours"), (.untilTurnedOff, "Until I turn it back on"),
    ]

    private var shownPauseOptions: [(choice: VerbaDoNotDisturb, title: String)] {
        settings.isDoNotDisturbOn ? [(.off, "Turn notifications back on")] + pauseOptions : pauseOptions
    }

    var body: some View {
        VerbaSheet {
            HStack(spacing: 12) {
                VerbaAvatar(store.me, size: 44, showsPresence: false)
                VStack(alignment: .leading, spacing: 2) {
                    Text(verbatim: store.me.name)
                        .font(.system(size: 16, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                    HStack(spacing: 4) {
                        Circle().fill(store.me.isQuiet ? VerbaColor.quiet : VerbaColor.online).frame(width: 7, height: 7)
                        Text(verbatim: store.me.presenceLabel)
                    }
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    Button {
                        tabs.showsMeMenu = false
                        tabs.showsStatus = true
                    } label: {
                        Text(verbatim: store.me.status ?? L10n.text("Set a status"))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.textSoft)
                    }
                    .buttonStyle(.plain)
                }
            }
            VerbaSheetDivider()
            Button {
                withAnimation { showsPause.toggle() }
            } label: {
                HStack(spacing: 14) {
                    Image(systemName: "bell.slash").foregroundStyle(VerbaColor.muted).frame(width: 24)
                    Text("Pause notifications").font(.system(size: 16)).foregroundStyle(VerbaColor.text)
                    Spacer()
                    Image(systemName: showsPause ? "chevron.up" : "chevron.down")
                        .font(.system(size: 12))
                        .foregroundStyle(VerbaColor.muted)
                }
                .frame(minHeight: 46)
                .contentShape(Rectangle())
            }
            .buttonStyle(.plain)
            if showsPause {
                VStack(alignment: .leading, spacing: 0) {
                    ForEach(shownPauseOptions, id: \.choice) { option in
                        Button {
                            tabs.showsMeMenu = false
                            Task {
                                if let failure = await store.setDoNotDisturb(option.choice) {
                                    toasts.show(failure, tone: .danger)
                                } else {
                                    toasts.show(L10n.text(option.choice == .off ? "Notifications are on" : "Notifications paused"))
                                }
                            }
                        } label: {
                            Text(L10n.text(option.title))
                                .font(.system(size: 15))
                                .foregroundStyle(VerbaColor.text)
                                .frame(maxWidth: .infinity, minHeight: 40, alignment: .leading)
                                .contentShape(Rectangle())
                        }
                        .buttonStyle(.plain)
                    }
                }
                .padding(.leading, 38)
                .overlay(alignment: .leading) {
                    Rectangle().fill(VerbaColor.line).frame(width: 1).padding(.leading, 26)
                }
            }
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "moon", title: theme.isDark ? "Light mode" : "Dark mode") {
                theme.mode = theme.isDark ? .light : .dark
            }
            VerbaSheetRow(systemImage: "gearshape", title: "Settings") {
                tabs.showsMeMenu = false
                router.open(VerbaRoute.settings)
            }
            VerbaSheetRow(systemImage: "rectangle.portrait.and.arrow.right", title: "Sign out") {
                tabs.showsMeMenu = false
                Task { await authStore.signOut() }
            }
        }
    }
}

struct VerbaStatusSheet: View {
    @Environment(VerbaTabs.self) private var tabs
    @Environment(ToastCenter.self) private var toasts
    @State private var text = ""
    @State private var emoji: String?
    @State private var clearAfter: VerbaClearAfter = .today
    @State private var pickedUntil = Date().addingTimeInterval(3600)
    @State private var isDurationPicked = false
    @State private var isSaving = false
    @State private var problem: String?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Set a status") {
            HStack(spacing: 8) {
                VerbaStatusEmojiButton(emoji: $emoji)
                TextField(L10n.text("What's your status?"), text: $text)
                    .font(.system(size: 15))
            }
            .padding(.leading, 4)
            .padding(.trailing, 12)
            .frame(height: 44)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.accent, lineWidth: 1.5))
            .padding(.bottom, 6)
            ForEach(VerbaSample.statusPresets) { preset in
                Button {
                    emoji = preset.emoji
                    text = L10n.text(preset.text)
                    clearAfter = preset.clearsAfter
                    isDurationPicked = true
                } label: {
                    HStack(spacing: 12) {
                        Text(verbatim: preset.emoji).font(.system(size: 17))
                        Text(L10n.text(preset.text)).font(.system(size: 15)).foregroundStyle(VerbaColor.text)
                        Spacer()
                        Text(L10n.text(preset.clearsAfter.title)).font(.system(size: 13)).foregroundStyle(VerbaColor.muted)
                    }
                    .frame(minHeight: 42)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
            Text("Clear after")
                .font(.system(size: 13, weight: .bold))
                .foregroundStyle(VerbaColor.text)
                .padding(.top, 8)
            Menu {
                ForEach(VerbaClearAfter.allCases, id: \.self) { option in
                    Button(L10n.text(option.title)) {
                        clearAfter = option
                        isDurationPicked = true
                    }
                }
            } label: {
                HStack {
                    Text(L10n.text(clearAfter.title)).foregroundStyle(VerbaColor.text)
                    Spacer()
                    Image(systemName: "chevron.down").font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                }
                .font(.system(size: 15))
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            }
            if clearAfter == .pick {
                VerbaStatusUntilPicker(until: $pickedUntil)
            }
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13))
                    .foregroundStyle(VerbaColor.badge)
                    .padding(.top, 8)
            }
            HStack(spacing: 8) {
                VerbaSecondaryButton(title: "Clear status", tint: VerbaColor.badge) {
                    save(emoji: nil, text: nil)
                }
                .disabled(isSaving)
                Spacer()
                VerbaSecondaryButton(title: "Cancel") { tabs.showsStatus = false }
                VerbaPrimaryButton(title: "Save", isCompact: true) {
                    let trimmed = text.trimmingCharacters(in: .whitespaces)
                    save(emoji: emoji, text: trimmed.isEmpty ? nil : trimmed)
                }
                .disabled(isSaving)
            }
            .padding(.top, 12)
        }
        .onAppear {
            emoji = store.myStatusEmoji
            text = store.myStatusText ?? ""
            clearAfter = store.myStatusClearAfter ?? .today
            pickedUntil = store.myStatusUntil.flatMap { $0 > .now ? $0 : nil } ?? Date().addingTimeInterval(3600)
            isDurationPicked = false
        }
    }

    private func save(emoji: String?, text: String?) {
        isSaving = true
        problem = nil
        Task {
            let failure = await store.setStatus(emoji: emoji, text: text, clearAfter: clearAfter, pickedUntil: pickedUntil, isDurationPicked: isDurationPicked)
            isSaving = false
            if let failure {
                problem = failure
            } else {
                tabs.showsStatus = false
                toasts.show(text == nil && emoji == nil ? L10n.text("Status cleared") : L10n.text("Status saved"))
            }
        }
    }
}

struct VerbaNewChatSheet: View {
    let onOpen: (String) -> Void
    @State private var query = ""
    @State private var picked: Set<Int> = []
    @State private var isStarting = false
    @State private var problem: String?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSheet(title: "Start a chat") {
            TextField(L10n.text("Find people"), text: $query)
                .font(.system(size: 15))
                .autocorrectionDisabled()
                .padding(.horizontal, 12)
                .frame(height: 42)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            if !picked.isEmpty {
                Text(L10n.format("With %@", picked.sorted().compactMap(store.person).map(\.name).joined(separator: ", ")))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                    .padding(.top, 4)
            }
            VStack(spacing: 0) {
                ForEach(store.coworkers.filter { query.isEmpty || $0.name.localizedCaseInsensitiveContains(query) }) { person in
                    Button {
                        if picked.contains(person.id) {
                            picked.remove(person.id)
                        } else {
                            picked.insert(person.id)
                        }
                    } label: {
                        HStack(spacing: 12) {
                            Image(systemName: picked.contains(person.id) ? "checkmark.square.fill" : "square")
                                .font(.system(size: 18))
                                .foregroundStyle(picked.contains(person.id) ? VerbaColor.accent : VerbaColor.faint)
                            VerbaAvatar(person, size: 26, showsPresence: false)
                            Text(verbatim: person.name).font(.system(size: 15)).foregroundStyle(VerbaColor.text)
                            Spacer()
                        }
                        .frame(minHeight: 44)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                }
            }
            .padding(.horizontal, 10)
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
            .padding(.vertical, 8)
            if let problem {
                Text(verbatim: problem)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
            }
            HStack(spacing: 10) {
                Spacer()
                if isStarting {
                    ProgressView().controlSize(.small)
                }
                VerbaPrimaryButton(title: picked.count > 1 ? "Start group chat" : "Start chat", isCompact: true, action: start)
                    .disabled(picked.isEmpty || isStarting)
                    .opacity(picked.isEmpty || isStarting ? 0.5 : 1)
                    .accessibilityIdentifier("verba.newchat.start")
            }
            .padding(.top, 10)
        }
    }

    private func start() {
        isStarting = true
        problem = nil
        Task {
            let answer = await store.startChat(with: picked)
            isStarting = false
            if let chatID = answer.chatID {
                onOpen(chatID)
            } else {
                problem = answer.problem ?? L10n.text("The chat could not be started. Try again.")
            }
        }
    }
}

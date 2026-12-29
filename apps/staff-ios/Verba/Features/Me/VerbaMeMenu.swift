import SwiftUI

struct VerbaMeMenu: View {
    @Environment(AppRouter.self) private var router
    @Environment(VerbaTabs.self) private var tabs
    @Environment(AuthStore.self) private var authStore
    @Environment(ToastCenter.self) private var toasts
    @State private var showsPause = false
    @State private var showsWhatsNew = false
    private let store = VerbaStore.shared
    private let theme = ThemeStore.shared
    private let settings = VerbaSettings.shared
    private let pauseOptions: [(choice: VerbaDoNotDisturb, title: String)] = [
        (.thirtyMinutes, "For 30 minutes"), (.oneHour, "For 1 hour"), (.fourHours, "For 4 hours"), (.eightHours, "For 8 hours"), (.untilTurnedOff, "Until I turn it back on"),
    ]

    var body: some View {
        VerbaSheet {
            HStack(spacing: 12) {
                VerbaMeAvatar(person: store.me, size: 44, ringColour: VerbaColor.surface, showsPresence: false)
                VStack(alignment: .leading, spacing: 2) {
                    Text(verbatim: store.me.name)
                        .font(.system(size: 16, weight: .bold))
                        .foregroundStyle(VerbaColor.text)
                    HStack(spacing: 4) {
                        Circle().fill(settings.isDoNotDisturbOn || store.me.isQuiet ? VerbaColor.quiet : VerbaColor.online).frame(width: 7, height: 7)
                        Text(verbatim: presenceLine)
                    }
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
                }
            }
            VerbaSheetDivider()
            statusRow
            VerbaSheetDivider()
            if settings.isDoNotDisturbOn {
                VerbaSheetRow(systemImage: "bell", title: "Resume notifications") {
                    setDoNotDisturb(.off)
                }
            } else {
                pauseRows
            }
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "moon", title: theme.isDark ? "Light mode" : "Dark mode") {
                theme.mode = theme.isDark ? .light : .dark
            }
            VerbaSheetDivider()
            VerbaSheetRow(systemImage: "person", title: "Profile") {
                tabs.showsMeMenu = false
                router.open(ShellRoute.profile)
            }
            VerbaSheetRow(systemImage: "gearshape", title: "Settings") {
                tabs.showsMeMenu = false
                router.open(VerbaRoute.settings)
            }
            VerbaSheetRow(systemImage: "sparkles", title: "What's new") {
                showsWhatsNew = true
            }
            VerbaSheetRow(systemImage: "rectangle.portrait.and.arrow.right", title: "Sign out") {
                tabs.showsMeMenu = false
                Task { await authStore.signOut() }
            }
        }
        .sheet(isPresented: $showsWhatsNew) {
            VerbaWhatsNewSheet(onClose: { showsWhatsNew = false })
                .presentationDetents([.medium, .large])
                .presentationCornerRadius(16)
        }
    }

    private var presenceLine: String {
        guard settings.isDoNotDisturbOn else { return store.me.presenceLabel }
        let end = settings.doNotDisturb == .untilTurnedOff ? nil : settings.doNotDisturbUntil
        guard let moment = end.flatMap({ VerbaMeLines.moment($0) }) else {
            return L10n.text("Notifications paused until you turn them back on")
        }
        return L10n.format("Notifications paused until %@", moment)
    }

    @ViewBuilder
    private var statusRow: some View {
        let hasStatus = store.myStatusEmoji?.isEmpty == false || store.myStatusText?.isEmpty == false
        Button {
            tabs.showsMeMenu = false
            tabs.showsStatus = true
        } label: {
            HStack(spacing: 14) {
                if hasStatus {
                    Text(verbatim: store.myStatusEmoji?.isEmpty == false ? store.myStatusEmoji ?? "" : "💬")
                        .font(.system(size: 20))
                        .frame(width: 24)
                } else {
                    Image(systemName: "face.smiling").foregroundStyle(VerbaColor.muted).frame(width: 24)
                }
                VStack(alignment: .leading, spacing: 1) {
                    Text(verbatim: hasStatus ? store.myStatusText ?? "" : L10n.text("Set a status"))
                        .font(.system(size: 16, weight: hasStatus ? .semibold : .regular))
                        .foregroundStyle(VerbaColor.text)
                        .lineLimit(1)
                    if hasStatus, let until = statusUntilLine {
                        Text(verbatim: until)
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                Spacer()
            }
            .frame(minHeight: 46)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
    }

    private var statusUntilLine: String? {
        guard let until = store.myStatusUntil else {
            return store.myStatusClearAfter == .never ? L10n.text("until you clear it") : nil
        }
        guard let moment = VerbaMeLines.moment(until) else { return L10n.text("until you clear it") }
        return L10n.format("until %@", moment)
    }

    @ViewBuilder
    private var pauseRows: some View {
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
                ForEach(pauseOptions, id: \.choice) { option in
                    Button {
                        setDoNotDisturb(option.choice)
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
    }

    private func setDoNotDisturb(_ choice: VerbaDoNotDisturb) {
        tabs.showsMeMenu = false
        Task {
            if let failure = await store.setDoNotDisturb(choice) {
                toasts.show(failure, tone: .danger)
            } else {
                toasts.show(L10n.text(choice == .off ? "Notifications are on" : "Notifications paused"))
            }
        }
    }
}

enum VerbaMeLines {
    static func isUntilTurnedOff(_ end: Date, calendar: Calendar = .current) -> Bool {
        calendar.component(.year, from: end) >= 2099
    }

    @MainActor
    static func moment(_ end: Date, now: Date = .now, calendar: Calendar = .current) -> String? {
        guard !isUntilTurnedOff(end, calendar: calendar) else { return nil }
        let pattern = calendar.isDate(end, inSameDayAs: now) ? "HH:mm" : "EEE d MMM HH:mm"
        return DateTexts.text(end, pattern: pattern, locale: L10n.formatLocale)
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
    @State private var picked: [Int] = []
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
                FlowLayout(spacing: 8, lineSpacing: 8) {
                    ForEach(picked.compactMap(store.person)) { person in
                        pickedChip(person)
                    }
                }
                .padding(.top, 4)
            }
            VStack(spacing: 0) {
                ForEach(store.coworkers.filter { $0.id != VerbaStore.meID && (query.isEmpty || $0.name.localizedCaseInsensitiveContains(query)) }) { person in
                    let isPicked = picked.contains(person.id)
                    Button {
                        toggle(person.id)
                    } label: {
                        HStack(spacing: 12) {
                            VerbaAvatar(person, size: 36)
                                .overlay(alignment: .topTrailing) {
                                    if isPicked {
                                        Image(systemName: "checkmark")
                                            .font(.system(size: 9, weight: .bold))
                                            .foregroundStyle(.white)
                                            .frame(width: 16, height: 16)
                                            .background(VerbaColor.primary, in: Circle())
                                            .offset(x: 4, y: -4)
                                    }
                                }
                            VStack(alignment: .leading, spacing: 1) {
                                HStack(spacing: 4) {
                                    Text(verbatim: person.name).font(.system(size: 15)).foregroundStyle(VerbaColor.text).lineLimit(1)
                                    VerbaStatusEmoji(person: person, size: 12)
                                }
                                if let status = person.shownStatus {
                                    Text(verbatim: status).font(.system(size: 12)).foregroundStyle(VerbaColor.muted).lineLimit(1)
                                }
                            }
                            Spacer()
                        }
                        .frame(minHeight: 52)
                        .contentShape(Rectangle())
                    }
                    .buttonStyle(.plain)
                    .accessibilityAddTraits(isPicked ? .isSelected : [])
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

    private func toggle(_ personID: Int) {
        problem = nil
        if let index = picked.firstIndex(of: personID) {
            picked.remove(at: index)
        } else {
            picked.append(personID)
        }
    }

    private func pickedChip(_ person: VerbaPerson) -> some View {
        Button {
            toggle(person.id)
        } label: {
            HStack(spacing: 6) {
                VerbaAvatar(person, size: 22)
                Text(verbatim: person.firstName)
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.text)
                    .lineLimit(1)
                Image(systemName: "xmark")
                    .font(.system(size: 10, weight: .bold))
                    .foregroundStyle(VerbaColor.muted)
            }
            .padding(.leading, 4)
            .padding(.trailing, 10)
            .frame(minHeight: 32)
            .background(VerbaColor.surfaceSoft, in: Capsule())
            .overlay(Capsule().strokeBorder(VerbaColor.line))
            .contentShape(Capsule())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(Text(L10n.format("Remove %@", person.name)))
    }

    private func start() {
        isStarting = true
        problem = nil
        Task {
            let answer = await store.startChat(with: Set(picked))
            isStarting = false
            if let chatID = answer.chatID {
                onOpen(chatID)
            } else {
                problem = answer.problem ?? L10n.text("The chat could not be started. Try again.")
            }
        }
    }
}

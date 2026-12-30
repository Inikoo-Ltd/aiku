import AudioToolbox
import SwiftUI

enum VerbaSettingsPage: String, CaseIterable, Hashable, Sendable {
    case availability, notifications, messages, appearance, thisPhone, language, leavers, about

    static func shown(isVerbaAdmin: Bool) -> [VerbaSettingsPage] {
        allCases.filter { $0 != .leavers || isVerbaAdmin }
    }

    var title: String {
        switch self {
        case .availability: "Availability"
        case .notifications: "Notifications"
        case .messages: "Messages"
        case .appearance: "Appearance"
        case .thisPhone: "This phone"
        case .language: "Language"
        case .leavers: "People who left"
        case .about: "About Verba"
        }
    }

    var systemImage: String {
        switch self {
        case .availability: "circle.dashed"
        case .notifications: "bell"
        case .messages: "ellipsis.bubble"
        case .appearance: "paintbrush"
        case .thisPhone: "iphone"
        case .language: "globe"
        case .leavers: "archivebox"
        case .about: "info.circle"
        }
    }
}

struct VerbaSettingsView: View {
    @Environment(AppRouter.self) private var router

    var body: some View {
        VStack(spacing: 0) {
            VerbaPageHeader(title: "Settings", backLabel: "Back", isTop: true)
            ScrollView {
                VStack(spacing: 0) {
                    ForEach(VerbaSettingsPage.shown(isVerbaAdmin: VerbaStore.shared.isVerbaAdmin), id: \.self) { page in
                        Button {
                            router.open(VerbaRoute.settingsPage(page))
                        } label: {
                            HStack(spacing: 12) {
                                Image(systemName: page.systemImage)
                                    .font(.system(size: 17))
                                    .foregroundStyle(VerbaColor.muted)
                                    .frame(width: 24)
                                Text(L10n.text(page.title))
                                    .font(.system(size: 15))
                                    .foregroundStyle(VerbaColor.text)
                                Spacer()
                                Image(systemName: "chevron.right")
                                    .font(.system(size: 12, weight: .semibold))
                                    .foregroundStyle(VerbaColor.faint)
                            }
                            .padding(.horizontal, 16)
                            .frame(minHeight: 52)
                            .contentShape(Rectangle())
                            .overlay(alignment: .bottom) {
                                Rectangle().fill(VerbaColor.line).frame(height: 1)
                            }
                        }
                        .buttonStyle(.plain)
                        .accessibilityIdentifier("verba.settings.\(page.rawValue)")
                    }
                }
            }
        }
        .background(VerbaColor.surface)
        .verbaStatusBar(onDarkHeader: false)
        .task { await VerbaStore.shared.loadAccountSettings() }
    }
}

struct VerbaSettingsPageView: View {
    let page: VerbaSettingsPage
    @Environment(ToastCenter.self) private var toasts
    private let store = VerbaStore.shared

    var body: some View {
        VStack(spacing: 0) {
            VerbaPageHeader(title: page.title, backLabel: "Settings")
            ScrollView {
                VStack(alignment: .leading, spacing: 10) {
                    switch page {
                    case .availability: VerbaAvailabilitySettings()
                    case .notifications: VerbaNotificationSettings()
                    case .messages: VerbaMessageSettings()
                    case .appearance: VerbaAppearanceSettings()
                    case .thisPhone: VerbaThisPhoneSettings()
                    case .language: VerbaLanguageSettings()
                    case .leavers: VerbaLeaverChatsSettings()
                    case .about: VerbaAboutSettings()
                    }
                }
                .padding(16)
                .frame(maxWidth: .infinity, alignment: .leading)
            }
            .scrollDismissesKeyboard(.interactively)
        }
        .background(VerbaColor.surface)
        .verbaStatusBar(onDarkHeader: false)
        .onChange(of: store.settingsProblem) { _, problem in
            if let problem {
                toasts.show(problem.text, tone: .danger)
            }
        }
    }
}

struct VerbaPageHeader: View {
    let title: String
    var backLabel = "Back"
    var isTop = false
    @Environment(AppRouter.self) private var router

    var body: some View {
        HStack(spacing: 6) {
            VerbaIconButton(systemName: "arrow.left", label: backLabel, tint: VerbaColor.text) {
                router.back()
            }
            Text(L10n.text(title))
                .font(.system(size: isTop ? 22 : 20, weight: .black))
                .foregroundStyle(VerbaColor.text)
                .accessibilityAddTraits(.isHeader)
            Spacer()
        }
        .padding(.leading, 2)
        .padding(.trailing, 12)
        .frame(height: 56)
        .overlay(alignment: .bottom) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }
}

struct VerbaCheckRow: View {
    let title: String
    var subtitle: String?
    @Binding var isOn: Bool

    var body: some View {
        Button {
            isOn.toggle()
        } label: {
            HStack(alignment: .top, spacing: 12) {
                VerbaCheckbox(isOn: isOn)
                    .padding(.top, 3)
                VStack(alignment: .leading, spacing: 2) {
                    Text(L10n.text(title))
                        .font(.system(size: 15))
                        .foregroundStyle(VerbaColor.text)
                    if let subtitle {
                        Text(L10n.text(subtitle))
                            .font(.system(size: 13))
                            .foregroundStyle(VerbaColor.muted)
                    }
                }
                Spacer(minLength: 0)
            }
            .padding(.vertical, 6)
            .frame(minHeight: 44)
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }
}

struct VerbaCheckbox: View {
    let isOn: Bool

    var body: some View {
        RoundedRectangle(cornerRadius: 4)
            .fill(isOn ? VerbaColor.accent : .clear)
            .overlay(RoundedRectangle(cornerRadius: 4).strokeBorder(isOn ? VerbaColor.accent : VerbaColor.faint, lineWidth: 1.5))
            .overlay {
                if isOn {
                    Image(systemName: "checkmark").font(.system(size: 11, weight: .bold)).foregroundStyle(.white)
                }
            }
            .frame(width: 18, height: 18)
    }
}

struct VerbaChoiceChip: View {
    let title: String
    let isOn: Bool
    var systemImage: String?
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            HStack(spacing: 5) {
                if let systemImage {
                    Image(systemName: systemImage)
                }
                Text(L10n.text(title))
            }
            .font(.system(size: 13, weight: isOn ? .bold : .regular))
            .foregroundStyle(VerbaColor.text)
            .padding(.horizontal, 12)
            .frame(minHeight: 36)
            .background(isOn ? VerbaColor.accentSoft : VerbaColor.surface, in: RoundedRectangle(cornerRadius: 8))
            .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(isOn ? VerbaColor.accent : VerbaColor.lineStrong, lineWidth: isOn ? 2 : 1))
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }
}

struct VerbaSettingsHeading: View {
    let title: String
    var isFirst = false

    var body: some View {
        VStack(alignment: .leading, spacing: 0) {
            if !isFirst {
                Rectangle().fill(VerbaColor.line).frame(height: 1).padding(.top, 14).padding(.bottom, 18)
            }
            Text(L10n.text(title))
                .font(.system(size: 15, weight: .black))
                .foregroundStyle(VerbaColor.text)
                .accessibilityAddTraits(.isHeader)
        }
    }
}

struct VerbaSettingsNote: View {
    let text: String

    var body: some View {
        Text(L10n.text(text))
            .font(.system(size: 13))
            .foregroundStyle(VerbaColor.muted)
            .fixedSize(horizontal: false, vertical: true)
    }
}

struct VerbaSwatch: View {
    let hex: UInt32
    let isOn: Bool
    let label: String
    let action: () -> Void

    var body: some View {
        Button(action: action) {
            Circle()
                .fill(Color(hex: hex))
                .overlay(Circle().strokeBorder(VerbaColor.lineStrong))
                .frame(width: 28, height: 28)
                .padding(3)
                .overlay(Circle().strokeBorder(isOn ? VerbaColor.accent : .clear, lineWidth: 2))
                .frame(width: 44, height: 44)
                .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(label)
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }
}

private struct VerbaAvailabilitySettings: View {
    @Environment(ToastCenter.self) private var toasts
    @State private var emoji: String?
    @State private var text = ""
    @State private var clearAfter: VerbaClearAfter = .today
    @State private var pickedUntil = Date().addingTimeInterval(3600)
    @State private var isDurationPicked = false
    @State private var doNotDisturb: VerbaDoNotDisturb = .off
    @State private var hasQuietHours = false
    @State private var quietFrom = Date()
    @State private var quietTo = Date()
    private let store = VerbaStore.shared
    private let settings = VerbaSettings.shared
    private let presets: [(emoji: String, text: String, clearAfter: VerbaClearAfter)] = [
        ("📅", "In a meeting", .oneHour),
        ("🍽️", "At lunch", .oneHour),
        ("🏠", "Working from home", .today),
        ("🤒", "Off sick", .today),
    ]

    var body: some View {
        VerbaSettingsHeading(title: "Status", isFirst: true)
        VerbaSettingsNote(text: "Shown next to your name, so people know what you are up to.")
        HStack(spacing: 8) {
            VerbaStatusEmojiButton(emoji: $emoji)
            TextField(L10n.text("What's your status?"), text: $text)
                .font(.system(size: 15))
            if !text.isEmpty || emoji != nil {
                Button {
                    text = ""
                    emoji = nil
                } label: {
                    Image(systemName: "xmark.circle.fill").foregroundStyle(VerbaColor.faint)
                        .frame(width: 32, height: 44)
                }
                .buttonStyle(.plain)
                .accessibilityLabel("Clear status")
            }
        }
        .padding(.leading, 4)
        .padding(.trailing, 12)
        .frame(height: 44)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        Text("Clear after").font(.system(size: 13, weight: .bold)).foregroundStyle(VerbaColor.muted)
        FlowLayout(spacing: 6, lineSpacing: 6) {
            ForEach(VerbaClearAfter.allCases, id: \.self) { option in
                VerbaChoiceChip(title: option.title, isOn: clearAfter == option) {
                    clearAfter = option
                    isDurationPicked = true
                }
            }
        }
        if clearAfter == .pick {
            VerbaStatusUntilPicker(until: $pickedUntil)
        }
        VStack(spacing: 0) {
            ForEach(presets, id: \.text) { preset in
                Button {
                    emoji = preset.emoji
                    text = L10n.text(preset.text)
                    clearAfter = preset.clearAfter
                    isDurationPicked = true
                } label: {
                    HStack(spacing: 12) {
                        Text(verbatim: preset.emoji).font(.system(size: 17))
                        Text(L10n.text(preset.text)).font(.system(size: 15)).foregroundStyle(VerbaColor.text)
                        Spacer()
                        Text(L10n.text(preset.clearAfter.title)).font(.system(size: 13)).foregroundStyle(VerbaColor.muted)
                    }
                    .frame(minHeight: 44)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
            }
        }
        HStack {
            Spacer()
            VerbaPrimaryButton(title: "Save status", isCompact: true) {
                let trimmed = text.trimmingCharacters(in: .whitespaces)
                Task {
                    if let failure = await store.setStatus(emoji: emoji, text: trimmed.isEmpty ? nil : trimmed, clearAfter: clearAfter, pickedUntil: pickedUntil, isDurationPicked: isDurationPicked) {
                        toasts.show(failure, tone: .danger)
                    } else {
                        isDurationPicked = false
                        settings.statusClearAfter = clearAfter
                        toasts.show(trimmed.isEmpty && emoji == nil ? L10n.text("Status cleared") : L10n.text("Status saved"))
                    }
                }
            }
        }
        VerbaSettingsHeading(title: "Do not disturb")
        VerbaSettingsNote(text: settings.isDoNotDisturbOn ? doNotDisturbLine : "Notifications are on")
        FlowLayout(spacing: 6, lineSpacing: 6) {
            ForEach(VerbaDoNotDisturb.allCases, id: \.self) { option in
                VerbaChoiceChip(title: option.title, isOn: doNotDisturb == option) {
                    let previous = doNotDisturb
                    doNotDisturb = option
                    Task {
                        if let failure = await store.setDoNotDisturb(option) {
                            doNotDisturb = previous
                            toasts.show(failure, tone: .danger)
                        } else {
                            doNotDisturb = settings.isDoNotDisturbOn ? settings.doNotDisturb : .off
                        }
                    }
                }
            }
        }
        VerbaCheckRow(title: "Quiet hours every day", subtitle: "No ringing, pop-ups or phone alerts. Messages still arrive.", isOn: $hasQuietHours)
        if hasQuietHours {
            HStack(spacing: 8) {
                Text("From").font(.system(size: 14)).foregroundStyle(VerbaColor.muted)
                DatePicker("Quiet hours start", selection: $quietFrom, displayedComponents: .hourAndMinute)
                    .labelsHidden()
                Text("to").font(.system(size: 14)).foregroundStyle(VerbaColor.muted)
                DatePicker("Quiet hours end", selection: $quietTo, displayedComponents: .hourAndMinute)
                    .labelsHidden()
                Spacer()
            }
            .environment(\.locale, L10n.formatLocale)
        }
        HStack {
            Spacer()
            VerbaPrimaryButton(title: "Save", isCompact: true) {
                let isOn = hasQuietHours
                Task {
                    if let failure = await store.setQuietHours(fromMinutes: isOn ? Self.minutes(of: quietFrom) : nil, toMinutes: isOn ? Self.minutes(of: quietTo) : nil) {
                        toasts.show(failure, tone: .danger)
                    } else {
                        toasts.show(L10n.text(isOn ? "Quiet hours saved" : "Quiet hours turned off"))
                    }
                }
            }
        }
        .onAppear(perform: load)
    }

    private var doNotDisturbLine: String {
        guard let until = settings.doNotDisturbUntil else { return L10n.text("Notifications are paused until you turn them back on") }
        let formatter = DateFormatter()
        formatter.locale = L10n.formatLocale
        formatter.dateFormat = "HH:mm"
        return L10n.format("Notifications are paused until %@", formatter.string(from: until))
    }

    private func load() {
        emoji = store.myStatusEmoji
        text = store.myStatusText ?? ""
        clearAfter = store.myStatusClearAfter ?? settings.statusClearAfter
        pickedUntil = store.myStatusUntil.flatMap { $0 > .now ? $0 : nil } ?? Date().addingTimeInterval(3600)
        isDurationPicked = false
        doNotDisturb = settings.isDoNotDisturbOn ? settings.doNotDisturb : .off
        hasQuietHours = settings.hasQuietHours
        quietFrom = Self.date(atMinutes: settings.quietFromMinutes)
        quietTo = Self.date(atMinutes: settings.quietToMinutes)
    }

    private static func minutes(of date: Date) -> Int {
        let parts = Calendar.current.dateComponents([.hour, .minute], from: date)
        return (parts.hour ?? 0) * 60 + (parts.minute ?? 0)
    }

    private static func date(atMinutes minutes: Int) -> Date {
        Calendar.current.date(bySettingHour: minutes / 60, minute: minutes % 60, second: 0, of: Date()) ?? Date()
    }
}

private struct VerbaNotificationSettings: View {
    @Bindable private var settings = VerbaSettings.shared
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSettingsHeading(title: "Phone and web push for", isFirst: true)
        VerbaCheckRow(title: "Notifications on this phone", subtitle: "Also when Aiku is closed. Calls still ring.", isOn: $settings.showsPushOnThisPhone)
        VerbaCheckRow(title: "Verbs", subtitle: "A colleague writes to you alone", isOn: push(.direct, settings.pushForVerbs))
        VerbaCheckRow(title: "Group chats", subtitle: "Every message of the groups and teams you are in, except the ones you muted", isOn: push(.group, settings.pushForGroups))
        VerbaCheckRow(title: "Mentions", subtitle: "Somebody writes @ and your name, in any chat", isOn: push(.mention, settings.pushForMentions))
        VerbaSettingsNote(text: "The notification says who wrote to you, never what.")
        VerbaSettingsHeading(title: "Pop-ups on this phone")
        VerbaSettingsNote(text: "Only for this phone. Your web and desktop settings stay as they are.")
        VerbaCheckRow(title: "Show a pop-up for new messages", isOn: $settings.showsPopUps)
        HStack(spacing: 10) {
            Text("Sound").font(.system(size: 13, weight: .bold)).foregroundStyle(VerbaColor.muted)
            Menu {
                ForEach(VerbaSettings.popUpSounds, id: \.self) { sound in
                    Button(L10n.text(sound)) { settings.popUpSound = sound }
                }
            } label: {
                HStack(spacing: 10) {
                    Text(L10n.text(settings.popUpSound)).foregroundStyle(VerbaColor.text)
                    Image(systemName: "chevron.down").font(.system(size: 11)).foregroundStyle(VerbaColor.muted)
                }
                .font(.system(size: 14))
                .padding(.horizontal, 12)
                .frame(minWidth: 110, minHeight: 36, alignment: .leading)
                .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
            }
            .accessibilityLabel("Pop-up sound")
            VerbaSecondaryButton(title: "Try it", systemImage: "speaker.wave.2") {
                playSound()
            }
            .disabled(settings.popUpSound == "None")
            .opacity(settings.popUpSound == "None" ? 0.5 : 1)
        }
        .disabled(!settings.showsPopUps)
        .opacity(settings.showsPopUps ? 1 : 0.5)
    }

    private func push(_ kind: VerbaPushKind, _ isOn: Bool) -> Binding<Bool> {
        Binding(get: { isOn }, set: { store.changeSetting(.push(kind, $0)) })
    }

    private func playSound() {
        VerbaPopUpSound.play(settings.popUpSound)
    }
}

private struct VerbaMessageSettings: View {
    @Bindable private var settings = VerbaSettings.shared
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSettingsHeading(title: "Message box", isFirst: true)
        ForEach(VerbaComposerMode.allCases, id: \.self) { mode in
            VerbaCheckRow(title: mode.title, subtitle: mode.detail, isOn: Binding(get: { settings.composerMode == mode }, set: { _ in store.changeSetting(.composerMode(mode)) }))
        }
        VerbaCheckRow(title: "Send pictures and files on drop", subtitle: "On the phone: as soon as you pick them.", isOn: Binding(get: { settings.sendsFilesOnDrop }, set: { store.changeSetting(.sendsFilesOnDrop($0)) }))
        VerbaCheckRow(title: "Translate messages into my language", subtitle: "Messages from others show in your language. Tap Show original under one to read what was written.", isOn: Binding(get: { settings.translatesMessages }, set: { store.changeSetting(.translatesMessages($0)) }))
    }
}

private struct VerbaThisPhoneSettings: View {
    @Bindable private var settings = VerbaSettings.shared

    var body: some View {
        VerbaCheckRow(title: "Show unread count on the app icon", isOn: $settings.showsUnreadOnIcon)
        VerbaCheckRow(title: "Ring for calls even when Verba is closed", isOn: $settings.ringsWhenClosed)
        VerbaSettingsNote(text: "Desktop's “Open Verba when I sign in to this computer”, the tray and Ctrl+Shift+V have no phone version. Calls ring through the phone's own call screen.")
    }
}

private struct VerbaLeaverChatsSettings: View {
    @Environment(ToastCenter.self) private var toasts
    @State private var leavers: [VerbaAPILeaverWithChats]?
    @State private var confirming: VerbaAPILeaverWithChats?
    @State private var archivingID: Int?
    private let store = VerbaStore.shared

    var body: some View {
        VerbaSettingsHeading(title: "Chats of people who left", isFirst: true)
        VerbaSettingsNote(text: "People whose aiku account is switched off but who still have chats. Archiving hides their direct chats for everyone in them and takes them off group chats and V·Desks. No message is deleted.")
        Group {
            if let leavers {
                if leavers.isEmpty {
                    VerbaSettingsNote(text: "Nobody who left still has chats.")
                } else {
                    VStack(spacing: 0) {
                        ForEach(leavers) { leaver in
                            row(leaver)
                        }
                    }
                }
            } else {
                VerbaSettingsNote(text: "Loading…")
            }
        }
        .padding(.top, 6)
        .task { await load() }
        .aikuConfirm(
            L10n.format("Archive the chats of %@?", confirming.map(store.shownName(of:)) ?? ""),
            isPresented: Binding(get: { confirming != nil }, set: { if !$0 { confirming = nil } }),
            message: L10n.text("Their direct chats leave everyone's list, and they leave every group chat and V·Desk they are still in. A new message in a direct chat brings it back."),
            confirmTitle: "Archive chats",
            isDestructive: true,
            onConfirm: archiveConfirmed
        )
    }

    private func row(_ leaver: VerbaAPILeaverWithChats) -> some View {
        HStack(spacing: 10) {
            VStack(alignment: .leading, spacing: 2) {
                Text(verbatim: store.shownName(of: leaver))
                    .font(.system(size: 15, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                Text(verbatim: detail(of: leaver))
                    .font(.system(size: 12))
                    .foregroundStyle(VerbaColor.muted)
            }
            Spacer(minLength: 8)
            Button {
                confirming = leaver
            } label: {
                Text(L10n.text(archivingID == leaver.id ? "Archiving…" : "Archive chats"))
                    .font(.system(size: 13, weight: .semibold))
                    .foregroundStyle(VerbaColor.badge)
                    .padding(.horizontal, 12)
                    .frame(minHeight: 44)
                    .overlay(RoundedRectangle(cornerRadius: 8).stroke(VerbaColor.badge.opacity(0.5), lineWidth: 1))
            }
            .buttonStyle(.plain)
            .disabled(archivingID != nil)
        }
        .padding(.vertical, 10)
        .overlay(alignment: .bottom) {
            Rectangle().fill(VerbaColor.line).frame(height: 1)
        }
    }

    private func detail(of leaver: VerbaAPILeaverWithChats) -> String {
        let counts = [
            (leaver.directChats ?? 0) > 0 ? L10n.format("%lld direct chats", leaver.directChats ?? 0) : nil,
            (leaver.groupChats ?? 0) > 0 ? L10n.format("%lld group chats or V·Desks", leaver.groupChats ?? 0) : nil,
        ].compactMap { $0 }
        return ([leaver.username.map { "@\($0)" }].compactMap { $0 } + counts).joined(separator: " · ")
    }

    private func load() async {
        do {
            leavers = try await store.leaversWithChats()
        } catch {
            if !error.isCancellation {
                leavers = []
                toasts.show(error.localizedDescription, tone: .danger)
            }
        }
    }

    private func archiveConfirmed() {
        guard let leaver = confirming else { return }
        confirming = nil
        archivingID = leaver.id
        Task {
            do {
                try await store.archiveChats(of: leaver)
                leavers = leavers?.filter { $0.id != leaver.id }
                toasts.show(L10n.format("The chats of %@ are archived.", store.shownName(of: leaver)), tone: .success)
            } catch {
                toasts.show(error.localizedDescription, tone: .danger)
            }
            archivingID = nil
        }
    }
}

private struct VerbaLanguageSettings: View {
    @Environment(ToastCenter.self) private var toasts
    @State private var query = ""
    private let languages = LanguageStore.shared

    var body: some View {
        VerbaSettingsNote(text: "Verba, and the messages aiku sends you, use this language. It is saved on this phone and on your account.")
        Text("Language").font(.system(size: 13, weight: .bold)).foregroundStyle(VerbaColor.text).padding(.top, 4)
        HStack {
            Text(verbatim: languages.current.nativeName).foregroundStyle(VerbaColor.text)
            Spacer()
            Image(systemName: "globe").foregroundStyle(VerbaColor.muted)
        }
        .font(.system(size: 15))
        .padding(.horizontal, 12)
        .frame(height: 44)
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
        HStack(spacing: 8) {
            Image(systemName: "magnifyingglass").foregroundStyle(VerbaColor.faint)
            TextField(L10n.text("Find language…"), text: $query)
                .font(.system(size: 15))
                .autocorrectionDisabled()
        }
        .padding(.horizontal, 12)
        .frame(height: 42)
        .background(VerbaColor.surfaceSoft, in: RoundedRectangle(cornerRadius: 8))
        VStack(spacing: 0) {
            ForEach(shown) { language in
                Button {
                    choose(language)
                } label: {
                    HStack(spacing: 10) {
                        Text(verbatim: label(for: language))
                            .font(.system(size: 15, weight: language.id == languages.languageID ? .bold : .regular))
                            .foregroundStyle(VerbaColor.text)
                        Spacer()
                        if language.id == languages.languageID {
                            Image(systemName: "checkmark").foregroundStyle(VerbaColor.accent)
                        }
                    }
                    .padding(.horizontal, 12)
                    .frame(minHeight: 44)
                    .background(language.id == languages.languageID ? VerbaColor.accentSoft : .clear)
                    .contentShape(Rectangle())
                }
                .buttonStyle(.plain)
                .accessibilityAddTraits(language.id == languages.languageID ? .isSelected : [])
            }
        }
        .clipShape(RoundedRectangle(cornerRadius: 8))
        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.line))
    }

    private var shown: [AppLanguage] {
        let trimmed = query.trimmingCharacters(in: .whitespaces)
        guard !trimmed.isEmpty else { return AppLanguages.all }
        return AppLanguages.all.filter {
            $0.nativeName.localizedCaseInsensitiveContains(trimmed) || $0.englishName.localizedCaseInsensitiveContains(trimmed) || $0.id.hasPrefix(trimmed.lowercased())
        }
    }

    private func label(for language: AppLanguage) -> String {
        language.nativeName == language.englishName ? language.nativeName : "\(language.nativeName) · \(language.englishName)"
    }

    private func choose(_ language: AppLanguage) {
        guard language.id != languages.languageID else { return }
        languages.select(language.id)
        if languages.isTranslated(language.id) {
            toasts.show(L10n.format("Language set to %@", language.nativeName))
        } else {
            toasts.show("\(language.nativeName) saved · the app stays in English until translations arrive", tone: .info)
        }
    }
}

private struct VerbaAboutSettings: View {
    @State private var showsWhatsNew = false
    private let appVersions = AppVersionStore.shared

    var body: some View {
        HStack(spacing: 14) {
            Image("AppLogo")
                .resizable()
                .scaledToFit()
                .frame(width: 56, height: 56)
                .clipShape(RoundedRectangle(cornerRadius: 12))
                .accessibilityLabel("Verba app icon")
            VStack(alignment: .leading, spacing: 2) {
                Text("Verba for iPhone").font(.system(size: 17, weight: .black)).foregroundStyle(VerbaColor.text)
                Text(L10n.format("Version %@", Self.installedVersion)).font(.system(size: 13)).foregroundStyle(VerbaColor.muted)
            }
        }
        if case .available(_, let latestVersionName, let updateURL) = appVersions.update {
            HStack(spacing: 10) {
                Text(updateURL == nil
                    ? L10n.format("Verba %@ is available. Ask your supervisor to install it.", latestVersionName)
                    : L10n.format("Verba %@ is ready to install.", latestVersionName))
                    .font(.system(size: 14))
                    .foregroundStyle(VerbaColor.text)
                Spacer(minLength: 4)
                if let updateURL {
                    VerbaUpdateButton(updateURL: updateURL)
                }
            }
            .padding(12)
            .background(VerbaColor.successSoft, in: RoundedRectangle(cornerRadius: 10))
        }
        VerbaSettingsHeading(title: "What's new")
        VerbaSecondaryButton(title: "Open what's new", systemImage: "sparkles") { showsWhatsNew = true }
        ForEach(VerbaReleases.notes) { note in
            VStack(alignment: .leading, spacing: 3) {
                Text(L10n.text(note.headline)).font(.system(size: 15, weight: .bold)).foregroundStyle(VerbaColor.text)
                Text(verbatim: releaseLine(note)).font(.system(size: 12)).foregroundStyle(VerbaColor.muted)
                ForEach(note.highlights, id: \.self) { line in
                    Label(L10n.text(line), systemImage: "circle.fill")
                        .labelStyle(VerbaBulletLabelStyle())
                        .font(.system(size: 14))
                        .foregroundStyle(VerbaColor.textSoft)
                }
            }
            .padding(.top, 8)
        }
        .sheet(isPresented: $showsWhatsNew) {
            VerbaWhatsNewSheet(onClose: { showsWhatsNew = false })
                .presentationDetents([.medium, .large])
                .presentationCornerRadius(16)
        }
    }

    private func releaseLine(_ note: VerbaReleaseNote) -> String {
        var parts = [note.version, note.date]
        if note.version == Self.installedVersion || (note.version == VerbaReleases.latest.version && !VerbaReleases.notes.contains { $0.version == Self.installedVersion }) {
            parts.append(L10n.text("You have this one"))
        }
        return parts.joined(separator: " · ")
    }

    static var installedVersion: String {
        Bundle.main.object(forInfoDictionaryKey: "CFBundleShortVersionString") as? String ?? VerbaReleases.latest.version
    }
}

struct VerbaBulletLabelStyle: LabelStyle {
    func makeBody(configuration: Configuration) -> some View {
        HStack(alignment: .firstTextBaseline, spacing: 8) {
            configuration.icon.font(.system(size: 5)).foregroundStyle(VerbaColor.faint)
            configuration.title
        }
    }
}

private struct VerbaAppearanceSettings: View {
    private let settings = VerbaSettings.shared
    private let store = VerbaStore.shared
    private let theme = ThemeStore.shared
    private let columns = [GridItem(.flexible(), spacing: 8), GridItem(.flexible(), spacing: 8), GridItem(.flexible(), spacing: 8)]
    @State private var hexDraft = ""

    var body: some View {
        VerbaAppearancePreview()
        VerbaSettingsHeading(title: "Theme")
        FlowLayout(spacing: 6, lineSpacing: 6) {
            VerbaChoiceChip(title: "System", isOn: theme.mode == .system, systemImage: "iphone") { theme.mode = .system }
            VerbaChoiceChip(title: "Light", isOn: theme.mode == .light, systemImage: "sun.max") { theme.mode = .light }
            VerbaChoiceChip(title: "Dark", isOn: theme.mode == .dark, systemImage: "moon") { theme.mode = .dark }
        }
        VerbaSettingsHeading(title: "Sidebar colour")
        LazyVGrid(columns: columns, spacing: 8) {
            ForEach(settings.offeredSidebarThemes) { option in
                sidebarTile(option)
            }
        }
        VerbaSettingsHeading(title: "Wallpaper pattern")
        FlowLayout(spacing: 6, lineSpacing: 6) {
            ForEach(wallpaperPatterns, id: \.self) { pattern in
                VerbaChoiceChip(title: pattern.title, isOn: settings.wallpaperPattern == pattern) { store.changeSetting(.wallpaperPattern(pattern)) }
            }
        }
        VerbaSettingsHeading(title: "Wallpaper colour")
        FlowLayout(spacing: 0, lineSpacing: 0) {
            VerbaSwatch(hex: VerbaSettings.plainWallpaperHex, isOn: settings.wallpaperHex == VerbaSettings.plainWallpaperHex, label: L10n.text("Wallpaper colour")) {
                store.changeSetting(.wallpaperColour(key: VerbaSettings.noWallpaperKey, hex: VerbaSettings.plainWallpaperHex))
            }
            ForEach(store.wallpaperColours, id: \.key) { colour in
                if let hex = VerbaChatWallpaper.hex(colour.hex) {
                    VerbaSwatch(hex: hex, isOn: settings.wallpaperHex == hex, label: L10n.text("Wallpaper colour")) {
                        store.changeSetting(.wallpaperColour(key: colour.key, hex: hex))
                    }
                }
            }
        }
        VerbaSettingsHeading(title: "Message style")
        FlowLayout(spacing: 6, lineSpacing: 6) {
            ForEach(VerbaMessageStyle.allCases, id: \.self) { style in
                VerbaChoiceChip(title: style.title, isOn: settings.messageStyle == style) { store.changeSetting(.messageStyle(style)) }
            }
        }
        VerbaSettingsHeading(title: "My own chat")
        FlowLayout(spacing: 6, lineSpacing: 6) {
            ForEach(VerbaOwnSide.allCases, id: \.self) { side in
                VerbaChoiceChip(title: side.title, isOn: settings.ownSide == side) { store.changeSetting(.ownSide(side)) }
            }
        }
        .disabled(settings.messageStyle != .bubbles)
        .opacity(settings.messageStyle == .bubbles ? 1 : 0.5)
        VerbaSettingsNote(text: "Only with Bubbles.")
        VerbaSettingsHeading(title: "Bubble colour")
        VStack(alignment: .leading, spacing: 8) {
            HStack(spacing: 6) {
                VerbaChoiceChip(title: "Follow theme", isOn: settings.bubbleHex == nil) { store.changeSetting(.bubbleHex(nil)) }
                VerbaChoiceChip(title: "Custom colour", isOn: settings.bubbleHex != nil) {
                    if settings.bubbleHex == nil {
                        store.changeSetting(.bubbleHex(VerbaSettings.bubbleColours[0]))
                    }
                }
            }
            if settings.bubbleHex != nil {
                FlowLayout(spacing: 0, lineSpacing: 0) {
                    ForEach(bubbleColours, id: \.self) { hex in
                        VerbaSwatch(hex: hex, isOn: settings.bubbleHex == hex, label: L10n.format("Use %@", VerbaSettings.hexText(hex))) { store.changeSetting(.bubbleHex(hex)) }
                    }
                }
                HStack(spacing: 10) {
                    Text("Any colour").font(.system(size: 14)).foregroundStyle(VerbaColor.text)
                    TextField("", text: $hexDraft, prompt: Text(verbatim: "#DCFCE7"))
                        .font(.system(size: 15).monospaced())
                        .textInputAutocapitalization(.characters)
                        .autocorrectionDisabled()
                        .padding(.horizontal, 10)
                        .frame(width: 130, height: 40)
                        .overlay(RoundedRectangle(cornerRadius: 8).strokeBorder(VerbaColor.lineStrong))
                        .onChange(of: hexDraft) { _, typed in
                            if typed.count > 7 {
                                hexDraft = String(typed.prefix(7))
                            }
                            if let hex = VerbaSettings.normalisedHex(hexDraft), hex != settings.bubbleHex {
                                store.changeSetting(.bubbleHex(hex))
                            }
                        }
                    if let hex = VerbaSettings.normalisedHex(hexDraft) {
                        Circle()
                            .fill(Color(hex: hex))
                            .overlay(Circle().strokeBorder(VerbaColor.lineStrong))
                            .frame(width: 28, height: 28)
                            .accessibilityHidden(true)
                    }
                }
            }
        }
        .disabled(settings.messageStyle != .bubbles)
        .opacity(settings.messageStyle == .bubbles ? 1 : 0.5)
        .onAppear {
            if let hex = settings.bubbleHex, !VerbaSettings.bubbleColours.contains(hex) {
                hexDraft = VerbaSettings.hexText(hex)
            }
        }
    }

    private var wallpaperPatterns: [VerbaWallpaperPattern] {
        [.plain] + store.wallpaperPatterns.compactMap { VerbaWallpaperPattern(rawValue: $0.key) }
    }

    private var bubbleColours: [UInt32] {
        guard let own = settings.bubbleHex, !VerbaSettings.bubbleColours.contains(own) else { return VerbaSettings.bubbleColours }
        return VerbaSettings.bubbleColours + [own]
    }

    private func sidebarTile(_ option: VerbaSidebarTheme) -> some View {
        let isOn = settings.sidebarTheme == option
        return Button {
            store.changeSetting(.sidebarTheme(option))
        } label: {
            VStack(alignment: .leading, spacing: 5) {
                HStack(spacing: 0) {
                    Rectangle()
                        .fill(Color(hex: option.sidebarHex))
                        .frame(width: 44)
                        .overlay(alignment: .leading) {
                            RoundedRectangle(cornerRadius: 2).fill(Color(hex: option.accentHex)).frame(width: 5, height: 16).padding(.leading, 6)
                        }
                    Rectangle().fill(Color.white).frame(maxWidth: .infinity)
                }
                .frame(height: 36)
                .clipShape(RoundedRectangle(cornerRadius: 6))
                .overlay(RoundedRectangle(cornerRadius: 6).strokeBorder(VerbaColor.line))
                Text(L10n.text(option.title))
                    .font(.system(size: 13, weight: .bold))
                    .foregroundStyle(VerbaColor.text)
                    .lineLimit(1)
            }
            .padding(6)
            .background(isOn ? VerbaColor.accentSoft : VerbaColor.surface, in: RoundedRectangle(cornerRadius: 10))
            .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(isOn ? VerbaColor.accent : VerbaColor.line))
            .overlay(alignment: .topTrailing) {
                if isOn {
                    Image(systemName: "checkmark")
                        .font(.system(size: 9, weight: .bold))
                        .foregroundStyle(.white)
                        .frame(width: 18, height: 18)
                        .background(VerbaColor.accent, in: Circle())
                        .offset(x: 6, y: -6)
                }
            }
            .contentShape(Rectangle())
        }
        .buttonStyle(.plain)
        .accessibilityLabel(L10n.text(option.title))
        .accessibilityAddTraits(isOn ? .isSelected : [])
    }
}

private struct VerbaAppearancePreview: View {
    private let settings = VerbaSettings.shared
    private let lines: [(initials: String, seed: Int, name: String, time: String, text: String, isMine: Bool)] = [
        ("DM", 4, "Dava", "9:02", "Morning! Is the Leeds order packed?", false),
        ("LP", 0, "Louis", "9:04", "Yes, it went out with the 9 o'clock van.", true),
        ("DM", 4, "Dava", "9:05", "Perfect, thanks 🙌", false),
    ]

    var body: some View {
        HStack(spacing: 0) {
            VStack(alignment: .leading, spacing: 6) {
                Text(verbatim: "Dava").font(.system(size: 11, weight: .bold)).foregroundStyle(VerbaColor.sidebarStrong)
                Text(verbatim: "# returns-team").font(.system(size: 10)).foregroundStyle(VerbaColor.sidebarText)
                Text(verbatim: "# warehouse").font(.system(size: 10)).foregroundStyle(VerbaColor.sidebarText)
                Spacer()
            }
            .padding(8)
            .frame(width: 96, alignment: .leading)
            .frame(maxHeight: .infinity)
            .background(VerbaColor.sidebar)
            VStack(alignment: .leading, spacing: 6) {
                ForEach(Array(lines.enumerated()), id: \.offset) { _, line in
                    previewLine(line)
                }
                Spacer(minLength: 0)
            }
            .padding(8)
            .frame(maxWidth: .infinity, maxHeight: .infinity, alignment: .topLeading)
            .background(VerbaWallpaper(pattern: settings.wallpaperPattern, colourHex: settings.wallpaperHex))
        }
        .frame(height: 150)
        .clipShape(RoundedRectangle(cornerRadius: 10))
        .overlay(RoundedRectangle(cornerRadius: 10).strokeBorder(VerbaColor.line))
        .accessibilityHidden(true)
    }

    @ViewBuilder
    private func previewLine(_ line: (initials: String, seed: Int, name: String, time: String, text: String, isMine: Bool)) -> some View {
        let isBubbles = settings.messageStyle == .bubbles
        let onRight = isBubbles && line.isMine && settings.ownSide == .right
        HStack(alignment: .top, spacing: 5) {
            if onRight {
                Spacer(minLength: 20)
            } else {
                VerbaAvatar(initials: line.initials, colourSeed: line.seed, size: 18)
            }
            VStack(alignment: .leading, spacing: 1) {
                if !onRight {
                    HStack(spacing: 4) {
                        Text(verbatim: line.name).font(.system(size: 10, weight: .bold))
                        Text(verbatim: line.time).font(.system(size: 9)).foregroundStyle(VerbaColor.faint)
                    }
                    .foregroundStyle(VerbaColor.text)
                }
                Text(verbatim: line.text).font(.system(size: 10)).foregroundStyle(VerbaColor.text).lineLimit(2)
            }
            .modifier(VerbaPreviewBubble(isOn: isBubbles, isMine: line.isMine))
            if !onRight {
                Spacer(minLength: 0)
            }
        }
    }
}

private struct VerbaPreviewBubble: ViewModifier {
    let isOn: Bool
    let isMine: Bool

    func body(content: Content) -> some View {
        if isOn {
            content.modifier(VerbaBubbleStyle(isMine: isMine))
        } else {
            content
        }
    }
}

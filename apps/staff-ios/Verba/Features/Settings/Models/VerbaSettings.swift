import Foundation
import Observation

enum VerbaSidebarTheme: String, CaseIterable, Identifiable, Sendable {
    case classic, light, sky, blush, sand, mint, dracula, nord, gruvbox, monokai, oneDark, solarized, midnight

    var id: String { rawValue }

    var title: String {
        switch self {
        case .classic: "Classic"
        case .light: "Light"
        case .sky: "Sky"
        case .blush: "Blush"
        case .sand: "Sand"
        case .mint: "Mint"
        case .dracula: "Dracula"
        case .nord: "Nord"
        case .gruvbox: "Gruvbox"
        case .monokai: "Monokai"
        case .oneDark: "One Dark"
        case .solarized: "Solarized"
        case .midnight: "Midnight"
        }
    }

    var serverKey: String { rawValue.lowercased() }

    init?(serverKey: String?) {
        guard let match = Self.allCases.first(where: { $0.serverKey == serverKey }) else { return nil }
        self = match
    }

    static func offered(_ keys: [String]) -> [VerbaSidebarTheme] {
        keys.isEmpty ? allCases : allCases.filter { keys.contains($0.serverKey) }
    }

    var sidebarHex: UInt32 {
        switch self {
        case .classic: 0x3F0E40
        case .light: 0xFFFFFF
        case .sky: 0xEEF6FB
        case .blush: 0xFDF2F6
        case .sand: 0xFAF6EE
        case .mint: 0xEFFAF4
        case .dracula: 0x282A36
        case .nord: 0x2E3440
        case .gruvbox: 0x282828
        case .monokai: 0x272822
        case .oneDark: 0x282C34
        case .solarized: 0x002B36
        case .midnight: 0x000000
        }
    }

    var railHex: UInt32 {
        switch self {
        case .classic: 0x2B0A2C
        case .light: 0xF1F0F4
        case .sky: 0xDCEBF5
        case .blush: 0xF7E1EA
        case .sand: 0xF0E8D8
        case .mint: 0xDDF2E6
        case .dracula: 0x21222C
        case .nord: 0x242933
        case .gruvbox: 0x1D2021
        case .monokai: 0x1E1F1C
        case .oneDark: 0x21252B
        case .solarized: 0x00212B
        case .midnight: 0x0B0B0F
        }
    }

    var accentHex: UInt32 {
        switch self {
        case .classic: 0x7C5CFF
        case .light: 0x4F46E5
        case .sky: 0x2563EB
        case .blush: 0xDB2777
        case .sand: 0xB45309
        case .mint: 0x059669
        case .dracula: 0xBD93F9
        case .nord: 0x88C0D0
        case .gruvbox: 0xD3869B
        case .monokai: 0xAE81FF
        case .oneDark: 0xC678DD
        case .solarized: 0x6C71C4
        case .midnight: 0x4A90E2
        }
    }

    var isLight: Bool {
        switch self {
        case .light, .sky, .blush, .sand, .mint: true
        default: false
        }
    }
}

enum VerbaWallpaperPattern: String, CaseIterable, Sendable {
    case plain, dots, waves, watercolour, snow

    var title: String {
        switch self {
        case .plain: "Plain"
        case .dots: "Dots"
        case .waves: "Waves"
        case .watercolour: "Watercolour"
        case .snow: "Snow"
        }
    }
}

enum VerbaMessageStyle: String, CaseIterable, Sendable {
    case rows, bubbles

    var title: String { self == .rows ? "Rows" : "Bubbles" }
}

enum VerbaOwnSide: String, CaseIterable, Sendable {
    case left, right

    var title: String { self == .left ? "Left" : "Right" }
}

enum VerbaComposerMode: String, CaseIterable, Sendable {
    case polishAndSend, polishWithAI

    var title: String { self == .polishAndSend ? "Polish & send" : "Polish with AI" }

    var detail: String { self == .polishAndSend ? "Corrects your message and sends it in one go" : "Corrects it so you can read it before you send" }

    var serverKey: String { self == .polishAndSend ? "polish_and_send" : "polish" }
}

enum VerbaPushKind: String, Sendable {
    case direct, group, mention
}

enum VerbaAccountChange: Sendable {
    case sidebarTheme(VerbaSidebarTheme)
    case wallpaperPattern(VerbaWallpaperPattern)
    case wallpaperColour(key: String, hex: UInt32)
    case messageStyle(VerbaMessageStyle)
    case ownSide(VerbaOwnSide)
    case bubbleHex(UInt32?)
    case composerMode(VerbaComposerMode)
    case sendsFilesOnDrop(Bool)
    case translatesMessages(Bool)
    case push(VerbaPushKind, Bool)

    var fields: [String: Any] {
        switch self {
        case .sidebarTheme(let theme): ["chat_theme": theme.serverKey]
        case .wallpaperPattern(let pattern): ["chat_wallpaper": ["pattern": pattern == .plain ? VerbaSettings.noWallpaperKey : pattern.rawValue]]
        case .wallpaperColour(let key, _): ["chat_wallpaper": ["colour": key]]
        case .messageStyle(let style): ["chat_wallpaper": ["style": style.rawValue]]
        case .ownSide(let side): ["chat_wallpaper": ["own_side": side.rawValue]]
        case .bubbleHex(let hex): ["chat_wallpaper": ["bubble_colour": hex.map { String(format: "#%06x", $0) } ?? "theme"]]
        case .composerMode(let mode): ["verba_polish_button": mode.serverKey]
        case .sendsFilesOnDrop(let isOn): ["verba_send_on_drop": isOn]
        case .translatesMessages(let isOn): ["chat_auto_translate": isOn]
        case .push(let kind, let isOn): ["chat_push": [kind.rawValue: isOn]]
        }
    }
}

enum VerbaClearAfter: String, CaseIterable, Sendable {
    case never, thirtyMinutes, oneHour, fourHours, today, pick

    var title: String {
        switch self {
        case .never: "Don't clear"
        case .thirtyMinutes: "30 min"
        case .oneHour: "1 hour"
        case .fourHours: "4 hours"
        case .today: "Today"
        case .pick: "Pick a time"
        }
    }

    var serverKey: String {
        switch self {
        case .never: "never"
        case .thirtyMinutes: "30"
        case .oneHour: "60"
        case .fourHours: "240"
        case .today: "today"
        case .pick: "pick"
        }
    }

    init?(serverKey: String?) {
        guard let match = Self.allCases.first(where: { $0.serverKey == serverKey }) else { return nil }
        self = match
    }

    func statusUntil(isDurationPicked: Bool, currentUntil: Date?, pickedUntil: Date?, now: Date = .now) -> Date? {
        if self == .never { return nil }
        if self == .pick { return pickedUntil }
        if !isDurationPicked, let currentUntil, currentUntil > now { return currentUntil }
        return until(from: now)
    }

    func until(from now: Date = .now) -> Date? {
        switch self {
        case .never, .pick: nil
        case .thirtyMinutes: now.addingTimeInterval(30 * 60)
        case .oneHour: now.addingTimeInterval(60 * 60)
        case .fourHours: now.addingTimeInterval(240 * 60)
        case .today: Calendar.current.date(bySettingHour: 23, minute: 59, second: 59, of: now)
        }
    }
}

enum VerbaDoNotDisturb: String, CaseIterable, Sendable {
    case off, thirtyMinutes, oneHour, fourHours, eightHours, untilTurnedOff

    var title: String {
        switch self {
        case .off: "Off"
        case .thirtyMinutes: "30 min"
        case .oneHour: "1 hour"
        case .fourHours: "4 hours"
        case .eightHours: "8 hours"
        case .untilTurnedOff: "Until I turn it off"
        }
    }

    var minutes: Int? {
        switch self {
        case .off, .untilTurnedOff: nil
        case .thirtyMinutes: 30
        case .oneHour: 60
        case .fourHours: 240
        case .eightHours: 480
        }
    }

    var focusMinutes: Int {
        switch self {
        case .off: 0
        case .untilTurnedOff: -1
        default: minutes ?? 0
        }
    }

    static func closest(toRemaining seconds: TimeInterval) -> VerbaDoNotDisturb {
        allCases.first { ($0.minutes ?? 0) * 60 >= Int(seconds) && $0.minutes != nil } ?? .eightHours
    }
}

struct VerbaReleaseNote: Identifiable, Hashable, Sendable {
    struct Item: Hashable, Sendable {
        let title: String
        let text: String
    }

    var id: String { version }
    let version: String
    let date: String
    let headline: String
    var highlights: [String] = []
    var added: [Item] = []
    var fixed: [Item] = []
}

enum VerbaReleases {
    static let notes: [VerbaReleaseNote] = [
        VerbaReleaseNote(
            version: "0.2.2",
            date: "25 Dec 2026",
            headline: "V·Desks you follow",
            highlights: ["Star a V·Desk to follow it", "No more red dot that never goes away"],
            added: [
                .init(title: "Follow with a star", text: "Private V·Desks, V·Teams and the ones you star are followed. The V·Desks tab shows in grey how many of them have new messages. Red is only for mentions."),
                .init(title: "Quiet public V·Desks", text: "A public V·Desk you do not follow shows a small dot when it has new messages, and is no longer bold."),
                .init(title: "My notes", text: "Private notes and checklists for yourself, with a locked Hidden folder."),
            ]
        ),
        VerbaReleaseNote(
            version: "0.2.1",
            date: "7 Dec 2026",
            headline: "Verba in 24 languages",
            highlights: ["Pick your language", "Times and dates in your language"],
            added: [
                .init(title: "Your language", text: "Pick it in Settings, Language, or on the sign-in screen."),
                .init(title: "Dates", text: "Times and dates follow your language."),
            ],
            fixed: [.init(title: "Calls", text: "A call that fails to connect stops ringing the others.")]
        ),
        VerbaReleaseNote(
            version: "0.2.0",
            date: "4 Dec 2026",
            headline: "Calls with summaries",
            highlights: ["Meetings with a link", "Summaries after the call"]
        ),
        VerbaReleaseNote(
            version: "0.1.0",
            date: "1 Dec 2026",
            headline: "First release",
            highlights: ["Verbs, V·Ops and V·Desks"]
        ),
    ]

    static var latest: VerbaReleaseNote { notes[0] }
}

@MainActor
@Observable
final class VerbaSettings {
    static let shared = VerbaSettings()

    private static let prefix = "verba.settings."
    @ObservationIgnored private let defaults: UserDefaults

    var sidebarTheme: VerbaSidebarTheme { didSet { save(sidebarTheme.rawValue, "sidebarTheme") } }
    var offeredSidebarThemes: [VerbaSidebarTheme] = VerbaSidebarTheme.allCases
    var wallpaperPattern: VerbaWallpaperPattern { didSet { save(wallpaperPattern.rawValue, "wallpaperPattern") } }
    var wallpaperHex: UInt32 { didSet { save(Int(wallpaperHex), "wallpaperHex") } }
    var messageStyle: VerbaMessageStyle { didSet { save(messageStyle.rawValue, "messageStyle") } }
    var ownSide: VerbaOwnSide { didSet { save(ownSide.rawValue, "ownSide") } }
    var bubbleHex: UInt32? { didSet { save(bubbleHex.map { Int($0) }, "bubbleHex") } }
    var composerMode: VerbaComposerMode { didSet { save(composerMode.rawValue, "composerMode") } }
    var sendsFilesOnDrop: Bool { didSet { save(sendsFilesOnDrop, "sendsFilesOnDrop") } }
    var translatesMessages: Bool { didSet { save(translatesMessages, "translatesMessages") } }
    var pushForVerbs: Bool { didSet { save(pushForVerbs, "pushForVerbs") } }
    var pushForGroups: Bool { didSet { save(pushForGroups, "pushForGroups") } }
    var pushForMentions: Bool { didSet { save(pushForMentions, "pushForMentions") } }
    var showsPopUps: Bool { didSet { save(showsPopUps, "showsPopUps") } }
    var popUpSound: String { didSet { save(popUpSound, "popUpSound") } }
    var showsUnreadOnIcon: Bool { didSet { save(showsUnreadOnIcon, "showsUnreadOnIcon") } }
    var ringsWhenClosed: Bool { didSet { save(ringsWhenClosed, "ringsWhenClosed") } }
    var showsPushOnThisPhone: Bool { didSet { save(showsPushOnThisPhone, "pushOnThisPhone") } }
    var doNotDisturb: VerbaDoNotDisturb { didSet { save(doNotDisturb.rawValue, "doNotDisturb") } }
    var doNotDisturbUntil: Date? { didSet { save(doNotDisturbUntil, "doNotDisturbUntil") } }
    var hasQuietHours: Bool { didSet { save(hasQuietHours, "hasQuietHours") } }
    var quietFromMinutes: Int { didSet { save(quietFromMinutes, "quietFromMinutes") } }
    var quietToMinutes: Int { didSet { save(quietToMinutes, "quietToMinutes") } }
    var statusClearAfter: VerbaClearAfter { didSet { save(statusClearAfter.rawValue, "statusClearAfter") } }
    var seenReleaseVersion: String? { didSet { save(seenReleaseVersion, "seenReleaseVersion") } }
    var emojiTone: Int { didSet { save(emojiTone, "emojiTone") } }
    var recentEmoji: [String] { didSet { save(recentEmoji, "recentEmoji") } }
    var changedChatFolds: Set<String> { didSet { save(changedChatFolds.sorted(), "changedChatFolds") } }

    static let popUpSounds = ["Message", "Knock", "Chime", "None"]
    nonisolated static let noWallpaperKey = "none"
    static let plainWallpaperHex: UInt32 = 0xFFFFFF
    static let bubbleColours: [UInt32] = [0xE0E7FF, 0xE0F2FE, 0xDCFCE7, 0xFEF3C7, 0xFCE7F3, 0xEDE9FE, 0xF1F5F9, 0x334155]

    init(defaults: UserDefaults = .standard) {
        self.defaults = defaults
        func string(_ key: String) -> String? { defaults.string(forKey: Self.prefix + key) }
        func bool(_ key: String, _ fallback: Bool) -> Bool { defaults.object(forKey: Self.prefix + key) as? Bool ?? fallback }
        func int(_ key: String) -> Int? { defaults.object(forKey: Self.prefix + key) as? Int }
        sidebarTheme = string("sidebarTheme").flatMap(VerbaSidebarTheme.init) ?? .classic
        wallpaperPattern = string("wallpaperPattern").flatMap(VerbaWallpaperPattern.init) ?? .plain
        wallpaperHex = int("wallpaperHex").map { UInt32($0) } ?? 0xFFFFFF
        messageStyle = string("messageStyle").flatMap(VerbaMessageStyle.init) ?? .rows
        ownSide = string("ownSide").flatMap(VerbaOwnSide.init) ?? .left
        bubbleHex = int("bubbleHex").map { UInt32($0) }
        composerMode = string("composerMode").flatMap(VerbaComposerMode.init) ?? .polishAndSend
        sendsFilesOnDrop = bool("sendsFilesOnDrop", false)
        translatesMessages = bool("translatesMessages", true)
        pushForVerbs = bool("pushForVerbs", true)
        pushForGroups = bool("pushForGroups", true)
        pushForMentions = bool("pushForMentions", true)
        showsPopUps = bool("showsPopUps", true)
        popUpSound = string("popUpSound") ?? "Message"
        showsUnreadOnIcon = bool("showsUnreadOnIcon", true)
        ringsWhenClosed = bool("ringsWhenClosed", true)
        showsPushOnThisPhone = bool("pushOnThisPhone", true)
        doNotDisturb = string("doNotDisturb").flatMap(VerbaDoNotDisturb.init) ?? .off
        doNotDisturbUntil = defaults.object(forKey: Self.prefix + "doNotDisturbUntil") as? Date
        hasQuietHours = bool("hasQuietHours", false)
        quietFromMinutes = int("quietFromMinutes") ?? 22 * 60
        quietToMinutes = int("quietToMinutes") ?? 7 * 60
        statusClearAfter = string("statusClearAfter").flatMap(VerbaClearAfter.init) ?? .today
        seenReleaseVersion = string("seenReleaseVersion")
        emojiTone = int("emojiTone").flatMap { (0..<VerbaEmojiCatalogue.skinTones.count).contains($0) ? $0 : nil } ?? 0
        recentEmoji = Array((defaults.stringArray(forKey: Self.prefix + "recentEmoji") ?? []).prefix(VerbaEmojiCatalogue.recentLimit))
        changedChatFolds = Set(defaults.stringArray(forKey: Self.prefix + "changedChatFolds") ?? [])
    }

    func rememberEmoji(_ emoji: String) {
        recentEmoji = VerbaEmojiCatalogue.remembering(emoji, in: recentEmoji)
    }

    func apply(_ change: VerbaAccountChange) {
        switch change {
        case .sidebarTheme(let theme): sidebarTheme = theme
        case .wallpaperPattern(let pattern): wallpaperPattern = pattern
        case .wallpaperColour(_, let hex): wallpaperHex = hex
        case .messageStyle(let style): messageStyle = style
        case .ownSide(let side): ownSide = side
        case .bubbleHex(let hex): bubbleHex = hex
        case .composerMode(let mode): composerMode = mode
        case .sendsFilesOnDrop(let isOn): sendsFilesOnDrop = isOn
        case .translatesMessages(let isOn): translatesMessages = isOn
        case .push(.direct, let isOn): pushForVerbs = isOn
        case .push(.group, let isOn): pushForGroups = isOn
        case .push(.mention, let isOn): pushForMentions = isOn
        }
    }

    func applyAccount(_ account: VerbaAPISettings) {
        sidebarTheme = VerbaSidebarTheme(serverKey: account.chatTheme) ?? sidebarTheme
        offeredSidebarThemes = VerbaSidebarTheme.offered(account.chatThemes ?? [])
        if let catalogue = account.wallpaper, let stored = catalogue.stored {
            let isOffered = catalogue.patterns?.contains { $0.key == stored.pattern } ?? false
            wallpaperPattern = isOffered ? stored.pattern.flatMap(VerbaWallpaperPattern.init) ?? .plain : .plain
            wallpaperHex = catalogue.colours?.first { $0.key == stored.colour }.flatMap { VerbaChatWallpaper.hex($0.hex) } ?? Self.plainWallpaperHex
            messageStyle = stored.style.flatMap(VerbaMessageStyle.init) ?? messageStyle
            ownSide = stored.ownSide.flatMap(VerbaOwnSide.init) ?? ownSide
            bubbleHex = stored.bubbleColour.flatMap(VerbaChatWallpaper.hex)
        }
        composerMode = VerbaComposerMode.allCases.first { $0.serverKey == account.polishButton } ?? composerMode
        sendsFilesOnDrop = account.verbaSendOnDrop ?? sendsFilesOnDrop
        translatesMessages = account.chatAutoTranslate ?? translatesMessages
        pushForVerbs = account.chatPush?[VerbaPushKind.direct.rawValue] ?? pushForVerbs
        pushForGroups = account.chatPush?[VerbaPushKind.group.rawValue] ?? pushForGroups
        pushForMentions = account.chatPush?[VerbaPushKind.mention.rawValue] ?? pushForMentions
    }

    nonisolated static func normalisedHex(_ input: String) -> UInt32? {
        let trimmed = input.trimmingCharacters(in: .whitespaces)
        let digits = trimmed.hasPrefix("#") ? String(trimmed.dropFirst()) : trimmed
        guard digits.count == 6, digits.allSatisfy(\.isHexDigit) else { return nil }
        return UInt32(digits, radix: 16)
    }

    nonisolated static func hexText(_ hex: UInt32) -> String {
        String(format: "#%06X", hex)
    }

    static func isDark(_ hex: UInt32) -> Bool {
        let red = Double((hex >> 16) & 0xFF), green = Double((hex >> 8) & 0xFF), blue = Double(hex & 0xFF)
        return 0.299 * red + 0.587 * green + 0.114 * blue < 140
    }

    var isDoNotDisturbOn: Bool {
        switch doNotDisturb {
        case .off: false
        case .untilTurnedOff: true
        default: (doNotDisturbUntil ?? .distantPast) > Date()
        }
    }

    func quietUntil(in timeZone: TimeZone, now: Date = Date()) -> Date? {
        if isDoNotDisturbOn {
            return doNotDisturb == .untilTurnedOff ? Date.distantFuture : doNotDisturbUntil
        }
        guard hasQuietHours, quietFromMinutes != quietToMinutes else { return nil }
        var calendar = Calendar(identifier: .gregorian)
        calendar.timeZone = timeZone
        let parts = calendar.dateComponents([.hour, .minute, .second], from: now)
        let minutes = (parts.hour ?? 0) * 60 + (parts.minute ?? 0)
        let isQuiet = quietFromMinutes < quietToMinutes
            ? minutes >= quietFromMinutes && minutes < quietToMinutes
            : minutes >= quietFromMinutes || minutes < quietToMinutes
        guard isQuiet else { return nil }
        let minutesLeft = (quietToMinutes - minutes + 24 * 60) % (24 * 60)
        return now.addingTimeInterval(TimeInterval(minutesLeft * 60 - (parts.second ?? 0)))
    }

    func forgetAccount() {
        sidebarTheme = .classic
        offeredSidebarThemes = VerbaSidebarTheme.allCases
        wallpaperPattern = .plain
        wallpaperHex = Self.plainWallpaperHex
        messageStyle = .rows
        ownSide = .left
        bubbleHex = nil
        composerMode = .polishAndSend
        sendsFilesOnDrop = false
        translatesMessages = true
        pushForVerbs = true
        pushForGroups = true
        pushForMentions = true
        doNotDisturb = .off
        doNotDisturbUntil = nil
        hasQuietHours = false
        quietFromMinutes = 22 * 60
        quietToMinutes = 7 * 60
        statusClearAfter = .today
        emojiTone = 0
        recentEmoji = []
        changedChatFolds = []
    }

    func applyFocus(until: Date?, now: Date = Date()) {
        guard let until, until > now else {
            doNotDisturb = .off
            doNotDisturbUntil = nil
            return
        }
        if Calendar.current.component(.year, from: until) >= 2099 {
            doNotDisturb = .untilTurnedOff
            doNotDisturbUntil = nil
            return
        }
        if doNotDisturb == .off || doNotDisturb == .untilTurnedOff || abs((doNotDisturbUntil ?? .distantPast).timeIntervalSince(until)) > 60 {
            doNotDisturb = .closest(toRemaining: until.timeIntervalSince(now))
        }
        doNotDisturbUntil = until
    }

    func applyQuietHours(from: String?, to: String?) {
        guard let fromMinutes = Self.minutes(from), let toMinutes = Self.minutes(to) else {
            hasQuietHours = false
            return
        }
        hasQuietHours = true
        quietFromMinutes = fromMinutes
        quietToMinutes = toMinutes
    }

    static func clock(_ minutes: Int) -> String {
        String(format: "%02d:%02d", minutes / 60, minutes % 60)
    }

    private static func minutes(_ clock: String?) -> Int? {
        let parts = (clock ?? "").split(separator: ":").compactMap { Int($0) }
        guard parts.count >= 2 else { return nil }
        return parts[0] * 60 + parts[1]
    }

    var hasUnseenRelease: Bool { seenReleaseVersion != VerbaReleases.latest.version }

    private func save(_ value: Any?, _ key: String) {
        if let value {
            defaults.set(value, forKey: Self.prefix + key)
        } else {
            defaults.removeObject(forKey: Self.prefix + key)
        }
    }
}

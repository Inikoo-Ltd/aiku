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
}

enum VerbaClearAfter: String, CaseIterable, Sendable {
    case never, thirtyMinutes, oneHour, fourHours, today

    var title: String {
        switch self {
        case .never: "Don't clear"
        case .thirtyMinutes: "30 min"
        case .oneHour: "1 hour"
        case .fourHours: "4 hours"
        case .today: "Today"
        }
    }

    var serverKey: String {
        switch self {
        case .never: "never"
        case .thirtyMinutes: "30"
        case .oneHour: "60"
        case .fourHours: "240"
        case .today: "today"
        }
    }

    init?(serverKey: String?) {
        guard let match = Self.allCases.first(where: { $0.serverKey == serverKey }) else { return nil }
        self = match
    }

    func until(from now: Date = .now) -> Date? {
        switch self {
        case .never: nil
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
    static let available = "0.2.2"

    static let notes: [VerbaReleaseNote] = [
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
    var doNotDisturb: VerbaDoNotDisturb { didSet { save(doNotDisturb.rawValue, "doNotDisturb") } }
    var doNotDisturbUntil: Date? { didSet { save(doNotDisturbUntil, "doNotDisturbUntil") } }
    var hasQuietHours: Bool { didSet { save(hasQuietHours, "hasQuietHours") } }
    var quietFromMinutes: Int { didSet { save(quietFromMinutes, "quietFromMinutes") } }
    var quietToMinutes: Int { didSet { save(quietToMinutes, "quietToMinutes") } }
    var statusClearAfter: VerbaClearAfter { didSet { save(statusClearAfter.rawValue, "statusClearAfter") } }
    var seenReleaseVersion: String? { didSet { save(seenReleaseVersion, "seenReleaseVersion") } }
    var dismissedUpdateVersion: String? { didSet { save(dismissedUpdateVersion, "dismissedUpdateVersion") } }

    static let popUpSounds = ["Message", "Knock", "Chime", "None"]
    static let wallpaperColours: [UInt32] = [0xFFFFFF, 0xF3EEFB, 0xE8F1FB, 0xE9F7EF, 0xFDF3DF, 0xFDECF2]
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
        doNotDisturb = string("doNotDisturb").flatMap(VerbaDoNotDisturb.init) ?? .off
        doNotDisturbUntil = defaults.object(forKey: Self.prefix + "doNotDisturbUntil") as? Date
        hasQuietHours = bool("hasQuietHours", false)
        quietFromMinutes = int("quietFromMinutes") ?? 22 * 60
        quietToMinutes = int("quietToMinutes") ?? 7 * 60
        statusClearAfter = string("statusClearAfter").flatMap(VerbaClearAfter.init) ?? .today
        seenReleaseVersion = string("seenReleaseVersion")
        dismissedUpdateVersion = string("dismissedUpdateVersion")
    }

    var isDoNotDisturbOn: Bool {
        switch doNotDisturb {
        case .off: false
        case .untilTurnedOff: true
        default: (doNotDisturbUntil ?? .distantPast) > Date()
        }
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

    var showsUpdateCard: Bool { dismissedUpdateVersion != VerbaReleases.available }

    private func save(_ value: Any?, _ key: String) {
        if let value {
            defaults.set(value, forKey: Self.prefix + key)
        } else {
            defaults.removeObject(forKey: Self.prefix + key)
        }
    }
}

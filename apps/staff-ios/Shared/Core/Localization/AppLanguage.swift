import Foundation
import Observation

struct AppLanguage: Identifiable, Hashable, Sendable {
    let id: String
    let nativeName: String
    let englishName: String

    var locale: Locale { Locale(identifier: Self.localeIdentifiers[id] ?? id) }

    private static let localeIdentifiers = ["ne": "ne_NP@numbers=latn", "bn": "bn_BD@numbers=latn", "th": "th_TH@calendar=gregorian"]

    func name(in appLocale: Locale) -> String {
        guard let name = appLocale.localizedString(forIdentifier: id), let first = name.first else { return englishName }
        return String(first).uppercased(with: appLocale) + name.dropFirst()
    }
}

enum AppLanguages {
    static let defaultID = "en"

    static let all: [AppLanguage] = [
        AppLanguage(id: "en", nativeName: "English", englishName: "English"),
        AppLanguage(id: "bg", nativeName: "Български", englishName: "Bulgarian"),
        AppLanguage(id: "bn", nativeName: "বাংলা", englishName: "Bengali"),
        AppLanguage(id: "cs", nativeName: "Čeština", englishName: "Czech"),
        AppLanguage(id: "da", nativeName: "Dansk", englishName: "Danish"),
        AppLanguage(id: "de", nativeName: "Deutsch", englishName: "German"),
        AppLanguage(id: "el", nativeName: "Ελληνικά", englishName: "Greek"),
        AppLanguage(id: "es", nativeName: "Español", englishName: "Spanish"),
        AppLanguage(id: "et", nativeName: "Eesti", englishName: "Estonian"),
        AppLanguage(id: "fi", nativeName: "Suomi", englishName: "Finnish"),
        AppLanguage(id: "fr", nativeName: "Français", englishName: "French"),
        AppLanguage(id: "hi", nativeName: "हिन्दी", englishName: "Hindi"),
        AppLanguage(id: "hr", nativeName: "Hrvatski", englishName: "Croatian"),
        AppLanguage(id: "hu", nativeName: "Magyar", englishName: "Hungarian"),
        AppLanguage(id: "id", nativeName: "Bahasa Indonesia", englishName: "Indonesian"),
        AppLanguage(id: "it", nativeName: "Italiano", englishName: "Italian"),
        AppLanguage(id: "ja", nativeName: "日本語", englishName: "Japanese"),
        AppLanguage(id: "ko", nativeName: "한국어", englishName: "Korean"),
        AppLanguage(id: "lt", nativeName: "Lietuvių", englishName: "Lithuanian"),
        AppLanguage(id: "lv", nativeName: "Latviešu", englishName: "Latvian"),
        AppLanguage(id: "ms", nativeName: "Bahasa Melayu", englishName: "Malay"),
        AppLanguage(id: "nb", nativeName: "Norsk bokmål", englishName: "Norwegian"),
        AppLanguage(id: "ne", nativeName: "नेपाली", englishName: "Nepali"),
        AppLanguage(id: "nl", nativeName: "Nederlands", englishName: "Dutch"),
        AppLanguage(id: "pl", nativeName: "Polski", englishName: "Polish"),
        AppLanguage(id: "pt", nativeName: "Português", englishName: "Portuguese"),
        AppLanguage(id: "ro", nativeName: "Română", englishName: "Romanian"),
        AppLanguage(id: "ru", nativeName: "Русский", englishName: "Russian"),
        AppLanguage(id: "sk", nativeName: "Slovenčina", englishName: "Slovak"),
        AppLanguage(id: "sl", nativeName: "Slovenščina", englishName: "Slovenian"),
        AppLanguage(id: "sv", nativeName: "Svenska", englishName: "Swedish"),
        AppLanguage(id: "th", nativeName: "ไทย", englishName: "Thai"),
        AppLanguage(id: "tr", nativeName: "Türkçe", englishName: "Turkish"),
        AppLanguage(id: "uk", nativeName: "Українська", englishName: "Ukrainian"),
        AppLanguage(id: "vi", nativeName: "Tiếng Việt", englishName: "Vietnamese"),
        AppLanguage(id: "zh-Hans", nativeName: "简体中文", englishName: "Chinese (Simplified)"),
        AppLanguage(id: "zh-Hant", nativeName: "繁體中文", englishName: "Chinese (Traditional)")
    ]

    static func language(id: String) -> AppLanguage {
        all.first { $0.id == id } ?? all[0]
    }

    static func supportedID(_ code: String?) -> String? {
        guard let code, !code.isEmpty else { return nil }
        if all.contains(where: { $0.id == code }) { return code }
        let lowercased = code.lowercased()
        if lowercased.hasPrefix("zh") {
            let parts = lowercased.split { $0 == "-" || $0 == "_" }.dropFirst()
            return parts.contains { ["hant", "tw", "hk", "mo"].contains($0) } && !parts.contains("hans") ? "zh-Hant" : "zh-Hans"
        }
        let base = String(lowercased.prefix { $0 != "-" && $0 != "_" })
        return all.first { $0.id == (base == "no" ? "nb" : base) }?.id
    }
}

@MainActor
@Observable
final class LanguageStore {
    static let shared = LanguageStore()
    nonisolated static let storageKey = "app.language"
    nonisolated static let pendingKey = "app.language.pending"

    nonisolated static func savedLanguageID(in defaults: UserDefaults = .standard) -> String? {
        AppLanguages.supportedID(defaults.string(forKey: storageKey))
    }

    nonisolated static func acceptLanguageID(in defaults: UserDefaults = .standard, preferredLanguages: [String] = Locale.preferredLanguages) -> String {
        savedLanguageID(in: defaults) ?? preferredLanguages.lazy.compactMap { AppLanguages.supportedID($0) }.first ?? AppLanguages.defaultID
    }

    private(set) var languageID: String
    private(set) var pendingID: String?
    private var translations: Bundle?
    @ObservationIgnored private let sourceTexts: Bundle?
    @ObservationIgnored private var accountLanguageID: String?
    @ObservationIgnored private var accountConfirmedAt: Date?
    @ObservationIgnored private var isSendingPending = false
    @ObservationIgnored private let defaults: UserDefaults
    @ObservationIgnored private let bundle: Bundle

    init(defaults: UserDefaults = .standard, bundle: Bundle = .main, preferredLanguages: [String] = Locale.preferredLanguages) {
        self.defaults = defaults
        self.bundle = bundle
        let stored = Self.savedLanguageID(in: defaults)
        let preferred = preferredLanguages.lazy.compactMap { AppLanguages.supportedID($0) }.first
        let id = stored ?? preferred ?? AppLanguages.defaultID
        languageID = id
        pendingID = AppLanguages.supportedID(defaults.string(forKey: Self.pendingKey))
        translations = Self.translations(for: id, in: bundle)
        sourceTexts = Self.sourceTexts(in: bundle)
    }

    var current: AppLanguage { AppLanguages.language(id: languageID) }

    var locale: Locale { current.locale }

    func isTranslated(_ id: String) -> Bool {
        id == AppLanguages.defaultID || Self.translations(for: id, in: bundle) != nil
    }

    func select(_ id: String) {
        let supported = AppLanguages.supportedID(id) ?? AppLanguages.defaultID
        apply(supported)
        setPending(supported)
    }

    func applyAccountLanguage(_ code: String?) {
        guard let id = AppLanguages.supportedID(code) else { return }
        accountLanguageID = id
        guard pendingID == nil, id != languageID else { return }
        apply(id)
    }

    func sendPending(using update: (String) async throws -> String?) async {
        guard !isSendingPending else { return }
        isSendingPending = true
        defer { isSendingPending = false }
        while let pending = pendingID {
            do {
                let accountCode = try await update(pending)
                guard pendingID == pending else { continue }
                setPending(nil)
                accountConfirmedAt = .now
                applyAccountLanguage(accountCode)
            } catch is FormValidationError {
                guard pendingID == pending else { continue }
                setPending(nil)
                if let accountLanguageID {
                    apply(accountLanguageID)
                }
            } catch {
                return
            }
        }
    }

    func applyAccountLanguage(_ code: String?, askedAt: Date) {
        if let accountConfirmedAt, askedAt < accountConfirmedAt { return }
        applyAccountLanguage(code)
    }

    func forgetAccount() {
        accountLanguageID = nil
        accountConfirmedAt = nil
        setPending(nil)
    }

    private func apply(_ id: String) {
        languageID = id
        translations = Self.translations(for: id, in: bundle)
        defaults.set(id, forKey: Self.storageKey)
    }

    private func setPending(_ id: String?) {
        pendingID = id
        if let id {
            defaults.set(id, forKey: Self.pendingKey)
        } else {
            defaults.removeObject(forKey: Self.pendingKey)
        }
    }

    func text(_ key: String) -> String {
        guard !key.isEmpty, let catalogue = translations ?? sourceTexts else { return key }
        return catalogue.localizedString(forKey: key, value: key, table: nil)
    }

    func format(_ key: String, _ arguments: [any CVarArg]) -> String {
        let catalogue = translations ?? sourceTexts
        let template = catalogue?.localizedString(forKey: key, value: key, table: nil) ?? key
        return String(format: template, locale: locale, arguments: arguments)
    }

    private static func sourceTexts(in bundle: Bundle) -> Bundle? {
        bundle.path(forResource: AppLanguages.defaultID, ofType: "lproj").flatMap(Bundle.init(path:))
    }

    private static func translations(for id: String, in bundle: Bundle) -> Bundle? {
        guard id != AppLanguages.defaultID, let path = bundle.path(forResource: id, ofType: "lproj") else { return nil }
        return Bundle(path: path)
    }
}

enum L10n {
    @MainActor
    static func text(_ key: String) -> String {
        LanguageStore.shared.text(key)
    }

    @MainActor
    static func format(_ key: String, _ arguments: any CVarArg...) -> String {
        LanguageStore.shared.format(key, arguments)
    }

    static func formatInSavedLanguage(_ key: String, _ arguments: any CVarArg...) -> String {
        let language = AppLanguages.language(id: LanguageStore.savedLanguageID() ?? AppLanguages.defaultID)
        let texts = Bundle.main.path(forResource: language.id, ofType: "lproj").flatMap(Bundle.init(path:))
        let template = texts?.localizedString(forKey: key, value: key, table: nil) ?? key
        return String(format: template, locale: language.locale, arguments: arguments)
    }

    static var formatLocale: Locale {
        let id = LanguageStore.savedLanguageID() ?? AppLanguages.defaultID
        return id == AppLanguages.defaultID ? Locale(identifier: "en_GB") : AppLanguages.language(id: id).locale
    }

    static func datePattern(_ pattern: String, locale: Locale = formatLocale) -> String {
        guard locale.language.languageCode?.identifier != "en" else { return pattern }
        return DateTexts.localised(pattern, locale: locale)
    }

    static func dateRange(from start: Date, to end: Date, template: String, timeZone: TimeZone, locale: Locale = formatLocale) -> String {
        let formatter = DateIntervalFormatter()
        formatter.locale = locale
        formatter.timeZone = timeZone
        formatter.calendar = Calendar(identifier: .gregorian)
        formatter.dateTemplate = template
        return formatter.string(from: start, to: end)
    }
}

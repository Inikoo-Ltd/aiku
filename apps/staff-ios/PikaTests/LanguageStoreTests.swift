import Foundation
import Testing
@testable import Pika

@MainActor
struct LanguageStoreTests {
    private func isolatedDefaults() -> UserDefaults {
        let name = "aiku.tests.language.\(UUID().uuidString)"
        let defaults = UserDefaults(suiteName: name)!
        defaults.removePersistentDomain(forName: name)
        return defaults
    }

    private func bundle(with translations: [String: [String: String]]) throws -> Bundle {
        let root = FileManager.default.temporaryDirectory.appending(path: "aiku-language-\(UUID().uuidString)")
        try FileManager.default.createDirectory(at: root, withIntermediateDirectories: true)
        for (language, strings) in translations {
            let folder = root.appending(path: "\(language).lproj")
            try FileManager.default.createDirectory(at: folder, withIntermediateDirectories: true)
            let body = strings.map { "\"\($0.key)\" = \"\($0.value)\";" }.joined(separator: "\n")
            try body.write(to: folder.appending(path: "Localizable.strings"), atomically: true, encoding: .utf8)
        }
        return try #require(Bundle(path: root.path(percentEncoded: false)))
    }

    @Test func theAppOffersTheWebsLanguages() {
        #expect(AppLanguages.all.map(\.id) == ["en", "bg", "bn", "cs", "da", "de", "el", "es", "et", "fi", "fr", "hi", "hr", "hu", "id", "it", "ja", "ko", "lt", "lv", "ms", "nb", "ne", "nl", "pl", "pt", "ro", "ru", "sk", "sl", "sv", "th", "tr", "uk", "vi", "zh-Hans", "zh-Hant"])
    }

    @Test func deviceLanguagesMapToTheSupportedOnes() {
        #expect(AppLanguages.supportedID("de-DE") == "de")
        #expect(AppLanguages.supportedID("pt_BR") == "pt")
        #expect(AppLanguages.supportedID("zh-Hans-CN") == "zh-Hans")
        #expect(AppLanguages.supportedID("nb-NO") == "nb")
        #expect(AppLanguages.supportedID("no") == "nb")
        #expect(AppLanguages.supportedID("zh-Hant-TW") == "zh-Hant")
        #expect(AppLanguages.supportedID("zh_HK") == "zh-Hant")
        #expect(AppLanguages.supportedID("zh") == "zh-Hans")
        #expect(AppLanguages.supportedID("th-TH") == "th")
        #expect(AppLanguages.language(id: "th").locale.calendar.identifier == .gregorian)
        #expect(AppLanguages.supportedID("ar") == nil)
        #expect(AppLanguages.supportedID(nil) == nil)
    }

    @Test func aSavedChoiceWinsOverTheDeviceLanguage() throws {
        let defaults = isolatedDefaults()
        defaults.set("es", forKey: LanguageStore.storageKey)

        let store = LanguageStore(defaults: defaults, bundle: try bundle(with: [:]), preferredLanguages: ["de-DE"])

        #expect(store.languageID == "es")
    }

    @Test func withoutAChoiceTheDeviceLanguageIsUsedThenEnglish() throws {
        let german = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["ar-AE", "de-AT"])
        let arabic = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["ar-AE"])

        #expect(german.languageID == "de")
        #expect(arabic.languageID == "en")
    }

    @Test func textsAreTranslatedAndFallBackToEnglish() throws {
        let defaults = isolatedDefaults()
        let store = LanguageStore(defaults: defaults, bundle: try bundle(with: ["de": ["Save": "Speichern"]]), preferredLanguages: ["en"])
        #expect(store.text("Save") == "Save")

        store.select("de")

        #expect(store.text("Save") == "Speichern")
        #expect(store.text("Not in the catalogue") == "Not in the catalogue")
        #expect(store.text("") == "")
        #expect(defaults.string(forKey: LanguageStore.storageKey) == "de")
    }

    @Test func onlyLanguagesWithTranslationsCountAsTranslated() throws {
        let store = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: ["de": ["Save": "Speichern"]]), preferredLanguages: ["en"])

        #expect(store.isTranslated("en"))
        #expect(store.isTranslated("de"))
        #expect(!store.isTranslated("es"))
    }

    @Test func anUnknownChoiceFallsBackToEnglish() throws {
        let store = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["de"])

        store.select("xx")

        #expect(store.languageID == "en")
        #expect(store.current.nativeName == "English")
    }

    @Test func theAccountLanguageAppliesWhenNothingIsPending() throws {
        let defaults = isolatedDefaults()
        let store = LanguageStore(defaults: defaults, bundle: try bundle(with: [:]), preferredLanguages: ["en"])

        store.applyAccountLanguage("de")
        store.applyAccountLanguage(nil)
        store.applyAccountLanguage("xx")

        #expect(store.languageID == "de")
        #expect(store.pendingID == nil)
        #expect(LanguageStore.savedLanguageID(in: defaults) == "de")
    }

    @Test func aChoiceStaysPendingAndTheAccountCannotOverwriteIt() throws {
        let defaults = isolatedDefaults()
        let store = LanguageStore(defaults: defaults, bundle: try bundle(with: [:]), preferredLanguages: ["en"])

        store.select("fr")
        store.applyAccountLanguage("de")

        #expect(store.languageID == "fr")
        #expect(store.pendingID == "fr")
        #expect(LanguageStore(defaults: defaults, bundle: try bundle(with: [:]), preferredLanguages: ["en"]).pendingID == "fr")
    }

    @Test func aSentChoiceTakesTheAccountAnswer() async throws {
        let store = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["en"])
        store.select("fr")
        var sent: [String] = []

        await store.sendPending { code in
            sent.append(code)
            return code
        }

        #expect(sent == ["fr"])
        #expect(store.pendingID == nil)
        #expect(store.languageID == "fr")
    }

    @Test func offlineKeepsTheChoicePending() async throws {
        let store = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["en"])
        store.select("fr")

        await store.sendPending { _ in throw APIError.offline }

        #expect(store.pendingID == "fr")
        #expect(store.languageID == "fr")
    }

    @Test func aRejectedChoiceReturnsToTheAccountLanguage() async throws {
        let store = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["en"])
        store.applyAccountLanguage("de")
        store.select("fr")

        await store.sendPending { _ in throw FormValidationError(message: "The selected language is invalid.", fields: ["language": "The selected language is invalid."]) }

        #expect(store.pendingID == nil)
        #expect(store.languageID == "de")
    }

    @Test func aProfileAskedBeforeTheChoiceWasSavedCannotUndoIt() async throws {
        let store = LanguageStore(defaults: isolatedDefaults(), bundle: try bundle(with: [:]), preferredLanguages: ["en"])
        store.applyAccountLanguage("bg")
        let askedBeforeSaving = Date.now.addingTimeInterval(-1)

        store.select("en")
        await store.sendPending { _ in "en" }
        store.applyAccountLanguage("bg", askedAt: askedBeforeSaving)
        #expect(store.languageID == "en")

        store.applyAccountLanguage("de", askedAt: .now.addingTimeInterval(1))
        #expect(store.languageID == "de")
    }

    @Test func signingOutForgetsThePendingChoice() throws {
        let defaults = isolatedDefaults()
        let store = LanguageStore(defaults: defaults, bundle: try bundle(with: [:]), preferredLanguages: ["en"])
        store.select("fr")

        store.forgetAccount()

        #expect(store.pendingID == nil)
        #expect(store.languageID == "fr")
        #expect(defaults.string(forKey: LanguageStore.pendingKey) == nil)
    }
}

struct ServerDateTests {
    private let moment = Date(timeIntervalSince1970: 1798107072)

    @Test func readsAnInstantWithAndWithoutFractions() {
        #expect(ServerInstant.date("2026-12-24T10:11:12+00:00") == moment)
        #expect(ServerInstant.date("2026-12-24T10:11:12Z") == moment)
        #expect(ServerInstant.date("2026-12-24T18:11:12.000000+08:00") == moment)
        #expect(ServerInstant.date("2026-12-24T10:11:12.250Z") == moment.addingTimeInterval(0.25))
        #expect(ServerInstant.date("24 Dec 2026") == nil)
        #expect(ServerInstant.date("") == nil)
    }

    @Test func aKeptFormatterStillFollowsPatternLocaleAndTimeZone() throws {
        let british = Locale(identifier: "en_GB")
        let bali = try #require(TimeZone(identifier: "Asia/Makassar"))
        let evening = moment.addingTimeInterval(8 * 3600)

        #expect(DateTexts.text(evening, pattern: "d MMM yyyy", locale: british, timeZone: .gmt) == "24 Dec 2026")
        #expect(DateTexts.text(evening, pattern: "d MMM yyyy", locale: british, timeZone: bali) == "25 Dec 2026")
        #expect(DateTexts.text(evening, pattern: "HH:mm", locale: british, timeZone: .gmt) == "18:11")
        #expect(DateTexts.text(evening, pattern: "d MMM yyyy", locale: Locale(identifier: "es"), timeZone: .gmt) == "24 dic 2026")
        #expect(DateTexts.text(evening, pattern: "d MMM yyyy", locale: british, timeZone: .gmt) == "24 Dec 2026")
    }

    @Test func readsTheDateHeaderOfAnAnswer() {
        #expect(ServerClockHeader.date("Thu, 24 Dec 2026 10:11:12 GMT") == moment)
        #expect(ServerClockHeader.date("yesterday") == nil)
        #expect(ServerClockHeader.date(nil) == nil)
    }

    @Test func aRecordDateReadsAnInstantOrADay() {
        #expect(ListDates.recordDate("2026-12-24T10:11:12+00:00", in: .gmt) == ListDates.text(moment, in: .gmt))
        #expect(ListDates.recordDate("2026-12-24", in: .gmt) == ListDates.text(moment, in: .gmt))
        #expect(ListDates.recordDate("  ", in: .gmt) == nil)
    }
}

import Foundation
import os
import Testing
@testable import Pika

@Suite struct InfrastructureParityTests {
    @Test("A failed sync is retried after 1, 2, 4, 8 and 16 minutes and then left to the next trigger, as on Android")
    @MainActor func retryBackoff() {
        #expect(OfflineWork.retryDelay(afterAttempts: 0) == .seconds(60))
        #expect(OfflineWork.retryDelay(afterAttempts: 1) == .seconds(120))
        #expect(OfflineWork.retryDelay(afterAttempts: 2) == .seconds(240))
        #expect(OfflineWork.retryDelay(afterAttempts: 4) == .seconds(960))
        #expect(OfflineWork.retryDelay(afterAttempts: 5) == nil)
    }

    @Test("Every request says which operating system it runs on")
    func operatingSystemHeader() {
        #expect(APIClientIdentity.installedOperatingSystem(OperatingSystemVersion(majorVersion: 17, minorVersion: 5, patchVersion: 0)) == "iOS 17.5")
        #expect(APIClientIdentity.installedOperatingSystem(OperatingSystemVersion(majorVersion: 18, minorVersion: 1, patchVersion: 2)) == "iOS 18.1.2")
        let request = APIClient(configuration: .current, clientIdentity: .current).makeRequest(for: .ping)
        #expect(request.value(forHTTPHeaderField: "X-Aiku-Os")?.hasPrefix("iOS ") == true)
    }

    @Test("Accept-Language is sent before a language is chosen, from the phone's language when supported")
    func acceptLanguageBeforeAChoice() {
        let defaults = UserDefaults(suiteName: "infrastructure-parity-\(UUID().uuidString)")!
        #expect(LanguageStore.acceptLanguageID(in: defaults, preferredLanguages: ["pl-PL", "en-GB"]) == "pl")
        #expect(LanguageStore.acceptLanguageID(in: defaults, preferredLanguages: ["xx-YY"]) == "en")
        defaults.set("de", forKey: LanguageStore.storageKey)
        #expect(LanguageStore.acceptLanguageID(in: defaults, preferredLanguages: ["pl-PL"]) == "de")
    }

    @Test("Push token and Verba writes leave the warehouse screen cache alone, as on Android")
    func writesThatKeepTheCache() {
        #expect(ScreenCacheDrop.after(writeTo: ["push-token"]) == .nothing)
        #expect(ScreenCacheDrop.after(writeTo: ["verba", "context"]) == .nothing)
        #expect(ScreenCacheDrop.after(writeTo: ["delivery-notes", "5", "pick"]) == .warehouseWork)
    }

    @Test("Rows not opened for 7 days are swept once a day, also without a new sign-in")
    func dailySweep() {
        let now = OSAllocatedUnfairLock(initialState: Date(timeIntervalSince1970: 1_000_000))
        let clock: @Sendable () -> Date = { now.withLock { $0 } }
        let cache = ScreenCache(fileURL: FileManager.default.temporaryDirectory.appending(path: "screen-cache-\(UUID().uuidString).json"), now: clock)
        cache.signedIn(userID: 3)
        cache.save(["ok"], key: "stale")
        now.withLock { $0 += 8 * 86_400 }
        cache.save(["ok"], key: "fresh")
        #expect(cache.read([String].self, key: "stale") == nil)
        #expect(cache.read([String].self, key: "fresh")?.value == ["ok"])
    }
}

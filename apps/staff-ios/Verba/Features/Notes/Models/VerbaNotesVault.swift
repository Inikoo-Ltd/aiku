import Foundation
import LocalAuthentication
import Security

enum VerbaNotesVault {
    private static var keyService: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".notes-key" }
    private static var onlyHereService: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".notes-only-here" }
    private static var knownService: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".notes-known" }

    static var hasPasscode: Bool {
        LAContext().canEvaluatePolicy(.deviceOwnerAuthentication, error: nil)
    }

    @discardableResult
    static func keep(_ dataKey: Data, keyID: String, userID: Int) -> Bool {
        guard hasPasscode,
              let access = SecAccessControlCreateWithFlags(nil, kSecAttrAccessibleWhenPasscodeSetThisDeviceOnly, .userPresence, nil) else { return false }
        var attributes = query(keyService, account: account(keyID, userID))
        attributes[kSecAttrAccessControl as String] = access
        attributes[kSecValueData as String] = dataKey
        let status = SecItemAdd(attributes as CFDictionary, nil)
        return status == errSecSuccess || status == errSecDuplicateItem
    }

    static func holds(keyID: String, userID: Int) -> Bool {
        let context = LAContext()
        context.interactionNotAllowed = true
        var search = query(keyService, account: account(keyID, userID))
        search[kSecReturnAttributes as String] = true
        search[kSecUseAuthenticationContext as String] = context
        let status = SecItemCopyMatching(search as CFDictionary, nil)
        return status == errSecSuccess || status == errSecInteractionNotAllowed
    }

    static func read(keyID: String, userID: Int, reason: String) async -> Data? {
        let service = keyService
        let account = account(keyID, userID)
        return await Task.detached {
            let context = LAContext()
            context.localizedReason = reason
            var search = query(service, account: account)
            search[kSecReturnData as String] = true
            search[kSecUseAuthenticationContext as String] = context
            var item: CFTypeRef?
            guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess else { return nil }
            return item as? Data
        }.value
    }

    static func forget(keyID: String, userID: Int) {
        SecItemDelete(query(keyService, account: account(keyID, userID)) as CFDictionary)
    }

    @discardableResult
    static func setHasOnlyThisPhone(_ hasOnlyThisPhone: Bool, keyID: String, userID: Int) -> Bool {
        let item = query(onlyHereService, account: account(keyID, userID))
        guard hasOnlyThisPhone else {
            return SecItemDelete(item as CFDictionary) == errSecSuccess
        }
        var attributes = item
        attributes[kSecValueData as String] = Data()
        attributes[kSecAttrAccessible as String] = kSecAttrAccessibleWhenUnlockedThisDeviceOnly
        let status = SecItemAdd(attributes as CFDictionary, nil)
        return status == errSecSuccess || status == errSecDuplicateItem
    }

    static func hasOnlyThisPhone(keyID: String, userID: Int) -> Bool {
        SecItemCopyMatching(query(onlyHereService, account: account(keyID, userID)) as CFDictionary, nil) == errSecSuccess
    }

    static func knownKeyID(userID: Int) -> String? {
        var search = query(knownService, account: String(userID))
        search[kSecReturnData as String] = true
        var item: CFTypeRef?
        guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess, let data = item as? Data else { return nil }
        return String(data: data, encoding: .utf8)
    }

    static func remember(keyID: String, userID: Int) {
        forgetKnownKey(userID: userID)
        var attributes = query(knownService, account: String(userID))
        attributes[kSecValueData as String] = Data(keyID.utf8)
        attributes[kSecAttrAccessible as String] = kSecAttrAccessibleWhenUnlockedThisDeviceOnly
        SecItemAdd(attributes as CFDictionary, nil)
    }

    static func forgetKnownKey(userID: Int) {
        SecItemDelete(query(knownService, account: String(userID)) as CFDictionary)
    }

    private static func account(_ keyID: String, _ userID: Int) -> String { "\(userID).\(keyID)" }

    private static func query(_ service: String, account: String) -> [String: Any] {
        [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: account,
            kSecAttrSynchronizable as String: false
        ]
    }
}

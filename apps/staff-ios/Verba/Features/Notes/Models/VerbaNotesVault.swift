import Foundation
import LocalAuthentication
import Security

enum VerbaNotesVault {
    private static var keyService: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".notes-key" }
    private static var knownService: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".notes-known" }

    static var hasPasscode: Bool {
        LAContext().canEvaluatePolicy(.deviceOwnerAuthentication, error: nil)
    }

    static func keep(_ dataKey: Data, keyID: String, userID: Int) {
        forgetKey()
        guard hasPasscode,
              let access = SecAccessControlCreateWithFlags(nil, kSecAttrAccessibleWhenPasscodeSetThisDeviceOnly, .userPresence, nil) else { return }
        var attributes = query(keyService, userID: userID)
        attributes[kSecAttrGeneric as String] = Data(keyID.utf8)
        attributes[kSecAttrAccessControl as String] = access
        attributes[kSecValueData as String] = dataKey
        SecItemAdd(attributes as CFDictionary, nil)
    }

    static func keptKeyID(userID: Int) -> String? {
        let context = LAContext()
        context.interactionNotAllowed = true
        var search = query(keyService, userID: userID)
        search[kSecReturnAttributes as String] = true
        search[kSecUseAuthenticationContext as String] = context
        var item: CFTypeRef?
        guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess,
              let data = (item as? [String: Any])?[kSecAttrGeneric as String] as? Data else { return nil }
        return String(data: data, encoding: .utf8)
    }

    static func read(userID: Int, reason: String) async -> Data? {
        let service = keyService
        return await Task.detached {
            let context = LAContext()
            context.localizedReason = reason
            var search = query(service, userID: userID)
            search[kSecReturnData as String] = true
            search[kSecUseAuthenticationContext as String] = context
            var item: CFTypeRef?
            guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess else { return nil }
            return item as? Data
        }.value
    }

    static func forgetKey() {
        SecItemDelete([kSecClass as String: kSecClassGenericPassword, kSecAttrService as String: keyService] as CFDictionary)
    }

    static func knownKeyID(userID: Int) -> String? {
        var search = query(knownService, userID: userID)
        search[kSecReturnData as String] = true
        var item: CFTypeRef?
        guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess, let data = item as? Data else { return nil }
        return String(data: data, encoding: .utf8)
    }

    static func remember(keyID: String, userID: Int) {
        forgetKnownKey(userID: userID)
        var attributes = query(knownService, userID: userID)
        attributes[kSecValueData as String] = Data(keyID.utf8)
        attributes[kSecAttrAccessible as String] = kSecAttrAccessibleWhenUnlockedThisDeviceOnly
        SecItemAdd(attributes as CFDictionary, nil)
    }

    static func forgetKnownKey(userID: Int) {
        SecItemDelete(query(knownService, userID: userID) as CFDictionary)
    }

    private static func query(_ service: String, userID: Int) -> [String: Any] {
        [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: String(userID),
            kSecAttrSynchronizable as String: false
        ]
    }
}

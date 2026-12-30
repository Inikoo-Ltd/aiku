import Foundation
import Security

/// One code per phone, the same in every staff app on it.
final class SharedPhoneID: @unchecked Sendable {
    static let shared = SharedPhoneID(accessGroup: Bundle.main.object(forInfoDictionaryKey: "AikuSharedKeychainGroup") as? String)

    private let accessGroup: String?
    private let service: String
    private let lock = NSLock()
    private var cached: String?

    init(accessGroup: String?, service: String = "io.aiku.staff.phone") {
        self.accessGroup = accessGroup
        self.service = service
    }

    /// Nil when the shared Keychain cannot be read, for example before the first unlock: aiku then treats the phone as an unknown one.
    var value: String? {
        lock.withLock {
            if let cached { return cached }
            guard let query = baseQuery else { return nil }
            var (status, stored) = read(query)
            if status == errSecItemNotFound {
                var attributes = query
                attributes[kSecValueData as String] = Data(UUID().uuidString.lowercased().utf8)
                attributes[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
                SecItemAdd(attributes as CFDictionary, nil)
                (status, stored) = read(query)
            }
            cached = stored
            return stored
        }
    }

    private func read(_ base: [String: Any]) -> (OSStatus, String?) {
        var query = base
        query[kSecReturnData as String] = true
        query[kSecMatchLimit as String] = kSecMatchLimitOne
        var item: CFTypeRef?
        let status = SecItemCopyMatching(query as CFDictionary, &item)
        return (status, (item as? Data).flatMap { String(data: $0, encoding: .utf8) })
    }

    private var baseQuery: [String: Any]? {
        guard let accessGroup, !accessGroup.isEmpty else { return nil }
        return [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: "phone_id",
            kSecAttrAccessGroup as String: accessGroup
        ]
    }
}

import Foundation
import Security

struct SharedSignIn: Codable, Equatable, Sendable {
    let token: String
    let userID: Int
    let name: String
    let organisation: String?
    let appName: String

    var firstName: String {
        name.split(separator: " ").first.map(String.init) ?? name
    }

    var initials: String {
        name.split(separator: " ").prefix(2).compactMap(\.first).map(String.init).joined().uppercased()
    }
}

protocol SharedSignInStoring: Sendable {
    func load() -> SharedSignIn?
    func save(_ signIn: SharedSignIn)
    func clear()
}

struct NoSharedSignIn: SharedSignInStoring {
    func load() -> SharedSignIn? { nil }
    func save(_ signIn: SharedSignIn) {}
    func clear() {}
}

final class InMemorySharedSignIn: SharedSignInStoring, @unchecked Sendable {
    private let lock = NSLock()
    private var signIn: SharedSignIn?

    init(_ signIn: SharedSignIn? = nil) {
        self.signIn = signIn
    }

    func load() -> SharedSignIn? {
        lock.withLock { signIn }
    }

    func save(_ signIn: SharedSignIn) {
        lock.withLock { self.signIn = signIn }
    }

    func clear() {
        lock.withLock { signIn = nil }
    }
}

struct KeychainSharedSignIn: SharedSignInStoring {
    static let shared = KeychainSharedSignIn(accessGroup: Bundle.main.object(forInfoDictionaryKey: "AikuSharedKeychainGroup") as? String)

    let accessGroup: String?
    private let service = "io.aiku.staff.shared-sign-in"
    private let account = "session"

    func load() -> SharedSignIn? {
        guard var query = baseQuery else { return nil }
        query[kSecReturnData as String] = true
        query[kSecMatchLimit as String] = kSecMatchLimitOne
        var item: CFTypeRef?
        guard SecItemCopyMatching(query as CFDictionary, &item) == errSecSuccess,
              let data = item as? Data else {
            return nil
        }
        return try? JSONDecoder().decode(SharedSignIn.self, from: data)
    }

    func save(_ signIn: SharedSignIn) {
        guard let query = baseQuery, let data = try? JSONEncoder().encode(signIn) else { return }
        SecItemDelete(query as CFDictionary)
        var attributes = query
        attributes[kSecValueData as String] = data
        attributes[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
        SecItemAdd(attributes as CFDictionary, nil)
    }

    func clear() {
        guard let query = baseQuery else { return }
        SecItemDelete(query as CFDictionary)
    }

    private var baseQuery: [String: Any]? {
        guard let accessGroup, !accessGroup.isEmpty else { return nil }
        return [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: account,
            kSecAttrAccessGroup as String: accessGroup
        ]
    }
}

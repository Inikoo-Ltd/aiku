import CryptoKit
import Foundation
import os
import Security

enum VerbaDraftSeal {
    private static var service: String { (Bundle.main.bundleIdentifier ?? "io.aiku.verba") + ".draft-key" }
    private static let keys = OSAllocatedUnfairLock<[Int: SymmetricKey]>(uncheckedState: [:])

    static func sealed(_ plain: Data, for userID: Int) -> Data? {
        guard let key = cachedKey(for: userID) else { return nil }
        return seal(plain, with: key)
    }

    static func opened(_ sealed: Data, for userID: Int) -> Data? {
        guard let key = cachedKey(for: userID) else { return nil }
        return open(sealed, with: key)
    }

    private static func cachedKey(for userID: Int) -> SymmetricKey? {
        if let known = keys.withLockUnchecked({ $0[userID] }) {
            return known
        }
        guard let found = key(for: userID) else { return nil }
        keys.withLockUnchecked { $0[userID] = found }
        return found
    }

    static func seal(_ plain: Data, with key: SymmetricKey) -> Data? {
        try? AES.GCM.seal(plain, using: key).combined
    }

    static func open(_ sealed: Data, with key: SymmetricKey) -> Data? {
        guard let box = try? AES.GCM.SealedBox(combined: sealed) else { return nil }
        return try? AES.GCM.open(box, using: key)
    }

    static func key(for userID: Int) -> SymmetricKey? {
        if let stored = storedKey(of: userID) {
            return SymmetricKey(data: stored)
        }
        let fresh = SymmetricKey(size: .bits256)
        var attributes = query(userID)
        attributes[kSecValueData as String] = fresh.withUnsafeBytes { Data($0) }
        attributes[kSecAttrAccessible as String] = kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly
        let status = SecItemAdd(attributes as CFDictionary, nil)
        if status == errSecDuplicateItem {
            return storedKey(of: userID).map { SymmetricKey(data: $0) }
        }
        return status == errSecSuccess ? fresh : nil
    }

    static func forgetAllKeys() {
        keys.withLockUnchecked { $0 = [:] }
        let everyKey: [String: Any] = [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service
        ]
        SecItemDelete(everyKey as CFDictionary)
    }

    private static func storedKey(of userID: Int) -> Data? {
        var search = query(userID)
        search[kSecReturnData as String] = true
        var item: CFTypeRef?
        guard SecItemCopyMatching(search as CFDictionary, &item) == errSecSuccess else { return nil }
        return item as? Data
    }

    private static func query(_ userID: Int) -> [String: Any] {
        [
            kSecClass as String: kSecClassGenericPassword,
            kSecAttrService as String: service,
            kSecAttrAccount as String: String(userID),
            kSecAttrSynchronizable as String: false
        ]
    }
}

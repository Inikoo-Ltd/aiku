import CommonCrypto
import CryptoKit
import Foundation
import Security

struct VerbaLockedKey: Codable, Equatable, Sendable {
    var keyId: String
    var revision: Int?
    var format: Int
    var iterations: Int
    var salt: String
    var passphraseNonce: String
    var passphraseWrappedKey: String
    var recoveryNonce: String
    var recoveryWrappedKey: String
}

struct VerbaPassphraseLock: Equatable, Sendable {
    let iterations: Int
    let salt: String
    let nonce: String
    let wrappedKey: String
}

struct VerbaSealedNote: Codable, Equatable, Sendable {
    let id: String
    let keyId: String
    let version: Int
    let nonce: String
    let ciphertext: String
    let updatedAt: String?
}

struct VerbaNotePlain: Equatable, Sendable {
    var title = ""
    var text = ""
    var secret = false
    private var json = Data("{}".utf8)

    init(title: String = "", text: String = "", secret: Bool = false) {
        self.title = title
        self.text = text
        self.secret = secret
    }

    init(json: Data) throws {
        guard let fields = try JSONSerialization.jsonObject(with: json) as? [String: Any] else { throw VerbaNoteCrypto.Failure.wrongSecret }
        self.json = json
        title = fields["title"] as? String ?? ""
        text = fields["text"] as? String ?? ""
        secret = fields["secret"] as? Bool ?? false
    }

    func encoded() throws -> Data {
        var fields = try JSONSerialization.jsonObject(with: json) as? [String: Any] ?? [:]
        fields["title"] = title
        fields["text"] = text
        fields["secret"] = secret
        return try JSONSerialization.data(withJSONObject: fields)
    }
}

enum VerbaNoteSecret: Sendable {
    case passphrase(String)
    case recoveryKey(String)
}

enum VerbaNoteCrypto {
    static let format = 1
    static let fewestIterations = 600_000
    static let mostIterations = 10_000_000

    enum Failure: Error, Equatable {
        case wrongSecret
        case weakLock
        case newerFormat
    }

    private static let recoveryLetters = Array("0123456789ABCDEFGHJKMNPQRSTVWXYZ")
    private static let ulidLetters = Array("0123456789abcdefghjkmnpqrstvwxyz")
    private static let whiteSpace: Set<UInt32> = Set([0x09, 0x0A, 0x0B, 0x0C, 0x0D, 0x20, 0x85, 0xA0, 0x1680, 0x2028, 0x2029, 0x202F, 0x205F, 0x3000]).union(0x2000...0x200A)

    static func randomBytes(_ count: Int) -> Data {
        var bytes = [UInt8](repeating: 0, count: count)
        guard SecRandomCopyBytes(kSecRandomDefault, count, &bytes) == errSecSuccess else { fatalError("No secure random") }
        return Data(bytes)
    }

    static func cleanPassphrase(_ passphrase: String) -> String {
        var cleaned = String.UnicodeScalarView()
        var wasSpace = false
        for scalar in passphrase.precomposedStringWithCompatibilityMapping.unicodeScalars {
            let isSpace = whiteSpace.contains(scalar.value)
            if !isSpace {
                cleaned.append(scalar)
            } else if !wasSpace {
                cleaned.append(" ")
            }
            wasSpace = isSpace
        }
        if cleaned.first == " " { cleaned.removeFirst() }
        if cleaned.last == " " { cleaned.removeLast() }
        return String(cleaned)
    }

    static func key(fromPassphrase passphrase: String, salt: Data, iterations: Int) throws -> SymmetricKey {
        guard iterations >= fewestIterations, iterations <= mostIterations else { throw Failure.weakLock }
        let password = Array(cleanPassphrase(passphrase).utf8).map { CChar(bitPattern: $0) }
        var derived = [UInt8](repeating: 0, count: 32)
        let status = salt.withUnsafeBytes { saltBytes in
            CCKeyDerivationPBKDF(
                CCPBKDFAlgorithm(kCCPBKDF2), password, password.count,
                saltBytes.bindMemory(to: UInt8.self).baseAddress, salt.count,
                CCPseudoRandomAlgorithm(kCCPRFHmacAlgSHA256), UInt32(iterations),
                &derived, derived.count
            )
        }
        guard status == kCCSuccess else { throw Failure.wrongSecret }
        return SymmetricKey(data: derived)
    }

    static func writeRecoveryKey(_ secret: Data) -> String {
        var bytes = [UInt8](secret)
        bytes.append(Array(SHA256.hash(data: secret))[0])
        var bits = bytes.map { byte in (0..<8).reversed().map { (byte >> $0) & 1 == 1 ? "1" : "0" }.joined() }.joined()
        bits += String(repeating: "0", count: (5 - bits.count % 5) % 5)
        let letters = chunks(bits, of: 5).map { recoveryLetters[Int($0, radix: 2)!] }
        return chunks(String(letters), of: 4).joined(separator: "-")
    }

    static func readRecoveryKey(_ text: String) throws -> Data {
        let letters = text.uppercased()
            .replacingOccurrences(of: "O", with: "0")
            .replacingOccurrences(of: "I", with: "1")
            .replacingOccurrences(of: "L", with: "1")
            .filter { $0.isASCII && ($0.isNumber || $0.isLetter) }
        let values = letters.compactMap { recoveryLetters.firstIndex(of: $0) }
        guard letters.count == 53, values.count == 53 else { throw Failure.wrongSecret }
        let bits = values.map { value in (0..<5).reversed().map { (value >> $0) & 1 == 1 ? "1" : "0" }.joined() }.joined()
        let bytes = chunks(String(bits.prefix(264)), of: 8).map { UInt8($0, radix: 2)! }
        let secret = Data(bytes.prefix(32))
        guard Array(SHA256.hash(data: secret))[0] == bytes[32] else { throw Failure.wrongSecret }
        return secret
    }

    private static func chunks(_ text: String, of size: Int) -> [String] {
        let characters = Array(text)
        return stride(from: 0, to: characters.count, by: size).map { String(characters[$0..<min($0 + size, characters.count)]) }
    }

    static func makeKey(passphrase: String, userID: Int) throws -> (locked: VerbaLockedKey, dataKey: Data, recoveryKey: String) {
        let keyID = UUID().uuidString.lowercased()
        let dataKey = randomBytes(32)
        let recoverySecret = randomBytes(32)
        let recovery = try seal(dataKey, with: SymmetricKey(data: recoverySecret), label: keyLabel("recovery", keyID, userID))
        let lock = try lockWithPassphrase(dataKey, passphrase: passphrase, keyID: keyID, userID: userID)
        let locked = VerbaLockedKey(
            keyId: keyID, format: format, iterations: lock.iterations, salt: lock.salt,
            passphraseNonce: lock.nonce, passphraseWrappedKey: lock.wrappedKey,
            recoveryNonce: recovery.nonce, recoveryWrappedKey: recovery.sealed
        )
        return (locked, dataKey, writeRecoveryKey(recoverySecret))
    }

    static func lockWithPassphrase(_ dataKey: Data, passphrase: String, keyID: String, userID: Int) throws -> VerbaPassphraseLock {
        let salt = randomBytes(16)
        let key = try key(fromPassphrase: passphrase, salt: salt, iterations: fewestIterations)
        let locked = try seal(dataKey, with: key, label: keyLabel("passphrase", keyID, userID))
        return VerbaPassphraseLock(iterations: fewestIterations, salt: salt.base64EncodedString(), nonce: locked.nonce, wrappedKey: locked.sealed)
    }

    static func openKey(_ locked: VerbaLockedKey, with secret: VerbaNoteSecret, userID: Int) throws -> Data {
        guard locked.format == format else { throw Failure.newerFormat }
        switch secret {
        case .passphrase(let passphrase):
            guard let salt = Data(base64Encoded: locked.salt) else { throw Failure.wrongSecret }
            let key = try key(fromPassphrase: passphrase, salt: salt, iterations: locked.iterations)
            return try unseal(locked.passphraseWrappedKey, nonce: locked.passphraseNonce, with: key, label: keyLabel("passphrase", locked.keyId, userID))
        case .recoveryKey(let text):
            let key = SymmetricKey(data: try readRecoveryKey(text))
            return try unseal(locked.recoveryWrappedKey, nonce: locked.recoveryNonce, with: key, label: keyLabel("recovery", locked.keyId, userID))
        }
    }

    static func sealNote(_ note: VerbaNotePlain, key: SymmetricKey, keyID: String, noteID: String, userID: Int, version: Int) throws -> (nonce: String, ciphertext: String) {
        let sealed = try seal(try note.encoded(), with: key, label: noteLabel(keyID, noteID, userID, version))
        return (sealed.nonce, sealed.sealed)
    }

    static func openNote(_ sealed: VerbaSealedNote, key: SymmetricKey, userID: Int) throws -> VerbaNotePlain {
        try VerbaNotePlain(json: unseal(sealed.ciphertext, nonce: sealed.nonce, with: key, label: noteLabel(sealed.keyId, sealed.id, userID, sealed.version)))
    }

    static func writeProof(dataKey: Data, keyID: String, userID: Int) -> String {
        let text = "verba-notes|\(format)|write|\(keyID.lowercased())|\(userID)"
        return Data(HMAC<SHA256>.authenticationCode(for: Data(text.utf8), using: SymmetricKey(data: dataKey))).base64EncodedString()
    }

    static func newNoteID(now: Date = .now) -> String {
        var time = Int(now.timeIntervalSince1970 * 1000)
        var head: [Character] = []
        for _ in 0..<10 {
            head.insert(ulidLetters[time % 32], at: 0)
            time /= 32
        }
        return String(head) + String(randomBytes(16).map { ulidLetters[Int($0 % 32)] })
    }

    private static func keyLabel(_ lock: String, _ keyID: String, _ userID: Int) -> Data {
        Data("verba-notes|\(format)|key|\(lock)|\(keyID.lowercased())|\(userID)".utf8)
    }

    private static func noteLabel(_ keyID: String, _ noteID: String, _ userID: Int, _ version: Int) -> Data {
        Data("verba-notes|\(format)|note|\(keyID.lowercased())|\(noteID.lowercased())|\(userID)|\(version)".utf8)
    }

    private static func seal(_ plain: Data, with key: SymmetricKey, label: Data) throws -> (nonce: String, sealed: String) {
        let nonce = randomBytes(12)
        let box = try AES.GCM.seal(plain, using: key, nonce: AES.GCM.Nonce(data: nonce), authenticating: label)
        return (nonce.base64EncodedString(), (box.ciphertext + box.tag).base64EncodedString())
    }

    private static func unseal(_ sealed: String, nonce: String, with key: SymmetricKey, label: Data) throws -> Data {
        guard let bytes = Data(base64Encoded: sealed), bytes.count >= 16, let nonceBytes = Data(base64Encoded: nonce) else {
            throw Failure.wrongSecret
        }
        do {
            let box = try AES.GCM.SealedBox(nonce: AES.GCM.Nonce(data: nonceBytes), ciphertext: bytes.dropLast(16), tag: bytes.suffix(16))
            return try AES.GCM.open(box, using: key, authenticating: label)
        } catch {
            throw Failure.wrongSecret
        }
    }
}

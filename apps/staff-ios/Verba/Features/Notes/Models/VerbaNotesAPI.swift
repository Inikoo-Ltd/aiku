import Foundation

struct VerbaNotesKeyState: Decodable, Sendable {
    let userId: Int
    let exists: Bool
    let keyId: String?
    let isOpen: Bool
    let key: VerbaLockedKey?
}

struct VerbaPlainNote: Decodable, Equatable, Sendable {
    let id: String
    let version: Int
    let content: String
    let updatedAt: String?
}

enum VerbaStoredNote: Decodable, Equatable, Sendable {
    case plain(VerbaPlainNote)
    case hidden(VerbaSealedNote)

    private enum CodingKeys: CodingKey {
        case content
    }

    init(from decoder: Decoder) throws {
        let isPlain = try decoder.container(keyedBy: CodingKeys.self).contains(.content)
        self = isPlain ? .plain(try VerbaPlainNote(from: decoder)) : .hidden(try VerbaSealedNote(from: decoder))
    }

    var id: String {
        switch self {
        case .plain(let note): note.id
        case .hidden(let note): note.id
        }
    }

    var version: Int {
        switch self {
        case .plain(let note): note.version
        case .hidden(let note): note.version
        }
    }

    var updatedAt: String? {
        switch self {
        case .plain(let note): note.updatedAt
        case .hidden(let note): note.updatedAt
        }
    }

    var isHidden: Bool {
        if case .hidden = self { true } else { false }
    }
}

struct VerbaNoteSave: Encodable, Equatable, Sendable {
    let baseVersion: Int
    var keyId: String?
    var nonce: String?
    var ciphertext: String?
    var content: String?
    var plainBaseVersion: Int?
    var hiddenBaseVersion: Int?
    var proof = ""

    var isHidden: Bool { content == nil }

    private enum CodingKeys: String, CodingKey {
        case keyId, baseVersion, nonce, ciphertext, content, plainBaseVersion, hiddenBaseVersion
    }

    func isStored(as note: VerbaStoredNote) -> Bool {
        switch note {
        case .plain(let note): note.content == content
        case .hidden(let note): note.nonce == nonce
        }
    }
}

struct VerbaNewKeyBody: Encodable, Sendable {
    let keyId: String
    let format: Int
    let iterations: Int
    let salt: String
    let passphraseNonce: String
    let passphraseWrappedKey: String
    let recoveryNonce: String
    let recoveryWrappedKey: String
    let writeProof: String

    init(_ key: VerbaLockedKey, writeProof: String) {
        self.writeProof = writeProof
        keyId = key.keyId
        format = key.format
        iterations = key.iterations
        salt = key.salt
        passphraseNonce = key.passphraseNonce
        passphraseWrappedKey = key.passphraseWrappedKey
        recoveryNonce = key.recoveryNonce
        recoveryWrappedKey = key.recoveryWrappedKey
    }
}

struct VerbaResetBody: Encodable, Sendable {
    struct Note: Encodable, Sendable {
        let id: String
        let version: Int
        let nonce: String
        let ciphertext: String
    }

    var key: VerbaNewKeyBody
    let oldKeyId: String
    let oldRevision: Int
    let notes: [Note]
    var signOutDevices = false

    private enum Extra: String, CodingKey {
        case oldKeyId, oldRevision, notes, signOutDevices
    }

    func encode(to encoder: Encoder) throws {
        try key.encode(to: encoder)
        var container = encoder.container(keyedBy: Extra.self)
        try container.encode(oldKeyId, forKey: .oldKeyId)
        try container.encode(oldRevision, forKey: .oldRevision)
        try container.encode(notes, forKey: .notes)
        try container.encode(signOutDevices, forKey: .signOutDevices)
    }
}

private struct VerbaPassphraseBody: Encodable {
    let keyId: String
    let revision: Int
    let iterations: Int
    let salt: String
    let passphraseNonce: String
    let passphraseWrappedKey: String
}

private struct VerbaNoteData: Decodable {
    let data: VerbaStoredNote?
    let keyId: String?
}

enum VerbaNotesFailure: Error {
    case confirmFirst
    case refused
    case changed(current: VerbaStoredNote?, keyID: String?)
    case gone
}

struct VerbaNotesAPI: Sendable {
    var client: APIClient = .shared

    private static let base = "mobile/verba/notes"
    private static let proofHeader = "X-Notes-Proof"

    func key(proof: String = "") async throws -> VerbaNotesKeyState {
        var endpoint = Endpoint(path: "\(Self.base)/key")
        if !proof.isEmpty { endpoint.headers[Self.proofHeader] = proof }
        return try await decode(endpoint)
    }

    func open(password: String) async throws -> VerbaNotesKeyState {
        try await decode(.jsonBody("\(Self.base)/key/open", method: .post, ["password": password]))
    }

    func store(_ key: VerbaNewKeyBody) async throws {
        _ = try await send(.jsonBody("\(Self.base)/key", method: .post, key))
    }

    func changePassphrase(keyID: String, revision: Int, lock: VerbaPassphraseLock, proof: String) async throws {
        let body = VerbaPassphraseBody(keyId: keyID, revision: revision, iterations: lock.iterations, salt: lock.salt, passphraseNonce: lock.nonce, passphraseWrappedKey: lock.wrappedKey)
        var endpoint = Endpoint.jsonBody("\(Self.base)/key/passphrase", method: .patch, body)
        endpoint.headers[Self.proofHeader] = proof
        _ = try await send(endpoint)
    }

    func reset(_ body: VerbaResetBody) async throws {
        _ = try await send(.jsonBody("\(Self.base)/key/reset", method: .post, body))
    }

    func startOver(keyID: String) async throws {
        struct Body: Encodable {
            let keyId: String
            let deleteAllNotes = true
        }
        _ = try await send(.jsonBody("\(Self.base)/key", method: .delete, Body(keyId: keyID)))
    }

    private static func path(isHidden: Bool, _ id: String? = nil) -> String {
        [base, isHidden ? nil : "plain", id].compactMap(\.self).joined(separator: "/")
    }

    func notes(isHidden: Bool) async throws -> [VerbaStoredNote] {
        struct Answer: Decodable {
            let data: [VerbaStoredNote]
        }
        let answer: Answer = try await decode(Endpoint(path: Self.path(isHidden: isHidden)))
        return answer.data
    }

    private struct Categories: Codable {
        let data: [VerbaNoteCategory]
    }

    func categories() async throws -> [VerbaNoteCategory] {
        let answer: Categories = try await decode(Endpoint(path: "\(Self.base)/categories"))
        return answer.data
    }

    func save(categories: [VerbaNoteCategory]) async throws -> [VerbaNoteCategory] {
        let answer: Categories = try await decode(.jsonBody("\(Self.base)/categories", method: .put, ["categories": categories]))
        return answer.data
    }

    func note(_ id: String, isHidden: Bool) async throws -> VerbaStoredNote {
        let answer: VerbaNoteData = try await decode(Endpoint(path: Self.path(isHidden: isHidden, id)))
        guard let data = answer.data else { throw VerbaNotesFailure.gone }
        return data
    }

    func save(_ id: String, _ save: VerbaNoteSave) async throws -> VerbaStoredNote {
        var endpoint = Endpoint.jsonBody(Self.path(isHidden: save.isHidden, id), method: .put, save)
        if !save.proof.isEmpty { endpoint.headers[Self.proofHeader] = save.proof }
        let answer: VerbaNoteData = try await decode(endpoint)
        guard let data = answer.data else { throw VerbaNotesFailure.gone }
        return data
    }

    func delete(_ id: String, isHidden: Bool, baseVersion: Int, proof: String) async throws {
        var endpoint = Endpoint.jsonBody(Self.path(isHidden: isHidden, id), method: .delete, ["base_version": baseVersion])
        if isHidden { endpoint.headers[Self.proofHeader] = proof }
        _ = try await send(endpoint)
    }

    private func send(_ endpoint: Endpoint) async throws -> Data {
        let (data, response) = try await client.perform(endpoint)
        switch response.statusCode {
        case 403 where endpoint.headers[Self.proofHeader] != nil:
            throw VerbaNotesFailure.refused
        case 404:
            throw VerbaNotesFailure.gone
        case 409:
            let current = try? Self.decoder.decode(VerbaNoteData.self, from: data)
            throw VerbaNotesFailure.changed(current: current?.data, keyID: current?.keyId)
        case 423:
            throw VerbaNotesFailure.confirmFirst
        default:
            try client.check(response, data: data)
            return data
        }
    }

    private func decode<Response: Decodable>(_ endpoint: Endpoint) async throws -> Response {
        try Self.decoder.decode(Response.self, from: try await send(endpoint))
    }

    private static var decoder: JSONDecoder {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return decoder
    }
}

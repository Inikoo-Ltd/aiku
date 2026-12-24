import Foundation

struct VerbaNotesKeyState: Decodable, Sendable {
    let userId: Int
    let exists: Bool
    let keyId: String?
    let isOpen: Bool
    let key: VerbaLockedKey?
}

struct VerbaNoteSave: Encodable, Equatable, Sendable {
    let keyId: String
    let baseVersion: Int
    let nonce: String
    let ciphertext: String
    var proof = ""

    private enum CodingKeys: String, CodingKey {
        case keyId, baseVersion, nonce, ciphertext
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
    let data: VerbaSealedNote?
    let keyId: String?
}

enum VerbaNotesFailure: Error {
    case confirmFirst
    case refused
    case changed(current: VerbaSealedNote?, keyID: String?)
    case gone
}

struct VerbaNotesAPI: Sendable {
    var client: APIClient = .shared

    private static let base = "mobile/verba/notes"
    private static let proofHeader = "X-Notes-Proof"

    func key() async throws -> VerbaNotesKeyState {
        try await decode(Endpoint(path: "\(Self.base)/key"))
    }

    func open(password: String) async throws -> VerbaNotesKeyState {
        try await decode(.jsonBody("\(Self.base)/key/open", method: .post, ["password": password]))
    }

    func store(_ key: VerbaNewKeyBody) async throws {
        _ = try await send(.jsonBody("\(Self.base)/key", method: .post, key))
    }

    func changePassphrase(keyID: String, revision: Int, lock: VerbaPassphraseLock) async throws {
        let body = VerbaPassphraseBody(keyId: keyID, revision: revision, iterations: lock.iterations, salt: lock.salt, passphraseNonce: lock.nonce, passphraseWrappedKey: lock.wrappedKey)
        _ = try await send(.jsonBody("\(Self.base)/key/passphrase", method: .patch, body))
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

    func notes() async throws -> [VerbaSealedNote] {
        struct Answer: Decodable {
            let data: [VerbaSealedNote]
        }
        let answer: Answer = try await decode(Endpoint(path: Self.base))
        return answer.data
    }

    func note(_ id: String) async throws -> VerbaSealedNote {
        let answer: VerbaNoteData = try await decode(Endpoint(path: "\(Self.base)/\(id)"))
        guard let data = answer.data else { throw VerbaNotesFailure.gone }
        return data
    }

    func save(_ id: String, _ save: VerbaNoteSave) async throws -> VerbaSealedNote {
        var endpoint = Endpoint.jsonBody("\(Self.base)/\(id)", method: .put, save)
        endpoint.headers[Self.proofHeader] = save.proof
        let answer: VerbaNoteData = try await decode(endpoint)
        guard let data = answer.data else { throw VerbaNotesFailure.gone }
        return data
    }

    func delete(_ id: String, baseVersion: Int, proof: String) async throws {
        var endpoint = Endpoint.jsonBody("\(Self.base)/\(id)", method: .delete, ["base_version": baseVersion])
        endpoint.headers[Self.proofHeader] = proof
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

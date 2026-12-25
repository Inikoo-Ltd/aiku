import CryptoKit
import Foundation
import Testing
@testable import Verba

private struct Fixture: Decodable {
    let userId: Int
    let passphrase: String
    let passphraseAsTyped: [String]
    let recoveryKey: String
    let key: VerbaLockedKey
    let sealed: VerbaSealedNote
    let writeProof: String
}

@Suite struct VerbaNotesTests {
    private static let repository = URL(filePath: #filePath).deletingLastPathComponent().appending(path: "../../..").standardized

    private func fixtureData() throws -> Data {
        try Data(contentsOf: Self.repository.appending(path: "tests/fixtures/verba-notes-format-1.json"))
    }

    private func fixture() throws -> Fixture {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(Fixture.self, from: fixtureData())
    }

    @Test func opensTheSharedFixtureWithEverySecret() throws {
        let fixture = try fixture()
        let expected = try #require((JSONSerialization.jsonObject(with: fixtureData()) as? [String: Any])?["note"] as? NSDictionary)
        let typed = [fixture.passphrase] + fixture.passphraseAsTyped
        let secrets = typed.map(VerbaNoteSecret.passphrase) + [.recoveryKey(fixture.recoveryKey), .recoveryKey(fixture.recoveryKey.lowercased().replacingOccurrences(of: "-", with: " "))]
        for secret in secrets {
            let key = SymmetricKey(data: try VerbaNoteCrypto.openKey(fixture.key, with: secret, userID: fixture.userId))
            let note = try VerbaNoteCrypto.openNote(fixture.sealed, key: key, userID: fixture.userId)
            #expect(try JSONSerialization.jsonObject(with: note.encoded()) as? NSDictionary == expected)
        }
    }

    @Test func makesTheSameWriteProofAsTheWeb() throws {
        let fixture = try fixture()
        let dataKey = try VerbaNoteCrypto.openKey(fixture.key, with: .recoveryKey(fixture.recoveryKey), userID: fixture.userId)
        #expect(VerbaNoteCrypto.writeProof(dataKey: dataKey, keyID: fixture.key.keyId.uppercased(), userID: fixture.userId) == fixture.writeProof)
    }

    @Test func keepsUnknownFieldsWhenSavedAgain() throws {
        let fixture = try fixture()
        let key = SymmetricKey(data: try VerbaNoteCrypto.openKey(fixture.key, with: .recoveryKey(fixture.recoveryKey), userID: fixture.userId))
        var note = try VerbaNoteCrypto.openNote(fixture.sealed, key: key, userID: fixture.userId)
        note.title = "Changed"
        let resealed = try VerbaNoteCrypto.sealNote(note, key: key, keyID: fixture.sealed.keyId, noteID: fixture.sealed.id, userID: fixture.userId, version: 2)
        let reopened = try VerbaNoteCrypto.openNote(
            VerbaSealedNote(id: fixture.sealed.id, keyId: fixture.sealed.keyId, version: 2, nonce: resealed.nonce, ciphertext: resealed.ciphertext, updatedAt: nil),
            key: key, userID: fixture.userId
        )
        let fields = try #require(JSONSerialization.jsonObject(with: reopened.encoded()) as? [String: Any])
        #expect(reopened.title == "Changed")
        #expect((fields["from_a_newer_app"] as? [String: Any])?["pinned"] as? Bool == true)
    }

    @Test func refusesAnythingElse() throws {
        let fixture = try fixture()
        let key = SymmetricKey(data: try VerbaNoteCrypto.openKey(fixture.key, with: .recoveryKey(fixture.recoveryKey), userID: fixture.userId))
        let sealed = fixture.sealed
        let other = "00000000-0000-0000-0000-000000000000"
        let wrong: [(VerbaSealedNote, Int)] = [
            (VerbaSealedNote(id: sealed.id, keyId: sealed.keyId, version: 2, nonce: sealed.nonce, ciphertext: sealed.ciphertext, updatedAt: nil), fixture.userId),
            (VerbaSealedNote(id: VerbaNoteCrypto.newNoteID(), keyId: sealed.keyId, version: 1, nonce: sealed.nonce, ciphertext: sealed.ciphertext, updatedAt: nil), fixture.userId),
            (VerbaSealedNote(id: sealed.id, keyId: other, version: 1, nonce: sealed.nonce, ciphertext: sealed.ciphertext, updatedAt: nil), fixture.userId),
            (sealed, fixture.userId + 1)
        ]
        for (note, user) in wrong {
            #expect(throws: VerbaNoteCrypto.Failure.wrongSecret) { try VerbaNoteCrypto.openNote(note, key: key, userID: user) }
        }
        var weak = fixture.key
        weak.iterations = 599_999
        #expect(throws: VerbaNoteCrypto.Failure.weakLock) { try VerbaNoteCrypto.openKey(weak, with: .passphrase(fixture.passphrase), userID: fixture.userId) }
        var slow = fixture.key
        slow.iterations = 10_000_001
        #expect(throws: VerbaNoteCrypto.Failure.weakLock) { try VerbaNoteCrypto.openKey(slow, with: .passphrase(fixture.passphrase), userID: fixture.userId) }
        var newer = fixture.key
        newer.format = 2
        #expect(throws: VerbaNoteCrypto.Failure.newerFormat) { try VerbaNoteCrypto.openKey(newer, with: .passphrase(fixture.passphrase), userID: fixture.userId) }
        #expect(throws: VerbaNoteCrypto.Failure.wrongSecret) { try VerbaNoteCrypto.openKey(fixture.key, with: .passphrase("copper river lantern oslo fable"), userID: fixture.userId) }
    }

    @Test func makesKeysTheOtherAppsCanRead() throws {
        let made = try VerbaNoteCrypto.makeKey(passphrase: "  six  words make a long passphrase ", userID: 7)
        #expect(made.locked.keyId == made.locked.keyId.lowercased())
        #expect(made.recoveryKey.replacingOccurrences(of: "-", with: "").count == 53)
        #expect(try VerbaNoteCrypto.openKey(made.locked, with: .passphrase("six words make a long passphrase"), userID: 7) == made.dataKey)
        #expect(try VerbaNoteCrypto.openKey(made.locked, with: .recoveryKey(made.recoveryKey), userID: 7) == made.dataKey)
        let id = VerbaNoteCrypto.newNoteID()
        #expect(id.count == 26)
        #expect(id == id.lowercased())
        let fixture = try fixture()
        #expect(VerbaNoteCrypto.writeRecoveryKey(try VerbaNoteCrypto.readRecoveryKey(fixture.recoveryKey)) == fixture.recoveryKey)
    }

    @Test func sendsTheWriteProofOfANewKeyAndKeepsItOutOfCrashReports() throws {
        let body = VerbaNewKeyBody(try fixture().key, writeProof: "proof")
        let reset = VerbaResetBody(key: body, oldKeyId: "old", oldRevision: 1, notes: [])
        for endpoint in [Endpoint.jsonBody("key", method: .post, body), Endpoint.jsonBody("key/reset", method: .post, reset)] {
            let sent = try #require(JSONSerialization.jsonObject(with: endpoint.body ?? Data()) as? [String: Any])
            #expect(sent["write_proof"] as? String == "proof")
        }
        #expect(CrashReporting.withoutSecrets(["x-notes-proof": "proof", "Accept": "application/json"]) == ["Accept": "application/json"])
    }

    @Test func bundlesTheSameWordListAsTheWeb() throws {
        let bundled = try Data(contentsOf: try #require(Bundle.main.url(forResource: "words", withExtension: "json")))
        #expect(bundled == (try Data(contentsOf: Self.repository.appending(path: "resources/js/VerbaNotes/words.json"))))
        #expect(VerbaPassphrase.sevenWords().split(separator: " ").count == 7)
    }

    @Test func checklistLinesAndListTexts() {
        let text = "intro\nmore\n- [ ] buy\n- [x] done\nafter"
        let blocks = VerbaChecklist.blocks(text)
        #expect(blocks.map(\.isCheck) == [false, true, true, false])
        #expect(blocks.map(\.id) == [0, 2, 3, 4])
        #expect(VerbaChecklist.replacing(blocks[0], with: ["intro", "more"], in: text) == text)
        #expect(VerbaChecklist.replacing(blocks[1], with: [VerbaChecklist.line("buy", done: true)], in: text) == "intro\nmore\n- [x] buy\n- [x] done\nafter")
        #expect(VerbaNotePlain(text: "hunter2\nsecond").listTitle(isHidden: true) == nil)
        let plain = VerbaNotePlain(text: "- [ ] buy\nmilk")
        #expect(plain.listTitle(isHidden: false) == "buy")
        #expect(plain.listPreview == "milk")
    }
}

private actor FakeNotesServer: HTTPTransport {
    enum PutAnswer {
        case saved, ownNonce, otherNonce, refused
    }

    private(set) var puts: [[String: Any]] = []
    private(set) var plain: [String: [String: Any]] = [:]
    private(set) var isFolderEmpty = false
    private var losesNextAnswer = false
    private var hasOwnKey = false
    private var isPasswordConfirmed = true
    private var losesNextKeyAnswer = false
    private(set) var ownKey: [String: Any]?
    private(set) var wasKeptBeforeStoring = false
    private(set) var proofs: [String] = []
    private(set) var deletedBaseVersion: Int?
    private var replacedKeyID: String?
    private var answers: [PutAnswer] = []
    private var isHeld = false
    private var held: CheckedContinuation<Void, Never>?
    private let fixture: Data

    init(fixture: Data) {
        self.fixture = fixture
    }

    func answer(_ answers: [PutAnswer], holdingTheFirst: Bool = false) {
        self.answers = answers
        isHeld = holdingTheFirst
    }

    func loseNextAnswer() {
        losesNextAnswer = true
    }

    func unhideElsewhere(_ id: String) {
        plain[id] = ["id": id, "version": 9, "content": "{}"]
    }

    func content(_ id: String) -> String {
        plain[id]?["content"] as? String ?? ""
    }

    var plainCount: Int { plain.count }

    private func answerPlain(_ request: URLRequest, id: String) throws -> (Int, [String: Any]) {
        guard request.httpMethod == "PUT" else { return (200, ["data": Array(plain.values)]) }
        let sent = try #require(JSONSerialization.jsonObject(with: request.httpBody ?? Data()) as? [String: Any])
        let old = plain[id]?["version"] as? Int ?? 0
        guard sent["base_version"] as? Int == old else { return (409, ["data": plain[id] ?? NSNull()]) }
        if sent["hidden_base_version"] != nil { isFolderEmpty = true }
        plain[id] = ["id": id, "version": (sent["hidden_base_version"] as? Int ?? old) + 1, "content": sent["content"] ?? ""]
        return (200, ["data": plain[id] ?? NSNull()])
    }

    func startWithoutAKey() {
        hasOwnKey = true
        isPasswordConfirmed = false
    }

    func loseNextKeyAnswer() {
        losesNextKeyAnswer = true
    }

    func lockedKey() throws -> VerbaLockedKey {
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        return try decoder.decode(VerbaLockedKey.self, from: JSONSerialization.data(withJSONObject: try #require(ownKey)))
    }

    private func answerKey(_ request: URLRequest, userID: Int) throws -> (Int, [String: Any]) {
        let proof = request.value(forHTTPHeaderField: "X-Notes-Proof")
        if request.httpMethod == "PATCH", !isPasswordConfirmed, proof == nil || proof != ownKey?["write_proof"] as? String {
            return (423, ["message": "Confirm your password first."])
        }
        if let body = request.httpBody, request.httpMethod != "GET" {
            let sent = try #require(JSONSerialization.jsonObject(with: body) as? [String: Any])
            if request.httpMethod == "POST" {
                let keyID = sent["key_id"] as? String ?? ""
                wasKeptBeforeStoring = VerbaNotesVault.holds(keyID: keyID, userID: userID) && VerbaNotesVault.hasOnlyThisPhone(keyID: keyID, userID: userID)
            }
            let revision = (ownKey?["revision"] as? Int ?? 0) + 1
            ownKey = (ownKey ?? [:]).merging(sent) { $1 }.merging(["revision": revision]) { $1 }
        }
        let isProven = isPasswordConfirmed || (proof != nil && proof == ownKey?["write_proof"] as? String)
        return (200, ["user_id": userID, "exists": ownKey != nil, "key_id": ownKey?["key_id"] ?? NSNull(), "is_open": isPasswordConfirmed, "key": isProven ? ownKey ?? NSNull() : NSNull()])
    }

    func replaceKey() {
        replacedKeyID = "00000000-0000-0000-0000-000000000000"
    }

    func release() {
        isHeld = false
        held?.resume()
        held = nil
    }

    var putCount: Int { puts.count }
    var baseVersions: [Int] { puts.compactMap { $0["base_version"] as? Int } }
    var sentText: String { puts.compactMap { $0["ciphertext"] as? String }.joined() }

    func data(for request: URLRequest) async throws -> (Data, URLResponse) {
        let url = try #require(request.url)
        let parts = try #require(JSONSerialization.jsonObject(with: fixture) as? [String: Any])
        let key = try #require(parts["key"] as? [String: Any])
        let note = try #require(parts["sealed"] as? [String: Any])
        var status = 200
        let body: [String: Any]
        if hasOwnKey, url.path.contains("/notes/key") {
            (status, body) = try answerKey(request, userID: parts["user_id"] as? Int ?? 0)
            if losesNextKeyAnswer, request.httpMethod != "GET" {
                losesNextKeyAnswer = false
                throw URLError(.networkConnectionLost)
            }
        } else if url.path.hasSuffix("/notes/key") {
            body = ["user_id": parts["user_id"] ?? 0, "exists": true, "key_id": replacedKeyID ?? key["key_id"] ?? "", "is_open": true, "key": key]
        } else if url.path.contains("/notes/plain") {
            (status, body) = try answerPlain(request, id: url.lastPathComponent)
        } else if request.httpMethod == "PUT" {
            let sent = try #require(JSONSerialization.jsonObject(with: request.httpBody ?? Data()) as? [String: Any])
            puts.append(sent)
            proofs.append(request.value(forHTTPHeaderField: "X-Notes-Proof") ?? "")
            if isHeld {
                await withCheckedContinuation { held = $0 }
            }
            let answer = answers.isEmpty ? .saved : answers.removeFirst()
            var data = note
            data["version"] = (sent["base_version"] as? Int ?? 0) + 1
            data["nonce"] = answer == .otherNonce ? "AAAAAAAAAAAAAAAA" : sent["nonce"]
            data["ciphertext"] = sent["ciphertext"]
            data["id"] = url.lastPathComponent
            if let hiding = sent["plain_base_version"] as? Int {
                data["version"] = hiding + 1
                plain[url.lastPathComponent] = nil
            }
            status = answer == .saved ? 200 : answer == .refused ? 403 : 409
            body = ["data": data, "key_id": key["key_id"] ?? ""]
        } else if request.httpMethod == "DELETE" {
            let sent = try #require(JSONSerialization.jsonObject(with: request.httpBody ?? Data()) as? [String: Any])
            deletedBaseVersion = sent["base_version"] as? Int
            proofs.append(request.value(forHTTPHeaderField: "X-Notes-Proof") ?? "")
            body = ["ok": true]
        } else {
            body = ["data": isFolderEmpty || hasOwnKey ? [] : [note]]
        }
        if losesNextAnswer, request.httpMethod == "PUT" {
            losesNextAnswer = false
            throw URLError(.networkConnectionLost)
        }
        let response = try #require(HTTPURLResponse(url: url, statusCode: status, httpVersion: nil, headerFields: nil))
        return (try JSONSerialization.data(withJSONObject: body), response)
    }
}

@MainActor
@Suite(.serialized) struct VerbaNotesStoreTests {
    private func opened() async throws -> (VerbaNotesStore, FakeNotesServer, String) {
        let repository = URL(filePath: #filePath).deletingLastPathComponent().appending(path: "../../..").standardized
        let data = try Data(contentsOf: repository.appending(path: "tests/fixtures/verba-notes-format-1.json"))
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let fixture = try decoder.decode(Fixture.self, from: data)
        VerbaNotesVault.forgetKnownKey(userID: fixture.userId)
        let server = FakeNotesServer(fixture: data)
        let store = VerbaNotesStore(api: VerbaNotesAPI(client: APIClient(configuration: .current, transport: server)))
        await store.enterHidden()
        await store.unlock(with: .recoveryKey(fixture.recoveryKey))
        store.showList()
        try #require(store.notes.count == 1)
        return (store, server, fixture.sealed.id)
    }

    private func type(_ title: String, in id: String, _ store: VerbaNotesStore) {
        store.open(id)
        store.edit(id) { $0.title = title }
        store.closeNote()
    }

    private func until(_ condition: () async -> Bool) async throws {
        for _ in 0..<300 {
            if await condition() { return }
            try await Task.sleep(for: .milliseconds(10))
        }
        Issue.record("Timed out")
    }

    @Test func aRefusalWithOurOwnNonceCountsAsSaved() async throws {
        let (store, server, id) = try await opened()
        await server.answer([.ownNonce])
        type("mine", in: id, store)
        try await until { store.saveState(id) == .saved && store.notes.first?.version == 2 }
        #expect(store.conflicts[id] == nil)
        #expect(await server.putCount == 1)
    }

    @Test func aRefusalWithAnotherNonceKeepsWhatWasTyped() async throws {
        let (store, server, id) = try await opened()
        await server.answer([.otherNonce])
        type("mine", in: id, store)
        try await until { store.conflicts[id] != nil }
        #expect(store.notes.first?.note?.title == "mine")
        #expect(await server.putCount == 1)
    }

    @Test func aSecondSaveWaitsAndBuildsOnTheReturnedVersion() async throws {
        let (store, server, id) = try await opened()
        await server.answer([], holdingTheFirst: true)
        type("first", in: id, store)
        try await until { await server.putCount == 1 }
        type("second", in: id, store)
        try await Task.sleep(for: .milliseconds(100))
        #expect(await server.putCount == 1)
        await server.release()
        try await until { store.saveState(id) == .saved }
        #expect(await server.baseVersions == [1, 2])
        #expect(store.notes.first?.version == 3)
    }

    @Test func lockingDropsTheKeyAndTheReadableNotes() async throws {
        let (store, server, id) = try await opened()
        let proof = try writeProof()
        store.open(id)
        store.edit(id) { $0.title = "typed secret" }
        store.search = "typed"
        store.lock()
        #expect(!store.isUnlocked)
        #expect(store.notes.isEmpty)
        #expect(store.openNoteID == nil)
        #expect(store.search.isEmpty)
        try await until { await server.putCount == 1 }
        #expect(await !server.sentText.contains("typed secret"))
        #expect(await server.proofs == [proof])
    }

    private func write(_ title: String, _ store: VerbaNotesStore) async throws -> String {
        await store.refresh(isHidden: false)
        store.newNote(checklist: true)
        let id = try #require(store.openNoteID)
        store.edit(id) { $0.title = title }
        try await until { store.saveState(id) == .saved }
        return id
    }

    @Test func normalNotesStayWhenTheFolderLocksAndAreNeverSentWithTheProof() async throws {
        let (store, server, _) = try await opened()
        await store.leaveHidden()
        let id = try await write("shopping", store)
        store.lock()
        #expect(store.openNote?.note?.title == "shopping")
        #expect(store.shownNotes.map(\.id) == [id])
        let stored = try VerbaNotePlain(json: Data(await server.content(id).utf8))
        #expect(stored.text == "- [ ] ")
        #expect(await server.proofs.isEmpty)
    }

    @Test func aNoteHiddenWhileLockedMovesOnceTheFolderIsOpen() async throws {
        let (store, server, _) = try await opened()
        await store.leaveHidden()
        let id = try await write("router", store)
        store.lock()
        VerbaNotesVault.forget(keyID: try keptKey().keyID, userID: try keptKey().userID)
        await store.hide(id)
        #expect(store.isInHidden)
        #expect(store.toHide == id)
        #expect(await server.plainCount == 1)
        await store.unlock(with: .recoveryKey(try recoveryKey()))
        #expect(await server.plainCount == 0)
        #expect(await !server.sentText.contains("router"))
        #expect(store.notes.first { $0.id == id }?.isHidden == true)
        #expect(store.notes.first { $0.id == id }?.note?.title == "router")
        #expect(store.problem == nil)
    }

    private func keptKey() throws -> (keyID: String, userID: Int) {
        let repository = URL(filePath: #filePath).deletingLastPathComponent().appending(path: "../../..").standardized
        let decoder = JSONDecoder()
        decoder.keyDecodingStrategy = .convertFromSnakeCase
        let fixture = try decoder.decode(Fixture.self, from: Data(contentsOf: repository.appending(path: "tests/fixtures/verba-notes-format-1.json")))
        return (fixture.key.keyId, fixture.userId)
    }

    @Test(.enabled(if: VerbaNotesVault.hasPasscode)) func setsUpWithOnlyTheDeviceAndKeepsTheKeyFirst() async throws {
        let data = try Data(contentsOf: URL(filePath: #filePath).deletingLastPathComponent().appending(path: "../../../tests/fixtures/verba-notes-format-1.json").standardized)
        let userID = try keptKey().userID
        VerbaNotesVault.forgetKnownKey(userID: userID)
        let server = FakeNotesServer(fixture: data)
        await server.startWithoutAKey()
        let store = VerbaNotesStore(api: VerbaNotesAPI(client: APIClient(configuration: .current, transport: server)))
        await store.enterHidden()
        #expect(store.screen == .intro)
        await server.loseNextKeyAnswer()
        await store.setUp()
        #expect(store.isUnlocked)
        #expect(store.hasOnlyThisPhone)
        #expect(await server.wasKeptBeforeStoring)
        let keyID = try await server.lockedKey().keyId
        defer {
            VerbaNotesVault.forget(keyID: keyID, userID: userID)
            VerbaNotesVault.setHasOnlyThisPhone(false, keyID: keyID, userID: userID)
            VerbaNotesVault.forgetKnownKey(userID: userID)
        }

        await store.changePassphraseFromMenu()
        #expect(store.screen == .choose)
        let shown = store.words
        #expect(shown.split(separator: " ").count == 7)
        store.lock()
        #expect(store.words.isEmpty)
        #expect(store.hasOnlyThisPhone)
        await store.load()
        await store.unlockWithDevice()
        await store.changePassphraseFromMenu()
        #expect(store.words == shown)

        await server.loseNextKeyAnswer()
        await store.saveWords()
        #expect(!store.hasOnlyThisPhone)
        #expect(store.words.isEmpty)
        #expect(try VerbaNoteCrypto.openKey(try await server.lockedKey(), with: .passphrase(shown), userID: userID).count == 32)
        await store.changePassphraseFromMenu()
        #expect(store.words != shown)
        store.lock()
    }

    @Test(.enabled(if: VerbaNotesVault.hasPasscode)) func aPhoneThatHoldsTheKeyHidesWithoutAnyWords() async throws {
        let (store, server, _) = try await opened()
        await store.leaveHidden()
        let id = try await write("router", store)
        store.lock()
        await store.hide(id)
        #expect(store.isUnlocked)
        #expect(store.toHide == nil)
        #expect(await server.plainCount == 0)
        #expect(await !server.sentText.contains("router"))
        #expect(store.notes.first { $0.id == id }?.isHidden == true)
    }

    @Test func unhidingKeepsWhatANewerAppWroteAndSurvivesALostAnswer() async throws {
        let (store, server, id) = try await opened()
        await server.loseNextAnswer()
        await store.unhide(id)
        #expect(store.problem == nil)
        #expect(store.notes.first { $0.id == id }?.isHidden == false)
        #expect(await server.content(id).contains("from_a_newer_app"))
        #expect(store.shownNotes.isEmpty)
    }

    @Test func leavingLocksAndForgetsTheFolder() async throws {
        let (store, _, _) = try await opened()
        store.leave()
        #expect(!store.isUnlocked)
        #expect(!store.isInHidden)
        #expect(store.notes.isEmpty)
    }

    @Test func aNewNoteStillBeingRetriedIsNotDeleted() async throws {
        let (store, server, _) = try await opened()
        await store.leaveHidden()
        await server.loseNextAnswer()
        store.newNote(checklist: false)
        let id = try #require(store.openNoteID)
        store.edit(id) { $0.title = "waiting" }
        try await until { store.saveState(id) == .failed }
        await store.delete(id)
        #expect(store.notes.contains { $0.id == id })
        #expect(store.problem == L10n.text("Not saved. Trying again."))
    }

    @Test func typingStaysWhenAnotherDeviceMovesTheNote() async throws {
        let (store, server, id) = try await opened()
        store.open(id)
        store.edit(id) { $0.title = "typed here" }
        await server.unhideElsewhere(id)
        await store.refresh(isHidden: false)
        #expect(store.notes.filter { $0.id == id }.map(\.note?.title) == ["typed here"])
        #expect(store.notes.first { $0.id == id }?.isHidden == true)
    }

    @Test func goingBackWhileTheFolderLoadsForgetsTheHide() async throws {
        let (store, _, _) = try await opened()
        await store.leaveHidden()
        let id = try await write("router", store)
        store.lock()
        let hiding = Task { await store.hide(id) }
        try await until { store.isInHidden }
        await store.leaveHidden()
        await hiding.value
        #expect(store.toHide == nil)
    }

    @Test func aDeleteStoppedByTheLockKeepsWhatWasTyped() async throws {
        let (store, server, id) = try await opened()
        await server.answer([.saved, .saved], holdingTheFirst: true)
        type("first", in: id, store)
        try await until { await server.putCount == 1 }
        store.open(id)
        store.edit(id) { $0.title = "second" }
        let deleting = Task { await store.delete(id) }
        try await Task.sleep(for: .milliseconds(50))
        store.lock()
        await server.release()
        await deleting.value
        try await until { await server.putCount == 2 }
        #expect(await server.deletedBaseVersion == nil)
    }

    private func recoveryKey() throws -> String {
        let repository = URL(filePath: #filePath).deletingLastPathComponent().appending(path: "../../..").standardized
        let data = try Data(contentsOf: repository.appending(path: "tests/fixtures/verba-notes-format-1.json"))
        return try #require((JSONSerialization.jsonObject(with: data) as? [String: Any])?["recovery_key"] as? String)
    }

    private func writeProof() throws -> String {
        let repository = URL(filePath: #filePath).deletingLastPathComponent().appending(path: "../../..").standardized
        let data = try Data(contentsOf: repository.appending(path: "tests/fixtures/verba-notes-format-1.json"))
        return try #require((JSONSerialization.jsonObject(with: data) as? [String: Any])?["write_proof"] as? String)
    }

    @Test func aRefusedProofWithTheSameKeyKeepsTheTextAndDoesNotLoop() async throws {
        let (store, server, id) = try await opened()
        await server.answer([.refused])
        type("mine", in: id, store)
        try await until { store.saveState(id) == .failed }
        try await Task.sleep(for: .milliseconds(200))
        #expect(await server.putCount == 1)
        #expect(store.isUnlocked)
        #expect(store.notes.first?.note?.title == "mine")
    }

    @Test func aRefusedProofAfterAKeyChangeLocks() async throws {
        let (store, server, id) = try await opened()
        await server.answer([.refused])
        await server.replaceKey()
        type("mine", in: id, store)
        try await until { !store.isUnlocked }
        #expect(store.hasKeyChanged)
        #expect(store.notes.isEmpty)
        #expect(await server.putCount == 1)
    }

    @Test func deletingSendsTheWriteProof() async throws {
        let (store, server, id) = try await opened()
        await store.delete(id)
        #expect(await server.deletedBaseVersion == 1)
        #expect(store.notes.isEmpty)
        #expect(await server.proofs == [try writeProof()])
    }

    @Test func resetIsRefusedWhileSomethingIsNotSaved() async throws {
        let (store, server, id) = try await opened()
        await store.resetFromMenu()
        #expect(store.screen == (store.canUseDeviceUnlock ? .choose : .askSecret))
        store.showList()
        await server.answer([.otherNonce])
        type("mine", in: id, store)
        try await until { store.conflicts[id] != nil }
        await store.resetFromMenu()
        #expect(store.screen == .list)
        #expect(store.problem != nil)
        #expect(store.notes.first?.note?.title == "mine")
        store.loadNewer(id)
        await store.resetFromMenu()
        #expect(store.problem == L10n.text("One note cannot be opened, so the key cannot be reset."))
    }

    @Test(.enabled(if: VerbaNotesVault.hasPasscode)) func oneKeyPerPersonAndSigningOutKeepsIt() async throws {
        let (first, second) = (UUID().uuidString.lowercased(), UUID().uuidString.lowercased())
        defer {
            VerbaNotesVault.forget(keyID: first, userID: 1)
            VerbaNotesVault.forget(keyID: second, userID: 2)
        }
        #expect(VerbaNotesVault.keep(Data([1]), keyID: first, userID: 1))
        #expect(VerbaNotesVault.keep(Data([2]), keyID: second, userID: 2))
        VerbaNotesStore.forgetSignedInPerson()
        #expect(VerbaNotesVault.holds(keyID: first, userID: 1))
        #expect(!VerbaNotesVault.holds(keyID: first, userID: 2))
        VerbaNotesVault.forget(keyID: second, userID: 2)
        #expect(VerbaNotesVault.holds(keyID: first, userID: 1))
    }

    @Test func theOnlyPhoneMarkIsPerKey() {
        let keyID = UUID().uuidString.lowercased()
        VerbaNotesVault.setHasOnlyThisPhone(true, keyID: keyID, userID: 1)
        #expect(VerbaNotesVault.hasOnlyThisPhone(keyID: keyID, userID: 1))
        #expect(!VerbaNotesVault.hasOnlyThisPhone(keyID: keyID, userID: 2))
        VerbaNotesVault.setHasOnlyThisPhone(false, keyID: keyID, userID: 1)
        #expect(!VerbaNotesVault.hasOnlyThisPhone(keyID: keyID, userID: 1))
    }
}

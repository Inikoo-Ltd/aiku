import CryptoKit
import Foundation
import Observation
import UIKit

struct VerbaNoteItem: Identifiable, Equatable {
    let id: String
    var version: Int
    var updatedAt: Date
    var note: VerbaNotePlain?
}

enum VerbaNoteState {
    case unsaved, saving, saved, failed
}

@MainActor
@Observable
final class VerbaNotesStore {
    private(set) static var shared = VerbaNotesStore()

    enum Screen: Equatable {
        case loading, failed, intro, keyGone, locked, password, choose, recovery, askSecret, offerPassphrase, startOver, list
    }

    enum Purpose {
        case setup, reset, change
    }

    private struct Pending {
        let keyID: String
        let dataKey: Data
        let recoveryKey: String
        var newKey: VerbaNewKeyBody?
        var reset: VerbaResetBody?
    }

    static let idleLimit: Duration = .seconds(300)
    private static let saveDelay: Duration = .seconds(1)
    private static let retryDelay: Duration = .seconds(5)
    private static let refusedDelay: Duration = .seconds(60)

    private(set) var screen = Screen.loading
    private(set) var purpose = Purpose.setup
    private(set) var problem: String?
    private(set) var isBusy = false
    private(set) var hasKeyChanged = false
    private(set) var canUseDeviceUnlock = false
    private(set) var hasLoaded = false
    private(set) var offersToKeep = false
    private(set) var notes: [VerbaNoteItem] = []
    private(set) var openNoteID: String?
    private(set) var conflicts: [String: VerbaSealedNote?] = [:]
    private(set) var refusals: [String: String] = [:]
    var search = ""

    private var dirty: Set<String> = []
    private var unsent: [String: [VerbaNoteSave]] = [:]
    private var sending: Set<String> = []
    private var failing: Set<String> = []
    private var pending: Pending?
    @ObservationIgnored private var key: SymmetricKey?
    @ObservationIgnored private var keyID = ""
    @ObservationIgnored private var userID = 0
    @ObservationIgnored private var proof = ""
    @ObservationIgnored private var missedKeyChange: Bool?
    @ObservationIgnored private var state: VerbaNotesKeyState?
    @ObservationIgnored private var afterPassword: (@MainActor () async throws -> Void)?
    @ObservationIgnored private var screenBeforePassword = Screen.loading
    @ObservationIgnored private var saveTimers: [String: Task<Void, Never>] = [:]
    @ObservationIgnored private var idleTask: Task<Void, Never>?
    @ObservationIgnored private var liveTask: Task<Void, Never>?
    @ObservationIgnored private var lastUse = ContinuousClock.now
    @ObservationIgnored private var observers: [NSObjectProtocol] = []
    @ObservationIgnored private var lockCount = 0
    private let api: VerbaNotesAPI

    var recoveryKey: String { pending?.recoveryKey ?? "" }
    var isUnlocked: Bool { key != nil }

    var shownNotes: [VerbaNoteItem] {
        notes.filter { $0.note?.matches(search) ?? search.isEmpty }.sorted { $0.updatedAt > $1.updatedAt }
    }

    var openNote: VerbaNoteItem? {
        notes.first { $0.id == openNoteID && $0.note != nil }
    }

    init(api: VerbaNotesAPI = VerbaNotesAPI()) {
        self.api = api
        let center = NotificationCenter.default
        observers = [
            center.addObserver(forName: UIApplication.didEnterBackgroundNotification, object: nil, queue: .main) { [weak self] _ in
                MainActor.assumeIsolated { self?.lock() }
            },
            center.addObserver(forName: UIApplication.willEnterForegroundNotification, object: nil, queue: .main) { [weak self] _ in
                MainActor.assumeIsolated { self?.lockWhenIdle() }
            }
        ]
    }

    static func forgetSignedInPerson() {
        shared.lock()
        shared.pending = nil
        shared.saveTimers.values.forEach { $0.cancel() }
        shared.unsent = [:]
        shared.observers.forEach(NotificationCenter.default.removeObserver)
        VerbaNotesVault.forgetKey()
        shared = VerbaNotesStore()
    }

    func lockAndSend() async {
        lock()
        await flush()
    }

    private func flush() async {
        for id in dirty.union(unsent.keys) {
            await push(id)
        }
        while !sending.isEmpty {
            try? await Task.sleep(for: .milliseconds(100))
        }
    }

    private var hasUnsaved: Bool {
        !dirty.isEmpty || !unsent.isEmpty || !sending.isEmpty || !conflicts.isEmpty
    }

    private func isAllSaved() async -> Bool {
        await flush()
        guard hasUnsaved else { return true }
        problem = L10n.text("Some notes are not saved yet. Let them save, or copy what you typed, then try again.")
        return false
    }

    func touch() {
        lockWhenIdle()
        lastUse = .now
    }

    private func lockWhenIdle() {
        guard ContinuousClock.now - lastUse > Self.idleLimit, key != nil || pending != nil else { return }
        pending = nil
        lock()
    }

    private func watchIdle() {
        lastUse = .now
        idleTask?.cancel()
        idleTask = Task { [weak self] in
            while !Task.isCancelled {
                try? await Task.sleep(for: .seconds(2))
                guard !Task.isCancelled else { return }
                self?.lockWhenIdle()
            }
        }
    }

    func lock() {
        lockCount += 1
        for id in dirty {
            seal(id)
        }
        let waiting = Array(unsent.keys)
        key = nil
        proof = ""
        offersToKeep = false
        missedKeyChange = nil
        state = nil
        notes = []
        hasLoaded = false
        openNoteID = nil
        conflicts = [:]
        search = ""
        afterPassword = nil
        problem = nil
        liveTask?.cancel()
        liveTask = nil
        if pending == nil {
            idleTask?.cancel()
            screen = .loading
        } else {
            screen = .recovery
        }
        guard !waiting.isEmpty else { return }
        let task = UIApplication.shared.beginBackgroundTask()
        Task {
            for id in waiting {
                await push(id)
            }
            UIApplication.shared.endBackgroundTask(task)
        }
    }

    func load() async {
        if pending != nil { return }
        if key != nil {
            await refresh()
            return
        }
        screen = .loading
        problem = nil
        await run {
            let answer = try await self.api.key()
            self.apply(answer)
        }
        if screen == .loading { screen = .failed }
    }

    private func apply(_ answer: VerbaNotesKeyState) {
        state = answer
        userID = answer.userId
        let known = VerbaNotesVault.knownKeyID(userID: userID)
        guard answer.exists, let current = answer.keyId else {
            VerbaNotesVault.forgetKey()
            hasKeyChanged = known != nil
            screen = known == nil ? .intro : .keyGone
            return
        }
        hasKeyChanged = known != nil && known != current
        let kept = VerbaNotesVault.keptKeyID(userID: userID)
        if kept != nil, kept != current {
            VerbaNotesVault.forgetKey()
        }
        keyID = current
        canUseDeviceUnlock = kept == current && VerbaNotesVault.hasPasscode
        screen = .locked
    }

    private func run(_ work: @MainActor () async throws -> Void) async {
        isBusy = true
        problem = nil
        defer {
            isBusy = false
            if missedKeyChange != nil {
                Task { await catchUp() }
            }
        }
        do {
            try await work()
        } catch VerbaNoteCrypto.Failure.wrongSecret {
            problem = L10n.text("That is not right. Check it and try again.")
        } catch VerbaNoteCrypto.Failure.newerFormat, VerbaNoteCrypto.Failure.weakLock {
            problem = L10n.text("Update this app to open your notes.")
        } catch VerbaNotesFailure.changed {
            pending = nil
            lock()
            problem = L10n.text("Your notes changed on another device. Load them again.")
            screen = .failed
        } catch APIError.validation(let message, _, let fields) {
            problem = fields["password"]?.first ?? message
        } catch where error.isCancellation {
        } catch {
            problem = (error as? APIError)?.errorDescription ?? L10n.text("Unexpected server response")
        }
    }

    private func withOpenKey(_ work: @escaping @MainActor () async throws -> Void) async {
        await run {
            let answer = try await self.api.key()
            self.state = answer
            self.userID = answer.userId
            guard answer.isOpen else {
                self.askPassword(then: work)
                return
            }
            do {
                try await work()
            } catch VerbaNotesFailure.confirmFirst {
                self.askPassword(then: work)
            }
        }
    }

    private func askPassword(then work: @escaping @MainActor () async throws -> Void) {
        afterPassword = work
        screenBeforePassword = screen
        screen = .password
    }

    func confirm(password: String) async {
        guard let work = afterPassword else { return }
        await run {
            self.state = try await self.api.open(password: password)
            self.afterPassword = nil
            self.screen = self.screenBeforePassword
            try await work()
        }
    }

    func setUp() async {
        await withOpenKey {
            self.purpose = .setup
            self.screen = .choose
        }
    }

    func unlockWithDevice() async {
        let locks = lockCount
        guard let data = await VerbaNotesVault.read(userID: userID, reason: L10n.text("Unlock your notes")), locks == lockCount else { return }
        opened(data)
        screen = .list
        await refresh()
    }

    func unlock(with secret: VerbaNoteSecret) async {
        await withOpenKey {
            guard let locked = self.state?.key else { throw VerbaNotesFailure.changed(current: nil, keyID: nil) }
            let user = self.userID
            let locks = self.lockCount
            let data = try await Task.detached { try VerbaNoteCrypto.openKey(locked, with: secret, userID: user) }.value
            guard locks == self.lockCount else { return }
            self.keyID = locked.keyId
            self.opened(data)
            if case .recoveryKey = secret {
                self.screen = .offerPassphrase
            } else {
                self.screen = .list
            }
            await self.refresh()
        }
    }

    private func opened(_ data: Data) {
        key = SymmetricKey(data: data)
        hasKeyChanged = false
        VerbaNotesVault.remember(keyID: keyID, userID: userID)
        unsent = unsent.filter { $0.value.allSatisfy { $0.keyId == keyID } }
        proof = VerbaNoteCrypto.writeProof(dataKey: data, keyID: keyID, userID: userID)
        offersToKeep = VerbaNotesVault.hasPasscode && VerbaNotesVault.keptKeyID(userID: userID) != keyID
        watchIdle()
        listen()
    }

    func keepOnDevice() {
        offersToKeep = false
        guard let key else { return }
        VerbaNotesVault.keep(key.withUnsafeBytes { Data($0) }, keyID: keyID, userID: userID)
        canUseDeviceUnlock = VerbaNotesVault.keptKeyID(userID: userID) == keyID
    }

    func declineToKeep() {
        offersToKeep = false
    }

    func chooseNewPassphrase() {
        purpose = .change
        problem = nil
        screen = .choose
    }

    func showList() {
        problem = nil
        screen = .list
    }

    func changePassphraseFromMenu() {
        purpose = .change
        problem = nil
        screen = .askSecret
    }

    func resetFromMenu() async {
        problem = nil
        guard await isAllSaved(), key != nil else { return }
        guard !notes.contains(where: { $0.note == nil }) else {
            problem = L10n.text("One note cannot be opened, so the key cannot be reset.")
            return
        }
        purpose = .reset
        screen = .askSecret
    }

    func verify(_ secret: VerbaNoteSecret) async {
        await withOpenKey {
            guard let locked = self.state?.key, locked.keyId == self.keyID else { throw VerbaNotesFailure.changed(current: nil, keyID: nil) }
            let user = self.userID
            let locks = self.lockCount
            _ = try await Task.detached { try VerbaNoteCrypto.openKey(locked, with: secret, userID: user) }.value
            guard locks == self.lockCount else { return }
            self.screen = .choose
        }
    }

    func choose(_ words: String, typed: String) async {
        guard !words.isEmpty, VerbaNoteCrypto.cleanPassphrase(typed).utf8.elementsEqual(words.utf8) else {
            problem = L10n.text("The two do not match.")
            return
        }
        switch purpose {
        case .change: await savePassphrase(words)
        case .setup, .reset: await prepareKey(words)
        }
    }

    private func savePassphrase(_ passphrase: String) async {
        await withOpenKey {
            guard let locked = self.state?.key, locked.keyId == self.keyID, let revision = locked.revision, let key = self.key else {
                throw VerbaNotesFailure.changed(current: nil, keyID: nil)
            }
            let data = key.withUnsafeBytes { Data($0) }
            let (keyID, user, locks) = (self.keyID, self.userID, self.lockCount)
            let lock = try await Task.detached { try VerbaNoteCrypto.lockWithPassphrase(data, passphrase: passphrase, keyID: keyID, userID: user) }.value
            try await self.api.changePassphrase(keyID: keyID, revision: revision, lock: lock)
            guard locks == self.lockCount else { return }
            self.screen = .list
        }
    }

    private func prepareKey(_ passphrase: String) async {
        await withOpenKey {
            let user = self.userID
            let made = try await Task.detached { try VerbaNoteCrypto.makeKey(passphrase: passphrase, userID: user) }.value
            var pending = Pending(keyID: made.locked.keyId, dataKey: made.dataKey, recoveryKey: made.recoveryKey)
            if self.purpose == .setup {
                pending.newKey = VerbaNewKeyBody(made.locked, writeProof: VerbaNoteCrypto.writeProof(dataKey: made.dataKey, keyID: made.locked.keyId, userID: user))
            } else {
                guard let locked = self.state?.key, locked.keyId == self.keyID, let revision = locked.revision, let oldKey = self.key else {
                    throw VerbaNotesFailure.changed(current: nil, keyID: nil)
                }
                guard await self.isAllSaved() else {
                    self.screen = .list
                    return
                }
                let newKey = SymmetricKey(data: made.dataKey)
                var sealed: [VerbaResetBody.Note] = []
                for note in try await self.api.notes() {
                    guard let plain = try? VerbaNoteCrypto.openNote(note, key: oldKey, userID: user) else {
                        self.problem = L10n.text("One note cannot be opened, so the key cannot be reset.")
                        self.screen = .list
                        return
                    }
                    let version = note.version + 1
                    let new = try VerbaNoteCrypto.sealNote(plain, key: newKey, keyID: made.locked.keyId, noteID: note.id, userID: user, version: version)
                    sealed.append(VerbaResetBody.Note(id: note.id, version: version, nonce: new.nonce, ciphertext: new.ciphertext))
                }
                pending.reset = VerbaResetBody(key: VerbaNewKeyBody(made.locked, writeProof: VerbaNoteCrypto.writeProof(dataKey: made.dataKey, keyID: made.locked.keyId, userID: user)), oldKeyId: locked.keyId, oldRevision: revision, notes: sealed)
            }
            self.pending = pending
            self.watchIdle()
            self.screen = .recovery
        }
    }

    func finishRecovery(signOutOtherApps: Bool) async {
        guard let waiting = pending else { return }
        await withOpenKey {
            let locks = self.lockCount
            if var reset = waiting.reset {
                guard await self.isAllSaved() else { return }
                reset.signOutDevices = signOutOtherApps
                try await self.api.reset(reset)
            } else if let newKey = waiting.newKey {
                try await self.api.store(newKey)
            }
            self.pending = nil
            self.notes = []
            self.keyID = waiting.keyID
            VerbaNotesVault.forgetKey()
            guard locks == self.lockCount else {
                VerbaNotesVault.remember(keyID: waiting.keyID, userID: self.userID)
                self.screen = .loading
                return
            }
            self.opened(waiting.dataKey)
            self.screen = .list
            await self.refresh()
        }
    }

    func acceptKeyGone() {
        VerbaNotesVault.forgetKnownKey(userID: userID)
        hasKeyChanged = false
        screen = .intro
    }

    func askStartOver() {
        problem = nil
        screen = .startOver
    }

    func cancelStep() async {
        problem = nil
        pending = nil
        afterPassword = nil
        if key != nil {
            screen = .list
            await catchUp()
        } else {
            await load()
        }
    }

    func startOver() async {
        await withOpenKey {
            guard let keyID = self.state?.keyId else { throw VerbaNotesFailure.changed(current: nil, keyID: nil) }
            try await self.api.startOver(keyID: keyID)
            VerbaNotesVault.forgetKey()
            VerbaNotesVault.forgetKnownKey(userID: self.userID)
            self.unsent = [:]
            self.dirty = []
            self.lock()
            self.hasKeyChanged = false
            self.screen = .intro
        }
    }

    func refresh() async {
        guard let key else { return }
        let locks = lockCount
        do {
            let sealed = try await api.notes()
            guard locks == lockCount else { return }
            var fresh: [VerbaNoteItem] = []
            for note in sealed {
                let local = notes.first { $0.id == note.id }
                if let local, isPending(note.id) || local.version == note.version {
                    fresh.append(local)
                } else {
                    fresh.append(item(note, key: key))
                }
            }
            let listed = Set(sealed.map(\.id))
            fresh += notes.filter { !listed.contains($0.id) && ($0.version == 0 || isPending($0.id)) }
            notes = fresh
            restoreUnsent(key: key)
            hasLoaded = true
            problem = nil
        } catch {
            guard locks == lockCount, !error.isCancellation else { return }
            problem = (error as? APIError)?.errorDescription ?? L10n.text("Unexpected server response")
        }
    }

    private func restoreUnsent(key: SymmetricKey) {
        for (id, saves) in unsent {
            guard let save = saves.last, !dirty.contains(id) else { continue }
            let sealed = VerbaSealedNote(id: id, keyId: save.keyId, version: save.baseVersion + 1, nonce: save.nonce, ciphertext: save.ciphertext, updatedAt: nil)
            let note = try? VerbaNoteCrypto.openNote(sealed, key: key, userID: userID)
            if let index = notes.firstIndex(where: { $0.id == id }) {
                notes[index].note = note
            } else {
                notes.append(VerbaNoteItem(id: id, version: saves[0].baseVersion, updatedAt: .now, note: note))
            }
            Task { await push(id) }
        }
    }

    private func isPending(_ id: String) -> Bool {
        dirty.contains(id) || unsent[id] != nil || sending.contains(id) || conflicts[id] != nil
    }

    private func item(_ sealed: VerbaSealedNote, key: SymmetricKey) -> VerbaNoteItem {
        VerbaNoteItem(
            id: sealed.id,
            version: sealed.version,
            updatedAt: Self.date(sealed.updatedAt),
            note: try? VerbaNoteCrypto.openNote(sealed, key: key, userID: userID)
        )
    }

    private static func date(_ text: String?) -> Date {
        guard let text else { return .now }
        let strategy = Date.ISO8601FormatStyle(includingFractionalSeconds: true)
        return (try? Date(text, strategy: strategy)) ?? (try? Date(text, strategy: .iso8601)) ?? .now
    }

    private func listen() {
        liveTask?.cancel()
        let user = userID
        liveTask = Task { [weak self] in
            for await event in LiveUpdates.shared.events(on: LiveChannelName.personal(userID: user)) where event.event == VerbaLiveEvent.notesChanged {
                await self?.receive(VerbaLiveEvent.payload(event))
            }
        }
    }

    private func receive(_ payload: [String: Any]) async {
        guard let key else { return }
        let isKeyChange = payload["key_changed"] as? Bool == true
        guard !isBusy, pending == nil else {
            missedKeyChange = missedKeyChange == true || isKeyChange
            return
        }
        if isKeyChange {
            await lockIfKeyChanged()
            return
        }
        guard let id = payload["note_id"] as? String, !isPending(id) else { return }
        let index = notes.firstIndex { $0.id == id }
        guard let version = payload["version"] as? Int else {
            remove(id)
            return
        }
        if let index, notes[index].version >= version { return }
        let locks = lockCount
        guard let sealed = try? await api.note(id), locks == lockCount, !isPending(id) else { return }
        let fresh = item(sealed, key: key)
        if let current = notes.firstIndex(where: { $0.id == id }) {
            notes[current] = fresh
        } else {
            notes.append(fresh)
        }
    }

    private func catchUp() async {
        guard key != nil, !isBusy, pending == nil, let isKeyChange = missedKeyChange else { return }
        missedKeyChange = nil
        if isKeyChange { await lockIfKeyChanged() }
        await refresh()
    }

    private func lockIfKeyChanged() async {
        guard let answer = try? await api.key(), answer.keyId != keyID, key != nil else { return }
        guard !isBusy else {
            missedKeyChange = true
            return
        }
        lock()
        apply(answer)
    }

    private func dropKey(replacedBy current: String?) -> Bool {
        unsent = unsent.filter { $0.value.allSatisfy { $0.keyId == current } }
        guard key != nil, keyID != current else { return false }
        dirty = []
        lock()
        return true
    }

    func newNote(checklist: Bool) {
        let item = VerbaNoteItem(
            id: VerbaNoteCrypto.newNoteID(),
            version: 0,
            updatedAt: .now,
            note: VerbaNotePlain(text: checklist ? VerbaChecklist.open : "")
        )
        notes.append(item)
        openNoteID = item.id
    }

    func open(_ id: String) {
        openNoteID = id
    }

    func closeNote() {
        guard let id = openNoteID else { return }
        openNoteID = nil
        if openIsUntouched(id) {
            remove(id)
        } else {
            saveTimers[id]?.cancel()
            Task { await push(id) }
        }
    }

    private func openIsUntouched(_ id: String) -> Bool {
        notes.first { $0.id == id }?.version == 0 && !isPending(id)
    }

    private func remove(_ id: String) {
        notes.removeAll { $0.id == id }
        dirty.remove(id)
        unsent[id] = nil
        conflicts[id] = nil
        if openNoteID == id { openNoteID = nil }
    }

    func edit(_ id: String, _ change: (inout VerbaNotePlain) -> Void) {
        guard let index = notes.firstIndex(where: { $0.id == id }), var note = notes[index].note else { return }
        change(&note)
        guard note != notes[index].note else { return }
        notes[index].note = note
        notes[index].updatedAt = .now
        dirty.insert(id)
        refusals[id] = nil
        lastUse = .now
        saveTimers[id]?.cancel()
        saveTimers[id] = Task {
            try? await Task.sleep(for: Self.saveDelay)
            guard !Task.isCancelled else { return }
            await push(id)
        }
    }

    func saveState(_ id: String) -> VerbaNoteState {
        if conflicts[id] != nil { return .unsaved }
        if failing.contains(id) { return .failed }
        if isPending(id) { return .saving }
        return notes.first { $0.id == id }?.version == 0 ? .unsaved : .saved
    }

    private func seal(_ id: String) {
        guard let key, let item = notes.first(where: { $0.id == id }), let note = item.note else { return }
        if conflicts[id] != nil { unsent[id] = nil }
        let base = unsent[id]?.last.map { $0.baseVersion + 1 } ?? item.version
        guard let sealed = try? VerbaNoteCrypto.sealNote(note, key: key, keyID: keyID, noteID: id, userID: userID, version: base + 1) else { return }
        unsent[id, default: []].append(VerbaNoteSave(keyId: keyID, baseVersion: base, nonce: sealed.nonce, ciphertext: sealed.ciphertext, proof: proof))
        dirty.remove(id)
    }

    private func push(_ id: String) async {
        guard !sending.contains(id), conflicts[id] == nil else { return }
        sending.insert(id)
        defer { sending.remove(id) }
        while true {
            if unsent[id] == nil, dirty.contains(id) { seal(id) }
            guard let save = unsent[id]?.first else { return }
            do {
                let saved = try await api.save(id, save)
                sent(id, save, saved)
            } catch VerbaNotesFailure.changed(let current, let currentKeyID) {
                if let current, current.nonce == save.nonce {
                    sent(id, save, current)
                } else if let currentKeyID, currentKeyID != save.keyId {
                    _ = dropKey(replacedBy: currentKeyID)
                    return
                } else {
                    failing.remove(id)
                    conflicts[id] = .some(current)
                    return
                }
            } catch APIError.validation(let message, _, _) {
                refusals[id] = message
                if key != nil {
                    unsent[id] = nil
                    dirty.insert(id)
                }
                return
            } catch VerbaNotesFailure.refused {
                guard let answer = try? await api.key() else {
                    retry(id, after: Self.retryDelay)
                    return
                }
                guard answer.keyId != save.keyId else {
                    retry(id, after: Self.refusedDelay)
                    return
                }
                if dropKey(replacedBy: answer.keyId) { apply(answer) }
                return
            } catch {
                retry(id, after: Self.retryDelay)
                return
            }
        }
    }

    private func retry(_ id: String, after delay: Duration) {
        failing.insert(id)
        saveTimers[id]?.cancel()
        saveTimers[id] = Task {
            try? await Task.sleep(for: delay)
            guard !Task.isCancelled else { return }
            await push(id)
        }
    }

    private func sent(_ id: String, _ save: VerbaNoteSave, _ saved: VerbaSealedNote) {
        failing.remove(id)
        if unsent[id]?.first == save {
            unsent[id]?.removeFirst()
        }
        if unsent[id]?.isEmpty == true { unsent[id] = nil }
        if let index = notes.firstIndex(where: { $0.id == id }) {
            notes[index].version = saved.version
            notes[index].updatedAt = Self.date(saved.updatedAt)
        }
    }

    func loadNewer(_ id: String) {
        guard let conflict = conflicts[id], let key else { return }
        dirty.remove(id)
        unsent[id] = nil
        conflicts[id] = nil
        if let current = conflict, let index = notes.firstIndex(where: { $0.id == id }) {
            notes[index] = item(current, key: key)
        } else {
            remove(id)
        }
    }

    func delete(_ id: String) async {
        guard let item = notes.first(where: { $0.id == id }) else { return }
        saveTimers[id]?.cancel()
        let wasPending = dirty.contains(id) || unsent[id] != nil
        let (proof, locks) = (self.proof, lockCount)
        dirty.remove(id)
        while sending.contains(id) {
            try? await Task.sleep(for: .milliseconds(100))
        }
        guard locks == lockCount else { return }
        unsent[id] = nil
        let version = notes.first { $0.id == id }?.version ?? item.version
        guard version > 0 else {
            remove(id)
            return
        }
        do {
            try await api.delete(id, baseVersion: version, proof: proof)
            remove(id)
        } catch VerbaNotesFailure.changed(let current, _) {
            if item.note == nil, let current, let key, let index = notes.firstIndex(where: { $0.id == id }) {
                notes[index] = self.item(current, key: key)
                problem = L10n.text("This note changed on another device.")
            } else {
                conflicts[id] = .some(current)
            }
        } catch VerbaNotesFailure.refused {
            if let answer = try? await api.key(), answer.keyId != keyID {
                if dropKey(replacedBy: answer.keyId) { apply(answer) }
                return
            }
            guard locks == lockCount else { return }
            keepAfterFailedDelete(id, wasPending: wasPending)
            refusals[id] = L10n.text("This note could not be deleted.")
            problem = refusals[id]
        } catch {
            guard locks == lockCount else { return }
            keepAfterFailedDelete(id, wasPending: wasPending)
            problem = (error as? APIError)?.errorDescription ?? L10n.text("Unexpected server response")
        }
    }

    private func keepAfterFailedDelete(_ id: String, wasPending: Bool) {
        guard wasPending else { return }
        dirty.insert(id)
        Task { await push(id) }
    }
}

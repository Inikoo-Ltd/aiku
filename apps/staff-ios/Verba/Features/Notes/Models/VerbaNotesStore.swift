import CryptoKit
import Foundation
import Observation
import UIKit

struct VerbaNoteItem: Identifiable, Equatable {
    let id: String
    let isHidden: Bool
    var version: Int
    var updatedAt: Date
    var note: VerbaNotePlain?
}

enum VerbaNoteState {
    case unsaved, saving, saved, failed
}

@MainActor
private final class VerbaBackgroundTime {
    private var task = UIBackgroundTaskIdentifier.invalid

    init() {
        task = UIApplication.shared.beginBackgroundTask {
            MainActor.assumeIsolated { self.end() }
        }
    }

    func end() {
        guard task != .invalid else { return }
        UIApplication.shared.endBackgroundTask(task)
        task = .invalid
    }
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
    private(set) var isInHidden = false
    private(set) var toHide: String?
    private(set) var hasOnlyThisPhone = false
    private(set) var words = ""
    private(set) var notes: [VerbaNoteItem] = []
    private(set) var openNoteID: String?
    private(set) var conflicts: [String: VerbaStoredNote?] = [:]
    private(set) var refusals: [String: String] = [:]
    var search = ""

    private var dirty: Set<String> = []
    private var unsent: [String: [VerbaNoteSave]] = [:]
    private var sending: Set<String> = []
    private var failing: Set<String> = []
    private var pending: Pending?
    private var loadedPlaces: Set<Bool> = []
    private var moving: Set<String> = []
    @ObservationIgnored private var changes = 0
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
    let categories: VerbaNoteCategories

    var recoveryKey: String { pending?.recoveryKey ?? "" }
    var isUnlocked: Bool { key != nil }

    var hasLoaded: Bool { loadedPlaces.contains(isInHidden) }

    var shownNotes: [VerbaNoteItem] {
        notes.filter { $0.isHidden == isInHidden && !moving.contains($0.id) }.filter { $0.note?.matches(search) ?? search.isEmpty }.sorted { $0.updatedAt > $1.updatedAt }
    }

    var openNote: VerbaNoteItem? {
        notes.first { $0.id == openNoteID && $0.note != nil }
    }

    init(api: VerbaNotesAPI = VerbaNotesAPI()) {
        self.api = api
        categories = VerbaNoteCategories(api: api)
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
        shared.dirty = []
        shared.liveTask?.cancel()
        shared.categories.forget()
        shared.observers.forEach(NotificationCenter.default.removeObserver)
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

    private func isInFolder(_ id: String) -> Bool {
        unsent[id]?.first?.isHidden ?? notes.first { $0.id == id }?.isHidden ?? true
    }

    private var hasUnsaved: Bool {
        dirty.union(unsent.keys).union(sending).union(conflicts.keys).contains(where: isInFolder)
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
        for id in dirty where isInFolder(id) {
            seal(id)
        }
        let waiting = Array(dirty.union(unsent.keys))
        key = nil
        proof = ""
        words = ""
        missedKeyChange = nil
        state = nil
        conflicts = conflicts.filter { !isInFolder($0.key) }
        if let openNoteID, isInFolder(openNoteID) { self.openNoteID = nil }
        notes.removeAll { $0.isHidden }
        loadedPlaces.remove(true)
        if isInHidden {
            search = ""
            problem = nil
        }
        afterPassword = nil
        if pending == nil {
            idleTask?.cancel()
            screen = .loading
        } else {
            screen = .recovery
        }
        guard !waiting.isEmpty else { return }
        let backgroundTime = VerbaBackgroundTime()
        Task {
            for id in waiting {
                await push(id)
            }
            backgroundTime.end()
        }
    }

    func start(userID: Int) async {
        if userID != self.userID || liveTask == nil {
            self.userID = userID
            listen()
        }
        async let plain: Void = refresh(isHidden: false)
        if isInHidden { await load() }
        await plain
    }

    func enterHidden() async {
        closeNote()
        search = ""
        problem = nil
        isInHidden = true
        await load()
        if isInHidden, screen == .locked, canUseDeviceUnlock {
            await unlockWithDevice()
        }
    }

    func leaveHidden() async {
        closeNote()
        search = ""
        problem = nil
        toHide = nil
        isInHidden = false
        if pending != nil || afterPassword != nil || key == nil {
            pending = nil
            lock()
        } else {
            screen = .list
        }
    }

    func leave() {
        closeNote()
        toHide = nil
        pending = nil
        lock()
        isInHidden = false
        search = ""
        problem = nil
    }

    func load() async {
        if pending != nil { return }
        if key != nil {
            await refresh(isHidden: true)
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
            hasKeyChanged = known != nil
            screen = known == nil ? .intro : .keyGone
            return
        }
        hasKeyChanged = known != nil && known != current
        keyID = current
        canUseDeviceUnlock = VerbaNotesVault.hasPasscode && VerbaNotesVault.holds(keyID: current, userID: userID)
        hasOnlyThisPhone = canUseDeviceUnlock && VerbaNotesVault.hasOnlyThisPhone(keyID: current, userID: userID)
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
        } catch APIError.offline {
            problem = L10n.text("aiku cannot be reached. Try again.")
        } catch {
            problem = (error as? APIError)?.errorDescription ?? L10n.text("Unexpected server response")
        }
    }

    private func withOpenKey(_ work: @escaping @MainActor () async throws -> Void) async {
        await run {
            let answer = try await self.api.key(proof: self.proof)
            self.state = answer
            self.userID = answer.userId
            guard answer.isOpen || (self.isBackup && answer.key != nil) else {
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
        guard VerbaNotesVault.hasPasscode else {
            await setUpWithWords()
            return
        }
        await run {
            let user = self.userID
            let locks = self.lockCount
            let made = try await Task.detached { try VerbaNoteCrypto.makeKey(passphrase: VerbaPassphrase.sevenWords(), userID: user) }.value
            let keyID = made.locked.keyId
            guard locks == self.lockCount else { return }
            guard VerbaNotesVault.keep(made.dataKey, keyID: keyID, userID: user) else {
                await self.setUpWithWords()
                return
            }
            guard await VerbaNotesVault.read(keyID: keyID, userID: user, reason: L10n.text("Unlock your notes")) == made.dataKey else {
                VerbaNotesVault.forget(keyID: keyID, userID: user)
                return
            }
            guard VerbaNotesVault.setHasOnlyThisPhone(true, keyID: keyID, userID: user) else {
                VerbaNotesVault.forget(keyID: keyID, userID: user)
                await self.setUpWithWords()
                return
            }
            let body = VerbaNewKeyBody(made.locked, writeProof: VerbaNoteCrypto.writeProof(dataKey: made.dataKey, keyID: keyID, userID: user))
            try await self.storeKey(keyID) { try await self.api.store(body) }
            guard locks == self.lockCount else {
                VerbaNotesVault.remember(keyID: keyID, userID: user)
                self.screen = .loading
                return
            }
            self.keyID = keyID
            self.opened(made.dataKey)
            self.screen = .list
            await self.showFolder()
        }
    }

    private func setUpWithWords() async {
        await withOpenKey {
            self.purpose = .setup
            self.showNewWords()
        }
    }

    func unlockWithDevice() async {
        let locks = lockCount
        guard let data = await VerbaNotesVault.read(keyID: keyID, userID: userID, reason: L10n.text("Unlock your notes")), locks == lockCount else { return }
        opened(data)
        screen = .list
        await showFolder()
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
            await self.showFolder()
        }
    }

    private func opened(_ data: Data) {
        key = SymmetricKey(data: data)
        hasKeyChanged = false
        VerbaNotesVault.remember(keyID: keyID, userID: userID)
        unsent = unsent.filter { $0.value.allSatisfy { !$0.isHidden || $0.keyId == keyID } }
        proof = VerbaNoteCrypto.writeProof(dataKey: data, keyID: keyID, userID: userID)
        VerbaNotesVault.keep(data, keyID: keyID, userID: userID)
        canUseDeviceUnlock = VerbaNotesVault.hasPasscode && VerbaNotesVault.holds(keyID: keyID, userID: userID)
        hasOnlyThisPhone = VerbaNotesVault.hasOnlyThisPhone(keyID: keyID, userID: userID)
        watchIdle()
    }

    private func showFolder() async {
        await refresh(isHidden: true)
        guard let id = toHide, key != nil else { return }
        toHide = nil
        await move(id, toHidden: true)
    }

    func chooseNewPassphrase() {
        purpose = .change
        problem = nil
        showNewWords()
    }

    func showList() {
        problem = nil
        screen = .list
    }

    func changePassphraseFromMenu() async {
        purpose = .change
        problem = nil
        await askForSecret()
    }

    private func askForSecret() async {
        guard canUseDeviceUnlock else {
            screen = .askSecret
            return
        }
        let locks = lockCount
        let data = await VerbaNotesVault.read(keyID: keyID, userID: userID, reason: L10n.text("Unlock your notes"))
        guard data != nil, locks == lockCount, key != nil else { return }
        await withOpenKey { self.showNewWords() }
    }

    func makeNewWords() {
        words = VerbaPassphrase.sevenWords()
    }

    var isBackup: Bool { purpose == .change && canUseDeviceUnlock }

    private func showNewWords() {
        if isBackup {
            guard let key, let revision = state?.key?.revision else {
                problem = L10n.text("That did not work. Try again.")
                screen = key == nil ? .locked : .list
                return
            }
            words = VerbaPassphrase.backupWords(dataKey: key, keyID: keyID, userID: userID, revision: revision)
        } else {
            makeNewWords()
        }
        screen = .choose
    }

    func saveWords() async {
        await savePassphrase(words)
    }

    func resetFromMenu() async {
        problem = nil
        guard await isAllSaved(), key != nil else { return }
        guard !notes.contains(where: { $0.isHidden && $0.note == nil }) else {
            problem = L10n.text("One note cannot be opened, so the key cannot be reset.")
            return
        }
        purpose = .reset
        await askForSecret()
    }

    func verify(_ secret: VerbaNoteSecret) async {
        await withOpenKey {
            guard let locked = self.state?.key, locked.keyId == self.keyID else { throw VerbaNotesFailure.changed(current: nil, keyID: nil) }
            let user = self.userID
            let locks = self.lockCount
            _ = try await Task.detached { try VerbaNoteCrypto.openKey(locked, with: secret, userID: user) }.value
            guard locks == self.lockCount else { return }
            self.showNewWords()
        }
    }

    func choose(typed: String) async {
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
            let (keyID, user, locks, proof) = (self.keyID, self.userID, self.lockCount, self.proof)
            let lock = try await Task.detached { try VerbaNoteCrypto.lockWithPassphrase(data, passphrase: passphrase, keyID: keyID, userID: user) }.value
            do {
                try await self.api.changePassphrase(keyID: keyID, revision: revision, lock: lock, proof: proof)
            } catch VerbaNotesFailure.confirmFirst {
                throw VerbaNotesFailure.confirmFirst
            } catch {
                guard await self.isOpened(by: passphrase, proof: proof) else { throw error }
            }
            VerbaNotesVault.setHasOnlyThisPhone(false, keyID: keyID, userID: user)
            self.hasOnlyThisPhone = false
            guard locks == self.lockCount else { return }
            self.words = ""
            self.screen = .list
        }
    }

    private func isOpened(by passphrase: String, proof: String) async -> Bool {
        guard let locked = try? await api.key(proof: proof).key else { return false }
        let user = userID
        return await Task.detached { (try? VerbaNoteCrypto.openKey(locked, with: .passphrase(passphrase), userID: user)) != nil }.value
    }

    private func storeKey(_ keyID: String, _ work: () async throws -> Void) async throws {
        do {
            try await work()
        } catch VerbaNotesFailure.confirmFirst {
            throw VerbaNotesFailure.confirmFirst
        } catch {
            guard let present = try? await api.key(), present.keyId == keyID else { throw error }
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
                for case .hidden(let note) in try await self.api.notes(isHidden: true) {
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
                let body = reset
                try await self.storeKey(waiting.keyID) { try await self.api.reset(body) }
            } else if let newKey = waiting.newKey {
                try await self.storeKey(waiting.keyID) { try await self.api.store(newKey) }
            }
            self.pending = nil
            self.notes.removeAll { $0.isHidden }
            let oldKeyID = self.keyID
            self.keyID = waiting.keyID
            VerbaNotesVault.keep(waiting.dataKey, keyID: waiting.keyID, userID: self.userID)
            VerbaNotesVault.forget(keyID: oldKeyID, userID: self.userID)
            VerbaNotesVault.setHasOnlyThisPhone(false, keyID: oldKeyID, userID: self.userID)
            guard locks == self.lockCount else {
                VerbaNotesVault.remember(keyID: waiting.keyID, userID: self.userID)
                self.screen = .loading
                return
            }
            self.opened(waiting.dataKey)
            self.screen = .list
            await self.showFolder()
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
            VerbaNotesVault.forget(keyID: keyID, userID: self.userID)
            VerbaNotesVault.setHasOnlyThisPhone(false, keyID: keyID, userID: self.userID)
            VerbaNotesVault.forgetKnownKey(userID: self.userID)
            self.forgetUnsentHidden()
            self.lock()
            self.hasKeyChanged = false
            self.screen = .intro
        }
    }

    private func forgetUnsentHidden() {
        dirty = dirty.filter { !isInFolder($0) }
        unsent = unsent.filter { $0.value.first?.isHidden == false }
    }

    func refreshAll() async {
        await refresh(isHidden: false)
        await refresh(isHidden: true)
    }

    func refresh(isHidden: Bool) async {
        guard canRead(isHidden) else { return }
        if !isHidden { Task { await categories.refresh() } }
        let locks = lockCount
        do {
            var stored: [VerbaStoredNote]
            var before: Int
            repeat {
                before = changes
                stored = try await api.notes(isHidden: isHidden)
                guard !isHidden || locks == lockCount else { return }
            } while changes != before
            var fresh: [VerbaNoteItem] = []
            for note in stored {
                let local = notes.first { $0.id == note.id && $0.isHidden == isHidden }
                if let local, isPending(note.id) || local.version >= note.version {
                    fresh.append(local)
                } else {
                    fresh.append(item(note))
                }
            }
            let listed = Set(stored.map(\.id))
            let typedElsewhere = Set(notes.filter { $0.isHidden != isHidden && listed.contains($0.id) && isPending($0.id) }.map(\.id))
            fresh.removeAll { typedElsewhere.contains($0.id) }
            fresh += notes.filter { $0.isHidden == isHidden && !listed.contains($0.id) && ($0.version == 0 || isPending($0.id)) }
            notes = notes.filter { $0.isHidden != isHidden && (!listed.contains($0.id) || typedElsewhere.contains($0.id)) } + fresh
            if let openNoteID, !notes.contains(where: { $0.id == openNoteID }) { self.openNoteID = nil }
            if isHidden { restoreUnsent() }
            loadedPlaces.insert(isHidden)
            if isHidden == isInHidden { problem = nil }
        } catch {
            guard !isHidden || locks == lockCount, !error.isCancellation, isHidden == isInHidden else { return }
            problem = (error as? APIError)?.errorDescription ?? L10n.text("Unexpected server response")
        }
    }

    private func canRead(_ isHidden: Bool) -> Bool {
        !isHidden || key != nil
    }

    private func restoreUnsent() {
        guard let key else { return }
        for (id, saves) in unsent {
            guard let save = saves.last, let keyID = save.keyId, let nonce = save.nonce, let ciphertext = save.ciphertext, !dirty.contains(id) else { continue }
            let sealed = VerbaSealedNote(id: id, keyId: keyID, version: save.baseVersion + 1, nonce: nonce, ciphertext: ciphertext, updatedAt: nil)
            let note = try? VerbaNoteCrypto.openNote(sealed, key: key, userID: userID)
            if let index = notes.firstIndex(where: { $0.id == id }) {
                notes[index].note = note
            } else {
                notes.append(VerbaNoteItem(id: id, isHidden: true, version: saves[0].baseVersion, updatedAt: .now, note: note))
            }
            Task { await push(id) }
        }
    }

    private func isPending(_ id: String) -> Bool {
        dirty.contains(id) || unsent[id] != nil || sending.contains(id) || conflicts[id] != nil
    }

    private func item(_ stored: VerbaStoredNote) -> VerbaNoteItem {
        let note: VerbaNotePlain? = switch stored {
        case .plain(let plain): try? VerbaNotePlain(json: Data(plain.content.utf8))
        case .hidden(let sealed): key.flatMap { try? VerbaNoteCrypto.openNote(sealed, key: $0, userID: userID) }
        }
        return VerbaNoteItem(id: stored.id, isHidden: stored.isHidden, version: stored.version, updatedAt: Self.date(stored.updatedAt), note: note)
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
        if payload["categories"] as? Bool == true {
            await categories.refresh()
            return
        }
        let isKeyChange = payload["key_changed"] as? Bool == true
        let isHidden = payload["plain"] as? Bool != true
        if isHidden {
            guard key != nil else { return }
            guard !isBusy, pending == nil else {
                missedKeyChange = missedKeyChange == true || isKeyChange
                return
            }
        }
        if isKeyChange {
            await lockIfKeyChanged()
            return
        }
        guard let id = payload["note_id"] as? String, !isPending(id), !moving.contains(id) else { return }
        let local = notes.first { $0.id == id }
        guard let version = payload["version"] as? Int else {
            if local?.isHidden == isHidden {
                changes += 1
                remove(id)
            }
            return
        }
        if let local, local.version >= version { return }
        let locks = lockCount
        guard let stored = try? await api.note(id, isHidden: isHidden), !isHidden || locks == lockCount, !isPending(id), !moving.contains(id) else { return }
        guard (notes.first { $0.id == id }?.version ?? 0) < stored.version else { return }
        changes += 1
        let wasOpen = openNoteID == id && local?.isHidden == isHidden
        notes.removeAll { $0.id == id }
        notes.append(item(stored))
        if openNoteID == id, !wasOpen { openNoteID = nil }
    }

    private func catchUp() async {
        guard key != nil, !isBusy, pending == nil, let isKeyChange = missedKeyChange else { return }
        missedKeyChange = nil
        if isKeyChange { await lockIfKeyChanged() }
        await refresh(isHidden: true)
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
        unsent = unsent.filter { $0.value.allSatisfy { !$0.isHidden || $0.keyId == current } }
        guard key != nil, keyID != current else { return false }
        dirty = dirty.filter { !isInFolder($0) }
        lock()
        return true
    }

    func newNote(checklist: Bool) {
        let item = VerbaNoteItem(
            id: VerbaNoteCrypto.newNoteID(),
            isHidden: isInHidden,
            version: 0,
            updatedAt: .now,
            note: VerbaNotePlain(text: checklist ? VerbaChecklist.open : "")
        )
        notes.append(item)
        openNoteID = item.id
    }

    func open(_ id: String) {
        guard !moving.contains(id) else { return }
        problem = nil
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

    func hide(_ id: String) async {
        guard key == nil else {
            await move(id, toHidden: true)
            return
        }
        toHide = id
        await enterHidden()
    }

    func unhide(_ id: String) async {
        await move(id, toHidden: false)
    }

    private func move(_ id: String, toHidden: Bool) async {
        guard !moving.contains(id), notes.contains(where: { $0.id == id && $0.isHidden != toHidden }) else { return }
        saveTimers[id]?.cancel()
        await push(id)
        while sending.contains(id) {
            try? await Task.sleep(for: .milliseconds(100))
        }
        guard let item = notes.first(where: { $0.id == id && $0.isHidden != toHidden }), let note = item.note, let key else { return }
        guard !isPending(id), item.version > 0 else {
            problem = L10n.text("Not saved. Trying again.")
            return
        }
        moving.insert(id)
        defer { moving.remove(id) }
        if openNoteID == id { openNoteID = nil }
        let locks = lockCount
        do {
            var save = VerbaNoteSave(baseVersion: 0, proof: proof)
            if toHidden {
                let sealed = try VerbaNoteCrypto.sealNote(note, key: key, keyID: keyID, noteID: id, userID: userID, version: item.version + 1)
                save.keyId = keyID
                save.nonce = sealed.nonce
                save.ciphertext = sealed.ciphertext
                save.plainBaseVersion = item.version
            } else {
                save.content = String(decoding: try note.encoded(), as: UTF8.self)
                save.hiddenBaseVersion = item.version
            }
            let saved = try await api.save(id, save)
            changes += 1
            remove(id)
            if canRead(toHidden), !toHidden || locks == lockCount { notes.append(self.item(saved)) }
        } catch {
            await refreshAll()
            guard notes.contains(where: { $0.id == id && $0.isHidden != toHidden }) || (!toHidden && !canRead(true) && !notes.contains { $0.id == id }) else { return }
            switch error {
            case VerbaNotesFailure.changed: problem = L10n.text("This note changed on another device.")
            case APIError.validation(let message, _, _): problem = message
            default: problem = L10n.text("That did not work. Try again.")
            }
        }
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
        guard let item = notes.first(where: { $0.id == id }), let note = item.note else { return }
        if conflicts[id] != nil { unsent[id] = nil }
        let base = unsent[id]?.last.map { $0.baseVersion + 1 } ?? item.version
        var save = VerbaNoteSave(baseVersion: base)
        if item.isHidden {
            guard let key, let sealed = try? VerbaNoteCrypto.sealNote(note, key: key, keyID: keyID, noteID: id, userID: userID, version: base + 1) else { return }
            save.keyId = keyID
            save.nonce = sealed.nonce
            save.ciphertext = sealed.ciphertext
            save.proof = proof
        } else {
            guard let content = try? note.encoded() else { return }
            save.content = String(decoding: content, as: UTF8.self)
        }
        unsent[id, default: []].append(save)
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
                if let current, save.isStored(as: current) {
                    sent(id, save, current)
                } else if save.isHidden, let currentKeyID, currentKeyID != save.keyId {
                    _ = dropKey(replacedBy: currentKeyID)
                    return
                } else {
                    failing.remove(id)
                    conflicts[id] = .some(current)
                    return
                }
            } catch APIError.validation(let message, _, _) {
                refusals[id] = message
                if canRead(save.isHidden) {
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

    private func sent(_ id: String, _ save: VerbaNoteSave, _ saved: VerbaStoredNote) {
        changes += 1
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
        guard let conflict = conflicts[id] else { return }
        changes += 1
        dirty.remove(id)
        unsent[id] = nil
        conflicts[id] = nil
        if let current = conflict, let index = notes.firstIndex(where: { $0.id == id }) {
            notes[index] = item(current)
        } else {
            remove(id)
        }
    }

    func delete(_ id: String) async {
        guard let item = notes.first(where: { $0.id == id }) else { return }
        saveTimers[id]?.cancel()
        let wasPending = dirty.contains(id) || unsent[id] != nil
        let (proof, locks) = (self.proof, lockCount)
        while sending.contains(id) {
            try? await Task.sleep(for: .milliseconds(100))
        }
        guard !item.isHidden || locks == lockCount else { return }
        dirty.remove(id)
        let version = notes.first { $0.id == id }?.version ?? item.version
        guard version > 0 || unsent[id] == nil else {
            if wasPending { dirty.insert(id) }
            retry(id, after: Self.retryDelay)
            problem = L10n.text("Not saved. Trying again.")
            return
        }
        unsent[id] = nil
        guard version > 0 else {
            remove(id)
            return
        }
        do {
            try await api.delete(id, isHidden: item.isHidden, baseVersion: version, proof: proof)
            changes += 1
            remove(id)
        } catch VerbaNotesFailure.changed(let current, _) {
            if item.note == nil, let current, let index = notes.firstIndex(where: { $0.id == id }) {
                notes[index] = self.item(current)
                problem = L10n.text("This note changed on another device.")
            } else {
                conflicts[id] = .some(current)
            }
        } catch VerbaNotesFailure.refused {
            if let answer = try? await api.key(), answer.keyId != keyID {
                if dropKey(replacedBy: answer.keyId) { apply(answer) }
                return
            }
            guard !item.isHidden || locks == lockCount else { return }
            keepAfterFailedDelete(id, wasPending: wasPending)
            refusals[id] = L10n.text("This note could not be deleted.")
            problem = refusals[id]
        } catch {
            guard !item.isHidden || locks == lockCount else { return }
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

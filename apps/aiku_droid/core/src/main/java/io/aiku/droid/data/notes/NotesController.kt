package io.aiku.droid.data.notes

import kotlinx.coroutines.CoroutineDispatcher
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch
import kotlinx.coroutines.sync.Mutex
import kotlinx.coroutines.sync.withLock
import kotlinx.coroutines.withContext
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.decodeFromJsonElement
import kotlinx.serialization.json.encodeToJsonElement
import kotlinx.serialization.json.intOrNull
import kotlinx.serialization.json.put
import javax.crypto.Cipher

@Serializable
data class NotesKeyInfo(
    @SerialName("user_id") val userId: Long,
    val exists: Boolean,
    @SerialName("key_id") val keyId: String? = null,
    @SerialName("is_open") val isOpen: Boolean = false,
    val key: LockedKey? = null,
)

data class NoteItem(val id: String, val note: JsonObject?, val updatedAt: String?)

enum class SaveState { NONE, SAVING, SAVED, FAILED, REFUSED }

data class OpenNote(
    val id: String,
    val note: JsonObject,
    val save: SaveState = SaveState.NONE,
    val isConflict: Boolean = false,
    val refusal: String? = null,
)

data class NotesState(
    val info: NotesKeyInfo? = null,
    val isLoadFailed: Boolean = false,
    val isUnlocked: Boolean = false,
    val isKeyChanged: Boolean = false,
    val canUseDevice: Boolean = false,
    val canOfferToKeep: Boolean = false,
    val items: List<NoteItem>? = null,
    val open: OpenNote? = null,
    val generation: Int = 0,
)

sealed interface NotesResult {
    data object Done : NotesResult
    data object Wrong : NotesResult
    data object Offline : NotesResult
    data object Changed : NotesResult
    data object Unreadable : NotesResult
    data object Unsupported : NotesResult
    data object Unsaved : NotesResult
    data class Refused(val message: String) : NotesResult
}

private class Draft(val id: String, val keyId: String, var base: Int) {
    var note: JsonObject? = null
    var isDirty = false
    var sent: SealedNote? = null
    var held: SealedNote? = null
    var isConflict = false
    var newer: SealedNote? = null
    var proof: String? = null
    var save = SaveState.NONE
    var refusal: String? = null
    var waiting: Job? = null
    val saving = Mutex()
}

class NotesController(
    private val api: NotesApi,
    private val vault: NoteKeyVault,
    private val token: () -> String?,
    private val onSessionExpired: () -> Unit,
    private val scope: CoroutineScope,
    private val clock: () -> Long,
    private val heavy: CoroutineDispatcher = Dispatchers.Default,
) {
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
    }
    private val mutableState = MutableStateFlow(NotesState())
    val state: StateFlow<NotesState> = mutableState.asStateFlow()

    private var dataKey: ByteArray? = null
    private var proof: String? = null
    private var personId: Long? = null
    private val stored = LinkedHashMap<String, SealedNote>()
    private val opened = HashMap<String, JsonObject?>()
    private val drafts = LinkedHashMap<String, Draft>()
    private var openId: String? = null
    private var lastUse = 0L
    private var idle: Job? = null
    private var isWritingKey = false
    var newKey: NewKey? = null
    var isNewKeyForReset = false
    private var handOff: Job? = null
    var isConfirmingDevice = false
        set(value) {
            field = value
            if (!value) handOff?.cancel()
        }

    fun belongTo(userId: Long?) {
        if (userId == null) {
            vault.drop()
        }
        if (userId == personId) {
            return
        }
        if (personId != null) {
            vault.drop()
        }
        personId = userId
        newKey = null
        forget()
        mutableState.value = NotesState(generation = state.value.generation + 1)
    }

    private fun forget() {
        dataKey?.fill(0)
        dataKey = null
        proof = null
        stored.clear()
        opened.clear()
        drafts.values.forEach { it.waiting?.cancel() }
        drafts.clear()
        openId = null
        idle?.cancel()
    }

    fun touch() {
        lastUse = clock()
        idle?.cancel()
        idle = scope.launch {
            delay(IDLE_MILLIS)
            lockIdle()
        }
    }

    fun checkIdle() {
        if (lastUse > 0 && clock() - lastUse >= IDLE_MILLIS) {
            lockIdle()
        }
    }

    private fun lockIdle() {
        newKey = null
        lock()
    }

    fun onBackground() {
        if (!isConfirmingDevice) {
            lock()
            return
        }
        handOff?.cancel()
        handOff = scope.launch {
            delay(HAND_OFF_MILLIS)
            lock()
        }
    }

    fun forgetOldKey() {
        vault.forgetKnown(personId ?: return)
        mutableState.update { it.copy(isKeyChanged = false) }
    }

    fun lock() {
        val key = dataKey
        val userId = personId
        if (key != null && userId != null) {
            drafts.values.forEach { draft ->
                val note = draft.note
                if (draft.isDirty && note != null) {
                    draft.held = NoteCrypto.sealNote(key, note, draft.keyId, draft.id, userId, draft.base + if (draft.sent == null) 1 else 2)
                }
                draft.isDirty = false
                draft.note = null
                draft.proof = proof
                draft.waiting?.cancel()
            }
            key.fill(0)
        }
        dataKey = null
        proof = null
        opened.clear()
        openId = null
        idle?.cancel()
        drafts.values.removeAll { it.sent == null && it.held == null }
        mutableState.update { it.copy(isUnlocked = false, canOfferToKeep = false, items = null, open = null, generation = it.generation + if (newKey == null) 1 else 0) }
        drafts.keys.toList().forEach { id -> scope.launch { push(id) } }
    }

    private suspend fun call(method: String, path: String, body: JsonObject? = null, proof: String? = null): NotesAnswer? {
        val answer = api.call(token() ?: return null, method, path, body?.toString(), proof)
        if (answer?.status == 401) {
            onSessionExpired()
        }
        return answer
    }

    private inline fun <reified T> read(body: String): T? = runCatching { json.decodeFromString<T>(body) }.getOrNull()

    private fun objectOf(body: String): JsonObject? = read<JsonObject>(body)

    private fun noteOf(body: String): SealedNote? =
        (objectOf(body)?.get("data") as? JsonObject)?.let { runCatching { json.decodeFromJsonElement<SealedNote>(it) }.getOrNull() }

    suspend fun load() {
        mutableState.update { it.copy(isLoadFailed = false) }
        val info = call("GET", "key")?.takeIf { it.status == 200 }?.let { read<NotesKeyInfo>(it.body) }
        if (info == null) {
            mutableState.update { it.copy(isLoadFailed = true) }
            return
        }
        take(info)
        if (state.value.isUnlocked) {
            refresh()
        }
    }

    private fun take(info: NotesKeyInfo) {
        personId = info.userId
        val known = vault.knownKeyId(info.userId)
        val shown = state.value.info
        val isChanged = known != null && known != info.keyId
        if (isChanged) {
            vault.drop()
        }
        if ((shown?.keyId != null && shown.keyId != info.keyId) || (isChanged && dataKey != null)) {
            newKey = null
            forget()
            vault.drop()
            mutableState.update { it.copy(isUnlocked = false, items = null, open = null, generation = it.generation + 1) }
        }
        mutableState.update {
            it.copy(info = info, isLoadFailed = false, isKeyChanged = isChanged, canUseDevice = info.keyId != null && vault.holds(info.userId, info.keyId))
        }
    }

    suspend fun confirmPassword(password: String): NotesResult {
        val answer = call("POST", "key/open", buildJsonObject { put("password", password) }) ?: return NotesResult.Offline
        return settle(answer)
    }

    private fun settle(answer: NotesAnswer): NotesResult {
        if (answer.status == 200) {
            val info = read<NotesKeyInfo>(answer.body) ?: return NotesResult.Offline
            take(info)
            return NotesResult.Done
        }
        if (answer.status == 409) {
            return NotesResult.Changed
        }
        if (answer.status == 423) {
            mutableState.update { it.copy(info = it.info?.copy(isOpen = false, key = null)) }
        }
        val message = (objectOf(answer.body)?.get("message") as? JsonPrimitive)?.contentOrNull
        return if (message == null || answer.status >= 500) NotesResult.Offline else NotesResult.Refused(message)
    }

    suspend fun unlock(secret: NoteSecret): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val locked = info.key ?: return NotesResult.Offline
        val generation = state.value.generation
        val key = try {
            withContext(heavy) { NoteCrypto.openKey(locked, secret, info.userId) }
        } catch (exception: WrongSecret) {
            return NotesResult.Wrong
        } catch (exception: UnsupportedKey) {
            return NotesResult.Unsupported
        }
        if (generation != state.value.generation) {
            key.fill(0)
            return NotesResult.Done
        }
        start(key, info.userId, locked.keyId)
        return NotesResult.Done
    }

    fun deviceUnlockCipher(): Cipher? {
        val info = state.value.info ?: return null
        val cipher = info.keyId?.let { vault.opening(info.userId, it) }
        if (cipher == null) {
            mutableState.update { it.copy(canUseDevice = false) }
        }
        return cipher
    }

    fun unlockWithDevice(confirmed: Cipher) {
        val info = state.value.info ?: return
        val keyId = info.keyId ?: return
        if (vault.holds(info.userId, keyId)) {
            val key = vault.open(confirmed)
            if (key == null) {
                vault.drop()
                mutableState.update { it.copy(canUseDevice = false) }
                return
            }
            start(key, info.userId, keyId)
        }
    }

    private fun start(key: ByteArray, userId: Long, keyId: String) {
        dataKey = key
        proof = NoteCrypto.writeProof(key, keyId, userId)
        vault.remember(userId, keyId)
        drafts.values.forEach { draft ->
            val sealed = draft.held ?: draft.sent ?: return@forEach
            draft.note = runCatching { NoteCrypto.openNote(key, sealed, userId) }.getOrNull()
            if (draft.held != null) {
                draft.isDirty = draft.note != null
                draft.held = null
            }
        }
        touch()
        val canUseDevice = vault.holds(userId, keyId)
        mutableState.update {
            it.copy(isUnlocked = true, isKeyChanged = false, canUseDevice = canUseDevice, canOfferToKeep = !canUseDevice && vault.canKeep())
        }
        scope.launch {
            refresh()
            drafts.keys.toList().forEach { push(it) }
        }
    }

    fun keepCipher(): Cipher? = vault.keeping()

    fun keepOnDevice(confirmed: Cipher) {
        val info = state.value.info ?: return
        val keyId = info.keyId ?: return
        val key = dataKey ?: return
        val isKept = vault.keep(info.userId, keyId, key, confirmed)
        mutableState.update { it.copy(canUseDevice = isKept, canOfferToKeep = false) }
    }

    fun declineToKeep() = mutableState.update { it.copy(canOfferToKeep = false) }

    suspend fun prepareKey(passphrase: String): NewKey? {
        val userId = personId ?: return null
        return withContext(heavy) { NoteCrypto.makeKey(passphrase, userId) }
    }

    private fun bodyOf(new: NewKey): Map<String, JsonPrimitive> = with(new.locked) {
        mapOf(
            "key_id" to JsonPrimitive(keyId),
            "format" to JsonPrimitive(format),
            "iterations" to JsonPrimitive(iterations),
            "salt" to JsonPrimitive(salt),
            "passphrase_nonce" to JsonPrimitive(passphraseNonce),
            "passphrase_wrapped_key" to JsonPrimitive(passphraseWrappedKey),
            "recovery_nonce" to JsonPrimitive(recoveryNonce),
            "recovery_wrapped_key" to JsonPrimitive(recoveryWrappedKey),
            "write_proof" to JsonPrimitive(new.writeProof),
        )
    }

    private suspend fun writingKey(write: suspend () -> NotesResult): NotesResult {
        isWritingKey = true
        return try {
            write()
        } finally {
            isWritingKey = false
        }
    }

    suspend fun create(new: NewKey): NotesResult = writingKey { createNow(new) }

    suspend fun reset(secret: NoteSecret, new: NewKey, signOutDevices: Boolean): NotesResult = writingKey { resetNow(secret, new, signOutDevices) }

    suspend fun startOver(): NotesResult = writingKey { startOverNow() }

    private suspend fun createNow(new: NewKey): NotesResult {
        val userId = personId ?: return NotesResult.Offline
        val generation = state.value.generation
        val answer = call("POST", "key", JsonObject(bodyOf(new))) ?: return NotesResult.Offline
        if (answer.status == 200) {
            vault.forgetKnown(userId)
            mutableState.update { it.copy(info = null) }
        }
        val result = settle(answer)
        if (result == NotesResult.Changed) {
            load()
        }
        if (result == NotesResult.Done && generation == state.value.generation) {
            start(new.dataKey.copyOf(), userId, new.locked.keyId)
        }
        return result
    }

    suspend fun changePassphrase(secret: NoteSecret, passphrase: String): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val locked = info.key ?: return NotesResult.Offline
        val lock = try {
            withContext(heavy) {
                val key = NoteCrypto.openKey(locked, secret, info.userId)
                NoteCrypto.lockWithPassphrase(key, passphrase, locked.keyId, info.userId).also { key.fill(0) }
            }
        } catch (exception: WrongSecret) {
            return NotesResult.Wrong
        } catch (exception: UnsupportedKey) {
            return NotesResult.Unsupported
        }
        val body = buildJsonObject {
            put("key_id", locked.keyId)
            put("revision", locked.revision)
            put("iterations", lock.iterations)
            put("salt", lock.salt)
            put("passphrase_nonce", lock.nonce)
            put("passphrase_wrapped_key", lock.wrappedKey)
        }
        val answer = call("PATCH", "key/passphrase", body) ?: return NotesResult.Offline
        return settle(answer).also { if (it == NotesResult.Changed) load() }
    }

    suspend fun checkReset(secret: NoteSecret): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val locked = info.key ?: return NotesResult.Offline
        val key = try {
            withContext(heavy) { NoteCrypto.openKey(locked, secret, info.userId) }
        } catch (exception: WrongSecret) {
            return NotesResult.Wrong
        } catch (exception: UnsupportedKey) {
            return NotesResult.Unsupported
        }
        if (hasUnsaved()) {
            key.fill(0)
            return NotesResult.Unsaved
        }
        val notes = fetchList() ?: return NotesResult.Offline
        val isReadable = withContext(heavy) { notes.all { it.keyId == locked.keyId && runCatching { NoteCrypto.openNote(key, it, info.userId) }.isSuccess } }
        key.fill(0)
        return if (isReadable) NotesResult.Done else NotesResult.Unreadable
    }

    private suspend fun hasUnsaved(): Boolean {
        drafts.keys.toList().forEach { push(it) }
        return drafts.values.any { it.isDirty || it.isConflict || it.sent != null || it.held != null }
    }

    private suspend fun resetNow(secret: NoteSecret, new: NewKey, signOutDevices: Boolean): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val locked = info.key ?: return NotesResult.Offline
        val generation = state.value.generation
        if (hasUnsaved()) {
            return NotesResult.Unsaved
        }
        val oldKey = try {
            withContext(heavy) { NoteCrypto.openKey(locked, secret, info.userId) }
        } catch (exception: Exception) {
            return NotesResult.Wrong
        }
        val notes = fetchList() ?: return NotesResult.Offline
        val sealed = withContext(heavy) {
            runCatching {
                notes.map { note ->
                    if (note.keyId != locked.keyId) throw UnreadableNote()
                    val plain = NoteCrypto.openNote(oldKey, note, info.userId)
                    NoteCrypto.sealNote(new.dataKey, plain, new.locked.keyId, note.id, info.userId, note.version + 1)
                }
            }.getOrNull()
        }
        oldKey.fill(0)
        if (sealed == null) {
            return NotesResult.Unreadable
        }
        val body = JsonObject(
            bodyOf(new) + mapOf(
                "old_key_id" to JsonPrimitive(locked.keyId),
                "old_revision" to JsonPrimitive(locked.revision),
                "sign_out_devices" to JsonPrimitive(signOutDevices),
                "notes" to JsonArray(
                    sealed.map {
                        buildJsonObject {
                            put("id", it.id)
                            put("version", it.version)
                            put("nonce", it.nonce)
                            put("ciphertext", it.ciphertext)
                        }
                    },
                ),
            ),
        )
        val answer = call("POST", "key/reset", body) ?: return NotesResult.Offline
        if (answer.status == 409) {
            load()
            return NotesResult.Changed
        }
        if (answer.status == 200) {
            vault.drop()
            vault.forgetKnown(info.userId)
            forget()
            mutableState.update { it.copy(info = null, isUnlocked = false, items = null, open = null) }
        }
        val result = settle(answer)
        if (result == NotesResult.Done && generation == state.value.generation) {
            start(new.dataKey.copyOf(), info.userId, new.locked.keyId)
        }
        return result
    }

    private suspend fun startOverNow(): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val body = buildJsonObject {
            put("key_id", info.keyId)
            put("delete_all_notes", true)
        }
        val answer = call("DELETE", "key", body) ?: return NotesResult.Offline
        if (answer.status == 200) {
            vault.drop()
            vault.forgetKnown(info.userId)
            forget()
            mutableState.update { NotesState(generation = it.generation + 1) }
        }
        return settle(answer).also { if (it == NotesResult.Changed) load() }
    }

    private suspend fun fetchList(): List<SealedNote>? {
        val answer = call("GET", "")?.takeIf { it.status == 200 } ?: return null
        val data = objectOf(answer.body)?.get("data") ?: return null
        return runCatching { json.decodeFromJsonElement<List<SealedNote>>(data) }.getOrNull()
    }

    suspend fun refresh() {
        val key = dataKey ?: return
        val userId = personId ?: return
        val fetched = fetchList()
        if (fetched == null) {
            if (dataKey === key && state.value.items == null) {
                mutableState.update { it.copy(isLoadFailed = true) }
            }
            return
        }
        val notes = fetched.map { note -> stored[note.id]?.takeIf { it.keyId == note.keyId && it.version > note.version } ?: note }
        val plain = withContext(heavy) { notes.associate { it.id to open(key, it, userId) } }
        if (dataKey !== key) {
            return
        }
        stored.clear()
        opened.clear()
        notes.forEach { stored[it.id] = it }
        opened.putAll(plain)
        drafts.values.removeAll { it.id != openId && !it.isDirty && !it.isConflict && it.sent == null && it.held == null }
        val draft = openId?.let(drafts::get)
        if (draft != null && !draft.isDirty && draft.sent == null && !draft.isConflict && draft.base > 0) {
            val current = stored[draft.id]
            if (current != null && current.version > draft.base) {
                draft.base = current.version
                draft.note = opened[draft.id]
            }
        }
        mutableState.update { it.copy(isLoadFailed = false) }
        publish()
    }

    private fun open(key: ByteArray, sealed: SealedNote, userId: Long): JsonObject? {
        if (sealed.keyId != state.value.info?.keyId) {
            return null
        }
        return runCatching { NoteCrypto.openNote(key, sealed, userId) }.getOrNull()
    }

    private fun publish() {
        if (dataKey == null) {
            return
        }
        val unsaved = drafts.values.filter { it.base == 0 && stored[it.id] == null && (it.isDirty || it.sent != null) }
        val items = unsaved.map { NoteItem(it.id, it.note, null) } +
            stored.values.sortedByDescending { it.updatedAt.orEmpty() }.map { sealed ->
                NoteItem(sealed.id, drafts[sealed.id]?.note ?: opened[sealed.id], sealed.updatedAt)
            }
        val draft = openId?.let(drafts::get)
        val open = draft?.note?.let { OpenNote(draft.id, it, draft.save, draft.isConflict, draft.refusal) }
        mutableState.update { it.copy(items = items, open = open) }
    }

    fun newNote(text: String) {
        val keyId = state.value.info?.keyId ?: return
        val draft = Draft(NoteCrypto.newNoteId(), keyId, 0)
        draft.note = io.aiku.droid.data.notes.newNote(text)
        drafts[draft.id] = draft
        openId = draft.id
        publish()
    }

    fun openNote(id: String) {
        val sealed = stored[id]
        val draft = drafts[id] ?: run {
            val plain = opened[id] ?: return
            Draft(id, sealed?.keyId ?: return, sealed.version).also {
                it.note = plain
                drafts[id] = it
            }
        }
        openId = draft.id
        publish()
    }

    fun edit(change: (JsonObject) -> JsonObject) {
        val draft = openId?.let(drafts::get) ?: return
        val old = draft.note ?: return
        val note = change(old)
        if (note == old) {
            return
        }
        draft.note = note
        touch()
        val isStillEmpty = draft.base == 0 && draft.sent == null && note.noteTitle.isBlank() && NoteText.isBlank(note.noteText)
        draft.isDirty = !isStillEmpty
        draft.refusal = null
        draft.waiting?.cancel()
        if (draft.isDirty && !draft.isConflict) {
            if (draft.save != SaveState.FAILED) {
                draft.save = SaveState.SAVING
            }
            draft.waiting = scope.launch {
                delay(SAVE_AFTER_MILLIS)
                scope.launch { push(draft.id) }
            }
        }
        publish()
    }

    fun closeNote() {
        val id = openId ?: return
        openId = null
        drafts[id]?.let {
            it.waiting?.cancel()
            if (!it.isDirty && it.sent == null) {
                drafts.remove(id)
            }
        }
        publish()
        scope.launch { push(id) }
    }

    internal suspend fun push(id: String) {
        val draft = drafts[id] ?: return
        draft.saving.withLock {
            while (drafts[id] === draft && !draft.isConflict) {
                val body = nextBody(draft) ?: break
                draft.save = SaveState.SAVING
                publish()
                val answer = call(
                    "PUT",
                    id,
                    buildJsonObject {
                        put("key_id", body.keyId)
                        put("base_version", body.version - 1)
                        put("nonce", body.nonce)
                        put("ciphertext", body.ciphertext)
                    },
                    proof ?: draft.proof,
                )
                if (drafts[id] !== draft) {
                    return
                }
                if (!settleSave(draft, body, answer)) {
                    break
                }
            }
            if (drafts[id] === draft && openId != id && !draft.isDirty && !draft.isConflict && draft.sent == null && draft.held == null) {
                drafts.remove(id)
            }
            publish()
        }
    }

    private fun nextBody(draft: Draft): SealedNote? {
        draft.sent?.let { return it }
        val key = dataKey
        val userId = personId ?: return null
        if (key == null) {
            val held = draft.held?.takeIf { it.version == draft.base + 1 } ?: return null
            draft.held = null
            draft.sent = held
            return held
        }
        val note = draft.note
        if (!draft.isDirty || note == null) {
            return null
        }
        draft.waiting?.cancel()
        draft.isDirty = false
        return NoteCrypto.sealNote(key, note, draft.keyId, draft.id, userId, draft.base + 1).also { draft.sent = it }
    }

    private suspend fun settleSave(draft: Draft, body: SealedNote, answer: NotesAnswer?): Boolean {
        val status = answer?.status
        val current = answer?.takeIf { status == 200 || status == 409 }?.let { noteOf(it.body) }
        if (current != null && (status == 200 || current.nonce == body.nonce)) {
            draft.sent = null
            draft.base = current.version
            draft.save = SaveState.SAVED
            stored[draft.id] = current
            dataKey?.let { key -> personId?.let { opened[draft.id] = open(key, current, it) } }
            return true
        }
        if (status == 409) {
            val keyId = (objectOf(answer.body)?.get("key_id") as? JsonPrimitive)?.contentOrNull
            if (keyId != draft.keyId) {
                load()
                return false
            }
            draft.held = draft.held ?: body.takeIf { dataKey == null }
            draft.sent = null
            draft.isDirty = dataKey != null
            draft.isConflict = true
            draft.newer = current
            draft.save = SaveState.NONE
            return false
        }
        if (status == 403) {
            load()
            if (drafts[draft.id] !== draft) {
                return false
            }
        }
        if (status == 403 || status == 422) {
            draft.save = if (status == 403) SaveState.REFUSED else SaveState.FAILED
            draft.sent = null
            draft.isDirty = dataKey != null
            if (dataKey == null) draft.held = draft.held ?: body
            draft.refusal = if (status == 422) (objectOf(answer.body)?.get("message") as? JsonPrimitive)?.contentOrNull else null
            return false
        }
        draft.save = SaveState.FAILED
        if (status != 401) {
            draft.waiting?.cancel()
            draft.waiting = scope.launch {
                delay(RETRY_AFTER_MILLIS)
                scope.launch { push(draft.id) }
            }
        }
        return false
    }

    fun loadNewer() {
        val id = openId ?: return
        val draft = drafts.remove(id) ?: return
        val newer = draft.newer
        if (newer == null) {
            stored.remove(id)
            opened.remove(id)
            openId = null
        } else {
            stored[id] = newer
            val key = dataKey
            val userId = personId
            opened[id] = if (key != null && userId != null) open(key, newer, userId) else null
            openId = null
            openNote(id)
        }
        publish()
    }

    suspend fun delete(id: String): NotesResult {
        val draft = drafts[id]
        draft?.waiting?.cancel()
        val result = if (draft == null) remove(id, stored[id]?.version ?: 0) else draft.saving.withLock { remove(id, draft.base) }
        publish()
        return result
    }

    private suspend fun remove(id: String, version: Int): NotesResult {
        if (version > 0) {
            val answer = call("DELETE", id, buildJsonObject { put("base_version", version) }, proof) ?: return NotesResult.Offline
            if (answer.status == 403) {
                load()
                return settle(answer)
            }
            if (answer.status == 409) {
                val draft = drafts[id]
                if (draft == null) {
                    refresh()
                } else {
                    draft.isConflict = true
                    draft.newer = noteOf(answer.body)
                }
                return NotesResult.Changed
            }
            if (answer.status != 200) {
                return settle(answer)
            }
        }
        drafts.remove(id)
        stored.remove(id)
        opened.remove(id)
        if (openId == id) {
            openId = null
        }
        return NotesResult.Done
    }

    suspend fun onLive(data: String) {
        val event = objectOf(data) ?: return
        if ((event["key_changed"] as? JsonPrimitive)?.booleanOrNull == true) {
            if (!isWritingKey) load()
            return
        }
        val key = dataKey ?: return
        val id = (event["note_id"] as? JsonPrimitive)?.contentOrNull ?: return
        val version = (event["version"] as? JsonPrimitive)?.intOrNull
        val draft = drafts[id]
        if (version == null) {
            if (draft == null || (!draft.isDirty && draft.sent == null)) {
                drafts.remove(id)
                stored.remove(id)
                opened.remove(id)
                if (openId == id) openId = null
                publish()
            }
            return
        }
        if ((stored[id]?.version ?: 0) >= version || (draft?.sent?.version == version)) {
            return
        }
        val note = call("GET", id)?.takeIf { it.status == 200 }?.let { noteOf(it.body) } ?: return
        val userId = personId ?: return
        if (dataKey !== key || note.version <= (stored[id]?.version ?: 0)) {
            return
        }
        stored[id] = note
        opened[id] = open(key, note, userId)
        drafts[id]?.let {
            if (!it.isDirty && it.sent == null && !it.isConflict) {
                it.base = note.version
                it.note = opened[id]
            }
        }
        publish()
    }

    companion object {
        const val IDLE_MILLIS = 5 * 60_000L
        const val HAND_OFF_MILLIS = 60_000L
        const val SAVE_AFTER_MILLIS = 1_000L
        const val RETRY_AFTER_MILLIS = 5_000L
    }
}

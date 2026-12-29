package io.aiku.droid.data.notes

import io.aiku.droid.data.api.VerbaChatCategory
import io.aiku.droid.ui.verba.VerbaChatCategoryRules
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

data class NoteItem(val id: String, val note: JsonObject?, val updatedAt: String?, val isHidden: Boolean)

@Serializable
private data class NoteCategoryBody(val id: String, val name: String, val items: List<String> = emptyList())

@Serializable
private data class NoteCategoriesAnswer(val data: List<NoteCategoryBody>)

@Serializable
private data class NoteCategoriesSave(val categories: List<NoteCategoryBody>)

enum class SaveState { NONE, SAVING, SAVED, FAILED, REFUSED }

data class OpenNote(
    val id: String,
    val note: JsonObject,
    val isHidden: Boolean,
    val isStored: Boolean,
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
    val isTheOnlyPlace: Boolean = false,
    val isInHidden: Boolean = false,
    val isListFailed: Boolean = false,
    val toHide: String? = null,
    val moved: NotesResult? = null,
    val items: List<NoteItem>? = null,
    val hiddenItems: List<NoteItem>? = null,
    val categories: List<VerbaChatCategory>? = null,
    val open: OpenNote? = null,
    val generation: Int = 0,
) {
    val shownItems: List<NoteItem>? get() = if (isInHidden) hiddenItems else items
}

sealed interface NotesResult {
    data object Done : NotesResult
    data object Wrong : NotesResult
    data object Offline : NotesResult
    data object Changed : NotesResult
    data object Unreadable : NotesResult
    data object Unsupported : NotesResult
    data object Unsaved : NotesResult
    data object StillSaving : NotesResult
    data object NotMoved : NotesResult
    data object MovedElsewhere : NotesResult
    data class Refused(val message: String) : NotesResult
}

private class Place(val isHidden: Boolean) {
    val stored = LinkedHashMap<String, StoredNote>()
    val opened = HashMap<String, JsonObject?>()
    var isLoaded = false

    fun put(note: StoredNote, readable: JsonObject?) {
        stored[note.id] = note
        opened[note.id] = readable
    }

    fun remove(id: String) {
        stored.remove(id)
        opened.remove(id)
    }

    fun clear() {
        stored.clear()
        opened.clear()
        isLoaded = false
    }
}

private class Draft(val id: String, val isHidden: Boolean, val keyId: String, var base: Int) {
    var note: JsonObject? = null
    var isDirty = false
    var sent: StoredNote? = null
    var held: SealedNote? = null
    var isConflict = false
    var newer: StoredNote? = null
    var proof: String? = null
    var save = SaveState.NONE
    var refusal: String? = null
    var waiting: Job? = null
    val saving = Mutex()
    val isUnsaved get() = isDirty || isConflict || sent != null || held != null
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
    private var locks = 0
    private var proof: String? = null
    private var personId: Long? = null
    private val normal = Place(isHidden = false)
    private val hidden = Place(isHidden = true)
    private val moving = HashSet<String>()
    private var changes = 0
    private val drafts = LinkedHashMap<String, Draft>()
    private var openId: String? = null
    private var savedCategories = emptyList<VerbaChatCategory>()
    private var categoryOwner = Any()
    private var categorySaves = 0
    private var categoryAsks = 0
    private var hasNewerCategories = false
    private val categoryQueue = Mutex()
    private var lastUse = 0L
    private var idle: Job? = null
    private var isWritingKey = false
    var newKey: NewKey? = null
    var isNewKeyForReset = false
    private var isJustEntered = false
    private var handOff: Job? = null
    var isConfirmingDevice = false
        set(value) {
            field = value
            if (!value) handOff?.cancel()
        }

    fun belongTo(userId: Long?) {
        if (userId == personId) {
            return
        }
        personId = userId
        newKey = null
        forgetHidden()
        normal.clear()
        moving.clear()
        drafts.values.forEach { it.waiting?.cancel() }
        drafts.clear()
        openId = null
        categoryOwner = Any()
        savedCategories = emptyList()
        categorySaves = 0
        categoryAsks++
        hasNewerCategories = false
        mutableState.value = NotesState(generation = state.value.generation + 1)
    }

    private fun placeOf(isHidden: Boolean) = if (isHidden) hidden else normal

    private fun canRead(isHidden: Boolean) = !isHidden || dataKey != null

    private fun forgetHidden() {
        dataKey?.fill(0)
        dataKey = null
        proof = null
        hidden.clear()
        if (openId?.let(drafts::get)?.isHidden == true) {
            openId = null
        }
        drafts.values.filter { it.isHidden }.forEach { it.waiting?.cancel() }
        drafts.values.removeAll { it.isHidden }
        idle?.cancel()
    }

    fun open(isInHidden: Boolean) {
        scope.launch { goTo(isInHidden) }
    }

    suspend fun goTo(isInHidden: Boolean) {
        closeNote()
        if (!isInHidden) {
            isJustEntered = false
            newKey = null
            mutableState.update { it.copy(isInHidden = false, toHide = null, moved = null, generation = it.generation + 1) }
            return
        }
        isJustEntered = !state.value.isUnlocked
        mutableState.update { it.copy(isInHidden = true, moved = null) }
        load()
    }

    fun takeJustEntered(): Boolean = isJustEntered.also { isJustEntered = false }

    fun leave() {
        closeNote()
        isJustEntered = false
        newKey = null
        lock()
        mutableState.update { it.copy(isInHidden = false, toHide = null, moved = null) }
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
        locks++
        val key = dataKey
        val userId = personId
        if (key != null && userId != null) {
            drafts.values.filter { it.isHidden }.forEach { draft ->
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
        hidden.clear()
        if (openId?.let(drafts::get)?.isHidden == true) {
            openId = null
        }
        idle?.cancel()
        drafts.values.removeAll { it.isHidden && it.sent == null && it.held == null }
        mutableState.update { it.copy(isUnlocked = false, canOfferToKeep = false, generation = it.generation + if (newKey == null) 1 else 0) }
        publish()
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

    private fun noteOf(body: String, isHidden: Boolean): StoredNote? =
        (objectOf(body)?.get("data") as? JsonObject)?.let { noteOf(it, isHidden) }

    private fun noteOf(data: JsonObject, isHidden: Boolean): StoredNote? =
        runCatching { if (isHidden) json.decodeFromJsonElement<SealedNote>(data) else json.decodeFromJsonElement<PlainNote>(data) }.getOrNull()

    private suspend fun fetchKey(proof: String? = this.proof): NotesKeyInfo? = call("GET", "key", proof = proof)?.takeIf { it.status == 200 }?.let { read<NotesKeyInfo>(it.body) }

    suspend fun comeBack() {
        refreshNormal()
        if (state.value.isInHidden) {
            load()
        }
    }

    suspend fun refreshAll() {
        refreshNormal()
        refresh(hidden)
    }

    private suspend fun refreshNormal() {
        scope.launch { refreshCategories() }
        refresh(normal)
    }

    private suspend fun refreshCategories() {
        if (categorySaves > 0) {
            hasNewerCategories = true
            return
        }
        val ask = ++categoryAsks
        val categories = categoriesIn(call("GET", CATEGORIES)) ?: return
        if (ask == categoryAsks) {
            savedCategories = categories
            mutableState.update { it.copy(categories = categories) }
        }
    }

    private fun categoriesIn(answer: NotesAnswer?): List<VerbaChatCategory>? =
        answer?.takeIf { it.status == 200 }?.let { read<NoteCategoriesAnswer>(it.body) }?.data?.map { VerbaChatCategory(it.id, VerbaChatCategoryRules.NOTES, it.name, it.items) }

    fun saveCategories(next: List<VerbaChatCategory>, onRefused: (reason: String?) -> Unit) {
        if (state.value.categories == null) {
            return
        }
        val owner = categoryOwner
        val signIn = token()
        categoryAsks++
        categorySaves++
        mutableState.update { it.copy(categories = next) }
        scope.launch {
            val body = json.encodeToJsonElement(NoteCategoriesSave(next.map { NoteCategoryBody(it.id, it.name, it.items) })) as JsonObject
            val saved = categoryQueue.withLock {
                if (categoryOwner === owner && token() == signIn) categoriesIn(call("PUT", CATEGORIES, body)) else null
            }
            if (categoryOwner !== owner) {
                return@launch
            }
            if (saved != null) {
                savedCategories = saved
            } else {
                hasNewerCategories = true
                onRefused(null)
            }
            categorySaves--
            if (categorySaves == 0) {
                mutableState.update { it.copy(categories = savedCategories) }
                if (hasNewerCategories) {
                    hasNewerCategories = false
                    refreshCategories()
                }
            }
        }
    }

    suspend fun load() {
        mutableState.update { it.copy(isLoadFailed = false) }
        val info = fetchKey()
        if (info == null) {
            mutableState.update { it.copy(isLoadFailed = true) }
            return
        }
        take(info)
        if (state.value.isUnlocked) {
            refresh(hidden)
        }
    }

    private fun take(info: NotesKeyInfo) {
        personId = info.userId
        val known = vault.knownKeyId(info.userId)
        val shown = state.value.info
        val isChanged = known != null && known != info.keyId
        if ((shown?.keyId != null && shown.keyId != info.keyId) || (isChanged && dataKey != null)) {
            newKey = null
            forgetHidden()
            mutableState.update { it.copy(isUnlocked = false, generation = it.generation + 1) }
            publish()
        }
        mutableState.update {
            it.copy(
                info = info,
                isLoadFailed = false,
                isKeyChanged = isChanged,
                canUseDevice = info.keyId != null && vault.holds(info.userId, info.keyId),
                isTheOnlyPlace = isTheOnlyPlace(info.userId, info.keyId),
            )
        }
    }

    private fun isTheOnlyPlace(userId: Long, keyId: String?) = keyId != null && vault.holds(userId, keyId) && vault.isTheOnlyPlace(userId, keyId)

    private fun keyBehind(secret: NoteSecret, locked: LockedKey, userId: Long): ByteArray =
        if (secret == NoteSecret.OnThisPhone) dataKey?.copyOf() ?: throw WrongSecret() else NoteCrypto.openKey(locked, secret, userId)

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
            withContext(heavy) { keyBehind(secret, locked, info.userId) }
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
            mutableState.update { it.copy(canUseDevice = false, isTheOnlyPlace = false) }
        }
        return cipher
    }

    fun unlockWithDevice(confirmed: Cipher) {
        val info = state.value.info ?: return
        val keyId = info.keyId ?: return
        if (vault.holds(info.userId, keyId)) {
            val key = vault.open(info.userId, keyId, confirmed)
            if (key == null) {
                mutableState.update { it.copy(canUseDevice = false, isTheOnlyPlace = false) }
                return
            }
            start(key, info.userId, keyId)
        }
    }

    fun isConfirmedByDevice(confirmed: Cipher): Boolean {
        val info = state.value.info ?: return false
        val key = vault.open(info.userId, info.keyId ?: return false, confirmed) ?: return false
        return (dataKey?.contentEquals(key) == true).also { key.fill(0) }
    }

    fun isOpenedByDevice(confirmed: Cipher): Boolean {
        if (state.value.isUnlocked) {
            return isConfirmedByDevice(confirmed)
        }
        unlockWithDevice(confirmed)
        return state.value.isUnlocked
    }

    fun canSetUpWithDevice() = vault.canBeTheOnlyPlace()

    fun setUpCipher(new: NewKey): Cipher? = personId?.let { vault.keeping(it, new.locked.keyId) }

    suspend fun setUpWithDevice(new: NewKey, confirmed: Cipher?): NotesResult {
        val userId = personId ?: return NotesResult.Offline
        val keyId = new.locked.keyId
        if (confirmed == null || !vault.keep(userId, keyId, new.dataKey, confirmed, isTheOnlyPlace = true)) {
            vault.drop(userId, keyId)
            return if (confirmed == null) NotesResult.Done else NotesResult.Unsupported
        }
        return create(new)
    }

    private fun start(key: ByteArray, userId: Long, keyId: String) {
        isJustEntered = false
        dataKey = key
        proof = NoteCrypto.writeProof(key, keyId, userId)
        vault.remember(userId, keyId)
        drafts.values.filter { it.isHidden }.forEach { draft ->
            val sealed = draft.held ?: draft.sent as? SealedNote ?: return@forEach
            draft.note = runCatching { NoteCrypto.openNote(key, sealed, userId) }.getOrNull()
            if (draft.held != null) {
                draft.isDirty = draft.note != null
                draft.held = null
            }
        }
        touch()
        val canUseDevice = vault.holds(userId, keyId)
        mutableState.update {
            it.copy(isUnlocked = true, isKeyChanged = false, canUseDevice = canUseDevice, canOfferToKeep = !canUseDevice && vault.canKeep(), isTheOnlyPlace = isTheOnlyPlace(userId, keyId))
        }
        scope.launch {
            refresh(hidden)
            drafts.keys.toList().forEach { push(it) }
            val waiting = state.value.toHide
            if (waiting != null && dataKey === key) {
                mutableState.update { it.copy(toHide = null) }
                move(waiting, toHidden = true)
            }
        }
    }

    fun keepCipher(): Cipher? {
        val info = state.value.info ?: return null
        return vault.keeping(info.userId, info.keyId ?: return null)
    }

    fun keepOnDevice(confirmed: Cipher) {
        val info = state.value.info ?: return
        val keyId = info.keyId ?: return
        val key = dataKey ?: return
        val isKept = vault.keep(info.userId, keyId, key, confirmed, isTheOnlyPlace = false)
        mutableState.update { it.copy(canUseDevice = isKept, canOfferToKeep = false) }
    }

    fun declineToKeep() = mutableState.update { it.copy(canOfferToKeep = false) }

    fun backupWords(words: List<String>): String? {
        val info = state.value.info ?: return null
        return NoteCrypto.backupWords(dataKey ?: return null, info.key?.keyId ?: return null, info.userId, info.key.revision, words)
    }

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
        val locksBefore = locks
        val answer = keyAnswer(call("POST", "key", JsonObject(bodyOf(new))), new.locked.keyId) ?: return NotesResult.Offline
        if (answer.status == 200) {
            vault.forgetKnown(userId)
            mutableState.update { it.copy(info = null) }
        }
        val result = settle(answer)
        if (result == NotesResult.Changed) {
            load()
        }
        if (result == NotesResult.Done && generation == state.value.generation) {
            if (locks == locksBefore) start(new.dataKey.copyOf(), userId, new.locked.keyId) else load()
        }
        return result
    }

    private suspend fun keyAnswer(answer: NotesAnswer?, newKeyId: String): NotesAnswer? {
        if (answer != null && answer.status < 500 && answer.status != 409) {
            return answer
        }
        val present = call("GET", "key")?.takeIf { it.status == 200 }
        return if (present != null && read<NotesKeyInfo>(present.body)?.keyId == newKeyId) present else answer
    }

    private suspend fun isOpenedBy(passphrase: String, proof: String?): Boolean {
        val info = fetchKey(proof) ?: return false
        val locked = info.key ?: return false
        return runCatching { withContext(heavy) { NoteCrypto.openKey(locked, NoteSecret.Passphrase(passphrase), info.userId) }.fill(0) }.isSuccess.also { if (it) take(info) }
    }

    suspend fun changePassphrase(secret: NoteSecret, passphrase: String): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val proof = proof
        val locked = info.key ?: return NotesResult.Offline
        val lock = try {
            withContext(heavy) {
                val key = keyBehind(secret, locked, info.userId)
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
        val answer = call("PATCH", "key/passphrase", body, proof)
        if ((answer == null || answer.status >= 500 || answer.status == 409) && isOpenedBy(passphrase, proof)) {
            noteWordsAreSaved(info.userId, locked.keyId)
            return NotesResult.Done
        }
        return settle(answer ?: return NotesResult.Offline).also {
            if (it == NotesResult.Done) noteWordsAreSaved(info.userId, locked.keyId)
            if (it == NotesResult.Changed) load()
        }
    }

    private fun noteWordsAreSaved(userId: Long, keyId: String) {
        vault.isAlsoElsewhere(userId, keyId)
        mutableState.update { it.copy(isTheOnlyPlace = false) }
    }

    suspend fun checkReset(secret: NoteSecret): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val locked = info.key ?: return NotesResult.Offline
        val key = try {
            withContext(heavy) { keyBehind(secret, locked, info.userId) }
        } catch (exception: WrongSecret) {
            return NotesResult.Wrong
        } catch (exception: UnsupportedKey) {
            return NotesResult.Unsupported
        }
        if (hasUnsaved()) {
            key.fill(0)
            return NotesResult.Unsaved
        }
        val notes = fetchList(hidden)?.filterIsInstance<SealedNote>() ?: return NotesResult.Offline
        val isReadable = withContext(heavy) { notes.all { it.keyId == locked.keyId && runCatching { NoteCrypto.openNote(key, it, info.userId) }.isSuccess } }
        key.fill(0)
        return if (isReadable) NotesResult.Done else NotesResult.Unreadable
    }

    private suspend fun hasUnsaved(): Boolean {
        drafts.values.filter { it.isHidden }.forEach { push(it.id) }
        return drafts.values.any { it.isHidden && it.isUnsaved }
    }

    private suspend fun resetNow(secret: NoteSecret, new: NewKey, signOutDevices: Boolean): NotesResult {
        val info = state.value.info ?: return NotesResult.Offline
        val locked = info.key ?: return NotesResult.Offline
        val locksBefore = locks
        val generation = state.value.generation
        if (hasUnsaved()) {
            return NotesResult.Unsaved
        }
        val oldKey = try {
            withContext(heavy) { keyBehind(secret, locked, info.userId) }
        } catch (exception: Exception) {
            return NotesResult.Wrong
        }
        val notes = fetchList(hidden)?.filterIsInstance<SealedNote>() ?: return NotesResult.Offline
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
        val answer = keyAnswer(call("POST", "key/reset", body), new.locked.keyId) ?: return NotesResult.Offline
        if (answer.status == 409) {
            load()
            return NotesResult.Changed
        }
        if (answer.status == 200) {
            vault.drop(info.userId, locked.keyId)
            vault.forgetKnown(info.userId)
            forgetHidden()
            mutableState.update { it.copy(info = null, isUnlocked = false) }
            publish()
        }
        val result = settle(answer)
        if (result == NotesResult.Done && generation == state.value.generation) {
            if (locks == locksBefore) start(new.dataKey.copyOf(), info.userId, new.locked.keyId) else load()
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
            info.keyId?.let { vault.drop(info.userId, it) }
            vault.forgetKnown(info.userId)
            forgetHidden()
            mutableState.update { it.copy(info = null, isUnlocked = false, isKeyChanged = false, canUseDevice = false, canOfferToKeep = false, generation = it.generation + 1) }
            publish()
        }
        return settle(answer).also { if (it == NotesResult.Changed) load() }
    }

    private fun pathOf(isHidden: Boolean, id: String = "") = listOfNotNull("plain".takeIf { !isHidden }, id.ifEmpty { null }).joinToString("/")

    private suspend fun fetchList(place: Place): List<StoredNote>? {
        val answer = call("GET", pathOf(place.isHidden))?.takeIf { it.status == 200 } ?: return null
        val data = objectOf(answer.body)?.get("data") as? JsonArray ?: return null
        val notes = data.map { (it as? JsonObject)?.let { note -> noteOf(note, place.isHidden) } }
        return notes.filterNotNull().takeIf { it.size == notes.size }
    }

    private suspend fun refresh(place: Place) {
        val key = dataKey
        val person = personId
        if (place.isHidden && key == null) {
            return
        }
        fun isOver() = personId != person || (place.isHidden && dataKey !== key)
        while (true) {
            val before = changes
            val notes = fetchList(place)
            if (isOver()) {
                return
            }
            if (notes == null) {
                mutableState.update { if (place.isHidden) it.copy(isLoadFailed = !place.isLoaded) else it.copy(isListFailed = !place.isLoaded) }
                return
            }
            val readable = withContext(heavy) { notes.associate { it.id to open(it, key, person) } }
            if (isOver()) {
                return
            }
            if (changes != before) {
                continue
            }
            place.clear()
            notes.forEach { place.put(it, readable[it.id]) }
            place.isLoaded = true
            break
        }
        drafts.values.removeAll { it.isHidden == place.isHidden && it.id != openId && !it.isUnsaved }
        val draft = openId?.let(drafts::get)?.takeIf { it.isHidden == place.isHidden }
        if (draft != null && !draft.isUnsaved && draft.base > 0) {
            val current = place.stored[draft.id]
            if (current == null) {
                drafts.remove(draft.id)
                openId = null
            } else if (current.version > draft.base) {
                draft.base = current.version
                draft.note = place.opened[draft.id]
            }
        }
        mutableState.update { if (place.isHidden) it.copy(isLoadFailed = false) else it.copy(isListFailed = false) }
        publish()
    }

    private fun open(note: StoredNote, key: ByteArray? = dataKey, userId: Long? = personId): JsonObject? = when (note) {
        is PlainNote -> objectOf(note.content)
        is SealedNote -> if (key == null || userId == null || note.keyId != state.value.info?.keyId) {
            null
        } else {
            runCatching { NoteCrypto.openNote(key, note, userId) }.getOrNull()
        }
    }

    private fun itemsOf(place: Place): List<NoteItem>? {
        if (!place.isLoaded) {
            return null
        }
        val unsaved = drafts.values.filter { it.isHidden == place.isHidden && place.stored[it.id] == null && it.note != null && it.isUnsaved }
        return unsaved.map { NoteItem(it.id, it.note, null, place.isHidden) } +
            place.stored.values.sortedByDescending { it.updatedAt.orEmpty() }.map { stored ->
                val typed = drafts[stored.id]?.takeIf { it.isHidden == place.isHidden }?.note
                NoteItem(stored.id, typed ?: place.opened[stored.id], stored.updatedAt, place.isHidden)
            }
    }

    private fun publish() {
        val draft = openId?.let(drafts::get)
        val open = draft?.note?.let { OpenNote(draft.id, it, draft.isHidden, draft.base > 0, draft.save, draft.isConflict, draft.refusal) }
        mutableState.update { it.copy(items = itemsOf(normal), hiddenItems = if (dataKey == null) null else itemsOf(hidden), open = open) }
    }

    fun newNote(text: String) {
        val isHidden = state.value.isInHidden
        val keyId = if (isHidden) state.value.info?.keyId ?: return else ""
        val draft = Draft(NoteCrypto.newNoteId(), isHidden, keyId, 0)
        draft.note = io.aiku.droid.data.notes.newNote(text)
        drafts[draft.id] = draft
        openId = draft.id
        publish()
    }

    fun openNote(id: String) {
        val place = placeOf(state.value.isInHidden)
        if (id in moving) {
            return
        }
        if (drafts[id]?.let { it.isHidden != place.isHidden && it.isUnsaved } == true) {
            return
        }
        val draft = drafts[id]?.takeIf { it.isHidden == place.isHidden } ?: run {
            val stored = place.stored[id] ?: return
            val readable = place.opened[id] ?: return
            Draft(id, place.isHidden, (stored as? SealedNote)?.keyId.orEmpty(), stored.version).also {
                it.note = readable
                drafts[id] = it
            }
        }
        openId = draft.id
        mutableState.update { it.copy(moved = null) }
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
            if (!it.isUnsaved) {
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
                val answer = call("PUT", pathOf(draft.isHidden, id), saveOf(body, body.version - 1), if (draft.isHidden) proof ?: draft.proof else null)
                if (drafts[id] !== draft) {
                    return
                }
                if (!settleSave(draft, body, answer)) {
                    break
                }
            }
            if (drafts[id] === draft && openId != id && !draft.isUnsaved) {
                drafts.remove(id)
            }
            publish()
        }
    }

    private fun saveOf(body: StoredNote, base: Int, more: Pair<String, Int>? = null) = buildJsonObject {
        put("base_version", base)
        when (body) {
            is PlainNote -> put("content", body.content)
            is SealedNote -> {
                put("key_id", body.keyId)
                put("nonce", body.nonce)
                put("ciphertext", body.ciphertext)
            }
        }
        more?.let { (name, version) -> put(name, version) }
    }

    private fun nextBody(draft: Draft): StoredNote? {
        draft.sent?.let { return it }
        if (!draft.isHidden) {
            val note = draft.note?.takeIf { draft.isDirty } ?: return null
            draft.waiting?.cancel()
            draft.isDirty = false
            return PlainNote(draft.id, draft.base + 1, note.toString()).also { draft.sent = it }
        }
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

    private suspend fun settleSave(draft: Draft, body: StoredNote, answer: NotesAnswer?): Boolean {
        val status = answer?.status
        val current = answer?.takeIf { status == 200 || status == 409 }?.let { noteOf(it.body, draft.isHidden) }
        if (current != null && (status == 200 || isSame(current, body))) {
            draft.sent = null
            draft.base = current.version
            draft.save = SaveState.SAVED
            changes++
            if (canRead(draft.isHidden)) {
                placeOf(draft.isHidden).put(current, open(current))
            }
            return true
        }
        if (status == 409) {
            val keyId = (objectOf(answer.body)?.get("key_id") as? JsonPrimitive)?.contentOrNull
            if (draft.isHidden && keyId != draft.keyId) {
                load()
                return false
            }
            draft.held = draft.held ?: (body as? SealedNote)?.takeIf { dataKey == null }
            draft.sent = null
            draft.isDirty = canRead(draft.isHidden)
            draft.isConflict = true
            draft.newer = current
            draft.save = SaveState.NONE
            return false
        }
        if (status == 403 && draft.isHidden) {
            load()
            if (drafts[draft.id] !== draft) {
                return false
            }
        }
        if (status == 403 || status == 422) {
            draft.save = if (status == 403) SaveState.REFUSED else SaveState.FAILED
            draft.sent = null
            draft.isDirty = canRead(draft.isHidden)
            if (!draft.isDirty) draft.held = draft.held ?: body as? SealedNote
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

    private fun isSame(stored: StoredNote, sent: StoredNote) = when (stored) {
        is PlainNote -> stored.content == (sent as? PlainNote)?.content
        is SealedNote -> stored.nonce == (sent as? SealedNote)?.nonce
    }

    fun loadNewer() {
        val id = openId ?: return
        val draft = drafts.remove(id) ?: return
        val newer = draft.newer
        val place = placeOf(draft.isHidden)
        changes++
        if (newer == null) {
            place.remove(id)
            openId = null
        } else {
            place.put(newer, open(newer))
            openId = null
            openNote(id)
        }
        publish()
    }

    suspend fun delete(id: String): NotesResult {
        val place = placeOf(state.value.isInHidden)
        push(id)
        val draft = drafts[id]?.takeIf { it.isHidden == place.isHidden }
        if (draft != null && draft.base == 0 && draft.sent != null) {
            return NotesResult.StillSaving
        }
        draft?.waiting?.cancel()
        val result = if (draft == null) remove(place, id, place.stored[id]?.version ?: 0) else draft.saving.withLock { remove(place, id, draft.base) }
        if (draft != null && drafts[id] === draft && draft.sent != null && !draft.isConflict) {
            draft.waiting = scope.launch {
                delay(RETRY_AFTER_MILLIS)
                scope.launch { push(id) }
            }
        }
        publish()
        return result
    }

    private suspend fun remove(place: Place, id: String, version: Int): NotesResult {
        if (version > 0) {
            val answer = call("DELETE", pathOf(place.isHidden, id), buildJsonObject { put("base_version", version) }, proof.takeIf { place.isHidden }) ?: return NotesResult.Offline
            if (answer.status == 403 && place.isHidden) {
                load()
                return settle(answer)
            }
            if (answer.status == 409) {
                val draft = drafts[id]?.takeIf { it.isHidden == place.isHidden }
                if (draft == null) {
                    refresh(place)
                } else {
                    draft.isConflict = true
                    draft.newer = noteOf(answer.body, place.isHidden)
                }
                return NotesResult.Changed
            }
            if (answer.status != 200) {
                return settle(answer)
            }
        }
        changes++
        drafts.remove(id)
        place.remove(id)
        if (openId == id) {
            openId = null
        }
        return NotesResult.Done
    }

    fun askMove(id: String, toHidden: Boolean) {
        scope.launch { if (toHidden) hide(id) else unhide(id) }
    }

    suspend fun hide(id: String) {
        if (dataKey != null) {
            move(id, toHidden = true)
            return
        }
        mutableState.update { it.copy(toHide = id) }
        goTo(isInHidden = true)
    }

    suspend fun unhide(id: String) = move(id, toHidden = false)

    private suspend fun move(id: String, toHidden: Boolean) {
        if (!moving.add(id)) {
            return
        }
        val result = try {
            moveNow(id, toHidden)
        } finally {
            moving.remove(id)
        }
        mutableState.update { it.copy(moved = result.takeIf { answer -> answer != NotesResult.Done }) }
        publish()
    }

    private suspend fun moveNow(id: String, toHidden: Boolean): NotesResult {
        val from = placeOf(!toHidden)
        val to = placeOf(toHidden)
        push(id)
        val draft = drafts[id]?.takeIf { it.isHidden == from.isHidden }
        if (draft?.isUnsaved == true) {
            return NotesResult.StillSaving
        }
        val key = dataKey ?: return NotesResult.NotMoved
        val userId = personId ?: return NotesResult.NotMoved
        val keyId = state.value.info?.keyId ?: return NotesResult.NotMoved
        val note = draft?.note ?: from.opened[id] ?: return NotesResult.NotMoved
        val old = draft?.base ?: from.stored[id]?.version ?: return NotesResult.NotMoved
        drafts.remove(id)
        if (openId == id) {
            openId = null
        }
        publish()
        val body = if (toHidden) NoteCrypto.sealNote(key, note, keyId, id, userId, old + 1) else PlainNote(id, old + 1, note.toString())
        val answer = call("PUT", pathOf(toHidden, id), saveOf(body, 0, (if (toHidden) "plain_base_version" else "hidden_base_version") to old), proof)
        val saved = answer?.takeIf { it.status == 200 }?.let { noteOf(it.body, toHidden) }
        if (personId != userId) {
            return NotesResult.Done
        }
        if (saved == null) {
            refreshAll()
            return when {
                to.stored[id] != null || (!canRead(toHidden) && from.stored[id] == null) -> NotesResult.Done
                answer?.status == 409 -> NotesResult.MovedElsewhere
                answer?.status == 422 -> settle(answer)
                else -> NotesResult.NotMoved
            }
        }
        changes++
        from.remove(id)
        if (canRead(toHidden) && (to.stored[id]?.version ?: 0) < saved.version) {
            to.put(saved, open(saved))
        }
        return NotesResult.Done
    }

    suspend fun onLive(data: String) {
        val event = objectOf(data) ?: return
        if ((event["key_changed"] as? JsonPrimitive)?.booleanOrNull == true) {
            if (!isWritingKey && state.value.info != null) load()
            return
        }
        if ((event["categories"] as? JsonPrimitive)?.booleanOrNull == true) {
            refreshCategories()
            return
        }
        val isHidden = (event["plain"] as? JsonPrimitive)?.booleanOrNull != true
        val key = dataKey
        val person = personId
        if (isHidden && key == null) {
            return
        }
        val place = placeOf(isHidden)
        val id = (event["note_id"] as? JsonPrimitive)?.contentOrNull ?: return
        val version = (event["version"] as? JsonPrimitive)?.intOrNull
        val draft = drafts[id]?.takeIf { it.isHidden == isHidden }
        if (version == null) {
            if (draft?.isUnsaved != true) {
                changes++
                if (draft != null) {
                    drafts.remove(id)
                    if (openId == id) openId = null
                }
                place.remove(id)
                publish()
            }
            return
        }
        if ((place.stored[id]?.version ?: 0) >= version || (draft?.sent?.version == version)) {
            return
        }
        val note = call("GET", pathOf(isHidden, id))?.takeIf { it.status == 200 }?.let { noteOf(it.body, isHidden) } ?: return
        if (personId != person || (isHidden && dataKey !== key) || note.version <= (place.stored[id]?.version ?: 0)) {
            return
        }
        changes++
        place.put(note, open(note))
        drafts[id]?.takeIf { it.isHidden == isHidden && !it.isUnsaved }?.let {
            it.base = note.version
            it.note = place.opened[id]
        }
        publish()
    }

    companion object {
        private const val CATEGORIES = "categories"
        const val IDLE_MILLIS = 5 * 60_000L
        const val HAND_OFF_MILLIS = 60_000L
        const val SAVE_AFTER_MILLIS = 1_000L
        const val RETRY_AFTER_MILLIS = 5_000L
    }
}

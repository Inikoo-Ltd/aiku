<script setup lang="ts">
import { invoke } from "@tauri-apps/api/core"
import { getCurrentWebview } from "@tauri-apps/api/webview"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { computed, nextTick, onMounted, ref, watch } from "vue"
import { ApiError, apiRequest, useAcceptLanguage, useBearerToken, whenSessionEnds } from "./api/http"
import type { SignedInUser } from "./api/types"
import FloatingLayer from "./components/FloatingLayer.vue"
import Icon from "./components/Icon.vue"
import PromptDialog from "./components/PromptDialog.vue"
import { faArrowDown, faArrowLeft, faArrowUp, faCheck, faChevronRight, faCopy, faEllipsisH, faFolder, faFolderPlus, faLock, faPencil, faTrashAlt } from "./icons"
import { locale, localeTag, t } from "./i18n"
import { canAddCategory, categories, categoryOf, createCategory, deleteCategory, groupedByCategory, isClosed, moveCategory, moveNoteToCategory, refreshCategories, renameCategory, toggleClosed, withinLimit, type NoteCategory } from "./notes/categories"
import { copyPrivately } from "./notes/copy"
import NoteEditor from "./notes/NoteEditor.vue"
import { cleanPassphrase } from "./notes/cleanPassphrase"
import { sevenWords } from "./notes/passphrase"
import { changed, deleteNote, dropReadable, enter, flush, flushAll, flushSoon, forgetEverything, forgetHiddenSavers, hasUnsaved, hasUnsavedHidden, isUnlocked, loadNewer, lock as lockStore, move, newNote, noteChanged, refreshAll, refreshList, select, selectedItem, state as notes, whenStoreNeeds, type Item, type SealedNote } from "./notes/store"
import { readSecret } from "./session/keychain"
import { readEncrypted } from "./session/localVault"

interface LockedKey {
    key_id: string
    revision: number
    format: number
    [other: string]: unknown
}

interface KeyState {
    user_id: number
    exists: boolean
    key_id: string | null
    is_open: boolean
    key: LockedKey | null
}

interface Made {
    locked: { key_id: string, [other: string]: unknown }
    recovery_key: string
    notes?: unknown[]
}

type Screen = "loading" | "problem" | "intro" | "missing" | "password" | "unlock" | "choose" | "confirm" | "recovery" | "offer" | "open" | "startover" | "update"
type Purpose = "setup" | "unlock" | "change" | "reset"

const KEY_PREFERENCE = "notes.key_id"
const USE_REPORTED_EVERY_MS = 15_000

const view = getCurrentWebview()

const place = ref<"loading" | "problem" | "open" | "signedOut">("loading")
const screen = ref<Screen>("loading")
const purpose = ref<Purpose>("unlock")
const state = ref<KeyState | null>(null)
const isBusy = ref(false)
const problem = ref("")
const isKeyDifferent = ref(false)

const password = ref("")
const current = ref("")
const usesRecovery = ref(false)
const words = ref("")
const again = ref("")
const made = ref<Made | null>(null)
const isKeptSafe = ref(false)
const signsOutDevices = ref(false)
const typedDelete = ref("")
const isCopied = ref(false)

const search = ref("")
const isMenuOpen = ref(false)
const asked = ref<"delete" | "move" | null>(null)
const notice = ref("")

let user: SignedInUser | null = null
let secret: { passphrase: string } | { recoveryKey: string } | null = null
let resetting: { oldKeyId: string, oldRevision: number } | null = null
let afterPassword: () => unknown = () => undefined

function clearSecrets() {
    password.value = current.value = words.value = again.value = typedDelete.value = ""
    made.value = null
    secret = null
    resetting = null
    isKeptSafe.value = signsOutDevices.value = usesRecovery.value = false
}

function show(next: Screen) {
    problem.value = ""
    screen.value = next
}

async function preference() {
    await invoke("store_open", { userId: user!.id })
    return invoke<string | null>("store_get_preference", { userId: user!.id, key: KEY_PREFERENCE })
}

const rememberKey = (keyId: string) => invoke("store_set_preference", { userId: user!.id, key: KEY_PREFERENCE, value: keyId }).catch(() => undefined)

function explain(error: unknown) {
    if (error === "wrong") {
        return t("That is not right. Check it and try again.")
    }
    if (error === "update") {
        return t("Update this app to open your notes.")
    }
    if (error === "unopenable") {
        return t("One note cannot be opened, so the key cannot be reset.")
    }
    if (error instanceof ApiError && error.status === 409) {
        return t("Your notes changed on another device. Try again.")
    }
    if (error instanceof ApiError && error.status === 422) {
        return error.message
    }
    return t("That did not work. Try again.")
}

async function run(work: () => Promise<unknown>) {
    if (isBusy.value) {
        return
    }
    isBusy.value = true
    problem.value = ""
    try {
        await work()
    } catch (error) {
        if (error instanceof ApiError && error.status === 423) {
            askPassword(() => show("unlock"))
        } else if (error === "locked") {
            locked()
        } else {
            problem.value = explain(error)
        }
    } finally {
        isBusy.value = false
    }
}

async function load() {
    place.value = "loading"
    try {
        void refreshCategories().catch(() => undefined)
        await refreshList(false)
        place.value = "open"
    } catch {
        place.value = "problem"
    }
}

async function goTo(isInHidden: boolean) {
    select(null)
    search.value = ""
    problem.value = notice.value = ""
    isMenuOpen.value = false
    asked.value = null
    noteMenu.value = categoryMenu.value = creatingFor.value = deletingCategory.value = null
    notes.isInHidden = isInHidden
    if (!isInHidden) {
        notes.toHide = null
        clearSecrets()
    } else if (isUnlocked()) {
        show("open")
    } else {
        await start()
    }
}

async function loadKey() {
    state.value = await apiRequest<KeyState>("GET", "verba/notes/key")
    return state.value
}

async function start() {
    clearSecrets()
    show("loading")
    try {
        const key = await loadKey()
        const known = await preference().catch(() => null)
        isKeyDifferent.value = !!known && !!key.key_id && known !== key.key_id
        if (!key.exists) {
            forgetHiddenSavers()
            show(known ? "missing" : "intro")
        } else if (key.key && key.key.format !== 1) {
            show("update")
        } else {
            purpose.value = "unlock"
            if (key.is_open) {
                show("unlock")
            } else {
                askPassword(() => show("unlock"))
            }
        }
    } catch {
        show("problem")
    }
}

function askPassword(after: () => unknown) {
    afterPassword = after
    password.value = ""
    show("password")
}

async function requireOpen(after: () => unknown) {
    if ((await loadKey()).is_open) {
        await after()
    } else {
        askPassword(after)
    }
}

const submitPassword = () =>
    run(async () => {
        state.value = await apiRequest<KeyState>("POST", "verba/notes/key/open", { password: password.value })
        password.value = ""
        await afterPassword()
    })

function chooseFor(next: Purpose) {
    purpose.value = next
    words.value = sevenWords()
    again.value = ""
    show("choose")
}

const setUp = () => run(() => requireOpen(() => chooseFor("setup")))

const didItMyself = () =>
    run(async () => {
        await rememberKey("")
        isKeyDifferent.value = false
        show("intro")
        await requireOpen(() => chooseFor("setup"))
    })

const chosen = () => cleanPassphrase(words.value)

function goToConfirm() {
    again.value = ""
    show("confirm")
}

async function openNotesScreen(keyId: string) {
    clearSecrets()
    state.value = { ...state.value!, exists: true, key_id: keyId }
    await rememberKey(keyId)
    isKeyDifferent.value = false
    try {
        await enter(keyId)
    } catch (error) {
        await lockStore()
        locked()
        throw error
    }
    if (isUnlocked()) {
        show("open")
    }
}

/** The change reached aiku and only the answer got lost: the new passphrase already opens the key. */
async function opensWith(passphrase: string) {
    try {
        const { key, user_id: userId } = await loadKey()
        await invoke("notes_unlock", { key, userId, passphrase })
        return true
    } catch {
        return false
    }
}

const submitConfirm = () =>
    run(async () => {
        if (cleanPassphrase(again.value) !== chosen()) {
            problem.value = t("The two do not match.")
            return
        }
        const userId = state.value!.user_id
        const newPassphrase = chosen()
        if (purpose.value === "setup") {
            made.value = await invoke<Made>("notes_make_key", { passphrase: newPassphrase, userId })
            show("recovery")
        } else if (purpose.value === "change") {
            await requireOpen(async () => {
                const key = state.value!.key!
                const lock = await invoke<object>("notes_change_passphrase", { key, userId, ...secret, newPassphrase })
                try {
                    await apiRequest("PATCH", "verba/notes/key/passphrase", { key_id: key.key_id, revision: key.revision, ...lock })
                } catch (error) {
                    if (!(await opensWith(newPassphrase))) {
                        throw error
                    }
                }
                await openNotesScreen(key.key_id)
            })
        } else {
            await requireOpen(async () => {
                const key = state.value!.key!
                await flushAll()
                if (hasUnsavedHidden()) {
                    problem.value = t("Some notes are not saved yet. Let them save, or copy what you typed, then try again.")
                    return
                }
                const { data } = await apiRequest<{ data: SealedNote[] }>("GET", "verba/notes")
                made.value = await invoke<Made>("notes_reset", { key, userId, ...secret, newPassphrase, notes: data })
                resetting = { oldKeyId: key.key_id, oldRevision: key.revision }
                show("recovery")
            })
        }
    })

const finishRecovery = () =>
    run(async () => {
        const { locked: key, notes } = made.value!
        const send = async () => {
            try {
                if (resetting) {
                    await apiRequest("POST", "verba/notes/key/reset", { ...key, old_key_id: resetting.oldKeyId, old_revision: resetting.oldRevision, notes, sign_out_devices: signsOutDevices.value })
                } else {
                    await apiRequest("POST", "verba/notes/key", key)
                }
            } catch (error) {
                if (error instanceof ApiError && error.status === 423) {
                    throw error
                }
                if ((await loadKey().catch(() => null))?.key_id !== key.key_id) {
                    if (error instanceof ApiError && error.status === 409) {
                        await start()
                        problem.value = explain(error)
                        return
                    }
                    throw error
                }
            }
            if (await invoke<boolean>("notes_accept", { keyId: key.key_id })) {
                forgetHiddenSavers()
                await openNotesScreen(key.key_id)
            } else {
                await rememberKey(key.key_id)
                await start()
            }
        }
        try {
            await send()
        } catch (error) {
            if (error instanceof ApiError && error.status === 423) {
                askPassword(async () => {
                    show("recovery")
                    await send()
                })
                return
            }
            throw error
        }
    })

const submitUnlock = () =>
    run(() =>
        requireOpen(async () => {
            const given = usesRecovery.value ? { recoveryKey: current.value } : { passphrase: cleanPassphrase(current.value) }
            const key = state.value!.key
            if (!key) {
                await start()
                return
            }
            try {
                await invoke("notes_unlock", { key, userId: state.value!.user_id, ...given })
            } catch (error) {
                show("unlock")
                throw error
            }
            current.value = ""
            if (purpose.value === "unlock") {
                await rememberKey(key.key_id)
                isKeyDifferent.value = false
                if ("recoveryKey" in given) {
                    secret = given
                    show("offer")
                } else {
                    await openNotesScreen(key.key_id)
                }
            } else {
                secret = given
                chooseFor(purpose.value)
            }
        }),
    )

async function cancel() {
    if (isUnlocked()) {
        clearSecrets()
        show("open")
    } else {
        await start()
    }
}

const skipNewPassphrase = () => run(() => openNotesScreen(state.value!.key_id!))

function askSecretFor(next: Purpose) {
    isMenuOpen.value = false
    if (next === "reset" && notes.items.some((item) => item.isHidden && !item.note)) {
        notice.value = t("One note cannot be opened, so the key cannot be reset.")
        return
    }
    clearSecrets()
    purpose.value = next
    show("unlock")
}

async function lock() {
    isMenuOpen.value = false
    const locking = lockStore()
    locked()
    await locking
}

function locked() {
    dropReadable()
    clearSecrets()
    isMenuOpen.value = false
    notice.value = ""
    if (notes.isInHidden) {
        search.value = ""
        asked.value = null
    }
    if (["open", "choose", "confirm", "recovery", "offer", "unlock"].includes(screen.value)) {
        purpose.value = "unlock"
        show(state.value?.exists ? "unlock" : "intro")
    }
}

function askStartOver() {
    isMenuOpen.value = false
    typedDelete.value = ""
    show("startover")
}

const startOver = () =>
    run(() =>
        requireOpen(async () => {
            if (typedDelete.value !== "DELETE") {
                show("startover")
                return
            }
            if (state.value!.key_id) {
                await apiRequest("DELETE", "verba/notes/key", { key_id: state.value!.key_id, delete_all_notes: true })
            }
            await lockStore()
            forgetHiddenSavers()
            await rememberKey("")
            await start()
        }),
    )

async function copyRecovery() {
    await copyPrivately(made.value!.recovery_key)
    isCopied.value = true
    setTimeout(() => (isCopied.value = false), 2000)
}

const withoutBox = (line: string) => line.replace(/^- \[( |x)\] /, "").trim()

function summaryOf({ note, isHidden }: Item) {
    if (!note) {
        return { title: t("This note cannot be opened"), preview: "" }
    }
    const lines = isHidden ? [] : note.text.split("\n").map(withoutBox).filter(Boolean)
    const title = note.title.trim() || lines.shift() || t("New note")
    return { title, preview: lines[0] ?? "" }
}

const here = computed(() => notes.items.filter((item) => item.isHidden === notes.isInHidden))

const listed = computed(() => {
    const wanted = search.value.trim().toLocaleLowerCase()
    return here.value
        .filter((item) => !wanted || (!!item.note && `${item.note.title}\n${item.note.text}`.toLocaleLowerCase().includes(wanted)))
        .sort((a, b) => Date.parse(b.updatedAt) - Date.parse(a.updatedAt))
})

const hasCategories = computed(() => !notes.isInHidden && categories.isLoaded)
const isSearching = computed(() => !!search.value.trim())
const groups = computed(() => groupedByCategory(listed.value, hasCategories.value, isSearching.value))
const isFolded = (id: string) => !isSearching.value && groups.value.some((group) => group.category) && isClosed(id)
const canMove = (item: Item) => hasCategories.value && !item.isHidden && item.version > 0

const noteMenu = ref<{ id: string, point: { x: number, y: number } } | null>(null)
const categoryMenu = ref<{ category: NoteCategory, anchor: HTMLElement } | null>(null)
const creatingFor = ref<{ noteId: string | null } | null>(null)
const deletingCategory = ref<NoteCategory | null>(null)
const renamingId = ref<string | null>(null)
const renameText = ref("")
watch(renameText, (typed) => (renameText.value = withinLimit(typed)))
const draggingId = ref<string | null>(null)
const dropId = ref<string | null>(null)
const vSelect = { mounted: (field: HTMLInputElement) => field.select() }

function openNoteMenu(item: Item, event: MouseEvent) {
    if (canMove(item)) {
        event.preventDefault()
        noteMenu.value = { id: item.id, point: { x: event.clientX, y: event.clientY } }
    }
}

function askNewCategory(noteId: string | null) {
    noteMenu.value = null
    creatingFor.value = { noteId }
}

function submitNewCategory(values: Record<string, string>) {
    createCategory(values.name ?? "", creatingFor.value?.noteId)
    creatingFor.value = null
}

function chooseCategory(categoryId: string | null) {
    const id = noteMenu.value?.id
    noteMenu.value = null
    if (id) {
        moveNoteToCategory(id, categoryId)
    }
}

function shiftCategory(step: 1 | -1) {
    const category = categoryMenu.value?.category
    categoryMenu.value = null
    if (category) {
        moveCategory(category.id, step)
    }
}

async function startRename() {
    const category = categoryMenu.value?.category
    categoryMenu.value = null
    await nextTick()
    renameText.value = category?.name ?? ""
    renamingId.value = category?.id ?? null
}

function finishRename(isSaving: boolean) {
    const id = renamingId.value
    renamingId.value = null
    if (isSaving && id) {
        renameCategory(id, renameText.value)
    }
}

function askDeleteCategory() {
    deletingCategory.value = categoryMenu.value?.category ?? null
    categoryMenu.value = null
}

function confirmDeleteCategory() {
    if (deletingCategory.value) {
        deleteCategory(deletingCategory.value.id)
    }
    deletingCategory.value = null
}

function startDrag(item: Item, event: DragEvent) {
    if (!event.dataTransfer) {
        return
    }
    draggingId.value = item.id
    event.dataTransfer.effectAllowed = "move"
    event.dataTransfer.setData("text/plain", "")
}

function endDrag() {
    draggingId.value = dropId.value = null
}

function dragOver(groupId: string, event: DragEvent) {
    if (draggingId.value && hasCategories.value) {
        event.preventDefault()
        dropId.value = groupId
    }
}

function dragLeave(event: DragEvent) {
    if (!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node | null)) {
        dropId.value = null
    }
}

function dropOn(categoryId: string | null) {
    const id = draggingId.value
    endDrag()
    if (id && hasCategories.value) {
        moveNoteToCategory(id, categoryId)
    }
}

const selected = computed(selectedItem)
const isListOpen = computed(() => place.value === "open" && (!notes.isInHidden || screen.value === "open"))

const dateOf = (iso: string) => {
    const date = new Date(iso)
    const isToday = date.toDateString() === new Date().toDateString()
    return new Intl.DateTimeFormat(localeTag(), isToday ? { hour: "2-digit", minute: "2-digit" } : { day: "numeric", month: "short", year: "numeric" }).format(date)
}

const stateLine = computed(() => {
    const id = selected.value?.id ?? ""
    return {
        "": "",
        saving: t("Saving…"),
        saved: t("Saved"),
        retrying: t("Not saved. Trying again."),
        failed: notes.conflicts[id] ? "" : `${t("Not saved.")} ${notes.saveError[id] ?? ""}`,
    }[notes.status[id] ?? ""]
})

function add(text: string) {
    search.value = ""
    newNote(text)
}

const takeNewer = () =>
    run(async () => {
        const { id, note } = selected.value!
        if (note) {
            await copyPrivately([note.title, note.text].filter(Boolean).join("\n"))
        }
        await loadNewer(id)
    })

const remove = (id: string) =>
    run(async () => {
        asked.value = null
        await deleteNote(id)
    })

const moveIt = (id: string) =>
    run(async () => {
        asked.value = null
        if (notes.isInHidden) {
            await move(id, false)
        } else if (isUnlocked()) {
            await move(id, true)
        } else {
            await flush(id)
            await goTo(true)
            notes.toHide = id
        }
    })

const confirmation = computed(() => {
    const id = selected.value?.id
    if (!id || !asked.value) {
        return null
    }
    if (asked.value === "delete") {
        return { text: t("Delete this note? It cannot be brought back."), action: t("Delete"), isDanger: true, go: () => remove(id) }
    }
    return notes.isInHidden
        ? { text: t("This note will open without your passphrase, and aiku will be able to read it."), action: t("Unhide"), isDanger: false, go: () => moveIt(id) }
        : { text: t("Until now aiku could read this note. If it holds a password, change that password after hiding the note."), action: t("Hide"), isDanger: false, go: () => moveIt(id) }
})

let useReportedAt = 0

async function checkStillUnlocked(used: boolean) {
    if (!(await invoke<boolean>("notes_is_unlocked", { used })) && isUnlocked()) {
        locked()
    }
}

function noteUse() {
    if (Date.now() - useReportedAt >= USE_REPORTED_EVERY_MS) {
        useReportedAt = Date.now()
        void checkStillUnlocked(true)
    }
}

async function refresh() {
    await checkStillUnlocked(false)
    if (place.value === "problem") {
        await load()
    } else if (place.value === "open") {
        await refreshAll().catch(() => undefined)
    }
}

async function keyChanged() {
    const before = state.value
    const key = await loadKey()
    if (isBusy.value || (key.exists === before?.exists && key.key_id === before.key_id)) {
        return
    }
    dropReadable()
    forgetHiddenSavers()
    await invoke("notes_lock")
    locked()
    if (notes.isInHidden) {
        await start()
    }
}

async function onLiveChange(change: { note_id?: string | null, version?: number | null, key_changed?: boolean, plain?: boolean, resync?: boolean, categories?: boolean }) {
    if (change.key_changed) {
        if (state.value) {
            await keyChanged()
        }
    } else if (place.value === "open") {
        if (change.resync) {
            await refreshAll()
        } else if (change.categories) {
            await refreshCategories()
        } else if (change.note_id && /^[0-9a-hjkmnp-tv-z]{26}$/.test(change.note_id)) {
            await noteChanged(change.note_id, change.version ?? null, !change.plain)
        }
    }
}

/** Leaving My notes, or closing Verba's window: the Hidden folder locks and the next visit starts at the normal notes. */
async function leave() {
    const locking = lock()
    void flushAll()
    if (notes.isInHidden) {
        await goTo(false)
    }
    await locking
}

async function close() {
    await lock()
    await flushSoon()
    if (!hasUnsaved()) {
        await invoke("notes_done")
    }
}

function passShortcut(event: KeyboardEvent) {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && ["j", "/", "=", "+", "-", "_", "0"].includes(event.key.toLowerCase())) {
        event.preventDefault()
        void invoke("notes_shortcut", { key: event.key.toLowerCase() }).catch(() => undefined)
    }
}

const vFocus = { mounted: (field: HTMLElement) => field.focus() }

function sessionEnded() {
    void invoke("notes_lock")
    locked()
    forgetEverything()
    place.value = "signedOut"
}

onMounted(async () => {
    await invoke("notes_lock")
    const token = await readSecret("session-token")
    user = token ? await readEncrypted<SignedInUser>("user") : null
    if (!token || !user) {
        sessionEnded()
        return
    }
    useBearerToken(token)
    useAcceptLanguage(locale.value)
    whenSessionEnds(sessionEnded)
    whenStoreNeeds({ onLocked: locked, onKeyChanged: () => void keyChanged().catch(() => undefined) })
    await view.listen("notes:locked", locked)
    await view.listen("notes:lock", () => void lock())
    await view.listen("notes:left", () => void leave())
    await view.listen("notes:close", () => void close())
    await view.listen<Parameters<typeof onLiveChange>[0]>("staff-notes-changed", (event) => void onLiveChange(event.payload).catch(() => undefined))
    await getCurrentWindow().onFocusChanged(({ payload }) => payload && void refresh())
    document.addEventListener("visibilitychange", () => document.visibilityState === "visible" && void refresh())
    for (const type of ["pointerdown", "keydown", "wheel"]) {
        window.addEventListener(type, noteUse, { capture: true, passive: true })
    }
    window.addEventListener("keydown", passShortcut, true)
    await load()
})
</script>

<template>
    <main v-if="!isListOpen" class="step">
        <button v-if="place === 'open'" type="button" class="to-notes" @click="goTo(false)"><Icon :icon="faArrowLeft" /> {{ t("My notes") }}</button>
        <p v-if="place === 'loading' || (place === 'open' && screen === 'loading')" class="muted-text">{{ t("Loading…") }}</p>
        <p v-else-if="place === 'signedOut'">{{ t("Sign in again to open your notes.") }}</p>
        <form v-else-if="place === 'problem'" class="card" @submit.prevent="load">
            <h1>{{ t("My notes") }}</h1>
            <p>{{ t("aiku could not be reached.") }}</p>
            <button type="submit" class="button primary">{{ t("Try again") }}</button>
        </form>

        <form v-else class="card" @submit.prevent>
            <p v-if="isKeyDifferent || screen === 'missing'" class="problem">{{ t("Your notes key changed. If you did not do this, tell the engineers.") }}</p>

            <p v-if="notes.toHide && screen !== 'recovery'">{{ t("Open the Hidden folder to put your note in it.") }}</p>

            <template v-if="screen === 'problem'">
                <h1>{{ t("Hidden") }}</h1>
                <p>{{ t("aiku could not be reached.") }}</p>
                <button type="submit" class="button primary" @click="start">{{ t("Try again") }}</button>
            </template>

            <template v-else-if="screen === 'missing'">
                <h1>{{ t("Hidden") }}</h1>
                <button type="submit" class="button" :disabled="isBusy" @click="didItMyself">{{ t("I did this myself") }}</button>
            </template>

            <template v-else-if="screen === 'update'">
                <h1>{{ t("Hidden") }}</h1>
                <p>{{ t("Update this app to open your notes.") }}</p>
            </template>

            <template v-else-if="screen === 'intro'">
                <h1>{{ t("Hidden") }}</h1>
                <p>{{ t("A locked folder for passwords and other secrets. Its notes are encrypted on your device, so nobody at work can open them, not even the engineers.") }}</p>
                <button type="submit" class="button primary" :disabled="isBusy" @click="setUp">{{ t("Set up") }}</button>
            </template>

            <template v-else-if="screen === 'password'">
                <h1>{{ t("Confirm it is you") }}</h1>
                <label>{{ t("Your aiku password") }}<input v-model="password" type="password" autocomplete="off" v-focus></label>
                <button type="submit" class="button primary" :disabled="isBusy || !password" @click="submitPassword">{{ t("Continue") }}</button>
            </template>

            <template v-else-if="screen === 'unlock'">
                <h1>{{ t("Hidden") }}</h1>
                <p v-if="purpose === 'unlock'">{{ t("Did you set up Hidden on your phone? Open it there and tap Save my 7 words.") }}</p>
                <label v-if="usesRecovery">{{ t("Your recovery key") }}<textarea v-model="current" rows="3" autocomplete="off" spellcheck="false" v-focus /></label>
                <label v-else>{{ t("Your notes passphrase") }}<input v-model="current" type="password" autocomplete="off" v-focus></label>
                <button type="submit" class="button primary" :disabled="isBusy || !current" @click="submitUnlock">{{ t("Unlock") }}</button>
                <button type="button" class="link" @click="usesRecovery = !usesRecovery; current = ''; problem = ''">{{ usesRecovery ? t("Use the passphrase") : t("Use the recovery key") }}</button>
                <button v-if="purpose === 'unlock'" type="button" class="link" @click="askStartOver">{{ t("I lost both") }}</button>
                <button v-else type="button" class="link" @click="cancel">{{ t("Cancel") }}</button>
            </template>

            <template v-else-if="screen === 'offer'">
                <h1>{{ t("Choose a new passphrase") }}</h1>
                <p>{{ t("You opened your notes with the recovery key. You can choose a new passphrase now.") }}</p>
                <button type="submit" class="button primary" @click="chooseFor('change')">{{ t("Choose a new passphrase") }}</button>
                <button type="button" class="link" @click="skipNewPassphrase">{{ t("Not now") }}</button>
            </template>

            <template v-else-if="screen === 'choose'">
                <h1>{{ t("Your notes passphrase") }}</h1>
                <p>{{ t("You need it on every new device. aiku cannot reset it.") }}</p>
                <p class="secret-text">{{ words }}</p>
                <button type="button" class="button" @click="words = sevenWords()">{{ t("New words") }}</button>
                <button type="submit" class="button primary" @click="goToConfirm">{{ t("Continue") }}</button>
                <button v-if="purpose !== 'setup'" type="button" class="link" @click="cancel">{{ t("Cancel") }}</button>
            </template>

            <template v-else-if="screen === 'confirm'">
                <h1>{{ t("Your notes passphrase") }}</h1>
                <label>{{ t("Type it once more") }}<input v-model="again" type="text" autocomplete="off" spellcheck="false" v-focus></label>
                <button type="submit" class="button primary" :disabled="isBusy || !again" @click="submitConfirm">{{ t("Continue") }}</button>
                <button type="button" class="link" @click="show('choose')">{{ t("Back") }}</button>
            </template>

            <template v-else-if="screen === 'recovery' && made">
                <h1>{{ t("Your recovery key") }}</h1>
                <p class="secret-text">{{ made.recovery_key }}</p>
                <button type="button" class="button" @click="copyRecovery"><Icon :icon="faCopy" /> {{ isCopied ? t("Copied") : t("Copy") }}</button>
                <p>{{ t("If you forget the passphrase, this key is the only way back. If you lose both, your hidden notes are gone for everyone.") }}</p>
                <template v-if="purpose === 'reset'">
                    <p>{{ t("Change any passwords you kept in your hidden notes, because a thief may have read them.") }}</p>
                    <label class="tick"><input v-model="signsOutDevices" type="checkbox">{{ t("Sign out my other apps") }}</label>
                    <p class="muted-text">{{ t("Web browsers stay signed in.") }}</p>
                </template>
                <label class="tick"><input v-model="isKeptSafe" type="checkbox">{{ t("I have saved it somewhere safe") }}</label>
                <button type="submit" class="button primary" :disabled="isBusy || !isKeptSafe" @click="finishRecovery">{{ t("Done") }}</button>
            </template>

            <template v-else-if="screen === 'startover'">
                <h1>{{ t("Start over") }}</h1>
                <label>{{ t("Every hidden note is deleted for good. Type DELETE to go on.") }}<input v-model="typedDelete" autocomplete="off" spellcheck="false"></label>
                <button type="submit" class="button danger" :disabled="isBusy || typedDelete !== 'DELETE'" @click="startOver">{{ t("Start over") }}</button>
                <button type="button" class="link" @click="cancel">{{ t("Cancel") }}</button>
            </template>

            <p v-if="purpose === 'change' && (screen === 'unlock' || screen === 'choose')">{{ t("If somebody else may know your passphrase, use Reset my notes key instead.") }}</p>

            <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
        </form>
    </main>

    <main v-else class="notes" :class="{ reading: !!selected }">
        <aside>
            <div class="head">
                <button v-if="notes.isInHidden" type="button" class="icon-button" :aria-label="t('Back')" @click="goTo(false)"><Icon :icon="faArrowLeft" /></button>
                <h1>{{ notes.isInHidden ? t("Hidden") : t("My notes") }}</h1>
                <button v-if="hasCategories" type="button" class="icon-button" :title="t('New category')" :aria-label="t('New category')" :disabled="!canAddCategory()" @click="askNewCategory(null)"><Icon :icon="faFolderPlus" /></button>
                <div v-if="notes.isInHidden" class="menu-host">
                    <button type="button" class="icon-button" :aria-label="t('Menu')" :aria-expanded="isMenuOpen" @click="isMenuOpen = !isMenuOpen"><Icon :icon="faEllipsisH" /></button>
                    <template v-if="isMenuOpen">
                        <div class="click-catcher" @click="isMenuOpen = false" />
                        <div class="menu" role="menu">
                            <button type="button" role="menuitem" @click="lock">{{ t("Lock now") }}</button>
                            <button type="button" role="menuitem" @click="askSecretFor('change')">{{ t("Change passphrase") }}</button>
                            <button type="button" role="menuitem" @click="askSecretFor('reset')">{{ t("Reset my notes key") }}</button>
                            <button type="button" role="menuitem" @click="askStartOver">{{ t("Start over") }}</button>
                        </div>
                    </template>
                </div>
            </div>
            <div class="bar">
                <input v-model="search" type="search" :placeholder="t('Search')" :aria-label="t('Search')" autocomplete="off" spellcheck="false">
            </div>
            <div class="bar">
                <button type="button" class="button" @click="add('')">{{ t("New note") }}</button>
                <button type="button" class="button" @click="add('- [ ] ')">{{ t("New checklist") }}</button>
            </div>
            <p v-if="notes.moveError || notice || problem" class="problem" role="alert">{{ notes.moveError || notice || problem }}</p>
            <p v-if="categories.hasProblem && !notes.isInHidden" class="problem" role="alert">{{ t("Your categories could not be saved. Try again.") }}</p>
            <p v-if="!here.length && groups.length < 2" class="muted-text empty">{{ t("Nothing here yet.") }}</p>
            <p v-else-if="!listed.length && isSearching" class="muted-text empty">{{ t("No notes found.") }}</p>
            <div class="list">
                <div v-for="group in groups" :key="group.id" class="group" :class="{ 'drop-target': dropId === group.id }" @dragover="dragOver(group.id, $event)" @dragleave="dragLeave" @drop.prevent="dropOn(group.category?.id ?? null)">
                    <div v-if="groups.length > 1 || group.category" class="group-head">
                        <input v-if="group.category && renamingId === group.id" v-model="renameText" v-select class="rename-input" :aria-label="t('Category name')" @keydown.enter.prevent="finishRename(true)" @keydown.esc.stop.prevent="finishRename(false)" @blur="finishRename(true)">
                        <template v-else>
                            <button type="button" class="group-title" :aria-expanded="!isFolded(group.id)" @click="toggleClosed(group.id)"><Icon :icon="faChevronRight" class="chevron" :class="{ open: !isFolded(group.id) }" /> <span>{{ group.category?.name ?? t("Other notes") }}</span></button>
                            <button v-if="group.category" type="button" class="group-more" :title="t('Category options')" :aria-label="t('Options for :name', { name: group.category.name })" @click="categoryMenu = { category: group.category, anchor: $event.currentTarget as HTMLElement }"><Icon :icon="faEllipsisH" /></button>
                        </template>
                    </div>
                    <p v-if="group.category && !group.rows.length && !isFolded(group.id)" class="muted-text empty-category">{{ t("Drag notes here, or right-click a note to move it.") }}</p>
                    <ul v-if="!isFolded(group.id)">
                        <li v-for="item in group.rows" :key="item.id">
                            <button type="button" :class="{ active: item.id === notes.selectedId, dragging: item.id === draggingId }" :draggable="canMove(item)" @dragstart="startDrag(item, $event)" @dragend="endDrag" @contextmenu="openNoteMenu(item, $event)" @click="select(item.id)">
                                <strong>{{ summaryOf(item).title }}</strong>
                                <span class="line">
                                    <time>{{ dateOf(item.updatedAt) }}</time>
                                    <span class="preview">{{ summaryOf(item).preview }}</span>
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
            <button v-if="!notes.isInHidden" type="button" class="hidden-row" @click="goTo(true)"><Icon :icon="faLock" /> <span>{{ t("Hidden") }}</span> <Icon :icon="faChevronRight" /></button>
        </aside>
        <section v-if="selected">
            <div class="top">
                <button type="button" class="link back" @click="select(null)">{{ t("Back") }}</button>
                <span class="muted-text" aria-live="polite">{{ stateLine }}</span>
            </div>
            <div v-if="notes.conflicts[selected.id]" class="conflict" role="alert">
                <span>{{ t("This note changed on another device.") }}</span>
                <button type="button" class="button" @click="takeNewer">{{ t("Copy mine and load the newer one") }}</button>
            </div>
            <NoteEditor v-if="selected.note" :key="`${selected.id}:${selected.revision}`" :note="selected.note" :is-hidden="selected.isHidden" :is-new="selected.version === 0 && !notes.status[selected.id]" @edited="changed(selected.id)" @move="asked = 'move'" @remove="asked = 'delete'" />
            <template v-else>
                <p class="muted-text">{{ t("This note cannot be opened") }}</p>
                <div><button type="button" class="button danger" @click="asked = 'delete'">{{ t("Delete") }}</button></div>
            </template>
        </section>

        <FloatingLayer v-if="noteMenu" :point="noteMenu.point" @close="noteMenu = null">
            <div class="menu" role="menu">
                <p class="menu-title">{{ t("Move to category") }}</p>
                <button v-for="category in categories.list" :key="category.id" type="button" role="menuitem" @click="chooseCategory(category.id)"><Icon :icon="faFolder" /> <span class="menu-label">{{ category.name }}</span> <Icon v-if="categoryOf(noteMenu.id)?.id === category.id" :icon="faCheck" class="tick" /></button>
                <p v-if="!categories.list.length" class="menu-title">{{ t("No categories yet") }}</p>
                <hr>
                <button v-if="canAddCategory()" type="button" role="menuitem" @click="askNewCategory(noteMenu.id)">{{ t("New category…") }}</button>
                <button v-if="categoryOf(noteMenu.id)" type="button" role="menuitem" @click="chooseCategory(null)">{{ t("Remove from category") }}</button>
            </div>
        </FloatingLayer>
        <FloatingLayer v-if="categoryMenu" :anchor="categoryMenu.anchor" @close="categoryMenu = null">
            <div class="menu" role="menu">
                <button type="button" role="menuitem" @click="startRename"><Icon :icon="faPencil" /> {{ t("Rename") }}</button>
                <button type="button" role="menuitem" :disabled="categories.list[0]?.id === categoryMenu.category.id" @click="shiftCategory(-1)"><Icon :icon="faArrowUp" /> {{ t("Move up") }}</button>
                <button type="button" role="menuitem" :disabled="categories.list.at(-1)?.id === categoryMenu.category.id" @click="shiftCategory(1)"><Icon :icon="faArrowDown" /> {{ t("Move down") }}</button>
                <hr>
                <button type="button" role="menuitem" class="danger-item" @click="askDeleteCategory"><Icon :icon="faTrashAlt" /> {{ t("Delete category") }}</button>
            </div>
        </FloatingLayer>
        <PromptDialog
            v-if="creatingFor"
            :title="t('New category')"
            :action-label="t('Create')"
            :note="t('Only you see your categories, on every device you use Verba on.')"
            :fields="[{ key: 'name', label: t('Name'), required: true }]"
            @close="creatingFor = null"
            @submit="submitNewCategory"
        />
        <PromptDialog
            v-if="deletingCategory"
            danger
            :title="t('Delete “:name”?', { name: deletingCategory.name })"
            :action-label="t('Delete category')"
            :note="t('Its notes go back to the list. They are not deleted.')"
            :fields="[]"
            @close="deletingCategory = null"
            @submit="confirmDeleteCategory"
        />

        <div v-if="confirmation" class="dialog-backdrop" @click.self="asked = null" @keydown.esc="asked = null">
            <div class="dialog" role="alertdialog">
                <p>{{ confirmation.text }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="asked = null">{{ t("Cancel") }}</button>
                    <button type="button" class="button" :class="confirmation.isDanger ? 'danger' : 'primary'" v-focus @click="confirmation.go()">{{ confirmation.action }}</button>
                </div>
            </div>
        </div>
    </main>
</template>

<style scoped>
.step {
    position: fixed;
    inset: 0;
    display: grid;
    place-items: safe center;
    overflow: auto;
    padding: 24px;
    background: var(--surface);
}

.card {
    width: min(400px, 100%);
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.card h1 {
    margin: 0;
    font-size: 22px;
    font-weight: 900;
}

.card p {
    margin: 0;
}

.card label {
    display: flex;
    flex-direction: column;
    gap: 5px;
    font-size: 13px;
    font-weight: 700;
}

.card label.tick {
    flex-direction: row;
    align-items: center;
    gap: 8px;
}

.card input:not([type="checkbox"]),
.card textarea,
.bar input {
    font: inherit;
    font-size: 14px;
    padding: 8px 11px;
    border: 1px solid var(--chat-line-strong);
    border-radius: var(--radius);
    background: var(--surface);
    color: var(--chat-text);
    user-select: text;
}

.secret-text {
    padding: 12px;
    border-radius: var(--radius);
    background: var(--surface-soft);
    font-family: ui-monospace, monospace;
    overflow-wrap: anywhere;
    user-select: text;
}

.link {
    border: 0;
    padding: 0;
    background: transparent;
    color: var(--link);
    font: inherit;
    font-size: 13px;
    cursor: pointer;
    align-self: center;
}

.notes {
    position: fixed;
    inset: 0;
    display: flex;
    background: var(--surface);
    color: var(--chat-text);
}

aside {
    width: 280px;
    flex: none;
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 10px;
    min-height: 0;
    border-right: 1px solid var(--chat-line);
}

.bar {
    display: flex;
    gap: 8px;
}

.bar input {
    flex: 1;
    min-width: 0;
}

.bar .button {
    flex: 1;
}

.menu-host {
    position: relative;
}

.menu {
    right: 0;
    top: 36px;
}

.head {
    display: flex;
    align-items: center;
    gap: 6px;
    min-height: 32px;
}

.head h1 {
    flex: 1;
    margin: 0;
    font-size: 18px;
    font-weight: 900;
}

.to-notes {
    position: absolute;
    left: 14px;
    top: 14px;
    border: 0;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 13px;
    cursor: pointer;
}

.hidden-row {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 0 -10px -10px;
    padding: 13px 20px;
    border: 0;
    border-top: 1px solid var(--chat-line);
    background: transparent;
    color: inherit;
    font: inherit;
    font-weight: 700;
    text-align: left;
    cursor: pointer;
}

.hidden-row:hover {
    background: var(--surface-hover);
}

.hidden-row span {
    flex: 1;
}

.empty {
    text-align: center;
}

.list {
    flex: 1;
    min-height: 0;
    overflow: hidden auto;
}

ul {
    list-style: none;
    margin: 0;
    padding: 0;
}

.group {
    border-radius: 8px;
}

.group.drop-target {
    outline: 1px dashed var(--desk-accent);
    outline-offset: -1px;
    background: color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.group-head {
    display: flex;
    align-items: center;
    gap: 2px;
    margin-top: 6px;
}

.group-title {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 4px 6px;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    text-align: left;
    cursor: pointer;
}

.group-title:hover,
.group-more:hover {
    background: var(--surface-hover);
}

.group-title span,
.menu-label {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.menu-label {
    max-width: 220px;
}

.chevron {
    flex: none;
    width: 12px;
    transition: transform 0.12s ease;
}

.chevron.open {
    transform: rotate(90deg);
}

.group-more {
    flex: none;
    width: 24px;
    height: 24px;
    display: grid;
    place-items: center;
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: inherit;
    cursor: pointer;
}

.rename-input {
    flex: 1;
    min-width: 0;
    padding: 3px 8px;
    border: 1px solid var(--desk-accent);
    border-radius: 5px;
    background: var(--surface);
    color: var(--chat-text);
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    outline: none;
}

.empty-category {
    margin: 2px 10px 6px 24px;
    font-size: 12px;
}

.menu-title {
    margin: 4px 10px;
    font-size: 12px;
    font-weight: 700;
    color: var(--chat-muted);
}

.tick {
    color: var(--desk-accent);
}

.danger-item {
    color: #e5484d;
}

li button.dragging {
    opacity: 0.4;
}

li button {
    width: 100%;
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 8px 10px;
    border: 0;
    border-radius: var(--radius);
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

li button:hover {
    background: var(--surface-hover);
}

li button.active {
    background: var(--surface-soft);
    box-shadow: inset 3px 0 0 var(--desk-accent);
}

li strong,
.preview {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.line {
    display: flex;
    align-items: center;
    gap: 8px;
    min-width: 0;
    font-size: 12px;
    color: var(--chat-muted);
}

section {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
    padding: 14px 20px;
}

.top {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    min-height: 20px;
}

.back {
    display: none;
    margin-right: auto;
}

.conflict {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    padding: 10px;
    border-radius: var(--radius);
    border: 1px solid #e8a33d;
}

@media (max-width: 620px) {
    aside {
        width: 100%;
        border-right: 0;
    }

    .reading aside {
        display: none;
    }

    .back {
        display: inline;
    }
}
</style>

<script setup lang="ts">
import { invoke } from "@tauri-apps/api/core"
import { getCurrentWebviewWindow } from "@tauri-apps/api/webviewWindow"
import { computed, onMounted, ref } from "vue"
import { ApiError, apiRequest, useAcceptLanguage, useBearerToken, whenSessionEnds } from "./api/http"
import type { SignedInUser } from "./api/types"
import Icon from "./components/Icon.vue"
import { faCopy, faEllipsisH, faLock } from "./icons"
import { locale, localeTag, t } from "./i18n"
import { copyPrivately } from "./notes/copy"
import NoteEditor from "./notes/NoteEditor.vue"
import { cleanPassphrase } from "./notes/cleanPassphrase"
import { sevenWords } from "./notes/passphrase"
import { changedElsewhere, conflicts, createNote, deleteNote, dropReadable, dropUnderOtherKeys, edited, failed, forgetEverything, isAnythingUnsent, loadNewer, loadNotes, lost, markUnaccepted, outbox, refused, rowOf, rows, sealEverything, sendEverything, whenStoreNeeds, type Row, type SealedNote } from "./notes/store"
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

const appWindow = getCurrentWebviewWindow()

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
const selectedId = ref<string | null>(null)
const isMenuOpen = ref(false)
const isDeleteAsked = ref(false)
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
            forgetEverything()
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
    show("open")
    dropUnderOtherKeys(keyId)
    await loadNotes()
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
                await apiRequest("PATCH", "verba/notes/key/passphrase", { key_id: key.key_id, revision: key.revision, ...lock })
                await openNotesScreen(key.key_id)
            })
        } else {
            await requireOpen(async () => {
                const key = state.value!.key!
                await sealEverything()
                await sendEverything()
                if (rows.some((row) => conflicts.has(row.id))) {
                    problem.value = t("This note changed on another device.")
                    return
                }
                if (isAnythingUnsent()) {
                    problem.value = t("Not saved. Trying again.")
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
                forgetEverything()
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
    if (await invoke<boolean>("notes_is_unlocked", { used: true })) {
        clearSecrets()
        show("open")
        await loadNotes().catch(() => undefined)
    } else {
        await start()
    }
}

const skipNewPassphrase = () => run(() => openNotesScreen(state.value!.key_id!))

function askSecretFor(next: Purpose) {
    isMenuOpen.value = false
    if (next === "reset" && rows.some((row) => !row.note)) {
        notice.value = t("One note cannot be opened, so the key cannot be reset.")
        return
    }
    clearSecrets()
    purpose.value = next
    show("unlock")
}

async function lock() {
    isMenuOpen.value = false
    await sealEverything()
    await invoke("notes_lock")
    void sendEverything()
    locked()
}

function locked() {
    dropReadable()
    clearSecrets()
    search.value = ""
    selectedId.value = null
    isMenuOpen.value = isDeleteAsked.value = false
    notice.value = ""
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
            await invoke("notes_lock")
            forgetEverything()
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

function summaryOf(row: Row) {
    const note = row.note
    if (!note) {
        return { title: t("This note cannot be opened"), preview: "", isSecret: false }
    }
    const lines = note.secret ? [] : note.text.split("\n").map(withoutBox).filter(Boolean)
    const title = note.title.trim() || lines.shift() || t("New note")
    return { title, preview: lines[0] ?? "", isSecret: note.secret }
}

const listed = computed(() => {
    const wanted = search.value.trim().toLocaleLowerCase()
    return [...rows]
        .sort((a, b) => Date.parse(b.updatedAt) - Date.parse(a.updatedAt))
        .filter((row) => !wanted || (!!row.note && `${row.note.title}\n${row.note.secret ? "" : row.note.text}`.toLocaleLowerCase().includes(wanted)))
})

const selected = computed(() => (selectedId.value ? rowOf(selectedId.value) : undefined))

const dateOf = (iso: string) => {
    const date = new Date(iso)
    const isToday = date.toDateString() === new Date().toDateString()
    return new Intl.DateTimeFormat(localeTag(), isToday ? { hour: "2-digit", minute: "2-digit" } : { day: "numeric", month: "short", year: "numeric" }).format(date)
}

const stateLine = computed(() => {
    const row = selected.value
    if (!row?.note) {
        return ""
    }
    if (refused.has(row.id)) {
        return `${t("Not saved.")} ${refused.get(row.id)}`
    }
    if (lost.has(row.id)) {
        return t("Not saved.")
    }
    if (failed.has(row.id)) {
        return t("Not saved. Trying again.")
    }
    if (row.isDirty || outbox.has(row.id)) {
        return t("Saving…")
    }
    return row.isSaved ? t("Saved") : ""
})

function add(text: string) {
    search.value = ""
    selectedId.value = createNote(text).id
}

const takeNewer = () =>
    run(async () => {
        const row = selected.value!
        if (row.note) {
            await copyPrivately([row.note.title, row.note.text].filter(Boolean).join("\n"))
        }
        await loadNewer(row.id)
    })

const remove = () =>
    run(async () => {
        isDeleteAsked.value = false
        if (selected.value) {
            await deleteNote(selected.value)
        }
    })

let useReportedAt = 0

async function checkStillUnlocked(used: boolean) {
    if (screen.value === "open" && !(await invoke<boolean>("notes_is_unlocked", { used }))) {
        locked()
    }
}

function noteUse() {
    if (Date.now() - useReportedAt < USE_REPORTED_EVERY_MS) {
        return
    }
    useReportedAt = Date.now()
    if (screen.value === "open") {
        void checkStillUnlocked(true)
    } else {
        void invoke("notes_is_unlocked", { used: true })
    }
}

async function refresh() {
    await checkStillUnlocked(false)
    if (screen.value === "open") {
        await loadNotes()
            .then(() => (problem.value = ""))
            .catch(() => undefined)
    }
}

async function onLiveChange(change: { note_id?: string | null, version?: number | null, key_changed?: boolean, resync?: boolean }) {
    if (change.key_changed) {
        if (isBusy.value) {
            return
        }
        const before = state.value
        const key = await loadKey()
        if (key.exists !== before?.exists || key.key_id !== before.key_id) {
            markUnaccepted()
            await invoke("notes_lock")
            locked()
            await start()
        }
    } else if (screen.value === "open") {
        if (change.resync) {
            await loadNotes()
        } else if (change.note_id) {
            await changedElsewhere(change.note_id, change.version ?? null)
        }
    }
}

onMounted(async () => {
    const token = await readSecret("session-token")
    user = token ? await readEncrypted<SignedInUser>("user") : null
    if (!token || !user) {
        await appWindow.destroy()
        return
    }
    useBearerToken(token)
    useAcceptLanguage(locale.value)
    whenSessionEnds(() => void appWindow.destroy())
    whenStoreNeeds({ onLocked: locked, onKeyChanged: () => void onLiveChange({ key_changed: true }).catch(() => undefined) })
    await appWindow.listen("notes:locked", locked)
    await appWindow.listen<Parameters<typeof onLiveChange>[0]>("staff-notes-changed", (event) => void onLiveChange(event.payload).catch(() => undefined))
    await appWindow.onFocusChanged(({ payload }) => payload && void refresh())
    await appWindow.onCloseRequested(async (event) => {
        if (screen.value === "open" || rows.length) {
            await sealEverything()
            await invoke("notes_lock").catch(() => undefined)
            locked()
        }
        await sendEverything()
        if (isAnythingUnsent()) {
            event.preventDefault()
            await appWindow.hide()
        }
    })
    for (const type of ["pointerdown", "keydown", "wheel"]) {
        window.addEventListener(type, noteUse, { capture: true, passive: true })
    }
    await start()
})
</script>

<template>
    <main v-if="screen !== 'open'" class="step">
        <p v-if="screen === 'loading'" class="muted-text">{{ t("Loading…") }}</p>

        <form v-else class="card" @submit.prevent>
            <p v-if="isKeyDifferent || screen === 'missing'" class="problem">{{ t("Your notes key changed. If you did not do this, tell the engineers.") }}</p>

            <template v-if="screen === 'problem'">
                <h1>{{ t("My notes") }}</h1>
                <p>{{ t("aiku could not be reached.") }}</p>
                <button type="submit" class="button primary" @click="start">{{ t("Try again") }}</button>
            </template>

            <template v-else-if="screen === 'missing'">
                <h1>{{ t("My notes") }}</h1>
                <button type="submit" class="button" :disabled="isBusy" @click="didItMyself">{{ t("I did this myself") }}</button>
            </template>

            <template v-else-if="screen === 'update'">
                <h1>{{ t("My notes") }}</h1>
                <p>{{ t("Update this app to open your notes.") }}</p>
            </template>

            <template v-else-if="screen === 'intro'">
                <h1>{{ t("My notes") }}</h1>
                <p>{{ t("Notes and checklists only you can read. They are encrypted on your device, so nobody at work can open them, not even the engineers.") }}</p>
                <button type="submit" class="button primary" :disabled="isBusy" @click="setUp">{{ t("Set up") }}</button>
            </template>

            <template v-else-if="screen === 'password'">
                <h1>{{ t("Confirm it is you") }}</h1>
                <label>{{ t("Your aiku password") }}<input v-model="password" type="password" autocomplete="off" autofocus></label>
                <button type="submit" class="button primary" :disabled="isBusy || !password" @click="submitPassword">{{ t("Continue") }}</button>
            </template>

            <template v-else-if="screen === 'unlock'">
                <h1>{{ t("My notes") }}</h1>
                <label v-if="usesRecovery">{{ t("Your recovery key") }}<textarea v-model="current" rows="3" autocomplete="off" spellcheck="false" autofocus /></label>
                <label v-else>{{ t("Your notes passphrase") }}<input v-model="current" type="password" autocomplete="off" autofocus></label>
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
                <label>{{ t("Type it once more") }}<input v-model="again" type="text" autocomplete="off" spellcheck="false" autofocus></label>
                <button type="submit" class="button primary" :disabled="isBusy || !again" @click="submitConfirm">{{ t("Continue") }}</button>
                <button type="button" class="link" @click="show('choose')">{{ t("Back") }}</button>
            </template>

            <template v-else-if="screen === 'recovery' && made">
                <h1>{{ t("Your recovery key") }}</h1>
                <p class="secret-text">{{ made.recovery_key }}</p>
                <button type="button" class="button" @click="copyRecovery"><Icon :icon="faCopy" /> {{ isCopied ? t("Copied") : t("Copy") }}</button>
                <p>{{ t("If you forget the passphrase, this key is the only way back. If you lose both, your notes are gone for everyone.") }}</p>
                <template v-if="purpose === 'reset'">
                    <p>{{ t("Change any passwords you kept in your notes, because a thief may have read them.") }}</p>
                    <label class="tick"><input v-model="signsOutDevices" type="checkbox">{{ t("Sign out my other apps") }}</label>
                    <p class="muted-text">{{ t("Web browsers stay signed in.") }}</p>
                </template>
                <label class="tick"><input v-model="isKeptSafe" type="checkbox">{{ t("I have saved it somewhere safe") }}</label>
                <button type="submit" class="button primary" :disabled="isBusy || !isKeptSafe" @click="finishRecovery">{{ t("Done") }}</button>
            </template>

            <template v-else-if="screen === 'startover'">
                <h1>{{ t("Start over") }}</h1>
                <label>{{ t("Every note is deleted for good. Type DELETE to go on.") }}<input v-model="typedDelete" autocomplete="off" spellcheck="false"></label>
                <button type="submit" class="button danger" :disabled="isBusy || typedDelete !== 'DELETE'" @click="startOver">{{ t("Start over") }}</button>
                <button type="button" class="link" @click="cancel">{{ t("Cancel") }}</button>
            </template>

            <p v-if="purpose === 'change' && (screen === 'unlock' || screen === 'choose')">{{ t("If somebody else may know your passphrase, use Reset my notes key instead.") }}</p>

            <p v-if="problem" class="problem" role="alert">{{ problem }}</p>
        </form>
    </main>

    <main v-else class="notes" :class="{ reading: !!selected }">
        <aside>
            <div class="bar">
                <input v-model="search" type="search" :placeholder="t('Search')" :aria-label="t('Search')" autocomplete="off" spellcheck="false">
                <div class="menu-host">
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
                <button type="button" class="button" @click="add('')">{{ t("New note") }}</button>
                <button type="button" class="button" @click="add('- [ ] ')">{{ t("New checklist") }}</button>
            </div>
            <p v-if="notice || problem" class="problem">{{ notice || problem }}</p>
            <p v-if="!rows.length" class="muted-text empty">{{ t("Nothing here yet.") }}</p>
            <p v-else-if="!listed.length" class="muted-text empty">{{ t("No notes found.") }}</p>
            <ul>
                <li v-for="row in listed" :key="row.id">
                    <button type="button" :class="{ active: row.id === selectedId }" @click="selectedId = row.id">
                        <strong>{{ summaryOf(row).title }}</strong>
                        <span class="line">
                            <time>{{ dateOf(row.updatedAt) }}</time>
                            <Icon v-if="summaryOf(row).isSecret" :icon="faLock" />
                            <span v-else class="preview">{{ summaryOf(row).preview }}</span>
                        </span>
                    </button>
                </li>
            </ul>
        </aside>
        <section v-if="selected">
            <div class="top">
                <button type="button" class="link back" @click="selectedId = null">{{ t("Back") }}</button>
                <span class="muted-text" aria-live="polite">{{ stateLine }}</span>
            </div>
            <div v-if="conflicts.has(selected.id)" class="conflict" role="alert">
                <span>{{ t("This note changed on another device.") }}</span>
                <button type="button" class="button" @click="takeNewer">{{ t("Copy mine and load the newer one") }}</button>
            </div>
            <NoteEditor v-if="selected.note" :key="`${selected.id}:${selected.revision}`" :note="selected.note" @edited="edited(selected)" @remove="isDeleteAsked = true" />
            <template v-else>
                <p class="muted-text">{{ t("This note cannot be opened") }}</p>
                <div><button type="button" class="button danger" @click="isDeleteAsked = true">{{ t("Delete") }}</button></div>
            </template>
        </section>

        <div v-if="isDeleteAsked" class="dialog-backdrop" @click.self="isDeleteAsked = false">
            <div class="dialog" role="alertdialog">
                <p>{{ t("Delete this note? It cannot be brought back.") }}</p>
                <div class="dialog-actions">
                    <button type="button" class="button" @click="isDeleteAsked = false">{{ t("Cancel") }}</button>
                    <button type="button" class="button danger" @click="remove">{{ t("Delete") }}</button>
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

.empty {
    text-align: center;
}

ul {
    list-style: none;
    margin: 0;
    padding: 0;
    overflow: auto;
    flex: 1;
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

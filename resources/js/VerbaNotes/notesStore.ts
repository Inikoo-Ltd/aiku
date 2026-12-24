/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 00:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { reactive } from "vue"
import Echo from "laravel-echo"
import Pusher from "pusher-js"
import { ctrans } from "@/Composables/useTrans"
import {
    changePassphrase, newNoteId, openKey, openNote, sealNote, toBase64, RefusedKey, WrongSecret,
    type LockedKey, type NewLockedKey, type OpenKey, type Note, type SealedNote, type Secret,
} from "@/VerbaNotes/noteCrypto"

export interface NotesPageData {
    user_id: number
    username: string
    notes_url: string
    back_url: string
    app_theme: string[] | null
    chat_theme: string
}

export interface KeyInfo {
    user_id: number
    exists: boolean
    key_id: string | null
    is_open: boolean
    key: LockedKey | null
}

export interface Item {
    id: string
    version: number
    updatedAt: string
    note: Note | null
}

interface Payload {
    key_id: string
    base_version: number
    nonce: string
    ciphertext: string
    proof: string
}

interface Saver {
    queue: Payload[]
    base: number
    sealing: Promise<unknown>
    sealingCount: number
    dirty: boolean
    copy: Note | null
    inFlight: Promise<void> | null
    timer: ReturnType<typeof setTimeout> | null
    conflict: { server: SealedNote | null } | null
}

export type SaveState = "" | "saving" | "saved" | "retrying" | "failed"
export type Flow = "setup" | "change" | "reset" | "startover"

const IDLE_MS = 5 * 60_000
const SAVE_AFTER_MS = 1000
const RETRY_MS = 5000
const RETRY_LIMITED_MS = 30_000
const KEEPALIVE_LIMIT = 60_000
const CLEAR_CLIPBOARD_MS = 30_000

export let page: NotesPageData

export const state = reactive({
    screen: "loading" as "loading" | "unreachable" | "first" | "locked" | "open" | "signedOut",
    info: null as KeyInfo | null,
    flow: null as Flow | null,
    keyChanged: false,
    askPassword: false,
    items: [] as Item[],
    selectedId: null as string | null,
    status: {} as Record<string, SaveState>,
    saveError: {} as Record<string, string>,
    conflicts: {} as Record<string, boolean>,
})

/* The data key lives here and nowhere else: never in reactive state, storage or the address. */
let dataKey: CryptoKey | null = null
let keyId: string | null = null
let writeProof: string | null = null
let generation = 0
let lastUsed = Date.now()
let echo: InstanceType<typeof Echo> | null = null
let passwordWaiting: { resolve: () => void; reject: (error: Error) => void } | null = null
let isChangingKey = false
let usedRecoveryKey: string | null = null
const savers = new Map<string, Saver>()

export class ApiError extends Error {
    constructor(public status: number, public body: any) {
        super(body?.errors ? String(Object.values(body.errors as Record<string, string[]>)[0][0]) : String(body?.message ?? ""))
    }
}

export class Locked extends Error {}

const knownKeySlot = () => `verba-notes-key-${page.user_id}`
export const knownKeyId = () => localStorage.getItem(knownKeySlot())
const rememberKey = (id: string | null) => (id ? localStorage.setItem(knownKeySlot(), id) : localStorage.removeItem(knownKeySlot()))

const cookie = (name: string) => decodeURIComponent(document.cookie.split("; ").find((part) => part.startsWith(`${name}=`))?.slice(name.length + 1) ?? "")

export async function api<T = any>(method: string, path: string, body?: unknown, proof?: string): Promise<T> {
    const json = body === undefined ? undefined : JSON.stringify(body)
    const response = await fetch(page.notes_url + path, {
        method,
        body: json,
        credentials: "same-origin",
        cache: "no-store",
        redirect: "manual",
        keepalive: !!json && json.length < KEEPALIVE_LIMIT,
        headers: {
            "Accept": "application/json",
            "Content-Type": "application/json",
            "X-Requested-With": "XMLHttpRequest",
            "X-XSRF-TOKEN": cookie("XSRF-TOKEN"),
            ...(proof ? { "X-Notes-Proof": proof } : {}),
        },
    })
    if (response.type === "opaqueredirect" || response.status === 401 || response.status === 419) {
        signedOut()
        throw new ApiError(401, {})
    }
    const answer = await response.json().catch(() => null)
    if (!response.ok || !answer) {
        throw new ApiError(response.ok ? 0 : response.status, answer ?? {})
    }

    return answer
}

export function errorText(error: unknown) {
    if (error instanceof WrongSecret) {
        return ctrans("That is not right. Check it and try again.")
    }
    if (error instanceof RefusedKey) {
        return error.message === "Update this app to open your notes." ? ctrans("Update this app to open your notes.") : ctrans("The lock on this key is too weak.")
    }
    if (error instanceof Locked) {
        return ""
    }

    return error instanceof ApiError && error.message ? error.message : ctrans("Could not reach aiku. Try again.")
}

export function askPassword(): Promise<void> {
    state.askPassword = true

    return new Promise((resolve, reject) => (passwordWaiting = { resolve, reject }))
}

export async function givePassword(password: string) {
    state.info = await api<KeyInfo>("POST", "/key/open", { password })
    state.askPassword = false
    passwordWaiting?.resolve()
    passwordWaiting = null
}

export function cancelPassword() {
    state.askPassword = false
    passwordWaiting?.reject(new Locked())
    passwordWaiting = null
}

/* Anything that changes the key answers 423 once the twelve hours of the password are over. */
async function withPassword<T>(call: () => Promise<T>): Promise<T> {
    try {
        return await call()
    } catch (error) {
        if (!(error instanceof ApiError) || error.status !== 423) {
            throw error
        }
        await askPassword()

        return call()
    }
}

export const recoveryKeyJustUsed = () => usedRecoveryKey

export const forgetRecoveryKey = () => (usedRecoveryKey = null)

export async function lockedKey(): Promise<LockedKey> {
    state.info = await api<KeyInfo>("GET", "/key")
    if (state.info.exists && !state.info.key) {
        await askPassword()
    }
    if (!state.info?.key) {
        await load()
        throw new Locked()
    }

    return state.info.key
}

export async function load() {
    try {
        const info = await api<KeyInfo>("GET", "/key")
        state.info = info
        const known = knownKeyId()
        state.keyChanged = !!known && known !== info.key_id
        if (state.screen !== "open") {
            state.screen = info.exists || known ? "locked" : "first"
        }
    } catch (error) {
        if (state.screen === "loading") {
            state.screen = "unreachable"
        }
    }
}

export async function startAgain() {
    rememberKey(null)
    state.keyChanged = false
    await startSetup()
}

export async function startSetup() {
    await load()
    if (!state.info || state.info.exists) {
        return
    }
    if (!state.info.is_open) {
        await askPassword()
    }
    state.flow = "setup"
}

async function enter({ key, proof }: OpenKey, id: string) {
    dataKey = key
    writeProof = proof
    keyId = id
    lastUsed = Date.now()
    rememberKey(id)
    state.keyChanged = false
    for (const [noteId, saver] of savers) {
        if (saver.queue.some((payload) => payload.key_id !== id)) {
            savers.delete(noteId)
        }
    }
    await flushAll()
    if (dataKey !== key) {
        return
    }
    try {
        await refreshList()
    } catch (error) {
        lock()
        if (state.screen !== "signedOut") {
            state.screen = "locked"
        }
        throw error
    }
    if (dataKey !== key) {
        return
    }
    state.screen = "open"
    listen()
}

export async function unlock(secret: Secret) {
    const started = generation
    const locked = await lockedKey()
    const open = await openKey(locked, secret, page.user_id)
    if (started !== generation) {
        return
    }
    await enter(open, locked.key_id)
    if ("recoveryKey" in secret && dataKey) {
        usedRecoveryKey = secret.recoveryKey
        state.flow = "change"
    }
}

export async function setUp(locked: NewLockedKey, open: OpenKey) {
    const started = generation
    isChangingKey = true
    try {
        state.info = await withPassword(() => api<KeyInfo>("POST", "/key", locked))
    } catch (error) {
        if (error instanceof ApiError && error.status === 409) {
            state.flow = null
            await load()
        }
        throw error
    } finally {
        isChangingKey = false
    }
    await enterNewKey(open, locked.key_id, started)
}

/* The new key is on aiku either way: a lock or sign-out during the request only means it is not opened here. */
async function enterNewKey(open: OpenKey, id: string, started: number) {
    rememberKey(id)
    if (started !== generation) {
        await load()
        return
    }
    state.flow = null
    await enter(open, id)
}

export async function newPassphrase(secret: Secret, passphrase: string) {
    const locked = await lockedKey()
    const lock = await changePassphrase(locked, secret, passphrase, page.user_id)
    await withPassword(() => api("PATCH", "/key/passphrase", { key_id: locked.key_id, revision: locked.revision, ...lock }))
    forgetRecoveryKey()
}

export async function checkSecretForReset(secret: Secret) {
    const locked = await lockedKey()
    const { key: oldKey } = await openKey(locked, secret, page.user_id)
    await flushAll()
    refuseUnsaved()
    await openAll(oldKey)

    return { locked, oldKey }
}

function refuseUnsaved() {
    if (hasUnsaved()) {
        throw new ApiError(422, { message: ctrans("Some notes are not saved yet. Let them save, or copy what you typed, then try again.") })
    }
}

async function openAll(key: CryptoKey) {
    const { data } = await api<{ data: SealedNote[] }>("GET", "")
    try {
        return await Promise.all(data.map(async (sealed) => ({ sealed, note: await openNote(key, sealed, page.user_id) })))
    } catch {
        throw new ApiError(422, { message: ctrans("One note cannot be opened, so the key cannot be reset.") })
    }
}

export async function resetKey(old: { locked: LockedKey; oldKey: CryptoKey }, locked: NewLockedKey, open: OpenKey, signOutDevices: boolean) {
    const started = generation
    const notes = await Promise.all((await openAll(old.oldKey)).map(async ({ sealed, note }) => ({
        id: sealed.id,
        version: sealed.version + 1,
        ...(await sealNote(open.key, note, locked.key_id, sealed.id, page.user_id, sealed.version + 1)),
    })))
    if (started !== generation) {
        return
    }
    refuseUnsaved()
    isChangingKey = true
    try {
        state.info = await withPassword(() => api<KeyInfo>("POST", "/key/reset", { ...locked, old_key_id: old.locked.key_id, old_revision: old.locked.revision, notes, sign_out_devices: signOutDevices }))
    } finally {
        isChangingKey = false
    }
    state.status = {}
    state.conflicts = {}
    await enterNewKey(open, locked.key_id, started)
}

export async function startOver() {
    const info = await api<KeyInfo>("GET", "/key")
    if (!info.is_open) {
        await askPassword()
    }
    isChangingKey = true
    try {
        await withPassword(() => api("DELETE", "/key", { key_id: info.key_id, delete_all_notes: true }))
    } finally {
        isChangingKey = false
    }
    rememberKey(null)
    lock()
    savers.clear()
    state.flow = null
    state.screen = "first"
    await load()
}

export async function flushAll() {
    await Promise.all([...savers.keys()].map(flush))
}

const sha256 = async (text: string) => toBase64(new Uint8Array(await crypto.subtle.digest("SHA-256", new TextEncoder().encode(text))))

/* Holds only the hash, so what was copied is not kept readable while this waits. */
async function clearClipboard(hash: string) {
    if (!document.hasFocus()) {
        window.addEventListener("focus", () => clearClipboard(hash), { once: true })
        return
    }
    try {
        if ((await sha256(await navigator.clipboard.readText())) === hash) {
            await navigator.clipboard.writeText("")
        }
    } catch {
        /* The browser refused to read the clipboard: it stays as it is. */
    }
}

export async function copyText(text: string, isSecret: boolean) {
    await navigator.clipboard.writeText(text)
    if (!isSecret) {
        return
    }
    const hash = await sha256(text)
    setTimeout(() => clearClipboard(hash), CLEAR_CLIPBOARD_MS)
}

export function newNote(text: string) {
    select(null)
    const id = newNoteId()
    state.items.unshift({ id, version: 0, updatedAt: new Date().toISOString(), note: { title: "", text, secret: false } })
    state.selectedId = id

    return id
}

export function select(id: string | null) {
    const left = state.items.find((item) => item.id === state.selectedId)
    if (left && left.id !== id && left.version === 0 && !savers.has(left.id)) {
        state.items.splice(state.items.indexOf(left), 1)
    }
    state.selectedId = id
}

const saverOf = (id: string) => {
    let saver = savers.get(id)
    if (!saver) {
        const base = state.items.find((item) => item.id === id)?.version ?? 0
        saver = { queue: [], base, sealing: Promise.resolve(), sealingCount: 0, dirty: false, copy: null, inFlight: null, timer: null, conflict: null }
        savers.set(id, saver)
    }

    return saver
}

const isPending = (saver: Saver) => saver.dirty || saver.sealingCount > 0 || saver.queue.length > 0 || !!saver.conflict

const isUnsaved = (saver: Saver | undefined) => !!saver && (isPending(saver) || !!saver.inFlight)

export const hasUnsaved = () => [...savers.values()].some(isUnsaved)

const schedule = (id: string, delay: number) => {
    const saver = saverOf(id)
    if (saver.timer) {
        clearTimeout(saver.timer)
    }
    saver.timer = setTimeout(() => flush(id), delay)
}

export function changed(id: string) {
    const item = state.items.find((entry) => entry.id === id)
    if (!item?.note) {
        return
    }
    item.updatedAt = new Date().toISOString()
    const saver = saverOf(id)
    saver.copy = { ...item.note }
    saver.dirty = true
    if (!saver.conflict) {
        state.status[id] = "saving"
        schedule(id, SAVE_AFTER_MS)
    }
}

/* Key, text and version are taken before the first await: a lock right after this call cannot lose them. */
function seal(id: string, saver: Saver) {
    const key = dataKey
    const under = keyId
    const proof = writeProof
    const note = saver.copy
    if (!key || !under || !proof || !note) {
        return
    }
    saver.dirty = false
    saver.copy = null
    const base = saver.base++
    saver.sealingCount++
    saver.sealing = Promise.all([saver.sealing, sealNote(key, note, under, id, page.user_id, base + 1)])
        .then(([, sealed]) => saver.queue.push({ key_id: under, base_version: base, proof, ...sealed }))
        .finally(() => saver.sealingCount--)
}

export function flush(id: string): Promise<void> {
    const saver = savers.get(id)
    if (!saver || saver.conflict) {
        return Promise.resolve()
    }
    if (saver.inFlight) {
        return saver.inFlight
    }
    if (saver.timer) {
        clearTimeout(saver.timer)
        saver.timer = null
    }
    saver.inFlight = send(id, saver).finally(() => (saver.inFlight = null))

    return saver.inFlight
}

async function send(id: string, saver: Saver) {
    while (savers.get(id) === saver) {
        if (saver.dirty && dataKey && !saver.queue.length) {
            seal(id, saver)
        }
        const payload = saver.queue[0]
        if (!payload) {
            if (!saver.sealingCount) {
                break
            }
            await saver.sealing
            continue
        }
        state.status[id] = "saving"
        try {
            const { proof, ...body } = payload
            const { data } = await api<{ data: SealedNote }>("PUT", `/${id}`, body, keyId === payload.key_id ? writeProof! : proof)
            saved(id, saver, data)
        } catch (error) {
            const status = error instanceof ApiError ? error.status : 0
            const current: SealedNote | null = status === 409 ? (error as ApiError).body.data ?? null : null
            if (current?.nonce === payload.nonce) {
                saved(id, saver, current)
                continue
            }
            if (status === 403 && (await isAnotherKey(payload.key_id))) {
                lock(true)
                return
            }
            const isOurAnswer = status === 409 && (error as ApiError).body.code === "changed"
            if (isOurAnswer && (error as ApiError).body.key_id !== keyId && keyId) {
                lock(true)
            } else if (isOurAnswer) {
                saver.conflict = { server: current }
                state.conflicts[id] = true
                state.status[id] = "failed"
            } else if (status === 422 && (saver.copy || state.items.find((entry) => entry.id === id)?.note)) {
                const item = state.items.find((entry) => entry.id === id)
                saver.queue = []
                saver.base = payload.base_version
                saver.dirty = true
                saver.copy ??= item?.note ? { ...item.note } : null
                state.status[id] = "failed"
                state.saveError[id] = (error as ApiError).message
            } else {
                state.status[id] = status === 403 || status === 422 ? "failed" : "retrying"
                if (status !== 401) {
                    schedule(id, [403, 422, 429].includes(status) ? RETRY_LIMITED_MS : RETRY_MS)
                }
            }
            return
        }
    }
    if (savers.get(id) === saver && !isPending(saver)) {
        savers.delete(id)
    }
}

const isAnotherKey = async (under: string) => {
    const info = await api<KeyInfo>("GET", "/key").catch(() => null)

    return !!info && info.key_id !== under
}

function saved(id: string, saver: Saver, data: SealedNote) {
    saver.queue.shift()
    const item = state.items.find((entry) => entry.id === id)
    if (item) {
        item.version = data.version
    }
    delete state.saveError[id]
    state.status[id] = saver.queue.length || saver.dirty ? "saving" : "saved"
}

async function readNote(key: CryptoKey, sealed: SealedNote): Promise<Item> {
    const note = await openNote(key, sealed, page.user_id).catch(() => null)

    return { id: sealed.id, version: sealed.version, updatedAt: sealed.updated_at ?? "", note }
}

export async function refreshList() {
    const key = dataKey
    if (!key) {
        return
    }
    const { data } = await api<{ data: SealedNote[] }>("GET", "")
    if (dataKey !== key) {
        return
    }
    if (data.some((sealed) => sealed.key_id !== keyId)) {
        await keyMayHaveChanged()
        if (dataKey !== key) {
            return
        }
    }
    const items = await Promise.all(data.map(async (sealed) => {
        const mine = state.items.find((item) => item.id === sealed.id)

        return mine && (mine.version === sealed.version || isUnsaved(savers.get(sealed.id))) ? mine : readNote(key, sealed)
    }))
    /* Typing that aiku does not have yet, still sealed from before a lock. */
    for (const [id, saver] of savers) {
        const payload = saver.queue.at(-1)
        if (!payload || state.items.some((item) => item.id === id)) {
            continue
        }
        const listed = items.findIndex((item) => item.id === id)
        const item = await readNote(key, { id, ...payload, version: payload.base_version + 1, updated_at: new Date().toISOString() })
        item.version = listed < 0 ? saver.queue[0].base_version : items[listed].version
        items.splice(listed < 0 ? 0 : listed, listed < 0 ? 0 : 1, item)
    }
    if (dataKey !== key) {
        return
    }
    const unsent = state.items.filter((mine) => !items.some((item) => item.id === mine.id) && (isUnsaved(savers.get(mine.id)) || mine.id === state.selectedId && mine.version === 0))
    /* A note typed in while the others were being opened keeps what was typed. */
    state.items = [...unsent, ...items.map((item) => (isUnsaved(savers.get(item.id)) && state.items.find((mine) => mine.id === item.id)) || item)]
}

async function noteChanged(id: string, version: number | null) {
    await savers.get(id)?.inFlight
    const key = dataKey
    const item = state.items.find((entry) => entry.id === id)
    if (!key || (version !== null && item && item.version >= version)) {
        return
    }
    const sealed = version === null ? null : (await api<{ data: SealedNote }>("GET", `/${id}`).catch((error) => {
        if (error instanceof ApiError && error.status === 404) {
            return { data: null }
        }
        throw error
    })).data
    const saver = savers.get(id)
    if (dataKey !== key) {
        return
    }
    if (saver && isUnsaved(saver)) {
        if (sealed?.nonce !== saver.queue[0]?.nonce) {
            saver.conflict = { server: sealed }
            state.conflicts[id] = true
            state.status[id] = "failed"
        }
        return
    }
    const at = state.items.findIndex((entry) => entry.id === id)
    if (!sealed) {
        if (at >= 0 && version === null) {
            state.items.splice(at, 1)
        }
        return
    }
    const fresh = await readNote(key, sealed)
    if (dataKey === key && !isUnsaved(savers.get(id))) {
        state.items.splice(at < 0 ? 0 : at, at < 0 ? 0 : 1, fresh)
    }
}

export async function loadNewer(id: string) {
    const saver = savers.get(id)
    const key = dataKey
    if (!saver?.conflict || !key) {
        return
    }
    const server = saver.conflict.server
    const fresh = server ? await readNote(key, server) : null
    const at = state.items.findIndex((item) => item.id === id)
    savers.delete(id)
    delete state.conflicts[id]
    delete state.status[id]
    if (at >= 0) {
        fresh ? state.items.splice(at, 1, fresh) : state.items.splice(at, 1)
    }
}

export async function deleteNote(id: string) {
    const saver = savers.get(id)
    if (saver?.timer) {
        clearTimeout(saver.timer)
    }
    await saver?.inFlight
    const item = state.items.find((entry) => entry.id === id)
    if (!item) {
        return
    }
    if (item.version > 0) {
        try {
            await api("DELETE", `/${id}`, { base_version: item.version }, writeProof!)
        } catch (error) {
            if (error instanceof ApiError && error.status === 403) {
                if (keyId && (await isAnotherKey(keyId))) {
                    lock(true)
                    return
                }
                throw new ApiError(403, { message: ctrans("Not saved.") })
            }
            if (!(error instanceof ApiError) || error.status !== 409 || error.body.code !== "changed") {
                throw error
            }
            /* A note nobody can open has nothing to compare: take the newer version, so Delete works the next time. */
            if (!item.note && error.body.data) {
                item.version = error.body.data.version
                throw error
            }
            saverOf(id).conflict = { server: error.body.data }
            state.conflicts[id] = true
            return
        }
    }
    savers.delete(id)
    delete state.status[id]
    state.items = state.items.filter((entry) => entry.id !== id)
    state.selectedId = null
}

async function keyMayHaveChanged() {
    const info = await api<KeyInfo>("GET", "/key")
    if (!isChangingKey && keyId && info.key_id !== keyId) {
        lock(true)
    }
}

function listen() {
    stopListening()
    echo = new Echo({
        broadcaster: "pusher",
        Pusher,
        key: import.meta.env.VITE_PUSHER_APP_KEY,
        cluster: import.meta.env.VITE_PUSHER_APP_CLUSTER ?? "mt1",
        wsHost: import.meta.env.VITE_PUSHER_HOST ? import.meta.env.VITE_PUSHER_HOST : `ws-${import.meta.env.VITE_PUSHER_APP_CLUSTER}.pusher.com`,
        wsPort: import.meta.env.VITE_PUSHER_PORT ?? 6002,
        wssPort: import.meta.env.VITE_PUSHER_PORT ?? 6002,
        forceTLS: (import.meta.env.VITE_PUSHER_SCHEME ?? "https") === "https",
        enabledTransports: ["ws", "wss"],
        auth: { headers: { "X-XSRF-TOKEN": cookie("XSRF-TOKEN") } },
    })
    echo.private(`grp.personal.${page.user_id}`).listen(".staff-notes-changed", (event: { note_id: string | null; version: number | null; key_changed: boolean }) => {
        if (event.key_changed) {
            keyMayHaveChanged().catch(() => {})
        } else if (event.note_id) {
            noteChanged(event.note_id, event.version).catch(() => {})
        }
    })
    let wasConnected = false
    ;(echo.connector as any).pusher.connection.bind("connected", () => {
        if (wasConnected) {
            refreshList().catch(() => {})
        }
        wasConnected = true
    })
}

function stopListening() {
    echo?.disconnect()
    echo = null
}

/* Drops the key and every readable note at once; what was still being typed is sealed first and sent after. */
export function lock(isKeyChanged = false) {
    for (const [id, saver] of savers) {
        if (isKeyChanged) {
            savers.delete(id)
        } else if (saver.dirty) {
            seal(id, saver)
            saver.sealing.then(() => flush(id)).catch(() => {})
        }
    }
    dataKey = null
    keyId = null
    writeProof = null
    generation++
    stopListening()
    state.items = []
    state.selectedId = null
    state.flow = null
    state.saveError = {}
    forgetRecoveryKey()
    cancelPassword()
    if (isKeyChanged) {
        state.status = {}
        state.conflicts = {}
        state.keyChanged = true
    }
    if (state.screen === "open") {
        state.screen = "locked"
    }
    if (isKeyChanged) {
        load()
    }
}

function signedOut() {
    lock()
    state.screen = "signedOut"
}

const isHoldingSecrets = () => !!dataKey || !!state.flow

function used() {
    if (isHoldingSecrets() && Date.now() - lastUsed > IDLE_MS) {
        lock()
    }
    lastUsed = Date.now()
}

function checkIdle() {
    if (isHoldingSecrets() && Date.now() - lastUsed > IDLE_MS) {
        lock()
    }
}

export function startNotes(data: NotesPageData) {
    page = data
    for (const type of ["pointerdown", "pointermove", "keydown", "input", "wheel", "touchstart"]) {
        window.addEventListener(type, used, { capture: true, passive: true })
    }
    setInterval(checkIdle, 5000)
    window.addEventListener("focus", checkIdle)
    window.addEventListener("pagehide", () => lock())
    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            lock()
        }
    })
    window.addEventListener("beforeunload", (event) => {
        if (hasUnsaved()) {
            event.preventDefault()
        }
    })
    document.addEventListener("visibilitychange", () => {
        if (document.visibilityState === "visible") {
            checkIdle()
            refreshList().catch(() => {})
        }
    })
    load()
}

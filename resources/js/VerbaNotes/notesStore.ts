/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 00:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import { reactive } from "vue"
import Echo from "laravel-echo"
import Pusher from "pusher-js"
import { ctrans } from "@/Composables/useTrans"
import { noteUserInput, unattendedHeaders } from "@/Composables/unattendedTab"
import {
    changePassphrase, newNoteId, openKey, openNote, sealNote, toBase64, RefusedKey, WrongSecret,
    type LockedKey, type NewLockedKey, type OpenKey, type Note, type SealedNote, type Secret,
} from "@/VerbaNotes/noteCrypto"
import { forgetCategories, forgetClosed, refreshCategories } from "@/VerbaNotes/noteCategories"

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
    isHidden: boolean
}

/* A normal note as aiku stores it: the same JSON a hidden note seals, but readable for aiku. */
interface PlainNote {
    id: string
    version: number
    content: string
    updated_at: string | null
}

type Stored = SealedNote | PlainNote

interface HiddenPayload {
    key_id: string
    base_version: number
    nonce: string
    ciphertext: string
    proof: string
}

interface PlainPayload {
    base_version: number
    content: string
}

type Payload = HiddenPayload | PlainPayload

interface Saver {
    isHidden: boolean
    queue: Payload[]
    base: number
    sealing: Promise<unknown>
    sealingCount: number
    dirty: boolean
    copy: Note | null
    inFlight: Promise<void> | null
    timer: ReturnType<typeof setTimeout> | null
    conflict: { server: Stored | null } | null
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
    screen: "loading" as "loading" | "unreachable" | "open" | "signedOut",
    isInHidden: false,
    hidden: "loading" as "loading" | "unreachable" | "first" | "locked" | "open",
    toHide: null as string | null,
    info: null as KeyInfo | null,
    flow: null as Flow | null,
    keyChanged: false,
    askPassword: false,
    items: [] as Item[],
    selectedId: null as string | null,
    status: {} as Record<string, SaveState>,
    saveError: {} as Record<string, string>,
    conflicts: {} as Record<string, boolean>,
    moveError: "",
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
/* Counts what changed here, so a list asked for before a change never replaces it. */
let changes = 0
let usedRecoveryKey: string | null = null
const savers = new Map<string, Saver>()

export class ApiError extends Error {
    constructor(public status: number, public body: any) {
        super(body?.errors ? String(Object.values(body.errors as Record<string, string[]>)[0][0]) : String(body?.message ?? ""))
    }
}

export class Locked extends Error {}

const isSealed = (stored: Stored): stored is SealedNote => "ciphertext" in stored

const isForHidden = (payload: Payload): payload is HiddenPayload => "ciphertext" in payload

const placeOf = (isHidden: boolean) => (isHidden ? "" : "/plain")

const itemOf = (id: string | null, isHidden: boolean) => state.items.find((item) => item.id === id && item.isHidden === isHidden)

export const selectedItem = () => itemOf(state.selectedId, state.isInHidden) ?? null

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
            ...unattendedHeaders(),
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
        await loadHidden()
        throw new Locked()
    }

    return state.info.key
}

export async function load() {
    try {
        void refreshCategories().catch(() => {})
        await refreshList(false)
        if (state.screen !== "signedOut") {
            state.screen = "open"
            listen()
        }
    } catch {
        if (state.screen === "loading") {
            state.screen = "unreachable"
        }
    }
}

export async function loadHidden() {
    try {
        const info = await api<KeyInfo>("GET", "/key")
        state.info = info
        const known = knownKeyId()
        state.keyChanged = !!known && known !== info.key_id
        if (state.hidden !== "open") {
            state.hidden = info.exists || known ? "locked" : "first"
        }
    } catch {
        if (state.hidden === "loading") {
            state.hidden = "unreachable"
        }
    }
}

export async function goTo(isInHidden: boolean) {
    select(null)
    state.isInHidden = isInHidden
    state.flow = null
    if (!isInHidden) {
        state.toHide = null
    } else if (state.hidden !== "open") {
        await loadHidden()
    }
}

export async function startAgain() {
    rememberKey(null)
    state.keyChanged = false
    await startSetup()
}

export async function startSetup() {
    await loadHidden()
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
        if (saver.queue.some((payload) => isForHidden(payload) && payload.key_id !== id)) {
            savers.delete(noteId)
        }
    }
    await flushAll()
    if (dataKey !== key) {
        return
    }
    try {
        await refreshList(true)
    } catch (error) {
        lock()
        state.hidden = "locked"
        throw error
    }
    if (dataKey !== key) {
        return
    }
    state.hidden = "open"
    const waiting = state.toHide
    state.toHide = null
    if (waiting) {
        await move(waiting, true)
    }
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
            await loadHidden()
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
        await loadHidden()
        return
    }
    state.flow = null
    await enter(open, id)
}

export async function newPassphrase(secret: Secret, passphrase: string) {
    try {
        const locked = await lockedKey()
        const lock = await changePassphrase(locked, secret, passphrase, page.user_id)
        await withPassword(() => api("PATCH", "/key/passphrase", { key_id: locked.key_id, revision: locked.revision, ...lock }))
    } catch (error) {
        if (!(await isPassphrase(passphrase))) {
            throw error
        }
    }
    forgetRecoveryKey()
}

/* The change reached aiku and only the answer got lost: the new passphrase already opens the key. */
async function isPassphrase(passphrase: string) {
    try {
        const { key } = await api<KeyInfo>("GET", "/key")
        await openKey(key!, { passphrase }, page.user_id)

        return true
    } catch {
        return false
    }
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
    if ([...savers.values()].some((saver) => saver.isHidden && isUnsaved(saver))) {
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
    if (await isKeyNow(locked.key_id)) {
        await enterNewKey(open, locked.key_id, started)
        return
    }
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
    } catch (error) {
        if (!(await isKeyNow(locked.key_id).catch(() => false))) {
            throw error
        }
    } finally {
        isChangingKey = false
    }
    await enterNewKey(open, locked.key_id, started)
}

/* A reset whose answer got lost did happen: the new words are the right ones, and the old ones open nothing. */
async function isKeyNow(id: string) {
    const info = await api<KeyInfo>("GET", "/key")
    if (info.key_id !== id) {
        return false
    }
    state.info = info

    return true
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
    forgetHiddenSavers()
    state.flow = null
    state.hidden = "first"
    await loadHidden()
}

function forgetHiddenSavers() {
    for (const [id, saver] of savers) {
        if (saver.isHidden) {
            savers.delete(id)
            delete state.status[id]
            delete state.conflicts[id]
        }
    }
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
    state.items.unshift({ id, version: 0, updatedAt: new Date().toISOString(), note: { title: "", text, secret: false }, isHidden: state.isInHidden })
    state.selectedId = id

    return id
}

export function select(id: string | null) {
    const left = selectedItem()
    state.moveError = ""
    if (left && left.id !== id && left.version === 0 && !savers.has(left.id)) {
        state.items.splice(state.items.indexOf(left), 1)
    }
    state.selectedId = id
}

const saverOf = ({ id, version: base, isHidden }: Item) => {
    let saver = savers.get(id)
    if (!saver) {
        saver = { isHidden, queue: [], base, sealing: Promise.resolve(), sealingCount: 0, dirty: false, copy: null, inFlight: null, timer: null, conflict: null }
        savers.set(id, saver)
    }

    return saver
}

const isPending = (saver: Saver) => saver.dirty || saver.sealingCount > 0 || saver.queue.length > 0 || !!saver.conflict

const isUnsaved = (saver: Saver | undefined) => !!saver && (isPending(saver) || !!saver.inFlight)

export const hasUnsaved = () => [...savers.values()].some(isUnsaved)

const schedule = (id: string, delay: number) => {
    const saver = savers.get(id)
    if (!saver) {
        return
    }
    if (saver.timer) {
        clearTimeout(saver.timer)
    }
    saver.timer = setTimeout(() => flush(id), delay)
}

export function changed(id: string) {
    const item = selectedItem()
    if (!item?.note || item.id !== id) {
        return
    }
    item.updatedAt = new Date().toISOString()
    const saver = saverOf(item)
    saver.copy = { ...item.note }
    saver.dirty = true
    if (!saver.conflict) {
        state.status[id] = "saving"
        schedule(id, SAVE_AFTER_MS)
    }
}

/* Key, text and version are taken before the first await: a lock right after this call cannot lose them. */
function seal(id: string, saver: Saver) {
    if (!saver.isHidden) {
        if (saver.copy) {
            saver.queue.push({ base_version: saver.base++, content: JSON.stringify(saver.copy) })
            saver.dirty = false
            saver.copy = null
        }
        return
    }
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

async function put(id: string, payload: Payload, extra: Record<string, number> = {}): Promise<Stored> {
    if (!isForHidden(payload)) {
        return (await api<{ data: PlainNote }>("PUT", `/plain/${id}`, { ...payload, ...extra }, "hidden_base_version" in extra ? writeProof! : undefined)).data
    }
    const { proof, ...body } = payload

    return (await api<{ data: SealedNote }>("PUT", `/${id}`, { ...body, ...extra }, keyId === payload.key_id ? writeProof! : proof)).data
}

/* Our own save whose answer got lost. */
const isSame = (stored: Stored, payload: Payload) =>
    isSealed(stored) ? isForHidden(payload) && stored.nonce === payload.nonce : !isForHidden(payload) && stored.content === payload.content

async function send(id: string, saver: Saver) {
    while (savers.get(id) === saver) {
        if (saver.dirty && (dataKey || !saver.isHidden) && !saver.queue.length) {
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
            saved(id, saver, await put(id, payload))
        } catch (error) {
            const status = error instanceof ApiError ? error.status : 0
            const current: Stored | null = status === 409 ? (error as ApiError).body.data ?? null : null
            if (current && isSame(current, payload)) {
                saved(id, saver, current)
                continue
            }
            if (status === 403 && isForHidden(payload) && (await isAnotherKey(payload.key_id))) {
                lock(true)
                return
            }
            const isOurAnswer = status === 409 && (error as ApiError).body.code === "changed"
            if (isOurAnswer && saver.isHidden && (error as ApiError).body.key_id !== keyId && keyId) {
                lock(true)
            } else if (isOurAnswer) {
                saver.conflict = { server: current }
                state.conflicts[id] = true
                state.status[id] = "failed"
            } else if (status === 422 && (saver.copy || itemOf(id, saver.isHidden)?.note)) {
                const item = itemOf(id, saver.isHidden)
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

function saved(id: string, saver: Saver, data: Stored) {
    saver.queue.shift()
    changes++
    const item = itemOf(id, saver.isHidden)
    if (item) {
        item.version = data.version
    }
    delete state.saveError[id]
    state.status[id] = saver.queue.length || saver.dirty ? "saving" : "saved"
}

function readPlain(content: string): Note {
    const note = JSON.parse(content)

    return { ...note, title: String(note.title ?? ""), text: String(note.text ?? "") }
}

async function readNote(key: CryptoKey | null, stored: Stored): Promise<Item> {
    const isHidden = isSealed(stored)
    const note = !isHidden ? readPlain(stored.content) : key ? await openNote(key, stored, page.user_id).catch(() => null) : null

    return { id: stored.id, version: stored.version, updatedAt: stored.updated_at ?? "", note, isHidden }
}

export async function refreshList(isHidden: boolean): Promise<void> {
    const key = dataKey
    const before = changes
    const isOver = () => (isHidden && dataKey !== key) || state.screen === "signedOut"
    if (isHidden && !key) {
        return
    }
    const { data } = await api<{ data: Stored[] }>("GET", placeOf(isHidden))
    if (isOver()) {
        return
    }
    if (data.some((stored) => isSealed(stored) && stored.key_id !== keyId)) {
        await keyMayHaveChanged()
        if (isOver()) {
            return
        }
    }
    const unsavedOf = (id: string) => savers.get(id)?.isHidden === isHidden && isUnsaved(savers.get(id))
    const items = await Promise.all(data.map(async (stored) => {
        const mine = itemOf(stored.id, isHidden)

        return mine && (mine.version === stored.version || unsavedOf(stored.id)) ? mine : readNote(key, stored)
    }))
    /* Typing that aiku does not have yet, still sealed from before a lock. */
    for (const [id, saver] of savers) {
        const payload = saver.queue.at(-1)
        if (!payload || !isForHidden(payload) || !isHidden || itemOf(id, true)) {
            continue
        }
        const listed = items.findIndex((item) => item.id === id)
        const item = await readNote(key, { id, ...payload, version: payload.base_version + 1, updated_at: new Date().toISOString() })
        item.version = listed < 0 ? saver.queue[0].base_version : items[listed].version
        items.splice(listed < 0 ? 0 : listed, listed < 0 ? 0 : 1, item)
    }
    if (isOver()) {
        return
    }
    if (changes !== before) {
        return refreshList(isHidden)
    }
    const here = state.items.filter((mine) => mine.isHidden === isHidden)
    const unsent = here.filter((mine) => !items.some((item) => item.id === mine.id) && (unsavedOf(mine.id) || (mine.id === state.selectedId && mine.version === 0)))
    /* A note typed in while the others were being opened keeps what was typed. */
    state.items = [
        ...state.items.filter((mine) => mine.isHidden !== isHidden),
        ...unsent,
        ...items.map((item) => (unsavedOf(item.id) && here.find((mine) => mine.id === item.id)) || item),
    ]
}

async function refreshAll() {
    void refreshCategories().catch(() => {})
    await Promise.all([refreshList(false), refreshList(true)])
}

async function noteChanged(id: string, version: number | null, isHidden: boolean) {
    await savers.get(id)?.inFlight
    const key = dataKey
    const isOver = () => (isHidden && dataKey !== key) || state.screen === "signedOut"
    const item = itemOf(id, isHidden)
    if ((isHidden && !key) || (version !== null && item && item.version >= version)) {
        return
    }
    const sealed = version === null ? null : (await api<{ data: Stored }>("GET", `${placeOf(isHidden)}/${id}`).catch((error) => {
        if (error instanceof ApiError && error.status === 404) {
            return { data: null }
        }
        throw error
    })).data
    const saver = savers.get(id)
    if (isOver()) {
        return
    }
    if (saver?.isHidden === isHidden && isUnsaved(saver)) {
        const sent = saver.queue[0]
        if (!sealed || !sent || !isSame(sealed, sent)) {
            saver.conflict = { server: sealed }
            state.conflicts[id] = true
            state.status[id] = "failed"
        }
        return
    }
    const at = state.items.findIndex((entry) => entry.id === id && entry.isHidden === isHidden)
    if (!sealed) {
        if (at >= 0 && version === null) {
            state.items.splice(at, 1)
            changes++
        }
        return
    }
    const fresh = await readNote(key, sealed)
    if (!isOver() && !isUnsaved(savers.get(id))) {
        const now = state.items.findIndex((entry) => entry.id === id && entry.isHidden === isHidden)
        state.items.splice(now < 0 ? 0 : now, now < 0 ? 0 : 1, fresh)
        changes++
    }
}

export async function loadNewer(id: string) {
    const saver = savers.get(id)
    const key = dataKey
    if (!saver?.conflict || (saver.isHidden && !key)) {
        return
    }
    const server = saver.conflict.server
    const fresh = server ? await readNote(key, server) : null
    const at = state.items.findIndex((item) => item.id === id && item.isHidden === saver.isHidden)
    savers.delete(id)
    delete state.conflicts[id]
    delete state.status[id]
    if (at >= 0) {
        fresh ? state.items.splice(at, 1, fresh) : state.items.splice(at, 1)
    }
}

export async function deleteNote(id: string) {
    const isHidden = state.isInHidden
    const saver = savers.get(id)
    if (saver?.timer) {
        clearTimeout(saver.timer)
    }
    await saver?.inFlight
    if (saver?.queue.length && !saver.conflict) {
        await flush(id)
    }
    const item = itemOf(id, isHidden)
    if (!item) {
        return
    }
    /* Its first save may have reached aiku: only removed here, the note would come back. */
    if (item.version === 0 && saver?.queue.length && !saver.conflict) {
        throw new ApiError(422, { message: ctrans("Not saved. Trying again.") })
    }
    if (item.version > 0) {
        try {
            await api("DELETE", `${placeOf(item.isHidden)}/${id}`, { base_version: item.version }, item.isHidden ? writeProof! : undefined)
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
            saverOf(item).conflict = { server: error.body.data }
            state.conflicts[id] = true
            return
        }
    }
    savers.delete(id)
    delete state.status[id]
    state.items = state.items.filter((entry) => entry.id !== id || entry.isHidden !== isHidden)
    changes++
    if (state.selectedId === id) {
        state.selectedId = null
    }
}

/* aiku takes the note out of one place and puts it in the other in one step. When that is refused, nothing has moved. */
async function moveNote(id: string, toHidden: boolean) {
    const item = itemOf(id, !toHidden)
    const key = dataKey
    if (!item?.note || !key || !keyId || !writeProof) {
        return
    }
    await flush(id)
    if (isUnsaved(savers.get(id))) {
        throw new ApiError(422, { message: ctrans("Not saved. Trying again.") })
    }
    /* Closed first, so nothing can be typed in it on the way. */
    state.selectedId = null
    const note = { ...item.note }
    const version = item.version + 1
    const under = { key_id: keyId, proof: writeProof }
    const payload: Payload = toHidden
        ? { ...under, base_version: 0, ...(await sealNote(key, note, keyId, id, page.user_id, version)) }
        : { base_version: 0, content: JSON.stringify(note) }
    try {
        await put(id, payload, { [toHidden ? "plain_base_version" : "hidden_base_version"]: item.version })
    } catch (error) {
        await refreshAll().catch(() => {})
        if (!itemOf(id, toHidden)) {
            throw error instanceof ApiError && error.status === 409 ? new ApiError(409, { message: ctrans("This note changed on another device.") }) : error
        }
    }
    changes++
    delete state.status[id]
    const isThere = !!itemOf(id, toHidden)
    state.items = state.items.filter((entry) => entry.id !== id || entry.isHidden === toHidden)
    if (!isThere && (!toHidden || dataKey === key)) {
        state.items.unshift({ ...item, note, version, isHidden: toHidden })
    }
}

const move = (id: string, toHidden: boolean) => moveNote(id, toHidden).catch((error) => (state.moveError = errorText(error)))

export async function hideNote(id: string) {
    if (state.hidden === "open") {
        await move(id, true)
        return
    }
    await flush(id)
    await goTo(true)
    state.toHide = id
}

export const unhideNote = (id: string) => move(id, false)

async function keyMayHaveChanged() {
    const info = await api<KeyInfo>("GET", "/key")
    if (!isChangingKey && keyId && info.key_id !== keyId) {
        lock(true)
    }
}

function listen() {
    if (echo) {
        return
    }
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
    echo.private(`grp.personal.${page.user_id}`).listen(".staff-notes-changed", (event: { note_id: string | null; version: number | null; key_changed: boolean; plain: boolean; categories?: boolean }) => {
        if (event.key_changed) {
            keyMayHaveChanged().catch(() => {})
        } else if (event.categories) {
            refreshCategories().catch(() => {})
        } else if (event.note_id) {
            noteChanged(event.note_id, event.version, !event.plain).catch(() => {})
        }
    })
    let wasConnected = false
    ;(echo.connector as any).pusher.connection.bind("connected", () => {
        if (wasConnected) {
            refreshAll().catch(() => {})
        }
        wasConnected = true
    })
}

function stopListening() {
    echo?.disconnect()
    echo = null
}

/* Drops the key and every readable hidden note at once; normal notes stay open. What was still being typed is sealed first and sent after. */
export function lock(isKeyChanged = false) {
    for (const [id, saver] of savers) {
        if (saver.isHidden && !isKeyChanged && saver.dirty) {
            seal(id, saver)
            saver.sealing.then(() => flush(id)).catch(() => {})
        }
    }
    dataKey = null
    keyId = null
    writeProof = null
    generation++
    if (state.isInHidden) {
        state.selectedId = null
    }
    state.items = state.items.filter((item) => !item.isHidden)
    state.flow = null
    state.toHide = null
    forgetRecoveryKey()
    cancelPassword()
    if (isKeyChanged) {
        forgetHiddenSavers()
        state.keyChanged = true
    }
    if (state.hidden === "open") {
        state.hidden = "locked"
    }
    if (isKeyChanged) {
        loadHidden()
    }
}

function signedOut() {
    lock()
    stopListening()
    forgetCategories()
    forgetClosed()
    state.items = []
    state.selectedId = null
    state.screen = "signedOut"
}

const isHoldingSecrets = () => !!dataKey || !!state.flow

function used() {
    noteUserInput()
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
    window.addEventListener("pagehide", () => {
        flushAll()
        lock()
    })
    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            window.location.reload()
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
            refreshAll().catch(() => {})
        }
    })
    load()
}

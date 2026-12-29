import { invoke } from "@tauri-apps/api/core"
import { reactive } from "vue"
import { ApiError, apiRequest } from "../api/http"
import { t } from "../i18n"
import { forgetCategories, refreshCategories } from "./categories"

/** The same behaviour as resources/js/VerbaNotes/notesStore.ts. Only the data key is elsewhere: in Rust, which seals and opens. */

export interface Note {
    [other: string]: unknown
    title: string
    text: string
}

export interface SealedNote {
    id: string
    key_id: string
    version: number
    nonce: string
    ciphertext: string
    updated_at: string | null
}

interface PlainNote {
    id: string
    version: number
    content: string
    updated_at: string | null
}

type Stored = SealedNote | PlainNote

export interface Item {
    id: string
    version: number
    updatedAt: string
    note: Note | null
    isHidden: boolean
    revision: number
}

interface HiddenPayload {
    key_id: string
    base_version: number
    nonce: string
    ciphertext: string
    write_proof: string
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

const SAVE_AFTER_MS = 1000
const RETRY_MS = 5000
const RETRY_LIMITED_MS = 30_000
const WAIT_FOR_SAVE_MS = 2000

export const state = reactive({
    isInHidden: false,
    toHide: null as string | null,
    items: [] as Item[],
    selectedId: null as string | null,
    status: {} as Record<string, SaveState>,
    saveError: {} as Record<string, string>,
    conflicts: {} as Record<string, boolean>,
    moveError: "",
})

/** Stands for the key that Rust holds. A new object at every unlock, so work begun under an earlier one is seen to be over. */
let held: { keyId: string, proof: string } | null = null
let revisions = 0
let changes = 0
const savers = new Map<string, Saver>()

const events = { onLocked: () => {}, onKeyChanged: () => {} }

export function whenStoreNeeds(handlers: typeof events) {
    Object.assign(events, handlers)
}

export const isUnlocked = () => !!held

const isSealed = (stored: Stored): stored is SealedNote => "ciphertext" in stored
const isForHidden = (payload: Payload): payload is HiddenPayload => "ciphertext" in payload
const pathOf = (isHidden: boolean, id = "") => `verba/notes${isHidden ? "" : "/plain"}${id ? `/${id}` : ""}`
const itemOf = (id: string | null, isHidden: boolean) => state.items.find((item) => item.id === id && item.isHidden === isHidden)

export const selectedItem = () => itemOf(state.selectedId, state.isInHidden) ?? null

const refusal = (status: number, message: string) => new ApiError(status, { message })

const ULID_LETTERS = "0123456789abcdefghjkmnpqrstvwxyz"

function newNoteId() {
    let time = Date.now()
    let head = ""
    for (let place = 0; place < 10; place++) {
        head = ULID_LETTERS[time % 32] + head
        time = Math.floor(time / 32)
    }
    return head + [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => ULID_LETTERS[byte % 32]).join("")
}

export function newNote(text: string) {
    select(null)
    const id = newNoteId()
    state.items.unshift({ id, version: 0, updatedAt: new Date().toISOString(), note: { title: "", text, secret: false }, isHidden: state.isInHidden, revision: revisions++ })
    state.selectedId = id
}

export function select(id: string | null) {
    const left = selectedItem()
    state.moveError = ""
    if (left && left.id !== id && left.version === 0 && !savers.has(left.id)) {
        state.items.splice(state.items.indexOf(left), 1)
    }
    state.selectedId = id
}

function saverOf({ id, version: base, isHidden }: Item) {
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
export const hasUnsavedHidden = () => [...savers.values()].some((saver) => saver.isHidden && isUnsaved(saver))

function schedule(id: string, delay: number) {
    const saver = savers.get(id)
    if (!saver) {
        return
    }
    if (saver.timer) {
        clearTimeout(saver.timer)
    }
    saver.timer = setTimeout(() => void flush(id), delay)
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

function seal(id: string, saver: Saver) {
    const note = saver.copy
    if (!note) {
        return
    }
    if (!saver.isHidden) {
        saver.queue.push({ base_version: saver.base++, content: JSON.stringify(note) })
        saver.dirty = false
        saver.copy = null
        return
    }
    if (!held) {
        return
    }
    saver.dirty = false
    saver.copy = null
    const base = saver.base++
    saver.sealingCount++
    saver.sealing = invoke<Omit<HiddenPayload, "base_version">>("notes_seal", { noteId: id, version: base + 1, plain: JSON.stringify(note) })
        .then(
            (sealed) => void saver.queue.push({ ...sealed, base_version: base }),
            (error) => {
                saver.base = base
                saver.copy ??= note
                saver.dirty = true
                if (error === "locked") {
                    events.onLocked()
                }
            },
        )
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

export async function flushAll() {
    await Promise.all([...savers.keys()].map(flush))
}

/** Before leaving or signing out: what can be saved in a moment is saved. */
export const flushSoon = () => Promise.race([flushAll().catch(() => undefined), new Promise((resolve) => setTimeout(resolve, WAIT_FOR_SAVE_MS))])

async function put(id: string, payload: Payload, extra: Record<string, number> = {}): Promise<Stored> {
    if (!isForHidden(payload)) {
        const headers: Record<string, string> = "hidden_base_version" in extra ? { "X-Notes-Proof": held?.proof ?? "" } : {}
        return (await apiRequest<{ data: PlainNote }>("PUT", pathOf(false, id), { ...payload, ...extra }, headers)).data
    }
    const { write_proof: proof, ...body } = payload
    return (await apiRequest<{ data: SealedNote }>("PUT", pathOf(true, id), { ...body, ...extra }, { "X-Notes-Proof": proof })).data
}

const isSame = (stored: Stored, payload: Payload) =>
    isSealed(stored) ? isForHidden(payload) && stored.nonce === payload.nonce : !isForHidden(payload) && stored.content === payload.content

const presentKeyId = () => apiRequest<{ key_id: string | null }>("GET", "verba/notes/key").then((info) => info.key_id)

const isAnotherKey = (under: string) => presentKeyId().then((id) => id !== under, () => false)

async function send(id: string, saver: Saver) {
    while (savers.get(id) === saver) {
        if (saver.dirty && (held || !saver.isHidden) && !saver.queue.length && !saver.sealingCount) {
            seal(id, saver)
        }
        const payload = saver.queue[0]
        if (!payload) {
            if (!saver.sealingCount) {
                break
            }
            await saver.sealing
            if (saver.dirty && !saver.queue.length) {
                schedule(id, RETRY_MS)
                return
            }
            continue
        }
        state.status[id] = "saving"
        try {
            saved(id, saver, await put(id, payload))
        } catch (error) {
            const status = error instanceof ApiError ? error.status : 0
            const body = (error instanceof ApiError ? error.body : {}) as { code?: string, key_id?: string | null, data?: Stored | null }
            const current = status === 409 ? body.data ?? null : null
            if (current && isSame(current, payload)) {
                saved(id, saver, current)
                continue
            }
            if (status === 403 && isForHidden(payload) && (await isAnotherKey(payload.key_id))) {
                events.onKeyChanged()
                return
            }
            const isOurAnswer = status === 409 && body.code === "changed"
            if (isOurAnswer && saver.isHidden && held && body.key_id !== held.keyId) {
                events.onKeyChanged()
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

function parse(plain: string | null): Note | null {
    try {
        const note = JSON.parse(plain ?? "")
        return { ...note, title: String(note.title ?? ""), text: String(note.text ?? "") }
    } catch {
        return null
    }
}

async function readNotes(stored: Stored[]): Promise<Item[]> {
    const sealed = stored.filter(isSealed)
    const opened = sealed.length ? await invoke<(string | null)[]>("notes_open", { notes: sealed }) : []
    return stored.map((one) => ({
        id: one.id,
        version: one.version,
        updatedAt: one.updated_at ?? "",
        note: parse(isSealed(one) ? opened[sealed.indexOf(one)] : one.content),
        isHidden: isSealed(one),
        revision: revisions++,
    }))
}

export async function refreshList(isHidden: boolean): Promise<void> {
    const under = held
    const before = changes
    const isOver = () => isHidden && held !== under
    if (isHidden && !under) {
        return
    }
    const { data } = await apiRequest<{ data: Stored[] }>("GET", pathOf(isHidden))
    if (isOver()) {
        return
    }
    if (under && data.some((stored) => isSealed(stored) && stored.key_id !== under.keyId)) {
        await keyMayHaveChanged()
        if (isOver()) {
            return
        }
    }
    const unsavedOf = (id: string) => savers.get(id)?.isHidden === isHidden && isUnsaved(savers.get(id))
    const keep = (stored: Stored) => {
        const mine = itemOf(stored.id, isHidden)
        return mine && (mine.version === stored.version || unsavedOf(stored.id)) ? mine : null
    }
    const fresh = await readNotes(data.filter((stored) => !keep(stored)))
    const items = data.map((stored) => fresh.find((item) => item.id === stored.id) ?? keep(stored)).filter((item) => !!item)
    for (const [id, saver] of savers) {
        const payload = saver.queue.at(-1)
        if (!payload || !isForHidden(payload) || !isHidden || itemOf(id, true)) {
            continue
        }
        const listed = items.findIndex((item) => item.id === id)
        const [item] = await readNotes([{ ...payload, id, version: payload.base_version + 1, updated_at: new Date().toISOString() }])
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
    state.items = [
        ...state.items.filter((mine) => mine.isHidden !== isHidden),
        ...unsent,
        ...items.map((item) => (unsavedOf(item.id) && here.find((mine) => mine.id === item.id)) || item),
    ]
}

export async function refreshAll() {
    await Promise.all([refreshList(false), refreshList(true), refreshCategories().catch(() => undefined)])
}

export async function noteChanged(id: string, version: number | null, isHidden: boolean) {
    await savers.get(id)?.inFlight
    const under = held
    const isOver = () => isHidden && held !== under
    const item = itemOf(id, isHidden)
    if ((isHidden && !under) || (version !== null && item && item.version >= version)) {
        return
    }
    const stored =
        version === null
            ? null
            : await apiRequest<{ data: Stored }>("GET", pathOf(isHidden, id)).then(
                  ({ data }) => data,
                  (error) => {
                      if (error instanceof ApiError && error.status === 404) {
                          return null
                      }
                      throw error
                  },
              )
    if (isOver()) {
        return
    }
    const saver = savers.get(id)
    if (saver?.isHidden === isHidden && isUnsaved(saver)) {
        const sent = saver.queue[0]
        if (!stored || !sent || !isSame(stored, sent)) {
            saver.conflict = { server: stored }
            state.conflicts[id] = true
            state.status[id] = "failed"
        }
        return
    }
    const indexNow = () => state.items.findIndex((entry) => entry.id === id && entry.isHidden === isHidden)
    if (!stored) {
        if (indexNow() >= 0 && version === null) {
            state.items.splice(indexNow(), 1)
            changes++
        }
        return
    }
    const [fresh] = await readNotes([stored])
    if (!isOver() && !isUnsaved(savers.get(id))) {
        const now = indexNow()
        state.items.splice(now < 0 ? 0 : now, now < 0 ? 0 : 1, fresh)
        changes++
    }
}

export async function loadNewer(id: string) {
    const saver = savers.get(id)
    if (!saver?.conflict || (saver.isHidden && !held)) {
        return
    }
    const server = saver.conflict.server
    const fresh = server ? (await readNotes([server]))[0] : null
    const at = state.items.findIndex((item) => item.id === id && item.isHidden === saver.isHidden)
    savers.delete(id)
    delete state.conflicts[id]
    delete state.status[id]
    if (at >= 0) {
        state.items.splice(at, 1, ...(fresh ? [fresh] : []))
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
    if (item.version === 0 && saver?.queue.length && !saver.conflict) {
        throw refusal(422, t("Not saved. Trying again."))
    }
    if (item.version > 0) {
        if (isHidden && !held) {
            throw "locked"
        }
        try {
            const headers: Record<string, string> = isHidden ? { "X-Notes-Proof": held?.proof ?? "" } : {}
            await apiRequest("DELETE", pathOf(isHidden, id), { base_version: item.version }, headers)
        } catch (error) {
            if (!(error instanceof ApiError)) {
                throw error
            }
            const body = error.body as { code?: string, data?: Stored | null }
            if (error.status === 403) {
                if (held && (await isAnotherKey(held.keyId))) {
                    events.onKeyChanged()
                    return
                }
                throw refusal(422, t("Not saved."))
            }
            if (error.status !== 409 || body.code !== "changed") {
                throw error
            }
            if (!item.note && body.data) {
                item.version = body.data.version
                throw error
            }
            saverOf(item).conflict = { server: body.data ?? null }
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

async function moveNote(id: string, toHidden: boolean) {
    const item = itemOf(id, !toHidden)
    const under = held
    if (!item?.note || !under) {
        return
    }
    await flush(id)
    if (isUnsaved(savers.get(id))) {
        throw refusal(422, t("Not saved. Trying again."))
    }
    state.selectedId = null
    const note = { ...item.note }
    const version = item.version + 1
    const plain = JSON.stringify(note)
    const payload: Payload = toHidden
        ? { ...(await invoke<Omit<HiddenPayload, "base_version">>("notes_seal", { noteId: id, version, plain })), base_version: 0 }
        : { base_version: 0, content: plain }
    try {
        await put(id, payload, { [toHidden ? "plain_base_version" : "hidden_base_version"]: item.version })
    } catch (error) {
        await refreshAll().catch(() => undefined)
        if (!itemOf(id, toHidden)) {
            throw error instanceof ApiError && error.status === 409 ? refusal(422, t("This note changed on another device.")) : error
        }
    }
    changes++
    delete state.status[id]
    const isThere = !!itemOf(id, toHidden)
    state.items = state.items.filter((entry) => entry.id !== id || entry.isHidden === toHidden)
    if (!isThere && (!toHidden || held === under)) {
        state.items.unshift({ ...item, note, version, isHidden: toHidden, revision: revisions++ })
    }
}

export async function move(id: string, toHidden: boolean) {
    try {
        await moveNote(id, toHidden)
    } catch (error) {
        state.moveError = error instanceof ApiError && error.status === 422 ? error.message : t("That did not work. Try again.")
    }
}

/** Rust holds the key now. */
export async function enter(keyId: string) {
    const { write_proof: proof } = await invoke<{ write_proof: string }>("notes_write_proof")
    const mine = { keyId, proof }
    held = mine
    for (const [id, saver] of savers) {
        if (saver.queue.some((payload) => isForHidden(payload) && payload.key_id !== keyId)) {
            forgetSaver(id)
        }
    }
    const typedBeforeTheLock = [...savers].filter(([, saver]) => saver.isHidden && saver.dirty && !saver.sealingCount)
    typedBeforeTheLock.forEach(([id, saver]) => seal(id, saver))
    await Promise.all(typedBeforeTheLock.map(([, saver]) => saver.sealing))
    await flushAll()
    if (held === mine) {
        await refreshList(true)
    }
    const waiting = state.toHide
    if (held === mine && waiting) {
        state.toHide = null
        await move(waiting, true)
    }
}

async function keyMayHaveChanged() {
    const id = await presentKeyId()
    if (held && id !== held.keyId) {
        events.onKeyChanged()
    }
}

function forgetSaver(id: string) {
    const saver = savers.get(id)
    if (saver?.timer) {
        clearTimeout(saver.timer)
    }
    savers.delete(id)
    delete state.status[id]
    delete state.saveError[id]
    delete state.conflicts[id]
}

export function forgetHiddenSavers() {
    for (const [id, saver] of savers) {
        if (saver.isHidden) {
            forgetSaver(id)
        }
    }
}

/** Seals what was still being typed, then drops the key and every readable hidden note. Normal notes stay. Typing that could not be sealed, because Rust had already dropped the key, waits for the next unlock. */
export async function lock() {
    const waiting: Promise<unknown>[] = []
    for (const [id, saver] of savers) {
        if (saver.isHidden) {
            if (saver.dirty && !saver.sealingCount) {
                seal(id, saver)
            }
            waiting.push(saver.sealing)
        }
    }
    dropReadable()
    await Promise.all(waiting)
    await invoke("notes_lock").catch(() => undefined)
    for (const [id, saver] of savers) {
        if (saver.isHidden) {
            if (saver.queue.length) {
                void flush(id)
            } else if (!saver.dirty) {
                forgetSaver(id)
            }
        }
    }
}

export function dropReadable() {
    held = null
    if (state.isInHidden) {
        state.selectedId = null
    }
    state.items = state.items.filter((item) => !item.isHidden)
    state.toHide = null
}

export function forgetEverything() {
    forgetCategories()
    dropReadable()
    ;[...savers.keys()].forEach(forgetSaver)
    state.items = []
    state.selectedId = null
}

import { invoke } from "@tauri-apps/api/core"
import { reactive } from "vue"
import { ApiError, apiRequest } from "../api/http"

export interface Note {
    [other: string]: unknown
    title: string
    text: string
    secret: boolean
}

export interface SealedNote {
    id: string
    key_id: string
    version: number
    nonce: string
    ciphertext: string
    updated_at: string | null
}

export interface Row {
    id: string
    version: number
    note: Note | null
    updatedAt: string
    revision: number
    isDirty: boolean
    isSaved: boolean
}

interface Outgoing {
    key_id: string
    base_version: number
    nonce: string
    ciphertext: string
    write_proof: string
}

const SAVE_AFTER_MS = 1000
const RETRY_AFTER_MS = 5000
const WAIT_FOR_SAVE_MS = 2000

export const rows = reactive<Row[]>([])
export const outbox = reactive(new Map<string, Outgoing>())
export const conflicts = reactive(new Map<string, SealedNote | null>())
export const failed = reactive(new Set<string>())
export const refused = reactive(new Map<string, string>())
export const lost = reactive(new Set<string>())

const sentNonces = new Map<string, Set<string>>()
const inFlight = new Map<string, { body: Outgoing, done: Promise<void> }>()
const timers = new Map<string, ReturnType<typeof setTimeout>>()
const retries = new Map<string, ReturnType<typeof setTimeout>>()

const events = { onLocked: () => {}, onKeyChanged: () => {} }

export function whenStoreNeeds(handlers: typeof events) {
    Object.assign(events, handlers)
}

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

export const rowOf = (id: string) => rows.find((row) => row.id === id)

export const hasUnsaved = (id: string) => !!rowOf(id)?.isDirty || outbox.has(id) || inFlight.has(id)

export const isAnythingUnsent = () => outbox.size > 0 || rows.some((row) => row.isDirty)

function parse(plain: string | null): Note | null {
    try {
        const note = JSON.parse(plain ?? "")
        return { ...note, title: String(note.title ?? ""), text: String(note.text ?? ""), secret: !!note.secret }
    } catch {
        return null
    }
}

async function open(sealed: SealedNote[]) {
    const plain = await invoke<(string | null)[]>("notes_open", { notes: sealed })
    return plain.map(parse)
}

const asSealed = (id: string, body: Outgoing): SealedNote => ({ id, key_id: body.key_id, version: body.base_version + 1, nonce: body.nonce, ciphertext: body.ciphertext, updated_at: null })

export function createNote(text: string): Row {
    const row: Row = { id: newNoteId(), version: 0, note: { title: "", text, secret: false }, updatedAt: new Date().toISOString(), revision: 0, isDirty: false, isSaved: false }
    rows.unshift(row)
    return rows[0]
}

export function edited(row: Row) {
    row.isDirty = true
    lost.delete(row.id)
    row.updatedAt = new Date().toISOString()
    refused.delete(row.id)
    clearTimeout(timers.get(row.id))
    timers.set(row.id, setTimeout(() => void save(row.id), SAVE_AFTER_MS))
}

async function seal(id: string) {
    const row = rowOf(id)
    if (!row?.note || !row.isDirty) {
        return
    }
    const sending = inFlight.get(id)
    const base = sending ? sending.body.base_version + 1 : row.version
    row.isDirty = false
    try {
        const sealed = await invoke<Omit<Outgoing, "base_version">>("notes_seal", { noteId: id, version: base + 1, plain: JSON.stringify(row.note) })
        outbox.set(id, { ...sealed, base_version: base })
    } catch (error) {
        row.isDirty = true
        if (error === "locked") {
            events.onLocked()
        }
        throw error
    }
}

async function save(id: string) {
    clearTimeout(timers.get(id))
    if (inFlight.has(id)) {
        return
    }
    await seal(id).then(() => push(id), () => undefined)
}

async function isStillTheKey(keyId: string) {
    return (await apiRequest<{ key_id: string | null }>("GET", "verba/notes/key")).key_id === keyId
}

const resume = (id: string) => (rowOf(id)?.isDirty ? save(id) : push(id))

function retryLater(id: string) {
    clearTimeout(retries.get(id))
    retries.set(id, setTimeout(() => void resume(id), RETRY_AFTER_MS))
}

function push(id: string): Promise<void> {
    const running = inFlight.get(id)
    if (running) {
        return running.done
    }
    const queued = outbox.get(id)
    if (!queued || conflicts.has(id) || refused.has(id)) {
        return Promise.resolve()
    }
    const body: Outgoing = { ...queued }
    const sent = sentNonces.get(id) ?? new Set<string>()
    sentNonces.set(id, sent.add(body.nonce))
    let isAccepted = false

    const accept = (data: SealedNote) => {
        isAccepted = true
        if (outbox.get(id)?.nonce === body.nonce) {
            outbox.delete(id)
        }
        const row = rowOf(id)
        if (row) {
            row.version = data.version
            row.updatedAt = data.updated_at ?? row.updatedAt
            row.isSaved = true
        }
    }

    const done = (async () => {
        try {
            const { write_proof: proof, ...note } = body
            accept((await apiRequest<{ data: SealedNote }>("PUT", `verba/notes/${id}`, note, { "X-Notes-Proof": proof })).data)
            failed.delete(id)
        } catch (error) {
            if (error instanceof ApiError && error.status === 409) {
                failed.delete(id)
                const answer = error.body as { key_id?: string | null, data?: SealedNote | null }
                if (answer.key_id !== body.key_id) {
                    conflicts.set(id, answer.data ?? null)
                    events.onKeyChanged()
                } else if (answer.data?.nonce === body.nonce) {
                    accept(answer.data)
                } else if (answer.data && sent.has(answer.data.nonce)) {
                    const row = rowOf(id)
                    if (row) {
                        row.version = answer.data.version
                        row.isDirty = true
                        outbox.delete(id)
                        setTimeout(() => void save(id))
                    }
                } else {
                    conflicts.set(id, answer.data ?? null)
                }
            } else if (error instanceof ApiError && error.status === 422) {
                refused.set(id, error.message)
            } else if (error instanceof ApiError && error.status === 403) {
                const isSameKey = await isStillTheKey(body.key_id).catch(() => null)
                if (isSameKey === null) {
                    failed.add(id)
                    retryLater(id)
                } else if (isSameKey) {
                    failed.delete(id)
                    refused.set(id, "")
                } else {
                    failed.add(id)
                    events.onKeyChanged()
                }
            } else {
                failed.add(id)
                retryLater(id)
            }
        }
    })().finally(() => {
        inFlight.delete(id)
        if (isAccepted && rowOf(id)?.isDirty) {
            void save(id)
        } else if (isAccepted && outbox.has(id)) {
            void push(id)
        }
    })
    inFlight.set(id, { body, done })
    return done
}

const within = (work: Promise<unknown>) => Promise.race([work.catch(() => undefined), new Promise((resolve) => setTimeout(resolve, WAIT_FOR_SAVE_MS))])

export async function sealEverything() {
    timers.forEach(clearTimeout)
    timers.clear()
    await within(Promise.all([...inFlight.values()].map((sending) => sending.done)))
    for (const row of [...rows]) {
        await seal(row.id).catch(() => undefined)
    }
}

export const sendEverything = () => within(Promise.all([...outbox.keys()].map(push)))

export function markUnaccepted() {
    for (const row of rows) {
        if (hasUnsaved(row.id)) {
            lost.add(row.id)
        }
    }
}

export function dropUnderOtherKeys(keyId: string) {
    for (const [id, body] of outbox) {
        if (body.key_id !== keyId) {
            forgetQueued(id)
            lost.add(id)
        }
    }
}

export function dropReadable() {
    timers.forEach(clearTimeout)
    timers.clear()
    rows.splice(0)
}

export function forgetEverything() {
    dropReadable()
    retries.forEach(clearTimeout)
    retries.clear()
    outbox.clear()
    conflicts.clear()
    failed.clear()
    refused.clear()
    lost.clear()
    sentNonces.clear()
}

export async function loadNotes() {
    const { data } = await apiRequest<{ data: SealedNote[] }>("GET", "verba/notes")
    const all = [...data]
    for (const id of outbox.keys()) {
        if (!all.some((sealed) => sealed.id === id)) {
            all.push(asSealed(id, outbox.get(id)!))
        }
    }
    const toOpen = all.map((sealed) => {
        const queued = outbox.get(sealed.id)
        return queued ? { ...asSealed(sealed.id, queued), updated_at: sealed.updated_at } : sealed
    })
    const notes = await open(toOpen)
    const next = toOpen.map((sealed, index): Row => {
        const existing = rowOf(sealed.id)
        const queued = outbox.get(sealed.id)
        const version = queued ? queued.base_version : sealed.version
        if (existing && (hasUnsaved(sealed.id) || conflicts.has(sealed.id) || existing.version === version)) {
            return existing
        }
        return { id: sealed.id, version, note: notes[index], updatedAt: sealed.updated_at ?? new Date().toISOString(), revision: (existing?.revision ?? -1) + 1, isDirty: false, isSaved: false }
    })
    const localOnly = rows.filter((row) => (row.version === 0 || hasUnsaved(row.id)) && !next.some((other) => other.id === row.id))
    rows.splice(0, rows.length, ...localOnly, ...next)
    outbox.forEach((_, id) => void push(id))
}

function replaceWith(id: string, sealed: SealedNote, note: Note | null) {
    const row = rowOf(id)
    const next: Row = { id, version: sealed.version, note, updatedAt: sealed.updated_at ?? new Date().toISOString(), revision: (row?.revision ?? -1) + 1, isDirty: false, isSaved: false }
    if (row) {
        rows.splice(rows.indexOf(row), 1, next)
    } else {
        rows.unshift(next)
    }
}

const removeRow = (id: string) => {
    const index = rows.findIndex((row) => row.id === id)
    if (index >= 0) {
        rows.splice(index, 1)
    }
}

export async function changedElsewhere(id: string, version: number | null) {
    const row = rowOf(id)
    const sending = inFlight.get(id)
    if (version !== null && (row?.version === version || (sending && sending.body.base_version + 1 === version))) {
        return
    }
    if (version === null) {
        if (row && !hasUnsaved(id)) {
            removeRow(id)
        }
        return
    }
    if (row && hasUnsaved(id)) {
        return
    }
    const { data } = await apiRequest<{ data: SealedNote }>("GET", `verba/notes/${id}`)
    const [note] = await open([data])
    if (!hasUnsaved(id)) {
        replaceWith(id, data, note)
    }
}

function forgetQueued(id: string) {
    clearTimeout(timers.get(id))
    clearTimeout(retries.get(id))
    outbox.delete(id)
    conflicts.delete(id)
    failed.delete(id)
    refused.delete(id)
}

export async function loadNewer(id: string) {
    const newer = conflicts.get(id)
    const [note] = newer ? await open([newer]) : [null]
    forgetQueued(id)
    if (newer) {
        replaceWith(id, newer, note)
    } else {
        removeRow(id)
    }
}

export async function deleteNote(row: Row) {
    clearTimeout(timers.get(row.id))
    const wasDirty = row.isDirty
    row.isDirty = false
    await inFlight.get(row.id)?.done
    if (row.version > 0) {
        const { key_id: keyId, write_proof: proof } = await invoke<{ key_id: string, write_proof: string }>("notes_write_proof")
        try {
            await apiRequest("DELETE", `verba/notes/${row.id}`, { base_version: row.version }, { "X-Notes-Proof": proof })
        } catch (error) {
            if (error instanceof ApiError && error.status === 409) {
                conflicts.set(row.id, (error.body as { data?: SealedNote | null }).data ?? null)
                return
            }
            row.isDirty = wasDirty
            if (error instanceof ApiError && error.status === 403 && !(await isStillTheKey(keyId).catch(() => true))) {
                setTimeout(events.onKeyChanged)
                return
            }
            if (wasDirty) {
                edited(row)
            }
            throw error
        }
    }
    forgetQueued(row.id)
    removeRow(row.id)
}

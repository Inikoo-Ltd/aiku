/*
 * Author: aqordeon <dev@aw-advantage.com>
 * Created: Fri, 02 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Inikoo Ltd
 */

import axios from "axios"
import type { StaffMessage } from "@/Stores/staff-messaging"

const DATABASE = "staff-chat-cache"
const DATABASE_VERSION = 2
const STORE = "cache"
const LEGACY_PREFIX = "staff-chat-cache:"
const MAX_MESSAGES_PER_CHAT = 50
const MAX_CHATS = 20
const MAX_SLACK_CHANNELS = 50
const LIFETIME_MS = 7 * 24 * 60 * 60 * 1000
const HOME_LIFETIME_MS = 12 * 60 * 60 * 1000

type CacheKind = "chat" | "slack" | "list" | "home"
type StoredEntry = { saved_at: number; iv: Uint8Array; data: ArrayBuffer }
type IndexEntry = { id: string; saved_at: number }

const entryKey = (userId: number, kind: CacheKind, id: string) => `${userId}:${kind}:${id}`
const indexKey = (userId: number, kind: CacheKind) => `${userId}:${kind}-index`
const userRange = (userId: number) => IDBKeyRange.bound(`${userId}:`, `${userId}:￿`)
const isFresh = (savedAt: number, lifetime = LIFETIME_MS) => Date.now() - savedAt < lifetime
const hasDatabase = () => typeof indexedDB !== "undefined" && !!globalThis.crypto?.subtle

const fromBase64 = (text: string) => Uint8Array.from(atob(text), (character) => character.charCodeAt(0))

let encryptionKey: Promise<CryptoKey | null> | null = null

const cacheEncryptionKey = (): Promise<CryptoKey | null> => {
    if (!globalThis.crypto?.subtle) return Promise.resolve(null)

    encryptionKey ??= axios.get(route("grp.chat.staff.cache_key"))
        .then(({ data }) => crypto.subtle.importKey("raw", fromBase64(data.key), "AES-GCM", false, ["encrypt", "decrypt"]))
        .catch(() => {
            encryptionKey = null
            return null
        })

    return encryptionKey
}

let database: Promise<IDBDatabase> | null = null

const openDatabase = (): Promise<IDBDatabase> => {
    database ??= new Promise<IDBDatabase>((resolve, reject) => {
        const request = indexedDB.open(DATABASE, DATABASE_VERSION)
        request.onupgradeneeded = () => {
            const upgrading = request.result
            if (upgrading.objectStoreNames.contains("slack")) upgrading.deleteObjectStore("slack")
            if (!upgrading.objectStoreNames.contains(STORE)) upgrading.createObjectStore(STORE)
        }
        request.onsuccess = () => {
            request.result.onversionchange = () => {
                request.result.close()
                database = null
            }
            resolve(request.result)
        }
        request.onerror = () => reject(request.error)
    }).catch((error) => {
        database = null
        throw error
    })

    return database
}

const inTransaction = async <T>(mode: IDBTransactionMode, run: (store: IDBObjectStore, done: (value: T) => void) => void): Promise<T | undefined> => {
    try {
        const opened = await openDatabase()

        return await new Promise<T>((resolve, reject) => {
            const transaction = opened.transaction(STORE, mode)
            let result: T
            transaction.oncomplete = () => resolve(result)
            transaction.onerror = () => reject(transaction.error)
            transaction.onabort = () => reject(transaction.error)
            run(transaction.objectStore(STORE), (value) => (result = value))
        })
    } catch {
        return undefined
    }
}

const forgetEntry = (userId: number, kind: CacheKind, id: string) =>
    inTransaction("readwrite", (store) => {
        store.delete(entryKey(userId, kind, id))
        const indexRequest = store.get(indexKey(userId, kind))
        indexRequest.onsuccess = () => {
            if (Array.isArray(indexRequest.result)) store.put(indexRequest.result.filter((entry: IndexEntry) => entry.id !== id), indexKey(userId, kind))
        }
    })

const readEntry = async <T>(userId: number, kind: CacheKind, id: string, lifetime = LIFETIME_MS): Promise<T | null> => {
    if (!hasDatabase()) return null

    const [stored, key] = await Promise.all([
        inTransaction<StoredEntry | undefined>("readonly", (store, done) => {
            const request = store.get(entryKey(userId, kind, id))
            request.onsuccess = () => done(request.result)
        }),
        cacheEncryptionKey(),
    ])
    if (!stored?.iv || !stored.data) return null
    if (!isFresh(stored.saved_at, lifetime)) {
        forgetEntry(userId, kind, id)
        return null
    }
    if (!key) return null

    try {
        const plain = await crypto.subtle.decrypt({ name: "AES-GCM", iv: stored.iv }, key, stored.data)
        return JSON.parse(new TextDecoder().decode(plain))
    } catch {
        forgetEntry(userId, kind, id)
        return null
    }
}

const writeEntry = async (userId: number, kind: CacheKind, id: string, value: unknown, keep?: number) => {
    if (!hasDatabase()) return

    const key = await cacheEncryptionKey()
    if (!key) return

    const iv = crypto.getRandomValues(new Uint8Array(12))
    const data = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, new TextEncoder().encode(JSON.stringify(value)))
    const savedAt = Date.now()

    await inTransaction("readwrite", (store) => {
        store.put({ saved_at: savedAt, iv, data } satisfies StoredEntry, entryKey(userId, kind, id))
        if (!keep) return

        const indexRequest = store.get(indexKey(userId, kind))
        indexRequest.onsuccess = () => {
            const previous: IndexEntry[] = Array.isArray(indexRequest.result) ? indexRequest.result : []
            const index = [{ id, saved_at: savedAt }, ...previous.filter((entry) => entry.id !== id && isFresh(entry.saved_at))]
            const kept = index.slice(0, keep)
            previous.filter((entry) => !kept.some((stays) => stays.id === entry.id)).forEach((entry) => store.delete(entryKey(userId, kind, entry.id)))
            store.put(kept, indexKey(userId, kind))
        }
    })
}

const forgetLegacyLocalStorage = () => {
    try {
        Object.keys(localStorage)
            .filter((key) => key.startsWith(LEGACY_PREFIX))
            .forEach((key) => localStorage.removeItem(key))
    } catch { }
}

export const readCachedChat = async (userId: number, ulid: string): Promise<StaffMessage[] | null> => {
    const messages = await readEntry<StaffMessage[]>(userId, "chat", ulid)
    return Array.isArray(messages) ? messages : null
}

export const writeCachedChat = (userId: number, ulid: string, messages: StaffMessage[]) =>
    writeEntry(userId, "chat", ulid, messages.filter((message) => !message.client_status).slice(-MAX_MESSAGES_PER_CHAT), MAX_CHATS)

export const removeCachedChat = (userId: number, ulid: string) => {
    forgetEntry(userId, "chat", ulid)
}

export const readCachedHome = <T>(userId: number): Promise<T | null> => readEntry<T>(userId, "home", "", HOME_LIFETIME_MS)

export const writeCachedHome = (userId: number, home: unknown) => writeEntry(userId, "home", "", home)

export const readCachedList = <T>(userId: number, name: string): Promise<T | null> => readEntry<T>(userId, "list", name)

export const writeCachedList = (userId: number, name: string, list: unknown) => writeEntry(userId, "list", name, list)

export const readCachedSlackChannel = <T>(userId: number, channelId: number): Promise<T | null> => readEntry<T>(userId, "slack", String(channelId))

export const writeCachedSlackChannel = (userId: number, channelId: number, view: unknown) =>
    writeEntry(userId, "slack", String(channelId), view, MAX_SLACK_CHANNELS)

/** Drops what has gone stale and, when something is still cached, fetches the key early so the first chat opened decrypts at once. */
export const pruneCachedChats = (userId: number) => {
    forgetLegacyLocalStorage()
    if (!hasDatabase()) return

    inTransaction<boolean>("readwrite", (store, done) => {
        let hasFresh = false
        done(false)
        const cursorRequest = store.openCursor(userRange(userId))
        cursorRequest.onsuccess = () => {
            const cursor = cursorRequest.result
            if (!cursor) {
                done(hasFresh)
                return
            }
            const entry = cursor.value as StoredEntry | IndexEntry[]
            if (!Array.isArray(entry) && entry?.saved_at) {
                if (isFresh(entry.saved_at)) hasFresh = true
                else cursor.delete()
            }
            cursor.continue()
        }
    }).then((hasFresh) => {
        if (hasFresh) cacheEncryptionKey()
    })
}

export const clearCachedChats = () => {
    encryptionKey = null
    database?.then((opened) => opened.close()).catch(() => undefined)
    database = null
    try {
        indexedDB.deleteDatabase(DATABASE)
    } catch { }
    forgetLegacyLocalStorage()
}

/*
 * Author: aqordeon <dev@aw-advantage.com>
 * Created: Fri, 02 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Inikoo Ltd
 */

import axios from "axios"
import type { StaffMessage } from "@/Stores/staff-messaging"

const CACHE_PREFIX = "staff-chat-cache:"
const MAX_MESSAGES_PER_CHAT = 50
const MAX_CHATS = 20
const LIFETIME_MS = 7 * 24 * 60 * 60 * 1000

type EncryptedChat = { saved_at: number; iv: string; data: string }
type CacheIndexEntry = { ulid: string; saved_at: number }

const chatKey = (userId: number, ulid: string) => `${CACHE_PREFIX}${userId}:${ulid}`
const indexKey = (userId: number) => `${CACHE_PREFIX}${userId}:index`

const toBase64 = (bytes: ArrayBuffer | Uint8Array) => btoa(String.fromCharCode(...new Uint8Array(bytes)))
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

const readJson = <T>(key: string): T | null => {
    try {
        return JSON.parse(localStorage.getItem(key) ?? "null")
    } catch {
        return null
    }
}

const readIndex = (userId: number): CacheIndexEntry[] => {
    const index = readJson<CacheIndexEntry[]>(indexKey(userId))
    return Array.isArray(index) ? index : []
}

const writeIndex = (userId: number, index: CacheIndexEntry[]) => {
    try {
        localStorage.setItem(indexKey(userId), JSON.stringify(index))
    } catch { }
}

const isFresh = (savedAt: number) => Date.now() - savedAt < LIFETIME_MS

export const readCachedChat = async (userId: number, ulid: string): Promise<StaffMessage[] | null> => {
    const cached = readJson<EncryptedChat>(chatKey(userId, ulid))
    if (!cached?.iv || !cached.data || !isFresh(cached.saved_at)) return null

    const key = await cacheEncryptionKey()
    if (!key) return null

    try {
        const plain = await crypto.subtle.decrypt({ name: "AES-GCM", iv: fromBase64(cached.iv) }, key, fromBase64(cached.data))
        const messages = JSON.parse(new TextDecoder().decode(plain))
        return Array.isArray(messages) ? messages : null
    } catch {
        removeCachedChat(userId, ulid)
        return null
    }
}

export const writeCachedChat = async (userId: number, ulid: string, messages: StaffMessage[]) => {
    const key = await cacheEncryptionKey()
    if (!key) return

    const settled = messages.filter((message) => !message.client_status).slice(-MAX_MESSAGES_PER_CHAT)
    const iv = crypto.getRandomValues(new Uint8Array(12))
    const encrypted = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, new TextEncoder().encode(JSON.stringify(settled)))
    const savedAt = Date.now()

    const index = [{ ulid, saved_at: savedAt }, ...readIndex(userId).filter((entry) => entry.ulid !== ulid)]
    index.slice(MAX_CHATS).forEach((entry) => localStorage.removeItem(chatKey(userId, entry.ulid)))

    try {
        localStorage.setItem(chatKey(userId, ulid), JSON.stringify({ saved_at: savedAt, iv: toBase64(iv), data: toBase64(encrypted) }))
        writeIndex(userId, index.slice(0, MAX_CHATS))
    } catch {
        clearCachedChats()
    }
}

const HOME_LIFETIME_MS = 12 * 60 * 60 * 1000
const homeKey = (userId: number) => `${CACHE_PREFIX}${userId}:home`

export const readCachedHome = async <T>(userId: number): Promise<T | null> => {
    const cached = readJson<EncryptedChat>(homeKey(userId))
    if (!cached?.iv || !cached.data) return null
    if (Date.now() - cached.saved_at >= HOME_LIFETIME_MS) {
        try {
            localStorage.removeItem(homeKey(userId))
        } catch { }
        return null
    }

    const key = await cacheEncryptionKey()
    if (!key) return null

    try {
        const plain = await crypto.subtle.decrypt({ name: "AES-GCM", iv: fromBase64(cached.iv) }, key, fromBase64(cached.data))
        return JSON.parse(new TextDecoder().decode(plain))
    } catch {
        try {
            localStorage.removeItem(homeKey(userId))
        } catch { }
        return null
    }
}

export const writeCachedHome = async (userId: number, home: unknown) => {
    const key = await cacheEncryptionKey()
    if (!key) return

    const iv = crypto.getRandomValues(new Uint8Array(12))
    const encrypted = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, new TextEncoder().encode(JSON.stringify(home)))

    try {
        localStorage.setItem(homeKey(userId), JSON.stringify({ saved_at: Date.now(), iv: toBase64(iv), data: toBase64(encrypted) }))
    } catch { }
}

const listKey = (userId: number, name: string) => `${CACHE_PREFIX}${userId}:list:${name}`

const forgetList = (userId: number, name: string) => {
    try {
        localStorage.removeItem(listKey(userId, name))
    } catch { }
}

export const readCachedList = async <T>(userId: number, name: string): Promise<T | null> => {
    const cached = readJson<EncryptedChat>(listKey(userId, name))
    if (!cached?.iv || !cached.data) return null
    if (!isFresh(cached.saved_at)) {
        forgetList(userId, name)
        return null
    }

    const key = await cacheEncryptionKey()
    if (!key) return null

    try {
        const plain = await crypto.subtle.decrypt({ name: "AES-GCM", iv: fromBase64(cached.iv) }, key, fromBase64(cached.data))
        return JSON.parse(new TextDecoder().decode(plain))
    } catch {
        forgetList(userId, name)
        return null
    }
}

export const writeCachedList = async (userId: number, name: string, list: unknown) => {
    const key = await cacheEncryptionKey()
    if (!key) return

    const iv = crypto.getRandomValues(new Uint8Array(12))
    const encrypted = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, new TextEncoder().encode(JSON.stringify(list)))

    try {
        localStorage.setItem(listKey(userId, name), JSON.stringify({ saved_at: Date.now(), iv: toBase64(iv), data: toBase64(encrypted) }))
    } catch { }
}

const MAX_SLACK_CHANNELS = 50
const SLACK_DATABASE = "staff-chat-cache"
const SLACK_STORE = "slack"
type StoredSlackChannel = { saved_at: number; iv: Uint8Array; data: ArrayBuffer }
type SlackIndexEntry = { id: number; saved_at: number }

const slackKey = (userId: number, channelId: number) => `${userId}:${channelId}`
const slackIndexKey = (userId: number) => `${userId}:index`

let slackDatabase: Promise<IDBDatabase> | null = null

const openSlackDatabase = (): Promise<IDBDatabase> => {
    slackDatabase ??= new Promise<IDBDatabase>((resolve, reject) => {
        const request = indexedDB.open(SLACK_DATABASE, 1)
        request.onupgradeneeded = () => request.result.createObjectStore(SLACK_STORE)
        request.onsuccess = () => resolve(request.result)
        request.onerror = () => reject(request.error)
    }).catch((error) => {
        slackDatabase = null
        throw error
    })

    return slackDatabase
}

const slackTransaction = async <T>(mode: IDBTransactionMode, run: (store: IDBObjectStore, done: (value: T) => void) => void): Promise<T | undefined> => {
    try {
        const database = await openSlackDatabase()

        return await new Promise<T>((resolve, reject) => {
            const transaction = database.transaction(SLACK_STORE, mode)
            let result: T
            transaction.oncomplete = () => resolve(result)
            transaction.onerror = () => reject(transaction.error)
            transaction.onabort = () => reject(transaction.error)
            run(transaction.objectStore(SLACK_STORE), (value) => (result = value))
        })
    } catch {
        return undefined
    }
}

const forgetLocalSlackChannels = (userId: number) => {
    try {
        Object.keys(localStorage)
            .filter((key) => key.startsWith(`${CACHE_PREFIX}${userId}:slack:`) || key === `${CACHE_PREFIX}${userId}:slack-index`)
            .forEach((key) => localStorage.removeItem(key))
    } catch { }
}

export const readCachedSlackChannel = async <T>(userId: number, channelId: number): Promise<T | null> => {
    if (typeof indexedDB === "undefined") return null

    const [cached, key] = await Promise.all([
        slackTransaction<StoredSlackChannel | undefined>("readonly", (store, done) => {
            const request = store.get(slackKey(userId, channelId))
            request.onsuccess = () => done(request.result)
        }),
        cacheEncryptionKey(),
    ])
    if (!cached?.iv || !cached.data || !isFresh(cached.saved_at) || !key) return null

    try {
        const plain = await crypto.subtle.decrypt({ name: "AES-GCM", iv: cached.iv }, key, cached.data)
        return JSON.parse(new TextDecoder().decode(plain))
    } catch {
        slackTransaction("readwrite", (store) => store.delete(slackKey(userId, channelId)))
        return null
    }
}

export const writeCachedSlackChannel = async (userId: number, channelId: number, view: unknown) => {
    if (typeof indexedDB === "undefined") return

    const key = await cacheEncryptionKey()
    if (!key) return

    const iv = crypto.getRandomValues(new Uint8Array(12))
    const data = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, new TextEncoder().encode(JSON.stringify(view)))
    const savedAt = Date.now()

    await slackTransaction("readwrite", (store) => {
        const indexRequest = store.get(slackIndexKey(userId))
        indexRequest.onsuccess = () => {
            const previous: SlackIndexEntry[] = Array.isArray(indexRequest.result) ? indexRequest.result : []
            const index = [{ id: channelId, saved_at: savedAt }, ...previous.filter((entry) => entry.id !== channelId && isFresh(entry.saved_at))]
            previous.filter((entry) => !index.slice(0, MAX_SLACK_CHANNELS).some((kept) => kept.id === entry.id)).forEach((entry) => store.delete(slackKey(userId, entry.id)))
            store.put({ saved_at: savedAt, iv, data } satisfies StoredSlackChannel, slackKey(userId, channelId))
            store.put(index.slice(0, MAX_SLACK_CHANNELS), slackIndexKey(userId))
        }
    })
}

export const removeCachedChat = (userId: number, ulid: string) => {
    try {
        localStorage.removeItem(chatKey(userId, ulid))
        writeIndex(userId, readIndex(userId).filter((entry) => entry.ulid !== ulid))
    } catch { }
}

export const pruneCachedChats = (userId: number) => {
    forgetLocalSlackChannels(userId)
    const index = readIndex(userId)
    if (index.some((entry) => isFresh(entry.saved_at))) cacheEncryptionKey()

    const stale = index.filter((entry) => !isFresh(entry.saved_at))
    if (!stale.length) return

    stale.forEach((entry) => localStorage.removeItem(chatKey(userId, entry.ulid)))
    writeIndex(userId, index.filter((entry) => isFresh(entry.saved_at)))
}

export const clearCachedChats = () => {
    encryptionKey = null
    slackDatabase?.then((database) => database.close()).catch(() => undefined)
    slackDatabase = null
    try {
        indexedDB.deleteDatabase(SLACK_DATABASE)
    } catch { }
    try {
        Object.keys(localStorage)
            .filter((key) => key.startsWith(CACHE_PREFIX))
            .forEach((key) => localStorage.removeItem(key))
    } catch { }
}

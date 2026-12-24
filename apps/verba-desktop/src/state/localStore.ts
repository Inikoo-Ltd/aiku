import { invoke } from "@tauri-apps/api/core"
import type { Message, SlackMessage } from "../api/types"
import { sealText, unseal } from "../session/localVault"

const SWITCHED_OFF_KEY = "verba.store.off"
const KEPT_PER_CHAT = 200

let openFor: number | null = null
let lastWork: Promise<unknown> = Promise.resolve()

const isSwitchedOff = () => localStorage.getItem(SWITCHED_OFF_KEY) === "1"

const report = (what: string, error: unknown) => void invoke("report_problem", { message: `[store] ${what}: ${String((error as Error)?.message ?? error)}` }).catch(() => undefined)

export async function openLocalStore(userId: number) {
    openFor = null
    if (isSwitchedOff() || !userId) {
        return
    }
    try {
        await invoke("store_open", { userId })
        openFor = userId
    } catch (error) {
        report("open", error)
    }
}

export async function eraseLocalStore(userId: number) {
    openFor = null
    if (!userId) {
        return
    }
    await lastWork
    await invoke("store_erase", { userId }).catch((error) => report("erase", error))
}

function inOrder<T>(work: () => Promise<T>): Promise<T> {
    const result = lastWork.then(work)
    lastWork = result.catch(() => undefined)
    return result
}

interface StoredValue {
    id: number
    value: unknown
}

interface StoreOptions {
    forgetBetween?: [number, number]
    forgetAll?: boolean
    onlyIfStored?: boolean
}

const DESK_PREFIX = "slack:"

export const deskKeyOf = (channelId: number) => `${DESK_PREFIX}${channelId}`

export const channelIdOf = (chat: string) => (chat.startsWith(DESK_PREFIX) ? Number(chat.slice(DESK_PREFIX.length)) : null)

export function slackOrderOf(ts: string): number {
    const [seconds, fraction = ""] = ts.split(".")
    return Number(seconds + fraction.slice(0, 6).padEnd(6, "0"))
}

const readRows = (userId: number, chat: string, limit: number) => invoke<{ id: number, sealed: string }[]>("store_read", { userId, chat, limit })

async function readStored<T>(chat: string): Promise<T[]> {
    const userId = openFor
    if (!userId) {
        return []
    }
    try {
        return await inOrder(async () => {
            const values = await Promise.all((await readRows(userId, chat, KEPT_PER_CHAT)).map((row) => unseal<T>(row.sealed)))
            if (values.some((value) => !value)) {
                await invoke("store_forget_chat", { userId, chat })
                return []
            }
            return values as T[]
        })
    } catch (error) {
        report("read", error)
        return []
    }
}

async function writeStored(chat: string, values: StoredValue[], optionsOf: (userId: number) => Promise<StoreOptions> | StoreOptions) {
    const userId = openFor
    if (!userId) {
        return
    }
    const kept = [...values].sort((first, second) => first.id - second.id).slice(-KEPT_PER_CHAT).map(({ id, value }) => ({ id, text: JSON.stringify(value) }))
    try {
        await inOrder(async () => {
            if (openFor !== userId) {
                return
            }
            const options = await optionsOf(userId)
            if (!kept.length && !options.forgetAll && !options.forgetBetween) {
                return
            }
            const stored = options.onlyIfStored ? new Set((await readRows(userId, chat, KEPT_PER_CHAT)).map((row) => row.id)) : null
            const wanted = stored ? kept.filter(({ id }) => stored.has(id)) : kept
            if (stored && !wanted.length) {
                return
            }
            const rows = await Promise.all(wanted.map(async ({ id, text }) => ({ id, sealed: await sealText(text) })))
            if (openFor === userId) {
                await invoke("store_write", { userId, chat, rows, forgetBetween: options.forgetBetween ?? null, forgetAll: options.forgetAll ?? null })
            }
        })
    } catch (error) {
        report("write", error)
    }
}

const messageValues = (messages: Message[]): StoredValue[] => messages.filter((message) => message.id > 0 && !message.local_state).map((message) => ({ id: message.id, value: message }))

const slackValues = (messages: SlackMessage[]): StoredValue[] => messages.filter((message) => message.id > 0 && !message.local_state).map((message) => ({ id: slackOrderOf(message.ts), value: message }))

const writeNewest = (chat: string, values: StoredValue[], isWholeChat: boolean) =>
    writeStored(chat, values, async (userId) => {
        const oldest = Math.min(...values.map((value) => value.id))
        const isConnected = !isWholeChat && ((await readRows(userId, chat, 1))[0]?.id ?? 0) >= oldest
        return isConnected ? { forgetBetween: [oldest, Number.MAX_SAFE_INTEGER] } : { forgetAll: true }
    })

export const readStoredMessages = async (ulid: string) => (await readStored<Message>(ulid)).filter((message) => message.conversation_ulid === ulid)

export const readStoredDesk = (channelId: number) => readStored<SlackMessage>(deskKeyOf(channelId))

export const storeMessages = (ulid: string, messages: Message[], options: StoreOptions = {}) => writeStored(ulid, messageValues(messages), () => options)

export const storeDeskMessages = (channelId: number, messages: SlackMessage[], options: StoreOptions = {}) => writeStored(deskKeyOf(channelId), slackValues(messages), () => options)

export const storeNewestMessages = (ulid: string, messages: Message[], isWholeChat: boolean) => writeNewest(ulid, messageValues(messages), isWholeChat)

export const storeNewestDeskMessages = (channelId: number, messages: SlackMessage[], isWholeChat: boolean) => writeNewest(deskKeyOf(channelId), slackValues(messages), isWholeChat)

export async function markStoredChatOpened(chat: string) {
    const userId = openFor
    if (userId) {
        await invoke("store_opened", { userId, chat }).catch((error) => report("opened", error))
    }
}

export const localStoreUser = () => openFor

export async function readPreference(key: string): Promise<string | null> {
    const userId = openFor
    if (!userId) {
        return null
    }
    return invoke<string | null>("store_get_preference", { userId, key }).catch((error) => {
        report("read preference", error)
        return null
    })
}

export async function writePreference(key: string, value: string) {
    const userId = openFor
    if (userId) {
        await invoke("store_set_preference", { userId, key, value }).catch((error) => report("write preference", error))
    }
}

async function isStoredAfter(userId: number, chat: string, time: number) {
    const newest = (await readRows(userId, chat, 1))[0]
    const message = newest ? await unseal<Message>(newest.sealed) : null
    return !message || Date.parse(message.created_at ?? "") > time
}

export async function forgetStoredChatsExcept(isKept: (chat: string) => boolean, listReachesBackTo: number | null = null) {
    const userId = openFor
    if (!userId) {
        return
    }
    try {
        await inOrder(async () => {
            for (const chat of await invoke<string[]>("store_chats", { userId })) {
                if (!isKept(chat) && (listReachesBackTo === null || await isStoredAfter(userId, chat, listReachesBackTo))) {
                    await invoke("store_forget_chat", { userId, chat })
                }
            }
        })
    } catch (error) {
        report("forget", error)
    }
}

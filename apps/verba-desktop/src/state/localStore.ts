import { invoke } from "@tauri-apps/api/core"
import type { Message } from "../api/types"
import { seal, unseal } from "../session/localVault"

const SWITCHED_OFF_KEY = "verba.store.off"
const READ_LIMIT = 200

let openFor: number | null = null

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
    await invoke("store_erase", { userId }).catch((error) => report("erase", error))
}

const storable = (message: Message) => message.id > 0 && !message.local_state

export async function readStoredMessages(ulid: string): Promise<Message[]> {
    const userId = openFor
    if (!userId) {
        return []
    }
    try {
        const rows = await invoke<{ id: number, sealed: string }[]>("store_read", { userId, chat: ulid, limit: READ_LIMIT })
        const messages = await Promise.all(rows.map((row) => unseal<Message>(row.sealed)))
        if (messages.some((message) => !message)) {
            await invoke("store_forget_chat", { userId, chat: ulid })
            return []
        }
        return (messages as Message[]).filter((message) => message.conversation_ulid === ulid)
    } catch (error) {
        report("read", error)
        return []
    }
}

export async function storeMessages(ulid: string, messages: Message[], options: { forgetBetween?: [number, number], forgetAll?: boolean } = {}) {
    const userId = openFor
    if (!userId) {
        return
    }
    try {
        const rows = await Promise.all(messages.filter(storable).map(async (message) => ({ id: message.id, sealed: await seal(message) })))
        if (!rows.length && !options.forgetAll && !options.forgetBetween) {
            return
        }
        await invoke("store_write", { userId, chat: ulid, rows, forgetBetween: options.forgetBetween ?? null, forgetAll: options.forgetAll ?? null })
    } catch (error) {
        report("write", error)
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

export async function forgetStoredChat(ulid: string) {
    const userId = openFor
    if (userId) {
        await invoke("store_forget_chat", { userId, chat: ulid }).catch((error) => report("forget", error))
    }
}

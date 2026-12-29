import { invoke } from "@tauri-apps/api/core"

const LOOK_EVERY_MS = 15_000
const SETTLING_MS = 120_000

let sleptMs: number | null = null
let wokeAt: number | null = null

async function noticeSleep() {
    const total = await invoke<number>("computer_slept_ms").catch(() => sleptMs)
    if (total === null) {
        return
    }
    if (sleptMs !== null && total > sleptMs) {
        wokeAt = Date.now()
    }
    sleptMs = total
}

export async function hasJustWoken() {
    await noticeSleep()
    return wokeAt !== null && Date.now() - wokeAt < SETTLING_MS
}

void noticeSleep()
setInterval(() => void noticeSleep(), LOOK_EVERY_MS)

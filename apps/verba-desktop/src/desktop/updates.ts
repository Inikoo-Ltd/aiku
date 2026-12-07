import { relaunch } from "@tauri-apps/plugin-process"
import { check, type Update } from "@tauri-apps/plugin-updater"
import { reactive } from "vue"
import { currentBearerToken } from "../api/http"
import { appKey } from "../config"

const CHECK_EVERY_MS = 6 * 60 * 60 * 1000
const FIRST_CHECK_AFTER_MS = 20 * 1000

export const updates = reactive({
    available: null as null | { version: string, notes: string },
    isInstalling: false,
    downloaded: 0,
    total: 0,
    problem: null as string | null,
    isDismissed: false,
})

let pending: Update | null = null
let timer: ReturnType<typeof setInterval> | undefined

async function checkForUpdate() {
    const token = currentBearerToken()
    if (import.meta.env.DEV || !token || updates.isInstalling) {
        return
    }
    try {
        const update = await check({ headers: { "X-Aiku-App-Key": appKey, "Authorization": `Bearer ${token}`, "Accept": "application/json" }, timeout: 30_000 })
        if (update && update.version !== updates.available?.version) {
            pending = update
            updates.available = { version: update.version, notes: update.body ?? "" }
            updates.isDismissed = false
        }
    } catch {
        return
    }
}

export function startUpdateChecks() {
    clearInterval(timer)
    setTimeout(() => void checkForUpdate(), FIRST_CHECK_AFTER_MS)
    timer = setInterval(() => void checkForUpdate(), CHECK_EVERY_MS)
}

export async function installUpdate() {
    if (!pending || updates.isInstalling) {
        return
    }
    updates.isInstalling = true
    updates.problem = null
    updates.downloaded = 0
    updates.total = 0
    try {
        await pending.downloadAndInstall((event) => {
            if (event.event === "Started") {
                updates.total = event.data.contentLength ?? 0
            } else if (event.event === "Progress") {
                updates.downloaded += event.data.chunkLength
            }
        })
        await relaunch()
    } catch {
        updates.problem = "The update could not be installed. Try again later."
        updates.isInstalling = false
    }
}

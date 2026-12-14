import { t } from "../i18n"
import { relaunch } from "@tauri-apps/plugin-process"
import { check, type Update } from "@tauri-apps/plugin-updater"
import { reactive } from "vue"
import { currentBearerToken } from "../api/http"
import { appKey } from "../config"

const CHECK_EVERY_MS = 30 * 60 * 1000
const CHECK_ON_FOCUS_AFTER_MS = 10 * 60 * 1000
export const SHOW_AFTER_UPDATE_KEY = "verba.show-after-update"
const FIRST_CHECK_AFTER_MS = 20 * 1000
const DOWNLOAD_TIMEOUT_MS = 30 * 60 * 1000

export const updates = reactive({
    available: null as null | { version: string, notes: string },
    isInstalling: false,
    downloaded: 0,
    total: 0,
    problem: null as string | null,
    isDismissed: false,
    lastCheckedAt: null as Date | null,
    isRequired: false,
})

let pending: Update | null = null
let timer: ReturnType<typeof setInterval> | undefined
let lastCheckStartedAt = 0
let isListeningForFocus = false

export type UpdateCheck = "available" | "current" | "unavailable" | "failed"

export const canCheckForUpdates = !import.meta.env.DEV

async function checkForUpdate(): Promise<UpdateCheck> {
    const token = currentBearerToken()
    if (!canCheckForUpdates || !token) {
        return "unavailable"
    }
    if (updates.isInstalling) {
        return "available"
    }
    lastCheckStartedAt = Date.now()
    try {
        const update = await check({ headers: { "X-Aiku-App-Key": appKey, "Authorization": `Bearer ${token}`, "Accept": "application/json" }, timeout: 30_000 })
        updates.lastCheckedAt = new Date()
        if (!update) {
            return "current"
        }
        if (update.version !== updates.available?.version) {
            pending = update
            updates.available = { version: update.version, notes: update.body ?? "" }
            updates.isDismissed = false
        }
        updates.isRequired = (update.rawJson as { is_required?: boolean } | undefined)?.is_required === true
        if (updates.isRequired) {
            updates.isDismissed = false
        }
        return "available"
    } catch {
        return "failed"
    }
}

export function checkForUpdatesNow() {
    return checkForUpdate()
}

export function startUpdateChecks() {
    clearInterval(timer)
    setTimeout(() => void checkForUpdate(), FIRST_CHECK_AFTER_MS)
    timer = setInterval(() => void checkForUpdate(), CHECK_EVERY_MS)
    if (!isListeningForFocus) {
        isListeningForFocus = true
        window.addEventListener("focus", checkIfDue)
        document.addEventListener("visibilitychange", () => {
            if (document.visibilityState === "visible") {
                checkIfDue()
            }
        })
    }
}

function checkIfDue() {
    if (lastCheckStartedAt && Date.now() - lastCheckStartedAt >= CHECK_ON_FOCUS_AFTER_MS) {
        void checkForUpdate()
    }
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
        localStorage.setItem(SHOW_AFTER_UPDATE_KEY, "1")
        await pending.downloadAndInstall((event) => {
            if (event.event === "Started") {
                updates.total = event.data.contentLength ?? 0
            } else if (event.event === "Progress") {
                updates.downloaded += event.data.chunkLength
            }
        }, { timeout: DOWNLOAD_TIMEOUT_MS })
        await relaunch()
    } catch {
        localStorage.removeItem(SHOW_AFTER_UPDATE_KEY)
        updates.problem = t("The update could not be installed. Try again later.")
        updates.isInstalling = false
    }
}

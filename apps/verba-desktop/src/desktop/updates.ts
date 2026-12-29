import { t } from "../i18n"
import { closeNotes } from "./notesView"
import { invoke } from "@tauri-apps/api/core"
import { resourceDir } from "@tauri-apps/api/path"
import { getCurrentWindow } from "@tauri-apps/api/window"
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
const UPDATE_PROBLEM_KEY = "verba.update-problem"
const UPDATE_PROBLEM_HEADER = "X-Verba-Update-Problem"
const APP_LOCATION_HEADER = "X-Verba-App-Location"

export const updates = reactive({
    available: null as null | { version: string, notes: string },
    isInstalling: false,
    downloaded: 0,
    total: 0,
    problem: null as string | null,
    isDismissed: false,
    lastCheckedAt: null as Date | null,
    isRequired: false,
    isOpenFromDownload: false,
    isDownloadNoticeDismissed: false,
})

let pending: Update | null = null
let downloadedUpdate: Update | null = null
let timer: ReturnType<typeof setInterval> | undefined
let lastCheckStartedAt = 0
let isListeningForFocus = false
let appLocationLookup: Promise<AppLocation> | null = null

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
        const lastProblem = localStorage.getItem(UPDATE_PROBLEM_KEY)
        const headers: Record<string, string> = { "X-Aiku-App-Key": appKey, "Authorization": `Bearer ${token}`, "Accept": "application/json" }
        const where = await appLocation()
        if (where.kind !== "unknown") {
            headers[APP_LOCATION_HEADER] = `${where.kind} ${where.path}`.replace(/[^\x20-\x7E]+/g, " ").slice(0, 300)
        }
        if (lastProblem) {
            headers[UPDATE_PROBLEM_HEADER] = lastProblem
        }
        const update = await check({ headers, timeout: 30_000 })
        if (lastProblem) {
            localStorage.removeItem(UPDATE_PROBLEM_KEY)
        }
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
    void appLocation().then((where) => {
        updates.isOpenFromDownload = isFromDownload(where)
    })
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

interface Unattended {
    mayGoOn: () => Promise<boolean>
    beforeInstall: () => void
}

export const installUpdate = () => install()

/** Installs while nobody is there: asks again after the download, and Verba comes back shown or hidden as it was. */
export const installUpdateUnattended = (mayGoOn: Unattended["mayGoOn"], beforeInstall: Unattended["beforeInstall"]) => install({ mayGoOn, beforeInstall })

async function install(unattended?: Unattended) {
    const update = pending
    if (!update || updates.isInstalling) {
        return
    }
    updates.isInstalling = true
    updates.problem = null
    updates.downloaded = 0
    updates.total = 0
    try {
        if (downloadedUpdate !== update) {
            await update.download((event) => {
                if (event.event === "Started") {
                    updates.total = event.data.contentLength ?? 0
                } else if (event.event === "Progress") {
                    updates.downloaded += event.data.chunkLength
                }
            }, { timeout: DOWNLOAD_TIMEOUT_MS })
            downloadedUpdate = update
        }
        const isShownAfter = !unattended || (await getCurrentWindow().isVisible())
        if (unattended && !(await unattended.mayGoOn())) {
            updates.isInstalling = false
            return
        }
        unattended?.beforeInstall()
        localStorage.setItem(SHOW_AFTER_UPDATE_KEY, isShownAfter ? "1" : String(Date.now()))
        await closeNotes()
        await update.install()
        await relaunch()
    } catch (error) {
        downloadedUpdate = null
        unattended?.beforeInstall()
        localStorage.removeItem(SHOW_AFTER_UPDATE_KEY)
        const where = await appLocation()
        rememberUpdateProblem(error, where)
        updates.problem = isFromDownload(where)
            ? t("Verba is open from its download. Drag Verba into Applications, open it from there and update again.")
            : t("The update could not be installed. Try again later.")
        updates.isInstalling = false
    }
}

type AppLocation = { kind: "installer" | "translocated" | "installed" | "unknown", path: string }

function isFromDownload(where: AppLocation) {
    return where.kind === "installer" || where.kind === "translocated"
}

/**
 * Where this copy of Verba runs from, worked out once. On a Mac, Verba opened from its disk image (/Volumes/...) or
 * from the temporary read-only copy macOS makes of a downloaded app (AppTranslocation) can never install an update.
 * The home folder is replaced by ~ so the user's account name is not sent.
 */
function appLocation(): Promise<AppLocation> {
    appLocationLookup ??= findAppLocation()
    return appLocationLookup
}

async function findAppLocation(): Promise<AppLocation> {
    try {
        const path = (await resourceDir()).replace(/\/Contents\/Resources\/?$/, "")
            .replace(/^\/(Users|home)\/[^/]+/, "~")
            .replace(/^[A-Za-z]:\\Users\\[^\\]+/, "~")
        if (path.includes("/AppTranslocation/")) {
            return { kind: "translocated", path }
        }
        if (path.startsWith("/Volumes/")) {
            return { kind: "installer", path }
        }
        return { kind: "installed", path }
    } catch {
        return { kind: "unknown", path: "" }
    }
}

function rememberUpdateProblem(error: unknown, where: AppLocation) {
    const detail = error instanceof Error ? `${error.name}: ${error.message}` : String(error)
    const report = `${updates.available?.version ?? "?"} ${where.kind} ${where.path}: ${detail}`
    void invoke("report_problem", { message: `[update] ${report}`.slice(0, 2000) }).catch(() => undefined)
    localStorage.setItem(UPDATE_PROBLEM_KEY, report.replace(/[^\x20-\x7E]+/g, " ").slice(0, 500))
}

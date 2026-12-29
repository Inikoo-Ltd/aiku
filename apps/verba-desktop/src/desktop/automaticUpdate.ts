import { invoke } from "@tauri-apps/api/core"
import { Webview } from "@tauri-apps/api/webview"
import { calls } from "../state/calls"
import { downloads } from "../state/downloads"
import { hasUnsentWriting } from "../state/drafts"
import { verba } from "../state/verba"
import { callWindow, ringWindow } from "./callWindows"
import { hasJustWoken } from "./computerSleep"
import { installUpdateUnattended, updates } from "./updates"
import { VIDEO_WINDOW } from "./videoWindow"

const LOOK_EVERY_MS = 60_000
const UNUSED_FOR_MS = 15 * 60_000
const TRY_AGAIN_AFTER_MS = 24 * 60 * 60_000
const LAST_TRY_KEY = "verba.automatic-update"
const NOTES_VIEW = "notes"
const OPEN_WORK = ".dialog-backdrop, .picker-backdrop, .backdrop, .call-dialog-backdrop, .check-backdrop, .floating-panel, .recording-bar, .inline-editor"

let timer: ReturnType<typeof setInterval> | undefined

function wasTriedLately(version: string) {
    const [triedVersion, triedAt] = (localStorage.getItem(LAST_TRY_KEY) ?? "").split(" ")
    return triedVersion === version && Date.now() - Number(triedAt) < TRY_AGAIN_AFTER_MS
}

const rememberTry = (version: string) => localStorage.setItem(LAST_TRY_KEY, `${version} ${Date.now()}`)

const isInCall = () => !!(calls.active || calls.incoming || callWindow.isOpen || ringWindow.isOpen)

const hasUnsentMessages = () => [...Object.values(verba.messages), ...Object.values(verba.slackMessages)].some((messages: { local_state?: string }[]) => messages.some((message) => message.local_state))

function hasTypedText() {
    const fields = document.querySelectorAll<HTMLElement>("textarea, input:not([type=checkbox]):not([type=radio]):not([type=range]), [contenteditable=true]")
    return [...fields].some((field) => (field instanceof HTMLInputElement || field instanceof HTMLTextAreaElement ? field.value : field.textContent ?? "").trim())
}

const hasOpenWork = () => hasUnsentWriting() || hasUnsentMessages() || hasTypedText() || !!document.querySelector(OPEN_WORK) || downloads.items.some((item) => item.state === "saving")

async function isNobodyThere() {
    const unusedMs = await invoke<number | null>("computer_unused_ms").catch(() => null)
    return unusedMs !== null && unusedMs >= UNUSED_FOR_MS && !(await hasJustWoken())
}

async function mayRestart() {
    if (!(await isNobodyThere()) || (await Webview.getByLabel(NOTES_VIEW)) || (await Webview.getByLabel(VIDEO_WINDOW))) {
        return false
    }
    return !isInCall() && !hasOpenWork()
}

async function updateIfNobodyIsThere() {
    const version = updates.available?.version
    if (!version || updates.isInstalling || updates.isOpenFromDownload || wasTriedLately(version)) {
        return
    }
    if (await mayRestart().catch(() => false)) {
        await installUpdateUnattended(() => mayRestart().catch(() => false), () => rememberTry(version))
    }
}

export function startAutomaticUpdates() {
    clearInterval(timer)
    timer = setInterval(() => void updateIfNobodyIsThere(), LOOK_EVERY_MS)
}

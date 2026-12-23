import { LogicalPosition } from "@tauri-apps/api/dpi"
import { emitTo, listen } from "@tauri-apps/api/event"
import { currentMonitor, getCurrentWindow, primaryMonitor } from "@tauri-apps/api/window"
import { WebviewWindow } from "@tauri-apps/api/webviewWindow"
import { reactive } from "vue"
import { isMac } from "./platform"
import type { CallKind, StaffCall } from "../api/calls"
import { phrase, t } from "../i18n"

export const CALL_WINDOW = "call"
export const RING_WINDOW = "ring"

const RING_WIDTH = 380
const RING_HEIGHT = 128
const RING_MARGIN = 16

export type CallIntent =
    | { type: "start", conversationUlid: string, kind: CallKind, name: string, userId?: number | null }
    | { type: "join", callUlid: string, kind: CallKind, withCamera: boolean, name: string }
    | { type: "meeting", code: string, name: string, inviteUserIds?: number[] }

export type CallSummary = { title: string, people: number, since: number }

export type RingDetails = { callUlid: string, caller: string, kind: CallKind, isMeeting?: boolean, leavesCall?: boolean, place: string | null, avatar: string | null }

export const windowRole = (new URLSearchParams(location.search).get("view") ?? "main") as "main" | "call" | "ring" | "video"

export const ringWindow = reactive({ isOpen: false, failed: false })

export const callWindow = reactive({
    isOpen: false,
    summary: null as CallSummary | null,
})

export const encodeForUrl = (value: unknown) => encodeURIComponent(JSON.stringify(value))
export const decodeFromUrl = <T>(value: string | null): T | null => {
    if (!value) {
        return null
    }
    try {
        return JSON.parse(value) as T
    } catch {
        return null
    }
}

const preparedCall = { isReady: false }

const callWindowOptions = {
    title: phrase("Verba call"),
    width: 1100,
    height: 720,
    minWidth: 560,
    minHeight: 400,
    center: true,
    ...(isMac ? { decorations: true, titleBarStyle: "overlay" as const, hiddenTitle: true, trafficLightPosition: new LogicalPosition(14, 24) } : { decorations: false }),
    visible: false,
}

export async function prepareCallWindow() {
    if (callWindow.isOpen || (await WebviewWindow.getByLabel(CALL_WINDOW))) {
        return
    }
    preparedCall.isReady = false
    const window = new WebviewWindow(CALL_WINDOW, { ...callWindowOptions, title: t(callWindowOptions.title), url: "index.html?view=call&prepared=1", focus: false })
    window.once("tauri://error", () => (preparedCall.isReady = false))
}

const HANG_UP_WAIT_MS = 3000

export async function hangUpCallWindow() {
    if (!callWindow.isOpen) {
        return
    }
    await emitTo(CALL_WINDOW, "call:hangup").catch(() => undefined)
    for (let waited = 0; waited < HANG_UP_WAIT_MS && callWindow.isOpen; waited += WINDOW_WAIT_STEP_MS) {
        await pause(WINDOW_WAIT_STEP_MS)
    }
}

export async function closeCallWindow() {
    callWindow.isOpen = false
    callWindow.summary = null
    preparedCall.isReady = false
    const existing = await WebviewWindow.getByLabel(CALL_WINDOW)
    await existing?.destroy().catch(() => undefined)
}

export async function discardPreparedCallWindow() {
    if (callWindow.isOpen) {
        return
    }
    preparedCall.isReady = false
    const existing = await WebviewWindow.getByLabel(CALL_WINDOW)
    await existing?.destroy().catch(() => undefined)
}

const WINDOW_WAIT_STEP_MS = 100
const PREPARED_WAIT_MS = 6000
const DESTROY_WAIT_MS = 3000

const pause = (milliseconds: number) => new Promise((resolve) => setTimeout(resolve, milliseconds))

async function destroyAndWait(label: string) {
    const existing = await WebviewWindow.getByLabel(label)
    await existing?.destroy().catch(() => undefined)
    for (let waited = 0; waited < DESTROY_WAIT_MS && (await WebviewWindow.getByLabel(label)); waited += WINDOW_WAIT_STEP_MS) {
        await pause(WINDOW_WAIT_STEP_MS)
    }
}

async function waitForPreparedCall() {
    for (let waited = 0; waited < PREPARED_WAIT_MS && !preparedCall.isReady; waited += WINDOW_WAIT_STEP_MS) {
        if (!(await WebviewWindow.getByLabel(CALL_WINDOW))) {
            return
        }
        await pause(WINDOW_WAIT_STEP_MS)
    }
}

export async function openCallWindow(intent: CallIntent) {
    let existing = await WebviewWindow.getByLabel(CALL_WINDOW)
    if (existing && !callWindow.isOpen) {
        await waitForPreparedCall()
        if (preparedCall.isReady) {
            preparedCall.isReady = false
            callWindow.isOpen = true
            callWindow.summary = { title: intent.name || t("Call"), people: 1, since: Date.now() }
            await emitTo(CALL_WINDOW, "call:intent", intent)
            return
        }
        await destroyAndWait(CALL_WINDOW)
        existing = null
    }
    if (existing) {
        await emitTo(CALL_WINDOW, "call:intent", intent)
        await existing.setFocus().catch(() => undefined)
        return
    }
    callWindow.isOpen = true
    callWindow.summary = { title: intent.name || t("Call"), people: 1, since: Date.now() }
    const window = new WebviewWindow(CALL_WINDOW, {
        ...callWindowOptions,
        title: t(callWindowOptions.title),
        url: `index.html?view=call&intent=${encodeForUrl(intent)}`,
        focus: true,
    })
    window.once("tauri://error", () => {
        callWindow.isOpen = false
        callWindow.summary = null
    })
}

export async function focusCallWindow() {
    const existing = await WebviewWindow.getByLabel(CALL_WINDOW)
    await existing?.unminimize().catch(() => undefined)
    await existing?.show().catch(() => undefined)
    await existing?.setFocus().catch(() => undefined)
    await emitTo(CALL_WINDOW, "call:restore").catch(() => undefined)
}

export const forwardCallEvent = (call: StaffCall) => (callWindow.isOpen ? emitTo(CALL_WINDOW, "call:event", call).catch(() => undefined) : Promise.resolve())

export async function openRingWindow(details: RingDetails) {
    await closeRingWindow()
    ringWindow.isOpen = true
    ringWindow.failed = false
    const monitor = (await currentMonitor().catch(() => null)) ?? (await primaryMonitor().catch(() => null))
    const scale = monitor?.scaleFactor ?? 1
    const area = monitor ? { x: monitor.position.x / scale, y: monitor.position.y / scale, width: monitor.size.width / scale } : { x: 0, y: 0, width: 1280 }
    const window = new WebviewWindow(RING_WINDOW, {
        url: `index.html?view=ring&ring=${encodeForUrl(details)}`,
        title: t(":name is calling you", { name: details.caller }),
        width: RING_WIDTH,
        height: RING_HEIGHT,
        x: area.x + area.width - RING_WIDTH - RING_MARGIN,
        y: area.y + RING_MARGIN,
        decorations: false,
        resizable: false,
        alwaysOnTop: true,
        skipTaskbar: true,
        focus: true,
        visible: false,
        shadow: true,
    })
    window.once("tauri://error", () => {
        ringWindow.isOpen = false
        ringWindow.failed = true
    })
}

export async function closeRingWindow() {
    ringWindow.isOpen = false
    await destroyAndWait(RING_WINDOW)
}

export function listenToCallWindows(handlers: { answer: (callUlid: string, withCamera: boolean) => void, decline: (callUlid: string) => void, message: (userId: number) => void }) {
    void listen<{ userId: number }>("call:message", (event) => handlers.message(event.payload.userId))
    void listen("call:ready", () => (preparedCall.isReady = true))
    void listen<{ callUlid: string, withCamera: boolean }>("ring:answer", (event) => handlers.answer(event.payload.callUlid, event.payload.withCamera))
    void listen<{ callUlid: string }>("ring:decline", (event) => handlers.decline(event.payload.callUlid))
    void listen<CallSummary>("call:summary", (event) => {
        callWindow.isOpen = true
        callWindow.summary = event.payload
    })
    void listen("call:closed", () => {
        callWindow.isOpen = false
        callWindow.summary = null
        void getCurrentWindow().setFocus().catch(() => undefined)
    })
}

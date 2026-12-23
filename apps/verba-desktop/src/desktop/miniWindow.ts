import { LogicalPosition, LogicalSize } from "@tauri-apps/api/dpi"
import { listen } from "@tauri-apps/api/event"
import { currentMonitor, getCurrentWindow } from "@tauri-apps/api/window"
import { ref } from "vue"
import { leaveFullscreen } from "./platform"

const MINI_WIDTH = 380
const MINI_HEIGHT = 240
const MINI_MARGIN = 16
const MINI_MINIMUM = new LogicalSize(260, 160)
const FULL_MINIMUM = new LogicalSize(560, 400)
const MINI_PLACE_KEY = "verba.call-mini-place"

export const isMini = ref(false)

let fullPlace: { x: number, y: number, width: number, height: number, maximised: boolean } | null = null
let stopWatchingMove: (() => void) | null = null
let isListening = false
let isEntering = false

export async function enterMiniWindow(isStillWanted: () => boolean = () => true) {
    const appWindow = getCurrentWindow()
    if (isMini.value || isEntering) {
        return
    }
    isEntering = true
    await leaveFullscreen().finally(() => (isEntering = false))
    if (!isStillWanted()) {
        return
    }
    const scale = await appWindow.scaleFactor()
    const position = (await appWindow.outerPosition()).toLogical(scale)
    const size = (await appWindow.outerSize()).toLogical(scale)
    fullPlace = { x: position.x, y: position.y, width: size.width, height: size.height, maximised: await appWindow.isMaximized() }
    if (fullPlace.maximised) {
        await appWindow.unmaximize()
    }
    isMini.value = true
    await appWindow.setMaximizable(false)
    await appWindow.setMinSize(MINI_MINIMUM)
    await appWindow.setSize(new LogicalSize(MINI_WIDTH, MINI_HEIGHT))
    const saved = JSON.parse(localStorage.getItem(MINI_PLACE_KEY) ?? "null") as { x: number, y: number } | null
    const monitor = await currentMonitor()
    const area = monitor ? { x: monitor.workArea.position.x / scale, y: monitor.workArea.position.y / scale, width: monitor.workArea.size.width / scale, height: monitor.workArea.size.height / scale } : null
    const place = saved ?? (area ? { x: area.x + area.width - MINI_WIDTH - MINI_MARGIN, y: area.y + area.height - MINI_HEIGHT - MINI_MARGIN } : { x: MINI_MARGIN, y: MINI_MARGIN })
    await appWindow.setPosition(new LogicalPosition(place.x, place.y))
    await appWindow.setAlwaysOnTop(true)
    stopWatchingMove?.()
    stopWatchingMove = await appWindow.onMoved(async ({ payload }) => {
        if (isMini.value) {
            const logical = payload.toLogical(await appWindow.scaleFactor())
            localStorage.setItem(MINI_PLACE_KEY, JSON.stringify({ x: logical.x, y: logical.y }))
        }
    })
}

export async function leaveMiniWindow() {
    if (!isMini.value) {
        return
    }
    const appWindow = getCurrentWindow()
    isMini.value = false
    stopWatchingMove?.()
    stopWatchingMove = null
    await leaveFullscreen()
    await appWindow.setAlwaysOnTop(false)
    await appWindow.setMaximizable(true)
    await appWindow.setMinSize(FULL_MINIMUM)
    if (fullPlace) {
        await appWindow.setSize(new LogicalSize(fullPlace.width, fullPlace.height))
        await appWindow.setPosition(new LogicalPosition(fullPlace.x, fullPlace.y))
        if (fullPlace.maximised) {
            await appWindow.toggleMaximize()
        }
    }
    await appWindow.setFocus()
}

export function listenForRestore() {
    if (isListening) {
        return
    }
    isListening = true
    void listen("call:restore", () => void leaveMiniWindow())
}

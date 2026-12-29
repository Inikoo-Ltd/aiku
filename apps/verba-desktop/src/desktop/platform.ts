/*
 * Author: Louis Perez
 * GitHub: https://github.com/louis-perez
 */

import { getCurrentWindow } from "@tauri-apps/api/window"
import { ref, watchEffect } from "vue"
import { zoomLevel } from "./zoom"

export const isMac = navigator.userAgent.includes("Mac")

const MAC_KEYS: Record<string, string> = { Ctrl: "⌘", Alt: "⌥" }

export const keyName = (key: string) => (isMac ? MAC_KEYS[key] ?? key : key)

export const isFullscreen = ref(false)

const MAC_BUTTONS_WIDTH = 80
const EDGE_WIDTH = 14

const LEAVE_FULLSCREEN_MS = 900

export async function leaveFullscreen() {
    const appWindow = getCurrentWindow()
    if (!(await appWindow.isFullscreen().catch(() => false))) {
        return
    }
    await appWindow.setFullscreen(false)
    await new Promise((resolve) => setTimeout(resolve, LEAVE_FULLSCREEN_MS))
}

export async function hideUnlessFullscreen() {
    const appWindow = getCurrentWindow()
    if (!(await appWindow.isFullscreen().catch(() => false))) {
        await appWindow.hide().catch(() => undefined)
    }
}

export function keepRoomForMacButtons() {
    if (!isMac) {
        return
    }
    const appWindow = getCurrentWindow()
    const readFullscreen = async () => {
        isFullscreen.value = await appWindow.isFullscreen().catch(() => false)
    }
    void readFullscreen()
    void appWindow.onResized(() => void readFullscreen()).catch(() => undefined)
    watchEffect(() => {
        const room = isFullscreen.value ? EDGE_WIDTH : Math.round(MAC_BUTTONS_WIDTH / zoomLevel.value)
        document.documentElement.style.setProperty("--window-buttons-room", `${room}px`)
    })
}

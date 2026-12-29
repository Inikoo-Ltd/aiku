import { invoke } from "@tauri-apps/api/core"
import { LogicalSize } from "@tauri-apps/api/dpi"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { leaveFullscreen } from "./platform"
import { SHOW_AFTER_UPDATE_KEY } from "./updates"

export type WindowLayout = "sign-in" | "workspace"

const SIGN_IN_SIZE = new LogicalSize(400, 720)
const WORKSPACE_SIZE = new LogicalSize(1240, 800)
const WORKSPACE_MINIMUM = new LogicalSize(900, 600)
const STAYS_HIDDEN_FOR_MS = 10 * 60_000

let currentLayout: WindowLayout | null = null
let hasBeenShown = false

export async function useWindowLayout(layout: WindowLayout) {
    if (layout === currentLayout) {
        return
    }
    currentLayout = layout
    const appWindow = getCurrentWindow()

    if (layout === "sign-in") {
        await leaveFullscreen()
        if (currentLayout !== layout) {
            return
        }
        await appWindow.unmaximize()
        await appWindow.setMinSize(null)
        await appWindow.setResizable(false)
        await appWindow.setMaximizable(false)
        await appWindow.setSize(SIGN_IN_SIZE)
    } else {
        await appWindow.setResizable(true)
        await appWindow.setMaximizable(true)
        await appWindow.setMinSize(WORKSPACE_MINIMUM)
        await appWindow.setSize(WORKSPACE_SIZE)
    }
    await appWindow.center()

    if (!hasBeenShown) {
        hasBeenShown = true
        const afterUpdate = localStorage.getItem(SHOW_AFTER_UPDATE_KEY)
        localStorage.removeItem(SHOW_AFTER_UPDATE_KEY)
        const staysHidden = Date.now() - Number(afterUpdate) < STAYS_HIDDEN_FOR_MS
        if (afterUpdate === "1" || (!staysHidden && !(await invoke<boolean>("was_started_hidden")))) {
            await appWindow.show()
            await appWindow.setFocus()
        }
    }
}

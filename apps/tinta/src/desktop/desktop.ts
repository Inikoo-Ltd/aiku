import { getVersion } from "@tauri-apps/api/app"
import { invoke, isTauri } from "@tauri-apps/api/core"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { ref } from "vue"

export const isDesktop = isTauri()
export const isMac = navigator.userAgent.includes("Mac")
export const appWindow = isDesktop ? getCurrentWindow() : null

export const isMaximized = ref(false)
export const version = ref("")

async function readMaximized() {
    isMaximized.value = (await appWindow?.isMaximized().catch(() => false)) ?? false
}

export async function startDesktop() {
    if (!appWindow) {
        return
    }
    version.value = await getVersion().catch(() => "")
    await readMaximized()
    await appWindow.onResized(() => void readMaximized()).catch(() => undefined)
    await invoke("window_ready").catch(() => undefined)
}

import { invoke } from "@tauri-apps/api/core"
import { listen } from "@tauri-apps/api/event"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { enable as enableAutostart, isEnabled as isAutostartEnabled } from "@tauri-apps/plugin-autostart"
import { isPermissionGranted, requestPermission, sendNotification } from "@tauri-apps/plugin-notification"
import { ref } from "vue"

const PAUSE_KEY = "verba.popups-paused-until"
const AUTOSTART_OFFERED_KEY = "verba.autostart-offered"
const ONE_HOUR = 60 * 60 * 1000

export const popupsPausedUntil = ref(Number(localStorage.getItem(PAUSE_KEY) ?? 0))
export const isWindowFocused = ref(true)

let conversationFromLastPopup: string | null = null
let openConversation: (ulid: string) => void = () => undefined

export function whenPopupIsFollowed(handler: (ulid: string) => void) {
    openConversation = handler
}

export function pausePopupsForAnHour() {
    popupsPausedUntil.value = Date.now() + ONE_HOUR
    localStorage.setItem(PAUSE_KEY, String(popupsPausedUntil.value))
}

export async function showPopup(title: string, body: string, conversationUlid: string) {
    if (Date.now() < popupsPausedUntil.value) {
        return
    }
    let allowed = await isPermissionGranted()
    if (!allowed) {
        allowed = (await requestPermission()) === "granted"
    }
    if (!allowed) {
        return
    }
    conversationFromLastPopup = conversationUlid
    sendNotification({ title, body })
}

export const showUnreadCount = (count: number) => invoke<void>("set_unread_count", { count }).catch(() => undefined)

export async function startDesktopIntegration() {
    const appWindow = getCurrentWindow()
    isWindowFocused.value = await appWindow.isFocused()
    await appWindow.onFocusChanged(({ payload: focused }) => {
        isWindowFocused.value = focused
        if (focused && conversationFromLastPopup) {
            openConversation(conversationFromLastPopup)
            conversationFromLastPopup = null
        }
    })
    await listen("pause-popups", pausePopupsForAnHour)

    if (!localStorage.getItem(AUTOSTART_OFFERED_KEY)) {
        localStorage.setItem(AUTOSTART_OFFERED_KEY, "1")
        if (!(await isAutostartEnabled())) {
            await enableAutostart().catch(() => undefined)
        }
    }
}

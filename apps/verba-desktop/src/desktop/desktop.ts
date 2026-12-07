import { phrase, t } from "../i18n"
import { invoke } from "@tauri-apps/api/core"
import { listen } from "@tauri-apps/api/event"
import { getCurrentWindow } from "@tauri-apps/api/window"
import { enable as enableAutostart, isEnabled as isAutostartEnabled } from "@tauri-apps/plugin-autostart"
import { isPermissionGranted, requestPermission, sendNotification } from "@tauri-apps/plugin-notification"
import { reactive, ref, watch } from "vue"

const PAUSE_KEY = "verba.popups-paused-until"
const AUTOSTART_OFFERED_KEY = "verba.autostart-offered"
const ONE_HOUR = 60 * 60 * 1000

export const popupsPausedUntil = ref(Number(localStorage.getItem(PAUSE_KEY) ?? 0))

const DEVICE_PREFERENCES_KEY = "verba.device-preferences"

export const POPUP_SOUNDS = [
    { key: "IM", label: phrase("Message") },
    { key: "Default", label: phrase("Windows default") },
    { key: "SMS", label: phrase("Text message") },
    { key: "Mail", label: phrase("Mail") },
    { key: "Reminder", label: phrase("Reminder") },
    { key: "silent", label: phrase("Silent") },
] as const

export type PopupSound = (typeof POPUP_SOUNDS)[number]["key"]

interface DevicePreferences {
    popups: boolean
    unreadOnIcon: boolean
    ringWhenHidden: boolean
    popupSound: PopupSound
}

export const devicePreferences = reactive<DevicePreferences>({
    popups: true,
    unreadOnIcon: true,
    ringWhenHidden: true,
    popupSound: "IM",
    ...(JSON.parse(localStorage.getItem(DEVICE_PREFERENCES_KEY) ?? "{}") as Partial<DevicePreferences>),
})

watch(devicePreferences, (preferences) => localStorage.setItem(DEVICE_PREFERENCES_KEY, JSON.stringify(preferences)), { deep: true })
export const isWindowFocused = ref(true)

let chatFromLastPopup: unknown = null
let openChat: (chat: unknown) => void = () => undefined

export function whenPopupIsFollowed(handler: (chat: unknown) => void) {
    openChat = handler
}

export function pausePopupsForAnHour() {
    popupsPausedUntil.value = Date.now() + ONE_HOUR
    localStorage.setItem(PAUSE_KEY, String(popupsPausedUntil.value))
}

export async function showPopup(title: string, body: string, chat: unknown) {
    if (!devicePreferences.popups || Date.now() < popupsPausedUntil.value) {
        return
    }
    let allowed = await isPermissionGranted()
    if (!allowed) {
        allowed = (await requestPermission()) === "granted"
    }
    if (!allowed) {
        return
    }
    chatFromLastPopup = chat
    sendNotification({
        title,
        body,
        ...(devicePreferences.popupSound === "silent" ? {} : { sound: devicePreferences.popupSound }),
    })
}

export const showUnreadCount = (count: number) => invoke<void>("set_unread_count", { count: devicePreferences.unreadOnIcon ? count : 0 }).catch(() => undefined)

export async function startDesktopIntegration() {
    const appWindow = getCurrentWindow()
    isWindowFocused.value = await appWindow.isFocused()
    await appWindow.onFocusChanged(({ payload: focused }) => {
        isWindowFocused.value = focused
        if (focused && chatFromLastPopup) {
            openChat(chatFromLastPopup)
            chatFromLastPopup = null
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

export async function playPopupSample() {
    let allowed = await isPermissionGranted()
    if (!allowed) {
        allowed = (await requestPermission()) === "granted"
    }
    if (allowed) {
        sendNotification({ title: "Verba", body: t("This is how a new message pops up."), ...(devicePreferences.popupSound === "silent" ? {} : { sound: devicePreferences.popupSound }) })
    }
}

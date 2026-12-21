import { t } from "../i18n"
import { playSound, SOUNDS, soundKeyOf, useOutputDevice, type SoundKey } from "./sound"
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

export const POPUP_SOUNDS = SOUNDS

export type PopupSound = SoundKey

interface DevicePreferences {
    popups: boolean
    unreadOnIcon: boolean
    ringWhenHidden: boolean
    popupSound: PopupSound
    microphoneId: string
    speakerId: string
    noiseSuppression: boolean
    echoCancellation: boolean
    autoGainControl: boolean
}

const savedPreferences = JSON.parse(localStorage.getItem(DEVICE_PREFERENCES_KEY) ?? "{}") as Partial<DevicePreferences>

export const devicePreferences = reactive<DevicePreferences>({
    popups: true,
    unreadOnIcon: true,
    ringWhenHidden: true,
    microphoneId: "",
    speakerId: "",
    noiseSuppression: true,
    echoCancellation: true,
    autoGainControl: true,
    ...savedPreferences,
    popupSound: soundKeyOf(savedPreferences.popupSound),
})

watch(devicePreferences, (preferences) => localStorage.setItem(DEVICE_PREFERENCES_KEY, JSON.stringify(preferences)), { deep: true })
window.addEventListener("storage", (event) => {
    if (event.key === DEVICE_PREFERENCES_KEY && event.newValue) {
        Object.assign(devicePreferences, JSON.parse(event.newValue))
    }
})

export const microphoneOptions = () => ({
    deviceId: devicePreferences.microphoneId ? { exact: devicePreferences.microphoneId } : { ideal: "default" },
    noiseSuppression: devicePreferences.noiseSuppression,
    voiceIsolation: devicePreferences.noiseSuppression,
    echoCancellation: devicePreferences.echoCancellation,
    autoGainControl: devicePreferences.autoGainControl,
})

watch(() => devicePreferences.speakerId, (speakerId) => void useOutputDevice(speakerId), { immediate: true })
export const isWindowFocused = ref(true)

const IS_MAC = navigator.userAgent.includes("Mac")
const POPUP_FOLLOWED_WITHIN_MS = 8000

let lastPopup: { chat: unknown, shownAt: number } | null = null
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
    lastPopup = isWindowFocused.value ? null : { chat, shownAt: Date.now() }
    await invoke<void>("show_popup", { title, body, chat }).catch(() => sendNotification({ title, body }))
    void playSound(devicePreferences.popupSound)
}

function followPopup(chat: unknown) {
    if (chat) {
        openChat(chat)
    }
}

function followPopupOnMacFocus() {
    if (IS_MAC && lastPopup && Date.now() - lastPopup.shownAt < POPUP_FOLLOWED_WITHIN_MS) {
        followPopup(lastPopup.chat)
    }
    lastPopup = null
}

export const showUnreadCount = (count: number) => invoke<void>("set_unread_count", { count: devicePreferences.unreadOnIcon ? count : 0 }).catch(() => undefined)

export async function startDesktopIntegration() {
    const appWindow = getCurrentWindow()
    isWindowFocused.value = await appWindow.isFocused()
    await appWindow.onFocusChanged(({ payload: focused }) => {
        isWindowFocused.value = focused
        if (focused) {
            followPopupOnMacFocus()
        }
    })
    await listen("popup-followed", ({ payload }) => followPopup(payload))
    await listen("pause-popups", pausePopupsForAnHour)

    if (!localStorage.getItem(AUTOSTART_OFFERED_KEY)) {
        localStorage.setItem(AUTOSTART_OFFERED_KEY, "1")
        if (!(await isAutostartEnabled())) {
            await enableAutostart().catch(() => undefined)
        }
    }
}

export async function playPopupSample() {
    void playSound(devicePreferences.popupSound)
    let allowed = await isPermissionGranted()
    if (!allowed) {
        allowed = (await requestPermission()) === "granted"
    }
    if (allowed) {
        sendNotification({ title: "Verba", body: t("This is how a new message pops up.") })
    }
}

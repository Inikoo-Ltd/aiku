/*
 * Author Louis Perez
 * Created on 20-10-2026-19h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import axios from "axios"
import { usePage } from "@inertiajs/vue3"
import { ref } from "vue"

const SERVICE_WORKER = "/aiku-sw.js"
const OWNER_KEY = "aiku-push-owner"
const SILENCED_KEY = "aiku-device-alerts-off"

const isIpadOs = typeof navigator !== "undefined" && /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1

export const isPushSupported = typeof window !== "undefined" && "serviceWorker" in navigator && "PushManager" in window && "Notification" in window
export const isIosDevice = isIpadOs || (typeof navigator !== "undefined" && /iPad|iPhone|iPod/.test(navigator.userAgent))
export const isPhoneOrTablet = isIosDevice || (typeof navigator !== "undefined" && /Android/.test(navigator.userAgent))
export const isStandaloneApp = typeof window !== "undefined" && (window.matchMedia("(display-mode: standalone)").matches || (navigator as Navigator & { standalone?: boolean }).standalone === true)

const currentPermission = (): NotificationPermission | "unsupported" => typeof Notification === "undefined" ? "unsupported" : Notification.permission

const readItem = (key: string): string | null => {
    try {
        return localStorage.getItem(key)
    } catch {
        return null
    }
}

const writeItem = (key: string, value: string | null) => {
    try {
        value === null ? localStorage.removeItem(key) : localStorage.setItem(key, value)
    } catch {
        return
    }
}

export const notificationPermission = ref(currentPermission())

const permission = notificationPermission
const endpoint = ref<string | null>(null)
const checked = ref(false)
const busy = ref(false)
const failed = ref(false)
const silenced = ref(readItem(SILENCED_KEY) === "1")

let checkedUserId: number | null = null

const signedInUser = () => (usePage().props.auth as { user?: { id: number, webpush_public_key?: string | null } } | undefined)?.user

const setSilenced = (isSilenced: boolean) => {
    silenced.value = isSilenced
    writeItem(SILENCED_KEY, isSilenced ? "1" : null)
}

const remember = (subscribedEndpoint: string | null) => {
    endpoint.value = subscribedEndpoint
    writeItem(OWNER_KEY, subscribedEndpoint ? String(signedInUser()?.id ?? "") : null)
}

const urlBase64ToUint8Array = (base64: string): Uint8Array => {
    const padded = (base64 + "=".repeat((4 - base64.length % 4) % 4)).replace(/-/g, "+").replace(/_/g, "/")
    return Uint8Array.from(atob(padded), (char) => char.charCodeAt(0))
}

const registerServiceWorker = async (): Promise<ServiceWorkerRegistration> => {
    await navigator.serviceWorker.register(SERVICE_WORKER, { scope: "/" })
    return navigator.serviceWorker.ready
}

const currentSubscription = async (): Promise<PushSubscription | null> => {
    if (!isPushSupported) {
        return null
    }
    const registration = await navigator.serviceWorker.getRegistration("/")
    return await registration?.pushManager.getSubscription() ?? null
}

/**
 * This browser counts as on only while the server has its endpoint for whoever is signed in. One that the same person
 * turned on and logged out of is saved again; one that somebody else turned on is left alone.
 */
const refreshDevice = async () => {
    const userId = signedInUser()?.id
    if (!userId) {
        return
    }
    const subscription = await currentSubscription()
    if (!subscription) {
        endpoint.value = null
        return
    }
    const isMine = readItem(OWNER_KEY) === String(userId)
    try {
        const { data } = await axios.post(route("grp.profile.push-subscriptions.check"), { endpoint: subscription.endpoint })
        if (!data.registered && isMine) {
            await axios.post(route("grp.profile.push-subscriptions.store"), subscription.toJSON())
        }
        endpoint.value = data.registered || isMine ? subscription.endpoint : null
    } catch {
        endpoint.value = isMine ? subscription.endpoint : null
    }
}

export const checkDeviceOnce = () => {
    const userId = signedInUser()?.id ?? null
    if (userId === checkedUserId) {
        return
    }
    checkedUserId = userId
    refreshDevice().catch(() => null).finally(() => checked.value = true)
}

if (typeof window !== "undefined") {
    window.addEventListener("focus", () => permission.value = currentPermission())
    window.addEventListener("storage", (event) => {
        if (event.key === SILENCED_KEY) {
            silenced.value = event.newValue === "1"
        }
        if (event.key === OWNER_KEY) {
            refreshDevice().catch(() => null)
        }
    })
}

/** The endpoint pushes reach this browser on for the signed in user, or null */
export const pushEndpoint = () => endpoint.value

/** Logging out takes this browser off the account: the endpoint for the server to forget, or null */
export const releasePushDevice = (): string | null => {
    const released = endpoint.value
    endpoint.value = null
    checked.value = false
    checkedUserId = null

    return released
}

/**
 * The login page: the last session here ended, however it ended. The owner is kept, so the same person signing in again
 * gets this device back.
 */
export async function releasePushDeviceAtLogin(): Promise<void> {
    const subscription = await currentSubscription()
    if (subscription) {
        await axios.post(route("grp.login.release_push_device"), { endpoint: subscription.endpoint })
    }
}

/** Turned off on this device: no pop-ups from an open tab either */
export const isDeviceSilenced = () => silenced.value

export async function showDeviceNotification(title: string, options: NotificationOptions) {
    const registration = await registerServiceWorker()
    await registration.showNotification(title, options)
}

/** State for a "notifications on this device" control, shared by every control on the page */
export function useWebPushDevice() {
    checkDeviceOnce()

    const enable = async (publicKey?: string | null) => {
        busy.value = true
        failed.value = false
        try {
            permission.value = await Notification.requestPermission()
            if (permission.value !== "granted") {
                return
            }
            setSilenced(false)
            const key = publicKey ?? signedInUser()?.webpush_public_key
            if (!key || !isPushSupported) {
                return
            }
            const registration = await registerServiceWorker()
            const subscription = await registration.pushManager.getSubscription() ?? await registration.pushManager.subscribe({
                userVisibleOnly: true,
                applicationServerKey: urlBase64ToUint8Array(key),
            })
            await axios.post(route("grp.profile.push-subscriptions.store"), subscription.toJSON())
            remember(subscription.endpoint)
        } catch {
            failed.value = true
        } finally {
            busy.value = false
        }
    }

    const disable = async () => {
        busy.value = true
        failed.value = false
        try {
            const subscription = await currentSubscription()
            if (subscription) {
                await axios.delete(route("grp.profile.push-subscriptions.delete"), { data: { endpoint: subscription.endpoint } })
                await subscription.unsubscribe()
            }
            remember(null)
            setSilenced(true)
        } catch {
            failed.value = true
        } finally {
            busy.value = false
        }
    }

    return { permission, endpoint, checked, busy, failed, silenced, enable, disable }
}

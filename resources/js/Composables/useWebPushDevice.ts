/*
 * Author Louis Perez
 * Created on 20-10-2026-19h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import axios from "axios"
import { ref } from "vue"

const SERVICE_WORKER = "/aiku-sw.js"

export const isPushSupported = typeof window !== "undefined" && "serviceWorker" in navigator && "PushManager" in window && "Notification" in window
export const isIosDevice = typeof navigator !== "undefined" && /iPad|iPhone|iPod/.test(navigator.userAgent)
export const isStandaloneApp = typeof window !== "undefined" && (window.matchMedia("(display-mode: standalone)").matches || (navigator as Navigator & { standalone?: boolean }).standalone === true)

const urlBase64ToUint8Array = (base64: string): Uint8Array => {
    const padded = (base64 + "=".repeat((4 - base64.length % 4) % 4)).replace(/-/g, "+").replace(/_/g, "/")
    return Uint8Array.from(atob(padded), (char) => char.charCodeAt(0))
}

/** The push endpoint this browser is subscribed with, or null */
export async function currentPushEndpoint(): Promise<string | null> {
    if (!isPushSupported) {
        return null
    }
    const registration = await navigator.serviceWorker.getRegistration("/")
    return (await registration?.pushManager.getSubscription())?.endpoint ?? null
}

/**
 * Asks for permission, registers Aiku's service worker and saves this browser as one of the user's push
 * devices, so notifications reach it even when Aiku is closed. Returns the endpoint, or null if refused.
 */
export async function subscribeThisDevice(publicKey: string, storeRouteName = "grp.profile.push-subscriptions.store"): Promise<string | null> {
    const permission = await Notification.requestPermission()
    if (permission !== "granted") {
        return null
    }
    const registration = await navigator.serviceWorker.register(SERVICE_WORKER, { scope: "/" })
    await navigator.serviceWorker.ready
    const subscription = (await registration.pushManager.getSubscription()) ?? await registration.pushManager.subscribe({
        userVisibleOnly: true,
        applicationServerKey: urlBase64ToUint8Array(publicKey),
    })
    await axios.post(route(storeRouteName), subscription.toJSON())

    return subscription.endpoint
}

/** State for a "turn on notifications on this device" control */
export function useWebPushDevice() {
    const permission = ref<NotificationPermission | "unsupported">(isPushSupported ? Notification.permission : "unsupported")
    const endpoint = ref<string | null>(null)
    const checked = ref(false)
    const busy = ref(false)
    const failed = ref(false)

    currentPushEndpoint().then((current) => {
        endpoint.value = current
        checked.value = true
    }).catch(() => checked.value = true)

    const enable = async (publicKey: string) => {
        busy.value = true
        failed.value = false
        try {
            endpoint.value = await subscribeThisDevice(publicKey)
            failed.value = !endpoint.value
        } catch {
            failed.value = true
        } finally {
            permission.value = isPushSupported ? Notification.permission : "unsupported"
            busy.value = false
        }
    }

    return { permission, endpoint, checked, busy, failed, enable }
}

const OWNER_KEY = "aiku-push-owner"

const background = { headers: { "X-Background-Request": "1" } }

const rememberOwner = (userId: number | null) => {
    try {
        if (userId) localStorage.setItem(OWNER_KEY, String(userId))
        else localStorage.removeItem(OWNER_KEY)
    } catch {
        return
    }
}

const rememberedOwner = () => {
    try {
        return localStorage.getItem(OWNER_KEY)
    } catch {
        return null
    }
}

/** A phone or computer shared by several people only gets the notifications of whoever is logged in on it */
export async function claimThisDevice(userId: number): Promise<void> {
    if (!isPushSupported || Notification.permission !== "granted" || rememberedOwner() === String(userId)) {
        return
    }
    const registration = await navigator.serviceWorker.getRegistration("/")
    const subscription = await registration?.pushManager.getSubscription()
    if (!subscription) {
        return
    }
    await axios.post(route("grp.profile.push-subscriptions.store"), subscription.toJSON(), background)
    rememberOwner(userId)
}

export async function releaseThisDevice(): Promise<void> {
    rememberOwner(null)
    const endpoint = await currentPushEndpoint()
    if (!endpoint) {
        return
    }
    await axios.delete(route("grp.profile.push-subscriptions.delete"), { data: { endpoint }, timeout: 3000, ...background })
}

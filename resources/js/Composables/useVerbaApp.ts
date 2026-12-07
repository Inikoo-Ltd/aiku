/*
 * Author Louis Perez
 * Created on 01-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import { computed, ref, shallowRef, watch, type Ref } from "vue"
import { usePage } from "@inertiajs/vue3"
import { isIosDevice, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"

type InstallPromptEvent = Event & { prompt: () => Promise<void>, userChoice: Promise<{ outcome: "accepted" | "dismissed" }> }

type BadgeNavigator = Navigator & { setAppBadge?: (count?: number) => Promise<void>, clearAppBadge?: () => Promise<void> }

const VERBA_MANIFEST = "/verba.webmanifest"
const VERBA_TOUCH_ICON = "/verba-180.png"

const VERBA_APP_MARK = "verba-app"

const VERBA_PATH = "/vx"

const readVerbaAppWindow = (): boolean => {
    if (typeof window === "undefined" || !isStandaloneApp) {
        return false
    }
    const startedAsVerba = new URLSearchParams(window.location.search).get("app") === "verba"
    const onVerbaPage = window.location.pathname === VERBA_PATH || window.location.pathname.startsWith(VERBA_PATH + "/")
    try {
        if (startedAsVerba || sessionStorage.getItem(VERBA_APP_MARK) === null) {
            sessionStorage.setItem(VERBA_APP_MARK, startedAsVerba || onVerbaPage ? "1" : "0")
        }
        return sessionStorage.getItem(VERBA_APP_MARK) === "1"
    } catch {
        return startedAsVerba || onVerbaPage
    }
}

export const isVerbaAppWindow = readVerbaAppWindow()

const installPrompt = ref<InstallPromptEvent | null>(null)
const installed = ref(isStandaloneApp)

if (typeof window !== "undefined") {
    window.addEventListener("beforeinstallprompt", (event) => {
        event.preventDefault()
        installPrompt.value = event as InstallPromptEvent
    })
    window.addEventListener("appinstalled", () => {
        installPrompt.value = null
        installed.value = true
    })
}

const showUnreadOnIcon = (count: number) => {
    const { setAppBadge, clearAppBadge } = navigator as BadgeNavigator
    const change = count > 0 ? setAppBadge?.call(navigator, count) : clearAppBadge?.call(navigator)
    change?.catch(() => null)
}

const linkOf = (rel: string) => document.querySelector<HTMLLinkElement>(`link[rel="${rel}"]`)

/**
 * What the browser would install is the app of the page in front: Verba on its pages, Aiku everywhere else. The number on
 * the installed icon follows the unread messages on every page.
 */
export function useVerbaApp(isVerba: Ref<boolean>, unread: () => number | null) {
    const manifest = linkOf("manifest")
    const touchIcon = linkOf("apple-touch-icon")
    const aikuManifest = manifest?.dataset.aiku ?? manifest?.href ?? ""
    const aikuTouchIcon = touchIcon?.dataset.aiku ?? touchIcon?.href ?? ""

    watch(isVerba, (isOn) => {
        if (manifest) {
            manifest.href = isOn ? VERBA_MANIFEST : aikuManifest
        }
        if (touchIcon) {
            touchIcon.href = isOn ? VERBA_TOUCH_ICON : aikuTouchIcon
        }
    }, { immediate: true })

    watch(unread, (count) => {
        if (count !== null) {
            showUnreadOnIcon(count)
        }
    }, { immediate: true })
}

export function useVerbaInstall() {
    const install = async () => {
        const prompt = installPrompt.value
        if (!prompt) {
            return
        }
        installPrompt.value = null
        await prompt.prompt()
        installed.value = (await prompt.userChoice).outcome === "accepted"
    }

    return { installPrompt, installed, install }
}

/** What this device can still be offered: installing Verba, and its notifications once the person has not refused them. */
export function useVerbaDeviceOffers() {
    const { permission, endpoint, checked, busy, failed, enable } = useWebPushDevice()
    const { installPrompt, install } = useVerbaInstall()

    const needsHomeScreen = isIosDevice && !isStandaloneApp
    const canPush = computed(() => isPushSupported && !!(usePage().props.auth as { user?: { webpush_public_key?: string | null } } | undefined)?.user?.webpush_public_key)
    const offersPush = computed(() => canPush.value && checked.value && !endpoint.value && permission.value !== "denied" && !needsHomeScreen)

    return { needsHomeScreen, offersPush, installPrompt, install, busy, failed, enable }
}

/** Set by the Verba page while it is open, so a V·Desk opened from elsewhere loads in place, from the cache, instead of reloading the page. */
export const verbaSlackOpener = shallowRef<((channelId: number, href: string) => void) | null>(null)

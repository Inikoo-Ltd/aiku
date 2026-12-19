/*
 * Author Louis Perez
 * Created on 01-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import { computed, shallowRef, watch } from "vue"
import { usePage } from "@inertiajs/vue3"
import axios from "axios"
import { isIosDevice, isPhoneOrTablet, isPushSupported, isStandaloneApp, useWebPushDevice } from "@/Composables/useWebPushDevice"

type BadgeNavigator = Navigator & { setAppBadge?: (count?: number) => Promise<void>, clearAppBadge?: () => Promise<void> }

const OLD_WEB_APP_MARK = "verba-app"

const VERBA_PATH = "/vx"

const OLD_WEB_APP_MANIFEST = "/verba.webmanifest"

const startedAsVerba = typeof window !== "undefined" && new URLSearchParams(window.location.search).get("app") === "verba"

const onVerbaPage = typeof window !== "undefined" && (window.location.pathname === VERBA_PATH || window.location.pathname.startsWith(VERBA_PATH + "/"))

const readOldVerbaWebApp = (): boolean => {
    if (typeof window === "undefined" || !isStandaloneApp) {
        return false
    }
    try {
        if (startedAsVerba || sessionStorage.getItem(OLD_WEB_APP_MARK) === null) {
            sessionStorage.setItem(OLD_WEB_APP_MARK, startedAsVerba || onVerbaPage ? "1" : "0")
        }
        return sessionStorage.getItem(OLD_WEB_APP_MARK) === "1"
    } catch {
        return startedAsVerba || onVerbaPage
    }
}

/**
 * A window of the Verba web app people installed from Chrome before Verba Desktop became the only Verba app. The first of
 * those installs covered every Aiku address, so Chrome opened any Aiku link in it. Such a window is pointed at a manifest
 * with the same id and only /vx in scope, which Chrome takes as an update of that install once all its windows are closed.
 */
export const isOldVerbaWebApp = readOldVerbaWebApp()

if (isOldVerbaWebApp) {
    const manifest = document.querySelector<HTMLLinkElement>('link[rel="manifest"]')
    if (manifest) {
        manifest.href = OLD_WEB_APP_MANIFEST
    }
}

const OLD_WEB_APP_DEVICE = "verba-web-app-device"

let isOldVerbaWebAppReported = false

const oldWebAppDeviceKey = (): string | null => {
    try {
        const known = localStorage.getItem(OLD_WEB_APP_DEVICE)
        if (known) {
            return known
        }
        const created = crypto.randomUUID()
        localStorage.setItem(OLD_WEB_APP_DEVICE, created)
        return created
    } catch {
        return null
    }
}

/**
 * Tells aiku this window is the old Verba web app, once per load, so Devops > Apps counts who still uses it. On a computer
 * Verba no longer opens in it: a load of Verba shows only how to get Verba Desktop. Other Aiku pages still open, in case the
 * window is an installed Aiku app that a Verba notification opened on Verba. Phones keep it, as there is no Verba Desktop for them.
 */
export function reportOldVerbaWebApp() {
    if (!isOldVerbaWebApp || isOldVerbaWebAppReported) {
        return
    }
    isOldVerbaWebAppReported = true
    const deviceKey = oldWebAppDeviceKey()
    const os = (navigator as Navigator & { userAgentData?: { platform?: string } }).userAgentData?.platform || navigator.platform
    const reported = deviceKey
        ? axios.post(route("grp.models.profile.verba-web-app"), {}, {
            headers: { "X-Aiku-App": "verba", "X-Aiku-Device": deviceKey, "X-Aiku-Os": os, "X-Background-Request": "1" },
        }).catch(() => null)
        : Promise.resolve(null)
    if (!isPhoneOrTablet && (onVerbaPage || startedAsVerba)) {
        reported.finally(() => window.location.replace(route("grp.chat.staff.old_chrome_app")))
    }
}

const showUnreadOnIcon = (count: number) => {
    const { setAppBadge, clearAppBadge } = navigator as BadgeNavigator
    const change = count > 0 ? setAppBadge?.call(navigator, count) : clearAppBadge?.call(navigator)
    change?.catch(() => null)
}

/** The number on the installed Aiku icon follows the unread Verba messages on every page. Verba itself is installed only as Verba Desktop. */
export function useVerbaUnreadBadge(unread: () => number | null) {
    watch(unread, (count) => {
        if (count !== null) {
            showUnreadOnIcon(count)
        }
    }, { immediate: true })
}

/** Notifications on this device, offered once the person has not refused them; iPhone and iPad only push to apps on the Home Screen. */
export function useVerbaDeviceOffers() {
    const { permission, endpoint, checked, busy, failed, enable } = useWebPushDevice()

    const iosOutsideHomeScreen = isIosDevice && !isStandaloneApp
    const canPush = computed(() => isPushSupported && !!(usePage().props.auth as { user?: { webpush_public_key?: string | null } } | undefined)?.user?.webpush_public_key)
    const offersPush = computed(() => canPush.value && checked.value && !endpoint.value && permission.value !== "denied" && !iosOutsideHomeScreen)

    return { offersPush, busy, failed, enable }
}

/** Set by the Verba page while it is open, so a V·Desk opened from elsewhere loads in place, from the cache, instead of reloading the page. */
export const verbaSlackOpener = shallowRef<((channelId: number, href: string) => void) | null>(null)

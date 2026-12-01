/*
 * Author Louis Perez
 * Created on 01-12-2026-16h-00m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import { ref, watch, type Ref } from "vue"
import { isStandaloneApp } from "@/Composables/useWebPushDevice"

type InstallPromptEvent = Event & { prompt: () => Promise<void>, userChoice: Promise<{ outcome: "accepted" | "dismissed" }> }

type BadgeNavigator = Navigator & { setAppBadge?: (count?: number) => Promise<void>, clearAppBadge?: () => Promise<void> }

const VERBA_MANIFEST = "/verba.webmanifest"
const VERBA_TOUCH_ICON = "/verba-180.png"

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

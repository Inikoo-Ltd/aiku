/*
 * Author Louis Perez
 * Created on 18-09-2026-16h-36m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

import { watchEffect } from "vue"
import { isDark } from "./isDark.ts"

const DEFAULT_ACCENT = "#4f46e5"

export const readableTextOn = (color: string): string => {
    const hex = color.replace("#", "").trim()
    const full = hex.length === 3 ? hex.split("").map((part) => part + part).join("") : hex.slice(0, 6)
    const [red, green, blue] = [0, 2, 4].map((start) => {
        const channel = parseInt(full.slice(start, start + 2), 16) / 255
        return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4
    })
    const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue
    return Number.isNaN(luminance) || luminance < 0.4 ? "#ffffff" : "#111827"
}

const DARK_CANVAS = "#1b1d21"

const channels = (color: string): number[] => [1, 3, 5].map((start) => parseInt(color.slice(start, start + 2), 16))

const contrastOnDarkCanvas = (color: string): number => {
    const [light, canvas] = [color, DARK_CANVAS].map((hex) => {
        const [red, green, blue] = channels(hex).map((value) => (value / 255 <= 0.03928 ? value / 255 / 12.92 : ((value / 255 + 0.055) / 1.055) ** 2.4))
        return 0.2126 * red + 0.7152 * green + 0.0722 * blue
    })
    return (light + 0.05) / (canvas + 0.05)
}

const readableOnDarkCanvas = (accent: string): string => {
    const hex = accent.replace("#", "").trim()
    const full = `#${hex.length === 3 ? hex.split("").map((part) => part + part).join("") : hex.slice(0, 6)}`
    let lightened = full
    for (let white = 0.05; contrastOnDarkCanvas(lightened) < 4.5; white += 0.05) {
        lightened = `#${channels(full).map((channel) => Math.round(channel + (255 - channel) * white).toString(16).padStart(2, "0")).join("")}`
    }
    return lightened === full ? accent : lightened
}

/* The light variables are set in useAppAccentVariables exactly as before the dark view: the customer area uses that
 * composable too, and its build takes the dark branch out (withoutDarkView in vite.app-plugins.mjs). */
export const darkAccentVariables = (accent: string): Record<string, string> => {
    const shown = readableOnDarkCanvas(accent)
    return {
        "--app-accent": shown,
        "--app-accent-text": readableTextOn(shown),
        "--app-accent-strong": `color-mix(in srgb, ${shown} 85%, white)`,
        "--app-accent-deep": `color-mix(in srgb, ${shown} 70%, white)`,
        "--app-accent-soft": `color-mix(in srgb, ${shown} 14%, ${DARK_CANVAS})`,
        "--app-accent-muted": `color-mix(in srgb, ${shown} 30%, ${DARK_CANVAS})`,
    }
}

export const useAppAccentVariables = (theme: () => string[] | undefined) => {
    watchEffect(() => {
        if (typeof document === "undefined") return
        const accent = theme()?.[4] || DEFAULT_ACCENT
        const root = document.documentElement.style
        if (isDark.value) {
            Object.entries(darkAccentVariables(accent)).forEach(([name, value]) => root.setProperty(name, value))
            return
        }
        root.setProperty("--app-accent", accent)
        root.setProperty("--app-accent-text", readableTextOn(accent))
        root.setProperty("--app-accent-strong", `color-mix(in srgb, ${accent} 80%, black)`)
        root.setProperty("--app-accent-deep", `color-mix(in srgb, ${accent} 60%, black)`)
        root.setProperty("--app-accent-soft", `color-mix(in srgb, ${accent} 10%, white)`)
        root.setProperty("--app-accent-muted", `color-mix(in srgb, ${accent} 25%, white)`)
    })
}

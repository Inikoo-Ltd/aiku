import { computed } from "vue"
import type { CSSProperties } from "vue"
import { verba } from "../state/verba"
import { colourMode } from "./colourMode"
import { readableTextOn } from "./themes"

export interface WallpaperLook {
    pattern?: string | null
    colour?: string | null
    style?: string | null
    own_side?: string | null
    bubble_colour?: string | null
}

export function wallpaperStyleFor(look: WallpaperLook | null | undefined): CSSProperties {
    const chosen = verba.settings?.wallpaper.colours?.find((candidate) => candidate.key === look?.colour)?.hex ?? "#ffffff"
    const isDark = colourMode.value === "dark"
    const colour = isDark ? (look?.colour && look.colour !== "none" ? darkWallpaperOf(chosen) : "var(--surface-canvas)") : chosen
    const ink = isDark ? "255, 255, 255" : "60, 40, 80"
    switch (look?.pattern) {
        case "dots":
            return { background: `radial-gradient(rgba(${ink}, ${isDark ? 0.12 : 0.14}) 1.2px, transparent 1.4px) ${colour}`, backgroundSize: "22px 22px" }
        case "waves":
            return { background: `repeating-linear-gradient(135deg, rgba(${ink}, ${isDark ? 0.05 : 0.05}) 0 2px, transparent 2px 14px) ${colour}` }
        case "watercolour":
            return {
                background: [
                    `radial-gradient(ellipse at 12% 18%, rgba(124, 92, 255, ${isDark ? 0.1 : 0.12}), transparent 45%)`,
                    `radial-gradient(ellipse at 88% 30%, rgba(29, 155, 209, ${isDark ? 0.08 : 0.1}), transparent 50%)`,
                    `radial-gradient(ellipse at 40% 90%, rgba(236, 72, 153, ${isDark ? 0.07 : 0.09}), transparent 50%)`,
                    colour,
                ].join(", "),
                backgroundAttachment: "local",
            }
        case "snow":
            return {
                background: [
                    `radial-gradient(circle at 20% 30%, rgba(250, 204, 21, ${isDark ? 0.22 : 0.3}) 0 2px, transparent 3px)`,
                    `radial-gradient(circle at 70% 60%, rgba(244, 63, 94, ${isDark ? 0.2 : 0.25}) 0 2px, transparent 3px)`,
                    `radial-gradient(circle at 45% 85%, rgba(56, 189, 248, ${isDark ? 0.2 : 0.25}) 0 2px, transparent 3px)`,
                    `radial-gradient(circle at 85% 15%, rgba(74, 222, 128, ${isDark ? 0.2 : 0.25}) 0 2px, transparent 3px)`,
                    colour,
                ].join(", "),
                backgroundSize: "120px 120px, 140px 140px, 160px 160px, 110px 110px, auto",
            }
        default:
            return { background: colour }
    }
}

export function ownBubbleFor(look: WallpaperLook | null | undefined): string | undefined {
    const colour = look?.bubble_colour
    if (!colour || colour === "theme") {
        return undefined
    }
    return colourMode.value === "dark" ? darkBubbleOf(colour) : colour
}

export function ownBubbleTextFor(look: WallpaperLook | null | undefined): string | undefined {
    const colour = look?.bubble_colour
    if (!colour || colour === "theme" || colourMode.value === "dark") {
        return undefined
    }
    return readableTextOn(colour)
}

export const chatLook = computed(() => verba.settings?.wallpaper.stored ?? null)

export const chatWallpaperStyle = computed<CSSProperties>(() => {
    const look = chatLook.value
    const bubble = ownBubbleFor(look)
    const bubbleText = ownBubbleTextFor(look)
    return {
        ...wallpaperStyleFor(look),
        ...(bubble ? { "--own-bubble": bubble } : {}),
        ...(bubbleText ? { "--own-bubble-text": bubbleText } : {}),
    }
})

function hslOf(hex: string): { hue: number, saturation: number, lightness: number } | null {
    const match = hex.trim().match(/^#?([0-9a-f]{6})$/i)
    if (!match) {
        return null
    }
    const value = parseInt(match[1], 16)
    const red = ((value >> 16) & 255) / 255
    const green = ((value >> 8) & 255) / 255
    const blue = (value & 255) / 255
    const max = Math.max(red, green, blue)
    const min = Math.min(red, green, blue)
    const lightness = (max + min) / 2
    const delta = max - min
    if (delta === 0) {
        return { hue: 0, saturation: 0, lightness }
    }
    const saturation = delta / (1 - Math.abs(2 * lightness - 1))
    const hue = max === red ? ((green - blue) / delta) % 6 : max === green ? (blue - red) / delta + 2 : (red - green) / delta + 4
    return { hue: (hue * 60 + 360) % 360, saturation, lightness }
}

function darkVariantOf(hex: string, lightness: number, saturation: number): string {
    const hsl = hslOf(hex)
    if (!hsl) {
        return hex
    }
    const isGrey = hsl.saturation < 0.08
    return `hsl(${Math.round(hsl.hue)} ${isGrey ? 6 : Math.round(saturation * 100)}% ${Math.round(lightness * 100)}%)`
}

export const darkWallpaperOf = (hex: string) => darkVariantOf(hex, 0.15, 0.32)

export const darkBubbleOf = (hex: string) => {
    const hsl = hslOf(hex)
    return hsl && hsl.lightness < 0.4 ? darkVariantOf(hex, 0.3, 0.22) : darkVariantOf(hex, 0.27, 0.38)
}

export function wallpaperSwatchOf(hex: string): string {
    return colourMode.value === "dark" ? darkWallpaperOf(hex) : hex
}

export function bubbleSwatchOf(hex: string): string {
    return colourMode.value === "dark" ? darkBubbleOf(hex) : hex
}

import { computed, type CSSProperties } from "vue"
import { usePage } from "@inertiajs/vue3"
import { isDark as isDarkView } from "@/Composables/isDark"

export type ChatWallpaper = { pattern: string | null; colour: string | null }

export type ChatWallpaperCatalogue = {
    patterns: { key: string; label: string; is_seasonal: boolean; is_new: boolean; users: number }[]
    colours: { key: string; hex: string }[]
    stored: { pattern: string; colour: string; style?: string; own_side?: string; bubble_colour?: string }
}

export const THEME_BUBBLE = "theme"

export const storedBubbleColour = (): string => (usePage().props as any)?.auth?.user?.settings?.chat_wallpapers?.stored?.bubble_colour ?? THEME_BUBBLE

const isDarkColour = (hex: string) => {
    const [r, g, b] = [1, 3, 5].map((start) => parseInt(hex.slice(start, start + 2), 16) / 255).map((channel) => (channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4))
    return 0.2126 * r + 0.7152 * g + 0.0722 * b < 0.4
}

export const applyOwnBubbleColour = (colour: string | null | undefined) => {
    if (typeof document === "undefined") return
    const root = document.documentElement
    const isCustom = !!colour && /^#[0-9a-f]{6}$/i.test(colour)
    root.classList.toggle("vx-own-bubble-custom", isCustom)
    if (isCustom) {
        root.style.setProperty("--vx-own-bubble-custom", colour!)
        const isDark = isDarkColour(colour!)
        root.style.setProperty("--vx-own-bubble-text", isDark ? "#ffffff" : "#1d1c1d")
        root.style.setProperty("--vx-own-bubble-read", isDark ? "#7dd3fc" : "#0369a1")
    } else {
        root.style.removeProperty("--vx-own-bubble-custom")
        root.style.removeProperty("--vx-own-bubble-text")
        root.style.removeProperty("--vx-own-bubble-read")
    }
}

const tiles = import.meta.glob("./wallpapers/*.svg", { eager: true, query: "?url", import: "default" }) as Record<string, string>

export const tileUrl = (pattern: string | null | undefined) => (pattern ? tiles[`./wallpapers/${pattern}.svg`] ?? null : null)

export const COVER_PATTERNS = ["watercolour"]

export const isCoverPattern = (pattern: string | null | undefined) => !!pattern && COVER_PATTERNS.includes(pattern)

export const tileStyle = (pattern: string | null | undefined): CSSProperties => {
    const url = tileUrl(pattern)
    if (!url) return {}
    return isCoverPattern(pattern)
        ? { backgroundImage: `url("${url}")`, backgroundSize: "cover", backgroundPosition: "center", backgroundRepeat: "no-repeat" }
        : { backgroundImage: `url("${url}")`, backgroundRepeat: "repeat" }
}

export const hasWallpaper = (wallpaper: ChatWallpaper | null | undefined) => !!(wallpaper?.pattern || wallpaper?.colour)

const darkWallpaperStyle = ({ pattern, colour }: ChatWallpaper): CSSProperties => {
    const url = tileUrl(pattern)
    const tile = tileStyle(pattern)
    return {
        backgroundColor: colour ? `color-mix(in srgb, ${colour} 10%, #1b1d21)` : "#1b1d21",
        ...tile,
        ...(url && !isCoverPattern(pattern) ? { backgroundImage: Array(3).fill(tile.backgroundImage).join(", ") } : {}),
    }
}

export const wallpaperStyle = (wallpaper: ChatWallpaper | null | undefined): CSSProperties => {
    if (!hasWallpaper(wallpaper)) return {}
    if (isDarkView.value) return darkWallpaperStyle(wallpaper!)
    return {
        backgroundColor: isCoverPattern(wallpaper!.pattern) ? "#fbf7ee" : wallpaper!.colour ?? "#ffffff",
        ...tileStyle(wallpaper!.pattern),
    }
}

export const listSwatch = (conversation: { wallpaper?: ChatWallpaper | null; wallpaper_is_set?: boolean }) =>
    conversation.wallpaper?.colour && conversation.wallpaper_is_set ? conversation.wallpaper.colour : null

export const useBubbles = () => computed(() => (usePage().props as any)?.auth?.user?.settings?.chat_wallpapers?.stored?.style === "bubbles")

export const useOwnOnRight = () => computed(() => (usePage().props as any)?.auth?.user?.settings?.chat_wallpapers?.stored?.own_side === "right")

import { getCurrentWebview } from "@tauri-apps/api/webview"
import { ref } from "vue"

const STORAGE_KEY = "verba.zoom"
const LEVELS = [0.67, 0.75, 0.8, 0.9, 1, 1.1, 1.25, 1.5, 1.75, 2]
const SHOWN_FOR_MS = 1400

export const zoomLevel = ref(rememberedZoom())
export const zoomJustChanged = ref(false)

let hideTimer: ReturnType<typeof setTimeout> | undefined

function rememberedZoom(): number {
    const saved = Number(localStorage.getItem(STORAGE_KEY))
    return LEVELS.includes(saved) ? saved : 1
}

function apply(level: number) {
    zoomLevel.value = level
    void getCurrentWebview().setZoom(level).catch(() => undefined)
}

export function setZoom(level: number) {
    const nearest = LEVELS.reduce((best, candidate) => (Math.abs(candidate - level) < Math.abs(best - level) ? candidate : best), 1)
    localStorage.setItem(STORAGE_KEY, String(nearest))
    apply(nearest)
    zoomJustChanged.value = true
    clearTimeout(hideTimer)
    hideTimer = setTimeout(() => (zoomJustChanged.value = false), SHOWN_FOR_MS)
}

export function zoomIn() {
    const next = LEVELS.find((level) => level > zoomLevel.value + 0.001)
    if (next) {
        setZoom(next)
    }
}

export function zoomOut() {
    const smaller = [...LEVELS].reverse().find((level) => level < zoomLevel.value - 0.001)
    if (smaller) {
        setZoom(smaller)
    }
}

export const resetZoom = () => setZoom(1)

export const canZoomIn = () => zoomLevel.value < LEVELS[LEVELS.length - 1]
export const canZoomOut = () => zoomLevel.value > LEVELS[0]

function onKeydown(event: KeyboardEvent) {
    if (!(event.ctrlKey || event.metaKey) || event.altKey) {
        return
    }
    if (event.key === "=" || event.key === "+" || event.code === "NumpadAdd") {
        event.preventDefault()
        zoomIn()
    } else if (event.key === "-" || event.key === "_" || event.code === "NumpadSubtract") {
        event.preventDefault()
        zoomOut()
    } else if (event.key === "0" || event.code === "Numpad0") {
        event.preventDefault()
        resetZoom()
    }
}

export function startZoom() {
    apply(rememberedZoom())
    window.addEventListener("keydown", onKeydown, true)
    window.addEventListener("storage", (event) => {
        if (event.key === STORAGE_KEY) {
            apply(rememberedZoom())
        }
    })
}

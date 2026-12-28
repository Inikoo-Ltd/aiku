import { invoke } from "@tauri-apps/api/core"
import { emitTo } from "@tauri-apps/api/event"
import { zoomLevel } from "./zoom"

const GRID = 40
const GAP = 8
const SMALLEST = 200

export interface Area {
    x: number
    y: number
    width: number
    height: number
    zoom: number
}

export const openNotes = (area: Area) => invoke<void>("open_notes", { area }).catch(() => undefined)
export const placeNotes = (area: Area | null, takesFocus: boolean) => invoke<void>("place_notes", { area, takesFocus }).catch(() => undefined)
export const leaveNotes = () => invoke<void>("leave_notes").catch(() => undefined)
export const closeNotes = () => invoke<void>("close_notes").catch(() => undefined)
export const forwardToNotes = (change: Record<string, unknown>) => void emitTo("notes", "staff-notes-changed", change).catch(() => undefined)

function layerOf(element: Element, host: Element) {
    let layer = element
    for (let parent: Element | null = element; parent && !parent.contains(host); parent = parent.parentElement) {
        layer = parent
        if (getComputedStyle(parent).position === "fixed") {
            break
        }
    }
    return layer
}

/** The notes are a web view of their own, always in front of this page. So they make room for whatever Verba shows over them: a card at the top or bottom takes its strip, anything bigger takes it all. */
export function freeArea(host: HTMLElement): Area | null {
    const whole = host.getBoundingClientRect()
    const middle = (whole.top + whole.bottom) / 2
    const layers = new Set<Element>()
    for (let y = whole.top + GRID / 4; y < whole.bottom; y += GRID) {
        for (let x = whole.left + GRID / 4; x < whole.right; x += GRID) {
            const element = document.elementFromPoint(x, y)
            if (element && element !== host && !element.contains(host)) {
                layers.add(layerOf(element, host))
            }
        }
    }
    let { top, bottom } = whole
    for (const layer of layers) {
        const rect = layer.getBoundingClientRect()
        if (rect.height > whole.height / 2) {
            return null
        }
        if ((rect.top + rect.bottom) / 2 < middle) {
            top = Math.max(top, rect.bottom + GAP)
        } else {
            bottom = Math.min(bottom, rect.top - GAP)
        }
    }
    if (bottom - top < SMALLEST) {
        return null
    }
    const zoom = zoomLevel.value
    return { x: whole.left * zoom, y: top * zoom, width: whole.width * zoom, height: (bottom - top) * zoom, zoom }
}

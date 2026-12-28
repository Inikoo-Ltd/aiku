/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 13:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

export type DialogPosition = "center" | "top" | "bottom" | "left" | "right"
export type DialogSectionPassThrough = string | { class?: unknown, style?: unknown }
export type DialogPassThrough = Partial<Record<"mask" | "root" | "header" | "title" | "content" | "footer", DialogSectionPassThrough>>

interface Offset {
    x: number
    y: number
}

interface Box {
    left: number
    top: number
    right: number
    bottom: number
}

export const sectionAttributes = (section?: DialogSectionPassThrough): { class?: unknown, style?: unknown } =>
    typeof section === "string" ? { class: section } : section ?? {}

export const widthAtViewport = (breakpoints: Record<string, string> | undefined, viewportWidth: number): string | null =>
    Object.entries(breakpoints ?? {}).reduce<string | null>(
        (width, [maxWidth, widthBelow]) => viewportWidth <= Number.parseFloat(maxWidth) ? widthBelow : width,
        null,
    )

const clamp = (value: number, lowest: number, highest: number): number => Math.min(Math.max(value, lowest), Math.max(lowest, highest))

export const offsetInsideViewport = (moved: Offset, box: Box, viewport: { width: number, height: number }): Offset => ({
    x: clamp(moved.x, -box.left, viewport.width - box.right),
    y: clamp(moved.y, -box.top, viewport.height - box.bottom),
})

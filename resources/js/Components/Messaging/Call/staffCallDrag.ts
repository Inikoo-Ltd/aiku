export type PanelOffset = { x: number, y: number }
export type PanelRect = { left: number, top: number, width: number, height: number }
export type ViewportSize = { width: number, height: number }

export const PANEL_EDGE_MARGIN = 4

export const clampPanelOffset = (wanted: PanelOffset, current: PanelOffset, rect: PanelRect, viewport: ViewportSize, margin = PANEL_EDGE_MARGIN): PanelOffset => {
    const restingLeft = rect.left - current.x
    const restingTop = rect.top - current.y
    const clamp = (value: number, lowest: number, highest: number) => Math.min(Math.max(value, lowest), Math.max(lowest, highest))
    return {
        x: clamp(wanted.x, margin - restingLeft, viewport.width - margin - rect.width - restingLeft),
        y: clamp(wanted.y, margin - restingTop, viewport.height - margin - rect.height - restingTop),
    }
}

export const isDragHandleTarget = (target: EventTarget | null) => !(target as Element | null)?.closest?.("button, a, input, select, textarea, [role='button']")

export type StaffCallLayout = "grid" | "focus"

const LAYOUT_KEY = "aiku.staff-call.layout"

export const rememberedLayout = (): StaffCallLayout => {
    try {
        return window.localStorage.getItem(LAYOUT_KEY) === "focus" ? "focus" : "grid"
    } catch {
        return "grid"
    }
}

export const rememberLayout = (layout: StaffCallLayout) => {
    try {
        window.localStorage.setItem(LAYOUT_KEY, layout)
    } catch {
        return
    }
}

export interface GridPage {
    perPage: number
    columns: number
    tileWidth: number
}

const ASPECT = 9 / 16

/**
 * How many video tiles fit on one page of the grid, and how wide each is, for a box of this size: the biggest tiles that
 * still keep every one at least minWidth wide, like Zoom's gallery, and never more than maxPerPage on a page.
 */
export const gridPage = (count: number, width: number, height: number, minWidth: number, maxPerPage = 49, gap = 8): GridPage => {
    const maxColumns = Math.max(1, Math.floor((width + gap) / (minWidth + gap)))
    const maxRows = Math.max(1, Math.floor((height + gap) / (minWidth * ASPECT + gap)))
    const perPage = Math.max(1, Math.min(count, maxColumns * maxRows, maxPerPage))
    let best = { columns: 1, tileWidth: 0 }
    for (let columns = 1; columns <= Math.min(maxColumns, perPage); columns++) {
        const rows = Math.ceil(perPage / columns)
        if (rows > maxRows) continue
        const tileWidth = Math.min((width - (columns - 1) * gap) / columns, ((height - (rows - 1) * gap) / rows) / ASPECT)
        if (tileWidth > best.tileWidth) best = { columns, tileWidth }
    }
    return { perPage, columns: best.columns, tileWidth: Math.floor(Math.max(best.tileWidth, Math.min(minWidth, width))) }
}

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 21:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import type { IconProp } from "@fortawesome/fontawesome-svg-core"

export interface MenuItem {
    label?: string
    description?: string
    icon?: IconProp
    disabled?: boolean
    separator?: boolean
    command?: () => unknown
    items?: MenuItem[]
    [extra: string]: unknown
}

export interface MenuRow {
    kind: "item" | "heading" | "separator"
    item: MenuItem
    hasSubmenu: boolean
}

export const menuRows = (model: MenuItem[], hasSubmenus = false): MenuRow[] =>
    model.flatMap((item): MenuRow[] => {
        if (item.separator) {
            return [{ kind: "separator", item, hasSubmenu: false }]
        }
        if (item.items && !hasSubmenus) {
            return [{ kind: "heading", item, hasSubmenu: false }, ...menuRows(item.items)]
        }
        return [{ kind: "item", item, hasSubmenu: !!item.items?.length }]
    })

export const isUsable = (row: MenuRow | undefined): row is MenuRow => row?.kind === "item" && !row.item.disabled

export const stepRow = (rows: MenuRow[], current: number, step: 1 | -1): number => {
    const start = current < 0 && step < 0 ? rows.length : current

    for (let distance = 1; distance <= rows.length; distance++) {
        const index = (start + step * distance + rows.length * 2) % rows.length
        if (isUsable(rows.at(index))) {
            return index
        }
    }
    return -1
}

export const rowStartingWith = (rows: MenuRow[], current: number, letter: string): number => {
    const startsWithLetter = (row: MenuRow) => isUsable(row) && (row.item.label ?? "").toLocaleLowerCase().startsWith(letter.toLocaleLowerCase())
    const next = rows.findIndex((row, index) => index > current && startsWithLetter(row))

    return next >= 0 ? next : rows.findIndex(startsWithLetter)
}

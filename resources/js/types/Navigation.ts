import { routeType } from "@/types/route"

export interface DropdownLink {
    label?: string
    tooltip: string
    icon: string[]
    route: {
        all: string[]
        selected: string[]
    }
}

export interface SubSection {
    label: string | null
    note?: string
    noteIcon?: string | string[]
    icon?: string | string[]
    tooltip?: string
    root: string
    roots?: string[]
    route: routeType
    badge?: string
    alignRight?: boolean
    parts?: { label: string; root: string; route: routeType }[]
}

export interface Navigation {
    root?: string  // For Navigation active state purpose
    roots?: string[]
    excludeRoots?: string[]
    label: string
    tooltip?: string
    scope?: string
    icon?: string[] | string
    route?: routeType
    indicator?: boolean  // To show red dot indicator
    right_label?: {
        label?: string
        number?: number
        icon?: string[]
        icon_rotation?: number
        is_important?: boolean
        class?: string
        tooltip?: string
    }
    shortcut?: {
        label: string
        icon?: string[] | string
        route: routeType
    }
    topMenu?: {
        subSections?: SubSection[]
        dropdown?: {
            links: DropdownLink[]
        }
    }
}

export interface grpNavigation {
    [key: string]: Navigation
}

export interface orgNavigation {
    [orgKey: string]: {
        [shopKey: string]: {
            [navShopKey: string]: {
                type?: string  // 'shop' || 'dropshipping'
                subNavigation: Navigation
            }
        }
    }
}
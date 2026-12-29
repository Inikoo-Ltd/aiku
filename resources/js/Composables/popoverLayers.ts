/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 20:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import { CLOSING_SELECTOR, DIALOG_SELECTOR, DROPDOWN_LAYERS, INLINE_DROPDOWN_SELECTOR, MODAL_LAYERS } from "./overlayLayers.ts"

export const POPOVER_BASE_Z_INDEX = 1000

const HEADLESS_MODAL_SELECTOR = "#headlessui-portal-root > *"
const FLOATING_VUE_SELECTOR = ".v-popper__popper--shown:not(.v-popper--theme-tooltip)"
const HEADLESS_LISTBOX_SELECTOR = "[data-headlessui-state~='open'] [role='listbox']"

const DROPDOWN_SELECTOR = [...DROPDOWN_LAYERS, FLOATING_VUE_SELECTOR].join(", ")
const LAYER_SELECTOR = [DIALOG_SELECTOR, ...MODAL_LAYERS, HEADLESS_MODAL_SELECTOR, DROPDOWN_SELECTOR].join(", ")
const INLINE_SELECTOR = `${INLINE_DROPDOWN_SELECTOR}, ${HEADLESS_LISTBOX_SELECTOR}`

const isShown = (element: Element): boolean => element.getClientRects().length > 0 && !element.matches(CLOSING_SELECTOR)

export const openLayers = (): Element[] => Array.from(document.querySelectorAll(LAYER_SELECTOR)).filter(isShown)

export const isLayerOpenedFrom = (panel: Element, layersBelow: Element[]): boolean =>
    panel.querySelector(INLINE_SELECTOR) !== null
    || openLayers().some((layer) => layer !== panel && !layersBelow.includes(layer))

export const isPressOutside = (panel: Element, pressed: Element, layersBelow: Element[]): boolean => {
    if (panel.contains(pressed)) {
        return false
    }
    const dropdown = pressed.closest(DROPDOWN_SELECTOR)

    return dropdown === null || layersBelow.includes(dropdown)
}

export const triggerOf = (event: { currentTarget?: unknown } | null | undefined, target: unknown): unknown =>
    event ? event.currentTarget ?? target : null

export const popoverZIndex = (openedFrom: Element | null | undefined): number => {
    const own = openedFrom ? Number.parseInt(getComputedStyle(openedFrom).zIndex, 10) || 0 : 0

    return openedFrom ? Math.max(own, popoverZIndex(openedFrom.parentElement)) : POPOVER_BASE_Z_INDEX
}

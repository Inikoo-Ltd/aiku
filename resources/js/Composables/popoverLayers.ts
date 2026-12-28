/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 20:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

export const POPOVER_BASE_Z_INDEX = 1000

const MODAL_LAYERS = [
    "[data-overlay='dialog']",
    ".p-dialog-mask",
    ".p-drawer",
    "#headlessui-portal-root > *",
]

const DROPDOWN_LAYERS = [
    "[data-overlay='popover']",
    "[data-overlay='menu']",
    "[data-overlay='list']",
    ".p-confirmpopup",
    ".p-menu-overlay",
    ".p-tieredmenu-overlay",
    ".p-contextmenu",
    ".p-select-overlay",
    ".p-multiselect-overlay",
    ".p-autocomplete-overlay",
    ".p-cascadeselect-overlay",
    ".p-treeselect-overlay",
    ".p-datepicker-panel",
    ".dp--menu-wrapper",
    ".v-popper__popper--shown:not(.v-popper--theme-tooltip)",
]

const DROPDOWN_SELECTOR = DROPDOWN_LAYERS.join(", ")
const LAYER_SELECTOR = [...MODAL_LAYERS, ...DROPDOWN_LAYERS].join(", ")
const INLINE_DROPDOWN_SELECTOR = ".multiselect.is-open, [data-headlessui-state~='open'] [role='listbox']"
const CLOSING_SELECTOR = "[class*='-leave-active']"

const isShown = (element: Element): boolean => element.getClientRects().length > 0 && !element.matches(CLOSING_SELECTOR)

export const openLayers = (): Element[] => Array.from(document.querySelectorAll(LAYER_SELECTOR)).filter(isShown)

export const isLayerOpenedFrom = (panel: Element, layersBelow: Element[]): boolean =>
    panel.querySelector(INLINE_DROPDOWN_SELECTOR) !== null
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

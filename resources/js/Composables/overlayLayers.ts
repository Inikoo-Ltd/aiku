/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 13:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import { computed, shallowRef } from "vue"

export const DIALOG_BASE_Z_INDEX = 1000

export const DIALOG_SELECTOR = "[data-overlay='dialog']"

const FLOATING_LAYERS = [
    "[data-overlay='popover']",
    "[data-overlay='menu']",
    "[data-overlay='list']",
    ".p-drawer-mask",
    ".p-drawer",
    ".p-popover",
    ".p-menu-overlay",
    ".p-tieredmenu-overlay",
    ".p-contextmenu",
    ".p-select-overlay",
    ".p-multiselect-overlay",
    ".p-autocomplete-overlay",
    ".p-cascadeselect-overlay",
    ".p-treeselect-overlay",
    ".p-image-mask",
    ".dp--menu-wrapper",
]

const FLOATING_SELECTOR = FLOATING_LAYERS.join(", ")
const INLINE_DROPDOWN_SELECTOR = ".multiselect.is-open"
const FOCUS_OWNER_SELECTOR = `[role='dialog'], [role='alertdialog'], [role='menu'], [role='listbox'], ${FLOATING_SELECTOR}`
const CLOSING_SELECTOR = "[class*='-leave-active']"
const HEADLESS_PORTAL_SELECTOR = "#headlessui-portal-root"
const APP_ROOT_ID = "app"

export type OpenDialog = { id: string, isModal: boolean, mask: HTMLElement }

const openDialogs = shallowRef<OpenDialog[]>([])

export const pushDialog = (dialog: OpenDialog): void => {
    openDialogs.value = [...openDialogs.value.filter(({ id }) => id !== dialog.id), dialog]
}

export const removeDialog = (id: string): void => {
    openDialogs.value = openDialogs.value.filter((dialog) => dialog.id !== id)
}

export const isTopDialog = (id: string): boolean => openDialogs.value.at(-1)?.id === id

export const useIsTopModalDialog = (id: string) =>
    computed(() => openDialogs.value.filter(({ isModal }) => isModal).at(-1)?.id === id)

export const elementsOutsideThePage = (dialogId: string): HTMLElement[] => {
    const level = openDialogs.value.findIndex(({ id }) => id === dialogId)
    const lowerMasks = openDialogs.value.slice(0, level === -1 ? undefined : level).map(({ mask }) => mask)

    return Array.from(document.body.children).filter((element): element is HTMLElement =>
        element instanceof HTMLElement && element.id !== APP_ROOT_ID && !lowerMasks.includes(element))
}

export const isInsideHeadlessModal = (target: EventTarget | null): boolean =>
    target instanceof Element && target.closest(HEADLESS_PORTAL_SELECTOR) !== null

const isVisible = (element: Element): boolean => element.getClientRects().length > 0

const zIndexOf = (element: Element): number => Number.parseInt(getComputedStyle(element).zIndex, 10) || 0

export const visibleFloatingLayers = (): Element[] =>
    Array.from(document.querySelectorAll(FLOATING_SELECTOR)).filter(isVisible)

export const zIndexAbove = (layers: Element[]): number =>
    Math.max(DIALOG_BASE_Z_INDEX, ...openDialogs.value.map(({ mask }) => zIndexOf(mask)), ...layers.map(zIndexOf))

const ancestorsOf = (element: Element | null): Element[] => element ? [element, ...ancestorsOf(element.parentElement)] : []

export const popupZIndexAbove = (openedFrom: Element | null, popup: Element): number =>
    zIndexAbove([...visibleFloatingLayers().filter((layer) => layer !== popup), ...ancestorsOf(openedFrom)]) + 1

export const isLayerOpenAbove = (mask: HTMLElement, target: EventTarget | null): boolean => {
    const focusOwner = target instanceof Element ? target.closest(FOCUS_OWNER_SELECTOR) : null
    if (focusOwner && !mask.contains(focusOwner)) {
        return true
    }
    if (mask.querySelector(INLINE_DROPDOWN_SELECTOR)) {
        return true
    }
    const maskZIndex = zIndexOf(mask)

    return visibleFloatingLayers()
        .filter((layer) => !layer.matches(CLOSING_SELECTOR))
        .some((layer) => mask.contains(layer) || zIndexOf(layer) > maskZIndex)
}

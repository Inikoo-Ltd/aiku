/*
 * Author Louis Perez
 * Created on 03-12-2026-17h-40m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
 */

import { onMounted, onUnmounted, toValue, type MaybeRefOrGetter } from "vue"

const OVERLAY_SELECTOR = "[data-overlay], [role='dialog'], [role='alertdialog'], [role='menu'], [role='listbox'], .p-popover, .p-dialog, .p-overlay-mask"

const isTypingTarget = (target: EventTarget | null) => {
    if (!(target instanceof HTMLElement)) return false
    if (target.isContentEditable) return true
    if (target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement) return true
    return target instanceof HTMLInputElement && !["checkbox", "radio", "button", "submit", "reset", "range", "color", "file"].includes(target.type)
}

const isOverlayOpen = () => Array.from(document.querySelectorAll<HTMLElement>(OVERLAY_SELECTOR)).some((element) => element.offsetParent !== null || element.getClientRects().length > 0)

export function useTypeToFocus(focus: () => void, isEnabled: MaybeRefOrGetter<boolean> = true) {
    const onKeydown = (event: KeyboardEvent) => {
        if (!toValue(isEnabled) || event.defaultPrevented || event.isComposing) return
        if (event.ctrlKey || event.metaKey || event.altKey) return
        if (event.key.length !== 1 || event.key === " ") return
        if (isTypingTarget(event.target) || isTypingTarget(document.activeElement)) return
        if (isOverlayOpen()) return
        focus()
    }

    onMounted(() => window.addEventListener("keydown", onKeydown))
    onUnmounted(() => window.removeEventListener("keydown", onKeydown))
}

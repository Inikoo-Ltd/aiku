/*
    * Author: Vika Aqordi
    * Created on: 2026-12-29
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

const TABBABLE = ["a[href]", "area[href]", "button:not([disabled])", "input:not([disabled])", "select:not([disabled])", "textarea:not([disabled])", "iframe", "summary", "audio[controls]", "video[controls]", "[contenteditable]:not([contenteditable='false'])", "[tabindex]"]
    .map((selector) => `${selector}:not([tabindex^='-']):not([data-focus-guard])`)
    .join(",")

export const focusEdge = (container: HTMLElement, edge: "first" | "last") => {
    const candidates = Array.from(container.querySelectorAll<HTMLElement>(TABBABLE))
    if (edge === "last") {
        candidates.reverse()
    }
    candidates.some((candidate) => {
        candidate.focus()
        return document.activeElement === candidate
    })
}

const DIALOG_BACKDROPS = ".dialog-backdrop, .picker-backdrop, .backdrop"

function closeTopDialog(event: KeyboardEvent) {
    if (event.key !== "Escape" || event.defaultPrevented || event.isComposing) {
        return
    }
    if (document.querySelector(".floating-panel")) {
        return
    }
    const backdrops = document.querySelectorAll<HTMLElement>(DIALOG_BACKDROPS)
    const top = backdrops[backdrops.length - 1]
    if (!top) {
        return
    }
    event.preventDefault()
    event.stopImmediatePropagation()
    top.dispatchEvent(new MouseEvent("click", { bubbles: true, cancelable: true }))
}

export function closeDialogsWithEscape() {
    window.addEventListener("keydown", closeTopDialog, true)
}

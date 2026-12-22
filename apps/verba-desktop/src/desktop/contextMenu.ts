function hideBrowserMenu(event: MouseEvent) {
    const element = event.target as HTMLElement | null
    const isEditable = !!element?.closest("input, textarea, [contenteditable='true']")
    if (!isEditable && !window.getSelection()?.toString()) {
        event.preventDefault()
    }
}

export function hideBrowserMenuOutsideText() {
    window.addEventListener("contextmenu", hideBrowserMenu)
}

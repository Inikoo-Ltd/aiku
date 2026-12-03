const PANEL_GUTTER = 8

type PopoverInstance = { container?: HTMLElement | null; target?: HTMLElement | null } | null | undefined

export function keepPopoverInPanel(popover: PopoverInstance, panelSelector = "[data-chat-drop]"): void {
    const container = popover?.container
    const target = popover?.target
    if (!container || !target) {
        return
    }

    const panel = target.closest(panelSelector)?.getBoundingClientRect()
    const viewportWidth = document.documentElement.clientWidth
    const minLeft = Math.max(panel?.left ?? 0, 0) + PANEL_GUTTER
    const maxRight = Math.min(panel?.right ?? viewportWidth, viewportWidth) - PANEL_GUTTER

    container.style.maxWidth = `${Math.max(maxRight - minLeft, 0)}px`

    const popoverBox = container.getBoundingClientRect()
    const fittedLeft = Math.max(minLeft, Math.min(popoverBox.left, maxRight - popoverBox.width))
    const shift = fittedLeft - popoverBox.left
    if (shift === 0) {
        return
    }

    container.style.insetInlineStart = `${parseFloat(container.style.insetInlineStart || "0") + shift}px`

    const arrowLeft = Math.max(target.getBoundingClientRect().left - fittedLeft, 0)
    const arrowProperty = Array.from(container.style).find((property) => property.endsWith("arrow-left"))
    if (arrowProperty) {
        container.style.setProperty(arrowProperty, `${arrowLeft}px`)
    }
}

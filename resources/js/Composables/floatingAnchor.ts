/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

export type Anchor = {
    element: HTMLElement | null
    contextElement?: Element
    getBoundingClientRect: () => DOMRect
}

export const anchorOf = (target: EventTarget | null | undefined): Anchor => {
    const element = target instanceof HTMLElement ? target : null
    const isShown = () => element !== null && element.isConnected && element.getClientRects().length > 0
    let lastBox = isShown() ? element!.getBoundingClientRect() : new DOMRect(window.innerWidth / 2, window.innerHeight / 3, 0, 0)

    return {
        element,
        contextElement: element ?? undefined,
        getBoundingClientRect: () => {
            if (isShown()) {
                lastBox = element!.getBoundingClientRect()
            }
            return lastBox
        },
    }
}

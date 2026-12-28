/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

export interface Anchor {
    element: HTMLElement | null
    contextElement?: Element
    getBoundingClientRect: () => DOMRect
}

export const anchorOf = (target: EventTarget | null | undefined): Anchor => {
    const element = target instanceof HTMLElement ? target : null
    const shownElement = () => element?.isConnected && element.getClientRects().length > 0 ? element : null
    let lastBox = shownElement()?.getBoundingClientRect() ?? new DOMRect(window.innerWidth / 2, window.innerHeight / 3, 0, 0)

    return {
        element,
        contextElement: element ?? undefined,
        getBoundingClientRect: () => {
            lastBox = shownElement()?.getBoundingClientRect() ?? lastBox
            return lastBox
        },
    }
}

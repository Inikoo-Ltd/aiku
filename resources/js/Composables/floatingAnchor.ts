/*
    * Author: Vika Aqordi
    * Created on: 2026-12-28 16:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

type PageElement = HTMLElement | SVGElement

export interface Anchor {
    element: PageElement | null
    contextElement?: Element
    getBoundingClientRect: () => DOMRect
}

export const toElement = (target: unknown): PageElement | null =>
    typeof target === "object" && target !== null && "getClientRects" in target ? target as PageElement : null

export const anchorOf = (target: EventTarget | null | undefined): Anchor => {
    const element = toElement(target)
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

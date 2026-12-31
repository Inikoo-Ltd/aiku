import type { ComputedRef, InjectionKey, Slots, WritableComputedRef } from "vue"

export type PanelValue = string | number

export type AccordionValue = PanelValue | PanelValue[] | null

export interface AccordionContext {
    id: string
    slots: Slots
    open: WritableComputedRef<AccordionValue>
    multiple: ComputedRef<boolean>
}

export interface AccordionPanelContext {
    isOpen: ComputedRef<boolean>
    headerId: ComputedRef<string>
    contentId: ComputedRef<string>
    toggle: () => void
}

export const accordionKey: InjectionKey<AccordionContext> = Symbol("accordion")

export const accordionPanelKey: InjectionKey<AccordionPanelContext> = Symbol("accordion-panel")

export const isPanelOpen = (open: AccordionValue | undefined, value: PanelValue): boolean =>
    Array.isArray(open) ? open.includes(value) : open === value

export const toggledPanels = (open: AccordionValue | undefined, value: PanelValue, multiple: boolean): AccordionValue => {
    const isOpen = isPanelOpen(open, value)
    if (!multiple) {
        return isOpen ? null : value
    }
    const values = Array.isArray(open) ? open : [open].filter((each): each is PanelValue => each !== null && each !== undefined)

    return isOpen ? values.filter((each) => each !== value) : [...values, value]
}

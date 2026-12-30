import type { ComputedRef, InjectionKey, Ref } from "vue"

export type TabValue = string | number

export interface TabsContext {
    id: string
    current: Ref<TabValue | null | undefined>
    lazy: ComputedRef<boolean>
    select: (value: TabValue) => void
}

export const tabsKey: InjectionKey<TabsContext> = Symbol("tabs")

import type { ComputedRef, InjectionKey, WritableComputedRef } from "vue"

export type TabValue = string | number

export type SelectedTab = TabValue | null

export interface TabsContext {
    id: string
    current: WritableComputedRef<SelectedTab>
    lazy: ComputedRef<boolean>
}

export const tabsKey: InjectionKey<TabsContext> = Symbol("tabs")

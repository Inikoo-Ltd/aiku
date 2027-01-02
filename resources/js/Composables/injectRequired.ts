import { inject, type InjectionKey } from "vue"

export const injectRequired = <Value>(key: InjectionKey<Value>): Value => {
    const value = inject(key)
    if (value === undefined) {
        throw new Error(`Missing parent component for ${String(key)}`)
    }

    return value
}

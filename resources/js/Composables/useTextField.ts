/*
    * Author: Vika Aqordi
    * Created on: 2026-12-30 08:48
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

import { computed, ref, watch } from "vue"

export interface TextFieldProps {
    modelValue?: unknown
    defaultValue?: unknown
    size?: "small" | "large" | null
    fluid?: boolean
    invalid?: boolean
    unstyled?: boolean
}

export const useTextField = (props: TextFieldProps, emitValue: (value: string) => void) => {
    const text = ref(props.defaultValue !== undefined ? props.defaultValue : props.modelValue)

    watch(() => props.modelValue, (value) => (text.value = value))
    watch(() => props.defaultValue, (value) => (text.value = value))

    const onInput = (event: Event) => {
        const value = (event.target as HTMLInputElement | HTMLTextAreaElement).value
        text.value = value
        emitValue(value)
    }

    const fieldClasses = computed(() => props.unstyled ? [] : [
        "app-text-field",
        props.size === "small" && "app-text-field-small",
        props.size === "large" && "app-text-field-large",
        props.fluid && "app-text-field-fluid",
        props.invalid && "app-text-field-invalid",
    ])

    return { text, onInput, fieldClasses }
}

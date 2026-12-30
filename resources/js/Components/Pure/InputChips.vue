<script setup lang="ts">
import { computed, ref, useAttrs, type StyleValue } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimesCircle } from "@far"
import { ctrans } from "@/Composables/useTrans"
import { isChipLimitReached, withChip, withoutChipAt, withPastedChips } from "@/Composables/chipValues"
import { passThroughAttributes, typedTextOf } from "@/Composables/selectOptions"

type ChipsSection = "root" | "input" | "chipItem" | "chip" | "chipIcon" | "inputItem" | "inputItemField"

defineOptions({ inheritAttrs: false })

const props = withDefaults(
    defineProps<{
        modelValue?: string[] | null
        max?: number | null
        separator?: string | null
        addOnBlur?: boolean
        allowDuplicate?: boolean
        placeholder?: string | null
        disabled?: boolean
        invalid?: boolean
        fluid?: boolean
        variant?: "filled" | "outlined" | null
        inputId?: string | null
        inputClass?: unknown
        inputStyle?: StyleValue
        ariaLabel?: string | null
        ariaLabelledby?: string | null
        pt?: Partial<Record<ChipsSection, unknown>> | null
    }>(),
    {
        modelValue: null,
        max: null,
        separator: null,
        allowDuplicate: true,
    },
)

const emit = defineEmits<{
    "update:modelValue": [value: string[]]
    add: [event: { originalEvent: Event, value: string[] }]
    remove: [event: { originalEvent: Event, value: string[] }]
    focus: [event: FocusEvent]
    blur: [event: FocusEvent]
}>()

const attrs = useAttrs()

const input = ref<HTMLInputElement | null>(null)
const container = ref<HTMLElement | null>(null)
const focused = ref(false)
const focusedIndex = ref<number | null>(null)
const typed = ref("")

const values = computed(() => props.modelValue ?? [])

const maxedOut = computed(() => isChipLimitReached(values.value, props.max))

const rules = computed(() => ({ allowDuplicate: props.allowDuplicate, max: props.max }))

const section = (name: ChipsSection, context?: Record<string, unknown>) => passThroughAttributes(Reflect.get(props.pt ?? {}, name), context)

const clearTyped = () => {
    typed.value = ""
    if (input.value) {
        input.value.value = ""
    }
}

const commit = (event: Event, value: string[], preventDefault: boolean) => {
    emit("update:modelValue", value)
    emit("add", { originalEvent: event, value })
    clearTyped()
    if (preventDefault) {
        event.preventDefault()
    }
}

const addChip = (event: Event, text: string, preventDefault: boolean) => {
    const next = withChip(values.value, text, rules.value)
    if (next) {
        commit(event, next, preventDefault)
    }
}

const removeChip = (event: Event, index: number) => {
    if (props.disabled) {
        return
    }
    const removed = values.value.slice(index, index + 1)
    focusedIndex.value = null
    input.value?.focus()
    emit("update:modelValue", withoutChipAt(values.value, index))
    emit("remove", { originalEvent: event, value: removed })
}

const onInput = (event: Event) => {
    typed.value = typedTextOf(event)
    focusedIndex.value = null
}

const onFocus = (event: FocusEvent) => {
    focused.value = true
    focusedIndex.value = null
    emit("focus", event)
}

const onBlur = (event: FocusEvent) => {
    focused.value = false
    focusedIndex.value = null
    if (props.addOnBlur) {
        addChip(event, typedTextOf(event), false)
    }
    emit("blur", event)
}

const removeLastChip = (event: KeyboardEvent, text: string) => {
    if (text.length === 0 && values.value.length > 0) {
        removeChip(event, focusedIndex.value ?? values.value.length - 1)
    }
}

const addTypedChip = (event: KeyboardEvent, text: string) => {
    if (text.trim().length > 0 && !maxedOut.value) {
        addChip(event, text, true)
    }
}

const focusChipsFromInput = (event: KeyboardEvent, text: string) => {
    if (text.length === 0 && values.value.length > 0) {
        container.value?.focus()
    }
}

const keepArrowRightInInput = (event: KeyboardEvent) => {
    event.stopPropagation()
}

const typingKeys = new Map([
    ["Backspace", removeLastChip],
    ["Enter", addTypedChip],
    ["ArrowLeft", focusChipsFromInput],
    ["ArrowRight", keepArrowRightInInput],
])

const isSeparatorKey = (key: string) => {
    const separator = props.separator
    if (!separator) {
        return false
    }

    return separator === key || key.match(separator) !== null
}

const onKeydown = (event: KeyboardEvent) => {
    const text = typedTextOf(event)
    const handler = typingKeys.get(event.key)
    if (handler) {
        handler(event, text)

        return
    }
    if (isSeparatorKey(event.key)) {
        addChip(event, text, true)
    }
}

const onPaste = (event: ClipboardEvent) => {
    if (!props.separator) {
        return
    }
    const pasted = event.clipboardData?.getData("Text")
    if (pasted) {
        commit(event, withPastedChips(values.value, pasted, props.separator, rules.value), true)
    }
}

const focusPreviousChip = () => {
    focusedIndex.value = focusedIndex.value === null ? values.value.length - 1 : Math.max(0, focusedIndex.value - 1)
}

const focusNextChip = () => {
    if (focusedIndex.value === values.value.length - 1) {
        focusedIndex.value = null
        input.value?.focus()
    } else if (focusedIndex.value !== null) {
        focusedIndex.value++
    }
}

const removeFocusedChip = (event: KeyboardEvent) => {
    if (focusedIndex.value !== null) {
        removeChip(event, focusedIndex.value)
    }
}

const chipKeys = new Map([
    ["ArrowLeft", focusPreviousChip],
    ["ArrowRight", focusNextChip],
    ["Backspace", removeFocusedChip],
])

const onContainerKeydown = (event: KeyboardEvent) => {
    if (event.target === input.value || typed.value.length > 0 || values.value.length === 0) {
        return
    }
    chipKeys.get(event.key)?.(event)
}

const rootClasses = computed(() => [
    "app-inputchips",
    props.fluid ? "flex w-full" : "inline-flex",
    { "app-inputchips-focus": focused.value, "app-inputchips-disabled": props.disabled, "app-inputchips-invalid": props.invalid },
])

const listClasses = computed(() => [
    "app-inputchips-input m-0 flex w-full cursor-text list-none flex-wrap items-center gap-1 overflow-hidden rounded-md border shadow-sm outline-none transition-colors duration-200",
    values.value.length ? "px-1 py-1" : "px-3 py-1",
    props.disabled ? "bg-slate-200 text-slate-500" : props.variant === "filled" ? "bg-slate-50 text-slate-700" : "bg-white text-slate-700",
    props.invalid
        ? "border-red-400"
        : focused.value
            ? "border-[var(--app-accent,var(--theme-color-0,#6b7280))]"
            : props.disabled ? "border-slate-300" : "border-slate-300 hover:border-slate-400",
])
</script>

<template>
    <div v-bind="{ ...attrs, ...section('root') }" :class="rootClasses">
        <ul
            ref="container"
            :class="listClasses"
            tabindex="-1"
            role="listbox"
            aria-orientation="horizontal"
            :aria-label="ariaLabel ?? undefined"
            :aria-labelledby="ariaLabelledby ?? undefined"
            :aria-activedescendant="focusedIndex !== null ? `${inputId ?? 'chips'}_chip_${focusedIndex}` : undefined"
            v-bind="section('input')"
            @click="input?.focus()"
            @focus="focused = true"
            @blur="focusedIndex = null; focused = false"
            @keydown="onContainerKeydown"
        >
            <li
                v-for="(value, index) in values"
                :key="`${index}_${value}`"
                :id="`${inputId ?? 'chips'}_chip_${index}`"
                role="option"
                :aria-label="value"
                :aria-selected="true"
                class="app-inputchips-chip-item"
                v-bind="section('chipItem', { index })"
            >
                <slot name="chip" :index="index" :value="value" :removeCallback="(event: Event) => removeChip(event, index)">
                    <span
                        :class="['app-inputchips-chip inline-flex items-center gap-2 rounded py-1 pl-3 pr-2', focusedIndex === index ? 'bg-slate-200 text-slate-800' : 'bg-slate-100 text-slate-800']"
                        v-bind="section('chip', { index })"
                    >
                        <span class="app-inputchips-chip-label">{{ value }}</span>
                        <button
                            type="button"
                            tabindex="-1"
                            class="app-inputchips-chip-icon flex cursor-pointer items-center"
                            :aria-label="ctrans('Remove')"
                            v-bind="section('chipIcon', { index })"
                            @click.stop="removeChip($event, index)"
                        >
                            <slot name="chipicon" :index="index" :removeCallback="(event: Event) => removeChip(event, index)">
                                <FontAwesomeIcon :icon="faTimesCircle" class="text-sm" fixed-width aria-hidden="true" />
                            </slot>
                        </button>
                    </span>
                </slot>
            </li>
            <li class="app-inputchips-input-item inline-flex min-w-16 flex-auto py-1" role="option" aria-selected="false" v-bind="section('inputItem')">
                <input
                    ref="input"
                    :id="inputId ?? undefined"
                    type="text"
                    :class="['w-full min-w-0 border-0 bg-transparent p-0 text-base shadow-none outline-none ring-0 placeholder:text-slate-500 focus:ring-0 disabled:cursor-default', inputClass]"
                    :style="inputStyle"
                    :disabled="disabled || maxedOut"
                    :placeholder="placeholder ?? undefined"
                    v-bind="section('inputItemField')"
                    @focus="onFocus"
                    @blur="onBlur"
                    @input="onInput"
                    @keydown="onKeydown"
                    @paste="onPaste"
                />
            </li>
        </ul>
    </div>
</template>

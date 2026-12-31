<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref, watch } from "vue"

const props = withDefaults(defineProps<{
    modelValue?: number | number[] | null
    min?: number
    max?: number
    step?: number
    range?: boolean
    disabled?: boolean
    ariaLabel?: string
}>(), {
    min: 0,
    max: 100,
    step: 1,
})
const emit = defineEmits(["update:modelValue", "slideend"])

const valuesOf = (value: number | number[] | null | undefined): number[] => {
    if (!props.range) {
        return [Number(value ?? props.min)]
    }
    const [from, to]: (number | undefined)[] = Array.isArray(value) ? value : []

    return [from ?? props.min, to ?? props.max]
}

const values = ref(valuesOf(props.modelValue))
watch(() => [props.modelValue, props.min, props.max], () => (values.value = valuesOf(props.modelValue)), { deep: true })

const percentOf = (value: number): number =>
    props.max > props.min ? Math.min(100, Math.max(0, ((value - props.min) * 100) / (props.max - props.min))) : 0

const filled = computed(() => {
    const [first, second] = values.value.map(percentOf)

    return props.range ? { start: first, width: second - first } : { start: 0, width: first }
})

const onInput = (index: number, input: HTMLInputElement) => {
    const [from, to] = values.value
    const typed = Number(input.value)
    if (props.range) {
        const kept = index === 0 ? Math.min(typed, to) : Math.max(typed, from)
        input.value = String(kept)
        values.value = index === 0 ? [kept, to] : [from, kept]
        emit("update:modelValue", [...values.value])

        return
    }
    values.value = [typed]
    emit("update:modelValue", typed)
}
</script>

<template>
    <div class="app-slider" :class="{ 'app-slider-range': range }">
        <span class="app-slider-filled" :style="{ insetInlineStart: `${filled.start}%`, width: `${filled.width}%` }" />
        <input
            v-for="(value, index) in values"
            :key="index"
            type="range"
            :min="min"
            :max="max"
            :step="step"
            :value="value"
            :disabled="disabled"
            :aria-label="ariaLabel"
            :style="range && index === 0 && filled.start >= 50 ? { zIndex: 1 } : undefined"
            @input="onInput(index, $event.target as HTMLInputElement)"
            @change="emit('slideend')"
        />
    </div>
</template>

<style>
.app-slider {
    position: relative;
    height: 3px;
    background: theme('backgroundColor.slate.200');
    border-radius: 6px;
}

.app-slider-filled {
    position: absolute;
    inset-block: 0;
    background: var(--app-accent, theme('colors.gray.500'));
    border-radius: 6px;
}

.app-slider input {
    position: absolute;
    top: 50%;
    inset-inline-start: -10px;
    width: calc(100% + 20px);
    height: 20px;
    margin: 0;
    padding: 0;
    appearance: none;
    cursor: pointer;
    background: transparent;
    transform: translateY(-50%);
}

.app-slider input:focus {
    outline: none;
}

.app-slider input:disabled {
    cursor: default;
    opacity: 0.6;
}

.app-slider-range input {
    pointer-events: none;
}

.app-slider input::-webkit-slider-thumb {
    width: 20px;
    height: 20px;
    appearance: none;
    pointer-events: auto;
    cursor: grab;
    background: theme('colors.white');
    border: 2px solid theme('borderColor.slate.200');
    border-radius: 50%;
}

.app-slider input::-moz-range-thumb {
    box-sizing: border-box;
    width: 20px;
    height: 20px;
    pointer-events: auto;
    cursor: grab;
    background: theme('colors.white');
    border: 2px solid theme('borderColor.slate.200');
    border-radius: 50%;
}

.app-slider input:focus-visible::-webkit-slider-thumb {
    outline: 1px solid var(--app-accent, theme('colors.gray.500'));
    outline-offset: 2px;
}

.app-slider input:focus-visible::-moz-range-thumb {
    outline: 1px solid var(--app-accent, theme('colors.gray.500'));
    outline-offset: 2px;
}
</style>

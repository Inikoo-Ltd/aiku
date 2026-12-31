<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:01
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts" generic="Option">
import { computed, ref, watch } from "vue"
import { deepEquals, isOptionDisabled, isOptionSelected, optionLabelOf, optionValueOf, resolveField, selectedValuesOf } from "@/Composables/selectOptions"

const props = withDefaults(defineProps<{
    modelValue?: unknown
    options?: Option[] | null
    optionLabel?: string
    optionValue?: string
    optionDisabled?: string
    dataKey?: string
    multiple?: boolean
    allowEmpty?: boolean
    disabled?: boolean
    size?: "small" | "large" | null
}>(), {
    allowEmpty: true,
})
const emit = defineEmits(["update:modelValue"])

const selection = ref<unknown>(props.modelValue)
watch(() => props.modelValue, (value) => (selection.value = value), { deep: true })

const isSelected = (option: Option): boolean =>
    props.multiple
        ? selectedValuesOf(selection.value).some((value) => isOptionSelected(option, value, props))
        : isOptionSelected(option, selection.value, props)

const segments = computed(() => (props.options ?? []).map((option, index) => {
    const label = optionLabelOf(option, props)

    return {
        option,
        index,
        label,
        key: String((props.dataKey ? resolveField(option, props.dataKey) : label) ?? index),
        isChecked: isSelected(option),
        isDisabled: props.disabled || isOptionDisabled(option, props),
    }
}))

const nextSelection = (option: Option): unknown => {
    const value = optionValueOf(option, props)
    if (!props.multiple) {
        return isSelected(option) ? null : value
    }

    const values = selectedValuesOf(selection.value)

    return isSelected(option) ? values.filter((selected) => !isOptionSelected(option, selected, props)) : [...values, value]
}

const choose = (option: Option) => {
    const next = nextSelection(option)
    if (!props.allowEmpty && (next === null || deepEquals(next, [])) && isSelected(option)) {
        return
    }

    selection.value = next
    emit("update:modelValue", next)
}
</script>

<template>
    <div role="group" class="app-segments">
        <button
            v-for="segment in segments"
            :key="segment.key"
            type="button"
            :aria-pressed="segment.isChecked"
            :disabled="segment.isDisabled"
            class="app-segment"
            :class="{ 'app-segment-checked': segment.isChecked, 'app-segment-small': size === 'small', 'app-segment-large': size === 'large' }"
            @click="choose(segment.option)"
        >
            <span class="app-segment-content">
                <slot name="option" :option="segment.option" :index="segment.index">
                    <span>{{ segment.label }}</span>
                </slot>
            </span>
        </button>
    </div>
</template>

<style src="../../../css/segment-field.css"></style>

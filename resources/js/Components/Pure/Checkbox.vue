<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-30 09:31
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts" generic="T">
import { computed, ref, watch } from "vue"
import { deepEquals } from "@/Composables/selectOptions"

const props = defineProps<{
    modelValue?: T
    value?: unknown
    binary?: boolean
    indeterminate?: boolean
    inputId?: string | null
    size?: "small" | "large" | null
    invalid?: boolean
    readonly?: boolean
}>()
const emit = defineEmits<{
    "update:modelValue": [value: T]
    "update:indeterminate": [value: boolean]
}>()

const model = ref<unknown>(props.modelValue)
const isIndeterminate = ref(props.indeterminate)

watch(() => props.modelValue, (value) => (model.value = value), { deep: true })
watch(() => props.indeterminate, (value) => (isIndeterminate.value = value))

const isPicked = (list: unknown): boolean => Array.isArray(list) && list.some((item) => deepEquals(item, props.value))
const isChecked = computed(() => !isIndeterminate.value && (props.binary ? model.value === true : isPicked(model.value)))

const nextValue = (): unknown => {
    if (props.binary) {
        return !isChecked.value
    }

    const list: unknown[] = Array.isArray(model.value) ? model.value : []

    return isChecked.value ? list.filter((item) => !deepEquals(item, props.value)) : [...list, props.value]
}

const onClick = (event: MouseEvent) => {
    if (props.readonly) {
        event.preventDefault()
    }
}

const onChange = () => {
    const value = nextValue()

    if (isIndeterminate.value) {
        isIndeterminate.value = false
        emit("update:indeterminate", false)
    }

    model.value = value
    emit("update:modelValue", value as T)
}
</script>

<template>
    <input
        :id="inputId ?? undefined"
        type="checkbox"
        :value="value"
        :checked="isChecked"
        :indeterminate.prop="isIndeterminate"
        :aria-invalid="invalid || undefined"
        class="app-check app-checkbox"
        :class="{
            'app-check-small': size === 'small',
            'app-check-large': size === 'large',
            'app-check-invalid': invalid,
            'app-check-checked': isChecked || isIndeterminate,
            'app-checkbox-indeterminate': isIndeterminate,
        }"
        @click="onClick"
        @change="onChange"
    />
</template>

<style src="../../../css/check-field.css"></style>

<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-30 09:31
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { deepEquals } from "@/Composables/selectOptions"

const props = defineProps<{
    modelValue?: any
    value?: unknown
    inputId?: string | null
    size?: "small" | "large" | null
    invalid?: boolean
}>()
const emit = defineEmits<{
    "update:modelValue": [value: any]
}>()

const model = ref(props.modelValue)

watch(() => props.modelValue, (value) => (model.value = value), { deep: true })

const isChecked = computed(() => model.value !== null && model.value !== undefined && deepEquals(model.value, props.value))

const onChange = () => {
    model.value = props.value
    emit("update:modelValue", props.value)
}
</script>

<template>
    <input
        :id="inputId ?? undefined"
        type="radio"
        :value="value"
        :checked="isChecked"
        :aria-invalid="invalid || undefined"
        class="app-check app-radio-button"
        :class="{
            'app-check-small': size === 'small',
            'app-check-large': size === 'large',
            'app-check-invalid': invalid,
            'app-check-checked': isChecked,
        }"
        @change="onChange"
    />
</template>

<style src="../../../css/check-field.css"></style>

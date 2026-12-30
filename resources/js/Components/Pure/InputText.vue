<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-30 08:48
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { useTextField } from "@/Composables/useTextField"

const props = defineProps<{
    modelValue?: unknown
    defaultValue?: unknown
    size?: "small" | "large" | null
    fluid?: boolean
    invalid?: boolean
    unstyled?: boolean
}>()
const emit = defineEmits<{
    "update:modelValue": [value: string]
}>()

const { text, onInput, fieldClasses } = useTextField(props, (value) => emit("update:modelValue", value))
</script>

<template>
    <input
        type="text"
        :value="text"
        :class="[fieldClasses, { 'app-input-text': !unstyled }]"
        :aria-invalid="invalid || undefined"
        @input="onInput"
    />
</template>

<style src="../../../css/text-field.css"></style>

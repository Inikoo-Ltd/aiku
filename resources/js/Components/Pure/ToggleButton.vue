<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:01
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { ref, watch } from "vue"

const props = defineProps<{
    modelValue?: boolean | null
    onLabel: string
    offLabel: string
}>()
const emit = defineEmits(["update:modelValue"])

const isOn = ref(!!props.modelValue)
watch(() => props.modelValue, (value) => (isOn.value = !!value))

const toggle = () => {
    isOn.value = !isOn.value
    emit("update:modelValue", isOn.value)
}
</script>

<template>
    <button type="button" :aria-pressed="isOn" class="app-segment" :class="{ 'app-segment-checked': isOn }" @click="toggle">
        <span class="app-segment-content">{{ isOn ? onLabel : offLabel }}</span>
    </button>
</template>

<style src="../../../css/segment-field.css"></style>

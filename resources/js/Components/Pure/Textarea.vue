<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-30 08:48
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { onBeforeUnmount, onMounted, onUpdated, ref } from "vue"
import { useTextField } from "@/Composables/useTextField"

const props = defineProps<{
    modelValue?: unknown
    defaultValue?: unknown
    size?: "small" | "large" | null
    fluid?: boolean
    invalid?: boolean
    unstyled?: boolean
    autoResize?: boolean
}>()
const emit = defineEmits<{
    "update:modelValue": [value: string]
}>()

const { text, onInput: writeText, fieldClasses } = useTextField(props, (value) => emit("update:modelValue", value))

const field = ref<HTMLTextAreaElement | null>(null)
let observer: ResizeObserver | null = null

const fitToText = () => {
    const element = field.value
    if (!props.autoResize || !element?.offsetParent) {
        return
    }

    const height = parseInt(element.style.height) || 0
    const textHeight = element.scrollHeight

    if (height && textHeight < height) {
        element.style.height = "auto"
        element.style.height = `${element.scrollHeight}px`
    } else if (!height || textHeight > height) {
        element.style.height = `${textHeight}px`
    }
}

const onInput = (event: Event) => {
    fitToText()
    writeText(event)
}

onMounted(() => {
    if (props.autoResize && field.value) {
        observer = new ResizeObserver(() => requestAnimationFrame(fitToText))
        observer.observe(field.value)
    }
})

onUpdated(fitToText)
onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
    <textarea
        ref="field"
        :value="text"
        :class="[fieldClasses, { 'app-textarea': !unstyled, 'app-textarea-auto-resize': autoResize && !unstyled }]"
        :aria-invalid="invalid || undefined"
        @input="onInput"
    ></textarea>
</template>

<style src="../../../css/text-field.css"></style>

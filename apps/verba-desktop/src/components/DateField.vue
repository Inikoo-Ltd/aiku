<script setup lang="ts">
import { computed, ref } from "vue"
import { localeTag, t } from "../i18n"
import { faCalendarAlt, faTimes } from "../icons"
import DatePickerPanel from "./DatePickerPanel.vue"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"

const props = defineProps<{ label: string, modelValue: string | null, min?: string | null, max?: string | null }>()
const emit = defineEmits<{ "update:modelValue": [value: string | null] }>()

const button = ref<HTMLElement | null>(null)
const isOpen = ref(false)

const shown = computed(() => (props.modelValue ? new Date(`${props.modelValue}T12:00:00`).toLocaleDateString(localeTag(), { day: "numeric", month: "short", year: "numeric" }) : t("Any date")))

function picked(value: string | null) {
    emit("update:modelValue", value)
    isOpen.value = false
}
</script>

<template>
    <span class="date-field" :class="{ set: !!modelValue, open: isOpen }">
        <button ref="button" type="button" class="date-button" :aria-label="`${label}: ${shown}`" @click="isOpen = true">
            <span class="field-label">{{ label }}</span>
            <span class="field-value">{{ shown }}</span>
            <Icon :icon="faCalendarAlt" class="field-icon" />
        </button>
        <button v-if="modelValue" type="button" class="field-clear" :aria-label="t('Clear :label', { label })" @click="picked(null)"><Icon :icon="faTimes" /></button>
        <FloatingLayer v-if="isOpen" :anchor="button" @close="isOpen = false">
            <DatePickerPanel :model-value="modelValue" :min="min" :max="max" @picked="picked" />
        </FloatingLayer>
    </span>
</template>

<style scoped>
.date-field {
    display: inline-flex;
    align-items: center;
    height: 32px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    transition: border-color 0.12s, background 0.12s;
}

.date-field:hover,
.date-field.open {
    border-color: var(--chat-faint);
}

.date-field.set {
    border-color: color-mix(in srgb, var(--desk-accent) 60%, var(--chat-line-strong));
    background: color-mix(in srgb, var(--desk-accent) 8%, var(--surface));
}

.date-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 100%;
    padding: 0 12px;
    border: 0;
    background: transparent;
    color: var(--chat-text);
    font-size: 13px;
}

.field-label {
    font-weight: 700;
    color: var(--chat-muted);
}

.field-icon {
    color: var(--chat-muted);
}

.date-field:not(.set) .field-value {
    color: var(--chat-faint);
}

.field-clear {
    width: 22px;
    height: 22px;
    margin-right: 5px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--chat-muted);
    font-size: 10px;
}

.field-clear:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}
</style>

<script setup lang="ts">
import { computed, nextTick, ref } from "vue"
import { faCheck, faChevronDown, faSearch } from "../icons"
import { t } from "../i18n"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"

export interface SelectOption {
    value: string
    label: string
    group?: string
}

const props = defineProps<{ label: string, modelValue: string, options: SelectOption[], searchable?: boolean }>()
const emit = defineEmits<{ "update:modelValue": [value: string] }>()

const button = ref<HTMLElement | null>(null)
const filterInput = ref<HTMLInputElement | null>(null)
const isOpen = ref(false)
const filter = ref("")

const chosen = computed(() => props.options.find((option) => option.value === props.modelValue))
const groups = computed(() => {
    const text = filter.value.trim().toLowerCase()
    const shown = props.options.filter((option) => !text || option.label.toLowerCase().includes(text))
    const grouped: { name: string, options: SelectOption[] }[] = []
    shown.forEach((option) => {
        const name = option.group ?? ""
        const group = grouped.find((candidate) => candidate.name === name) ?? grouped[grouped.push({ name, options: [] }) - 1]
        group.options.push(option)
    })
    return grouped
})

async function open() {
    filter.value = ""
    isOpen.value = true
    await nextTick()
    filterInput.value?.focus()
}

function choose(value: string) {
    emit("update:modelValue", value)
    isOpen.value = false
}
</script>

<template>
    <span class="select-field" :class="{ open: isOpen }">
        <button ref="button" type="button" class="select-button" :aria-label="`${label}: ${chosen?.label ?? ''}`" aria-haspopup="listbox" :aria-expanded="isOpen" @click="isOpen ? (isOpen = false) : open()">
            <span class="field-label">{{ label }}</span>
            <span class="field-value">{{ chosen?.label }}</span>
            <Icon :icon="faChevronDown" class="chevron" />
        </button>
        <FloatingLayer v-if="isOpen" :anchor="button" @close="isOpen = false">
            <div class="menu select-menu" role="listbox">
                <label v-if="searchable" class="select-filter">
                    <Icon :icon="faSearch" />
                    <input ref="filterInput" v-model="filter" :placeholder="t('Find :label…', { label: label.toLowerCase() })" :aria-label="t('Find :label', { label })">
                </label>
                <div class="select-options">
                    <template v-for="group in groups" :key="group.name">
                        <p v-if="group.name" class="select-group">{{ group.name }}</p>
                        <button v-for="option in group.options" :key="option.value" type="button" role="option" :aria-selected="option.value === modelValue" @click="choose(option.value)">
                            <span class="option-label">{{ option.label }}</span>
                            <Icon v-if="option.value === modelValue" :icon="faCheck" class="tick" />
                        </button>
                    </template>
                    <p v-if="!groups.length" class="select-empty">{{ t("Nothing matches.") }}</p>
                </div>
            </div>
        </FloatingLayer>
    </span>
</template>

<style scoped>
.select-field {
    display: inline-flex;
}

.select-button {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 32px;
    max-width: 280px;
    padding: 0 12px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    color: var(--chat-text);
    font-size: 13px;
}

.select-button:hover,
.select-field.open .select-button {
    border-color: var(--chat-faint);
}

.field-label {
    font-weight: 700;
    color: var(--chat-muted);
}

.field-value {
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.chevron {
    font-size: 10px;
    color: var(--chat-muted);
    transition: transform 0.18s var(--ease-out);
}

.select-field.open .chevron {
    transform: rotate(180deg);
}

.select-menu {
    min-width: 220px;
    max-width: 300px;
    padding: 6px;
}

.select-filter {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 6px;
    padding: 0 10px;
    height: 32px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    color: var(--chat-muted);
}

.select-filter input {
    flex: 1;
    min-width: 0;
    border: 0;
    outline: none;
    background: transparent;
    color: var(--chat-text);
    font-size: 13px;
}

.select-options {
    max-height: 300px;
    overflow-y: auto;
}

.select-group {
    margin: 8px 10px 4px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: var(--chat-muted);
}

.select-options button {
    width: 100%;
    min-height: 34px;
    padding: 6px 10px;
    border-radius: 7px;
}

.select-options button[aria-selected="true"] {
    font-weight: 700;
}

.option-label {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.tick {
    color: var(--desk-accent);
}

.select-empty {
    margin: 8px 10px;
    font-size: 13px;
    color: var(--chat-muted);
}
</style>

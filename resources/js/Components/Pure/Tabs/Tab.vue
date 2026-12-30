<script setup lang="ts">
import { computed, inject } from "vue"
import { tabsKey, type TabValue } from "@/Composables/tabsContext"

const props = defineProps<{
    value: TabValue
    disabled?: boolean
}>()

const tabs = inject(tabsKey)!

const isActive = computed(() => tabs.current.value === props.value)
</script>

<template>
    <button
        :id="`${tabs.id}-tab-${value}`"
        type="button"
        role="tab"
        class="app-tab"
        :class="{ 'app-tab-active': isActive }"
        :aria-selected="isActive"
        :aria-controls="`${tabs.id}-panel-${value}`"
        :tabindex="isActive ? 0 : -1"
        :disabled="disabled"
        @click="tabs.select(value)"
    >
        <slot />
    </button>
</template>

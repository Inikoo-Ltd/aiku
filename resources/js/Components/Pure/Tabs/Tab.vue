<script setup lang="ts">
import { computed } from "vue"
import { injectRequired } from "@/Composables/injectRequired"
import { tabsKey, type TabValue } from "@/Composables/tabsContext"

const props = defineProps<{
    value: TabValue
    disabled?: boolean
}>()

const tabs = injectRequired(tabsKey)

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
        @click="tabs.current.value = value"
    >
        <slot />
    </button>
</template>

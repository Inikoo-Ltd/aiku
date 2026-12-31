<script setup lang="ts">
import { computed } from "vue"
import { injectRequired } from "@/Composables/injectRequired"
import { tabsKey, type TabValue } from "@/Composables/tabsContext"

const props = defineProps<{
    value: TabValue
}>()

const tabs = injectRequired(tabsKey)

const isActive = computed(() => tabs.current.value === props.value)
</script>

<template>
    <div
        v-if="isActive || !tabs.lazy.value"
        v-show="isActive"
        :id="`${tabs.id}-panel-${value}`"
        role="tabpanel"
        class="app-tabpanel"
        :aria-labelledby="`${tabs.id}-tab-${value}`"
    >
        <slot />
    </div>
</template>

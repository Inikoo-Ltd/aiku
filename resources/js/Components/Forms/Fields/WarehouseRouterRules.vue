<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import draggable from "vuedraggable"
import ToggleSwitch from "primevue/toggleswitch"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faGripVertical } from "@fas"
import { ctrans } from "@/Composables/useTrans"

interface Entry {
    rule: string
    enabled: boolean
}

const props = defineProps<{
    form: any
    fieldName: string
    fieldData: { options: { value: string, label: string }[] }
}>()

const entries = computed<Entry[]>({
    get: () => props.form[props.fieldName] ?? [],
    set: (next) => {
        props.form[props.fieldName] = next
    },
})
const labelOf = (rule: string) => props.fieldData.options.find((option) => option.value === rule)?.label ?? rule
const setEnabled = (rule: string, enabled: boolean) => {
    entries.value = entries.value.map((entry) => (entry.rule === rule ? { ...entry, enabled } : entry))
}
const error = computed(() => Object.entries(props.form.errors ?? {}).find(([key]) => key === props.fieldName || key.startsWith(`${props.fieldName}.`))?.[1])
</script>

<template>
    <div class="warehouse-router-rules w-full text-sm">
        <draggable v-model="entries" item-key="rule" handle=".drag-handle" :animation="150" tag="ol" class="space-y-1">
            <template #item="{ element, index }">
                <li class="flex items-center gap-3 rounded border border-gray-200 bg-white px-3 py-2">
                    <FontAwesomeIcon :icon="faGripVertical" class="drag-handle cursor-grab text-gray-400" fixed-width :title="ctrans('Drag to reorder')" />
                    <span class="text-gray-400">{{ index + 1 }}.</span>
                    <span class="flex-1" :class="element.enabled ? '' : 'text-gray-400'">{{ labelOf(element.rule) }}</span>
                    <ToggleSwitch :modelValue="element.enabled" :aria-label="labelOf(element.rule)" @update:modelValue="(value: boolean) => setEnabled(element.rule, value)" />
                </li>
            </template>
        </draggable>
        <p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
    </div>
</template>

<style scoped>
.warehouse-router-rules {
    --p-toggleswitch-checked-background: var(--app-accent);
    --p-toggleswitch-checked-hover-background: var(--app-accent-strong);
}
</style>

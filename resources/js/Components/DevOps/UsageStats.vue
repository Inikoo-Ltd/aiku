<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"

defineProps<{ stats: { icon: string, label: string, value: string, note?: string, change?: number | null }[], compared?: boolean }>()
</script>

<template>
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div v-for="stat in stats" :key="stat.label" class="rounded-lg border bg-white p-4">
            <div class="flex items-center gap-1.5 text-xs text-gray-500">
                <FontAwesomeIcon :icon="stat.icon" fixed-width aria-hidden="true" />{{ stat.label }}
            </div>
            <div class="mt-1 flex items-baseline gap-2">
                <span class="truncate whitespace-nowrap text-xl font-semibold tabular-nums text-gray-900">{{ stat.value }}</span>
                <span v-if="stat.note" class="text-xs tabular-nums text-gray-500">{{ stat.note }}</span>
            </div>
            <div v-if="compared" class="mt-0.5 text-xs tabular-nums text-gray-500">
                <template v-if="stat.change !== null && stat.change !== undefined">
                    <FontAwesomeIcon :icon="stat.change >= 0 ? 'fal fa-arrow-up' : 'fal fa-arrow-down'" fixed-width aria-hidden="true" />
                    {{ Math.abs(stat.change) }}% {{ ctrans("vs previous period") }}
                </template>
                <template v-else>{{ ctrans("No previous period to compare") }}</template>
            </div>
        </div>
    </div>
</template>

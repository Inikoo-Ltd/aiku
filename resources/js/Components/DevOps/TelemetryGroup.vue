<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 16:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowLeft } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import SqlCode from "@/Components/DevOps/SqlCode.vue"
import TelemetrySeriesCards from "@/Components/DevOps/TelemetrySeriesCards.vue"
import TelemetryRuns from "@/Components/DevOps/TelemetryRuns.vue"
import { GroupData, routeParts, Run, SectionDefinition, whole } from "@/Components/DevOps/telemetry"

const props = defineProps<{ definition: SectionDefinition, group: GroupData }>()
const emit = defineEmits<{ back: [], order: [order: "latest" | "slowest"], openRun: [run: Run] }>()

const orderOptions = computed(() => [
    { label: ctrans("Latest"), value: "latest" as const },
    { label: ctrans("Slowest"), value: "slowest" as const },
])
const route = computed(() => routeParts(props.group.label))
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-start gap-3">
            <Button type="tertiary" size="xs" :label="definition.title" data-track="action:telemetry-back" @click="emit('back')">
                <template #icon><FontAwesomeIcon :icon="faArrowLeft" fixed-width aria-hidden="true" /></template>
            </Button>
            <div class="min-w-0 flex-1">
                <SqlCode v-if="definition.key === 'queries'" :sql="group.label ?? ''" />
                <div v-else-if="definition.key === 'requests'" class="flex items-center gap-2 font-mono text-sm font-semibold text-gray-900">
                    <span class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-600">{{ route.methods }}</span>
                    <span class="break-all">{{ route.path }}</span>
                </div>
                <div v-else class="break-all font-mono text-sm font-semibold text-gray-900">{{ group.label ?? group.hash }}</div>
            </div>
        </div>

        <TelemetrySeriesCards :points="group.series" :counts="definition.chart" :range="group.range" :count-title="definition.title" :duration-title="ctrans('Duration')" />

        <div class="rounded-lg border bg-white">
            <div class="flex flex-wrap items-center gap-3 px-3 py-2.5">
                <div class="text-sm font-semibold text-gray-900">{{ group.order === "slowest" ? ctrans("Slowest :count of the last hour", { count: whole(group.runs.length) }) : ctrans("Latest :count", { count: whole(group.runs.length) }) }}</div>
                <SegmentedToggle :model-value="group.order" :options="orderOptions" :aria-label="ctrans('Order')" class="ml-auto" @update:model-value="value => emit('order', value as 'latest' | 'slowest')" />
            </div>
            <TelemetryRuns :section="definition.key" :runs="group.runs" class="border-t" @open="run => emit('openRun', run)" />
        </div>
    </div>
</template>

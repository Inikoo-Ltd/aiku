<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Deferred, Head } from "@inertiajs/vue3"
import { useLocalStorage } from "@vueuse/core"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarAlt, faConveyorBeltAlt, faInboxIn } from "@fal"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import DispatchDashboard from "@/Components/Warehouse/DispatchDashboard.vue"
import DispatchBacklogHistory from "@/Components/Warehouse/DispatchBacklogHistory.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faCalendarAlt, faConveyorBeltAlt, faInboxIn)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    tables: { channel: string; label: string; stages: any }[]
    backlog_history?: Record<string, any>
}>()

const tablesWithForecast = computed(() => props.tables.map(({ channel, label, stages }) => {
    const inFourWeeks = (key: string) => ({ value: props.backlog_history?.[channel]?.forecast?.[key]?.at(-1)?.backlog ?? null })

    return {
        channel,
        label,
        stages: {
            ...stages,
            metrics: [
                ...stages.metrics,
                { key: "in_four_weeks", label: ctrans("4 weeks"), sublabel: ctrans("forecast"), type: "stat", icon: ["fal", "fa-calendar-alt"], tooltip: ctrans("Backlog forecast in 4 weeks"), outside_total: true },
            ],
            data: Object.fromEntries(Object.entries(stages.data).map(([key, row]) => [key, { ...(row as object), in_four_weeks: inFourWeeks(key) }])),
            totals: { ...stages.totals, in_four_weeks: inFourWeeks("all") },
        },
    }
}))

const selectedChannel = useLocalStorage<string>("group-dispatch-backlog-channel", "all")
const channelOptions = computed(() => [{ value: "all", label: ctrans("All channels") }, ...props.tables.filter((table) => props.backlog_history?.[table.channel]).map((table) => ({ value: table.channel, label: table.label }))])
const channel = computed({
    get: () => (channelOptions.value.some((option) => option.value === selectedChannel.value) ? selectedChannel.value : "all"),
    set: (value: string) => (selectedChannel.value = value),
})
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <section v-for="table in tablesWithForecast" :key="table.channel">
        <h2 class="px-4 pt-4 text-sm font-semibold text-gray-600">{{ table.label }}</h2>
        <DispatchDashboard tab="warehouses" :data="table.stages" />
    </section>
    <Deferred data="backlog_history">
        <template #fallback>
            <div class="skeleton m-4 h-80 rounded-lg" />
        </template>
        <DispatchBacklogHistory v-if="backlog_history?.[channel]" :history="backlog_history[channel]" channelStorageKey="group-dispatch-backlog-warehouse" :channelLabel="ctrans('Warehouse')">
            <template #filters>
                <SegmentedToggle v-model="channel" :options="channelOptions" :ariaLabel="ctrans('Channel')" />
            </template>
        </DispatchBacklogHistory>
    </Deferred>
</template>

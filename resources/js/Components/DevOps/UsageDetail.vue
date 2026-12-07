<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowLeft } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import UsageTable from "@/Components/DevOps/UsageTable.vue"
import UsageStats from "@/Components/DevOps/UsageStats.vue"
import UsageDailyChart from "@/Components/DevOps/UsageDailyChart.vue"
import UsageHourHeatmap from "@/Components/DevOps/UsageHourHeatmap.vue"
import UsageElementName from "@/Components/DevOps/UsageElementName.vue"
import { DetailKind, hours, number, pageName, usageColumns, UsageDetailData, UsageZone } from "@/Components/DevOps/usage"

const props = defineProps<{ detail: UsageDetailData, backLabel: string, zone: UsageZone }>()
const emit = defineEmits<{ back: [], open: [kind: DetailKind, key: string] }>()

const columns = computed(() => usageColumns())
const isElement = computed(() => props.detail.kind === "element")
const clickColumns = computed(() => [{ key: "clicks", label: ctrans("Clicks") }, { key: "users", label: ctrans("Users") }])
const stats = computed(() => {
    const totals = props.detail.totals
    const active = { icon: "fal fa-calendar-alt", label: ctrans("Active days"), value: number(totals.days) }
    const clicks = { icon: "fal fa-mouse-pointer", label: ctrans("Clicks"), value: number(totals.clicks) }
    const users = { icon: "fal fa-users", label: ctrans("Users"), value: number(totals.users) }
    if (isElement.value) {
        return [clicks, users, { icon: "fal fa-file-alt", label: ctrans("Pages"), value: number(props.detail.pages?.length) }, active]
    }
    return [
        { icon: "fal fa-clock", label: ctrans("Active hours"), value: hours(totals.seconds) },
        props.detail.kind === "person" ? active : users,
        { icon: "fal fa-file-alt", label: ctrans("Page views"), value: number(totals.views) },
        clicks,
    ]
})
</script>

<template>
    <div class="space-y-4 text-sm">
        <div class="flex items-center gap-3">
            <Button type="tertiary" size="xs" :label="backLabel" data-track="action:usage-back" @click="emit('back')">
                <template #icon><FontAwesomeIcon :icon="faArrowLeft" fixed-width aria-hidden="true" /></template>
            </Button>
            <div class="min-w-0 truncate text-sm font-semibold text-gray-900">
                <UsageElementName v-if="detail.kind === 'element'" :element="detail.key" />
                <span v-else-if="detail.kind === 'page'" :title="detail.key">{{ pageName(detail.key) }} <span class="ml-2 font-mono text-xs font-normal text-gray-500">{{ detail.key }}</span></span>
                <template v-else>{{ detail.name }}</template>
            </div>
        </div>

        <UsageStats :stats="stats" />
        <UsageDailyChart :daily="detail.daily" :clicks-only="isElement" :without-users="detail.kind === 'person'" />

        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <UsageTable v-if="detail.modules" :title="ctrans('Modules')" :rows="detail.modules" row-key="module" :label-header="ctrans('Module')" :columns="columns.modules.slice(1)" default-sort="seconds" clickable
                @open="row => emit('open', 'module', row.module)" />
            <UsageTable v-if="detail.pages" :title="ctrans('Pages')" :rows="detail.pages" row-key="route" :label-header="ctrans('Page')" :columns="isElement ? clickColumns : detail.kind === 'person' ? columns.pages.slice(1) : columns.pages"
                :default-sort="isElement ? 'clicks' : 'seconds'" clickable :search="row => row.route" @open="row => emit('open', 'page', row.route)">
                <template #label="{ row }"><span :title="row.route">{{ pageName(row.route) }}</span></template>
            </UsageTable>
            <UsageTable v-if="detail.people" :title="ctrans('People')" :rows="detail.people" row-key="user_id" :label-header="ctrans('User')" :columns="isElement ? [clickColumns[0], columns.people[1]] : columns.people"
                :default-sort="isElement ? 'clicks' : 'seconds'" clickable :search="row => row.name" @open="row => emit('open', 'person', String(row.user_id))">
                <template #label="{ row }">{{ row.name }}</template>
            </UsageTable>
            <UsageTable v-if="detail.elements" :title="ctrans('Clicked')" :rows="detail.elements" row-key="element" :label-header="ctrans('Element')" :columns="detail.kind === 'page' ? columns.elements.slice(0, 2) : columns.elements"
                default-sort="clicks" clickable :search="row => row.element" @open="row => emit('open', 'element', row.element)">
                <template #label="{ row }"><UsageElementName :element="row.element" /></template>
            </UsageTable>
        </div>

        <div v-if="detail.hours" class="rounded-lg border bg-white p-4">
            <div class="mb-3 text-xs font-semibold text-gray-600">{{ ctrans("When :name uses Aiku", { name: detail.name }) }}</div>
            <UsageHourHeatmap :data="zone === 'utc' ? detail.hoursUtc ?? detail.hours : detail.hours" metric="seconds" :days="detail.days" />
        </div>
    </div>
</template>

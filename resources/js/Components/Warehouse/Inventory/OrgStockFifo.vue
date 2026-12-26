<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Link } from "@inertiajs/vue3"
import { Line } from "vue-chartjs"
import { Chart as ChartJS, LinearScale, LineElement, PointElement, Tooltip } from "chart.js"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { faDownload } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"

ChartJS.register(LinearScale, PointElement, LineElement, Tooltip)

type Reason = { key: string, movement_id?: number, reference?: string | null }

const props = defineProps<{
    data: { export_route?: { name: string, parameters: Record<string, string> }, chart?: { currency_code: string, points: { date: string, fifo_per_sku: number }[] } } & Record<string, any>
    tab?: string
}>()

const localeStore = useLocaleStore()
const points = computed(() => props.data?.chart?.points ?? [])
const currencyCode = computed(() => props.data?.chart?.currency_code ?? "")
const formatDay = (date: string) => useFormatTime(date, { formatTime: "mdy" })
const perSku = (amount: number | null) => (amount === null ? "-" : new Intl.NumberFormat(localeStore.locale_iso || undefined, {
    style: "currency", currency: currencyCode.value, currencyDisplay: "narrowSymbol", minimumFractionDigits: 4, maximumFractionDigits: 4,
}).format(amount))
const percentage = (value: number) => `${value > 0 ? "+" : ""}${value.toFixed(2)}%`

const accent = () => getComputedStyle(document.documentElement).getPropertyValue("--app-accent").trim() || "#4f46e5"

const chartData = computed(() => ({
    datasets: [{
        label: ctrans("FIFO per SKO"),
        data: points.value.map(point => ({ x: new Date(`${point.date}T00:00:00`).getTime(), y: point.fifo_per_sku })),
        borderColor: accent(),
        backgroundColor: accent(),
        borderWidth: 1.5,
        pointRadius: 3,
        stepped: "before" as const,
        fill: false,
    }],
}))

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    animation: false as const,
    interaction: { mode: "nearest" as const, intersect: false, axis: "x" as const },
    plugins: {
        legend: { display: false },
        tooltip: {
            callbacks: {
                title: (items: { parsed: { x: number } }[]) => formatDay(new Date(items[0].parsed.x).toISOString().slice(0, 10)),
                label: (item: { parsed: { y: number } }) => perSku(item.parsed.y),
            },
        },
    },
    scales: {
        x: {
            type: "linear" as const,
            grid: { display: false },
            ticks: { maxTicksLimit: 8, callback: (value: string | number) => formatDay(new Date(Number(value)).toISOString().slice(0, 10)) },
        },
        y: { ticks: { callback: (value: string | number) => perSku(Number(value)) } },
    },
}))

const reasonLabel = (reason: Reason) => ({
    purchase: ctrans("Purchase"),
    costing: ctrans("Costing corrected"),
    packing: ctrans("Packing changed"),
    locations: ctrans("Stock moved between locations, layers re-costed"),
    older_purchase_ran_out: ctrans("Stock from an older purchase ran out"),
    no_movement: ctrans("No stock movement that day"),
    first_value: ctrans("First FIFO value"),
}[reason.key] ?? reason.key)
</script>

<template>
    <div class="mt-5 rounded-lg border bg-white p-4 mx-4">
        <div class="flex items-center justify-between">
            <div class="text-xs font-semibold text-gray-600">{{ ctrans("FIFO value per SKO") }}</div>
            <a v-if="data?.export_route" :href="route(data.export_route.name, { ...data.export_route.parameters, type: 'xlsx' })" download target="_blank" rel="noopener">
                <Button :icon="faDownload" :label="ctrans('Excel')" type="tertiary" size="xs" />
            </a>
        </div>
        <div v-if="points.length" class="mt-2 h-64"><Line :data="chartData" :options="chartOptions" /></div>
        <div v-else class="mt-2 py-10 text-center text-sm text-gray-400">{{ ctrans("No stock history to chart") }}</div>
    </div>

    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(date)="{ item }"><span class="whitespace-nowrap">{{ formatDay(item.date) }}</span></template>
        <template #cell(previous_fifo_per_sku)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ perSku(item.previous_fifo_per_sku) }}</span>
        </template>
        <template #cell(fifo_per_sku)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ perSku(item.fifo_per_sku) }}</span>
        </template>
        <template #cell(change_percentage)="{ item }">
            <span v-if="item.change_percentage !== null" class="whitespace-nowrap tabular-nums">
                {{ percentage(item.change_percentage) }}
            </span>
        </template>
        <template #cell(quantity_in_locations)="{ item }"><span class="tabular-nums">{{ item.quantity_in_locations }}</span></template>
        <template #cell(org_stock_fifo_value)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ item.org_stock_fifo_value === null ? "-" : localeStore.currencyFormat(item.currency_code, item.org_stock_fifo_value) }}</span>
        </template>
        <template #cell(reasons)="{ item }">
            <div class="flex flex-wrap gap-x-3 gap-y-1">
                <span v-for="(reason, index) in item.reasons" :key="index" class="whitespace-nowrap">
                    <Link v-if="reason.movement_id && reason.reference" :href="route('grp.majordomo.redirect_org_stock_movement_parent', [reason.movement_id])" class="underline decoration-dotted">
                        {{ reasonLabel(reason) }} {{ reason.reference }}
                    </Link>
                    <template v-else>{{ reasonLabel(reason) }}</template>
                </span>
            </div>
        </template>
    </Table>
</template>

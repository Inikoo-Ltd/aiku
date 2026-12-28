<script setup lang="ts">
import { computed, ref } from "vue"
import Chart from "@/Components/Utils/Chart.vue"
import { Link } from "@inertiajs/vue3"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChartLine, faArrowRight, faChevronDown } from "@fal"

interface Totals {
	sales: number
	orders: number
	customers: number
	stock_outs: number
	stock_out_days: number
	lost_sales: number
	stock_outs_no_order: number
	registrations?: number
	out_of_stock_percentage?: number
}

const props = defineProps<{
	teaser?: {
		period: { from: string; to: string }
		compare_period: { from: string; to: string }
		currency: string
		frequency: "daily" | "weekly" | "monthly"
		sales: Array<{ date: string; sales: number }>
		compare_sales: Array<{ date: string; sales: number }>
		totals: { current: Totals; previous: Totals }
		shop_count: number
		stock_level?: "organisation"
	}
	analysisHref?: string
	compact?: boolean
	onOpenAnalysis?: () => void
}>()

const money = (value: number) =>
	new Intl.NumberFormat(undefined, { style: "currency", currency: props.teaser?.currency ?? "GBP", maximumFractionDigits: 0 }).format(Math.round(value))
const percentChange = (current: number, previous: number) => (previous > 0 ? Math.round(((current - previous) / previous) * 100) : null)
const formatChange = (value: number | null) => (value === null ? "—" : `${value > 0 ? "+" : ""}${value}%`)

const analysisUrl = computed(() => {
	if (props.analysisHref) return props.analysisHref
	const url = new URL(window.location.href)
	url.search = "?tab=sales_analysis"
	return url.pathname + url.search
})

const comparisonLabel = computed(() => (props.teaser && props.teaser.shop_count > 1 ? ctrans("vs year before, all websites") : ctrans("vs year before")))

const hasNoSales = computed(() => !!props.teaser && ![...props.teaser.sales, ...props.teaser.compare_sales].some((row) => row.sales))

const isOpenByUser = ref<boolean | null>(null)
const isOpen = computed(() => isOpenByUser.value ?? !hasNoSales.value)

const salesChange = computed(() => (props.teaser ? percentChange(props.teaser.totals.current.sales, props.teaser.totals.previous.sales) : null))


const chartData = computed(() => ({
	labels: props.teaser?.sales.map((row) => row.date) ?? [],
	datasets: [
		{ label: ctrans("Sales"), data: props.teaser?.sales.map((row) => row.sales) ?? [], borderColor: "#1f845a", backgroundColor: "#1f845a", tension: 0, borderWidth: 1.5, pointRadius: props.compact ? 0 : 2, pointHoverRadius: 4 },
		{ label: ctrans("Year before"), data: props.teaser?.compare_sales.map((row) => row.sales) ?? [], borderColor: "#9ca3af", backgroundColor: "#9ca3af", borderDash: [4, 3], tension: 0, borderWidth: 1.5, pointRadius: props.compact ? 0 : 2, pointHoverRadius: 4 },
	],
}))

const chartOptions = {
	responsive: true,
	maintainAspectRatio: false,
	interaction: { mode: "index", intersect: false },
	plugins: {
		legend: { display: false },
		tooltip: {
			callbacks: {
				title: (items: any[]) => ctrans("Week of") + " " + useFormatTime(items[0].label, { formatTime: "PP" }),
				label: (item: any) => `${item.dataset.label}: ${money(item.raw ?? 0)}`,
			},
		},
	},
	scales: { x: { display: false }, y: { display: false, beginAtZero: true } },
}
</script>

<template>
	<div class="rounded-lg border border-gray-200 bg-white p-3 text-sm text-gray-700" :class="{ 'h-fit': !isOpen }">
		<div class="flex cursor-pointer select-none items-center gap-2" :class="{ 'mb-2': isOpen }" @click="isOpenByUser = !isOpen">
			<FontAwesomeIcon :icon="faChartLine" class="text-gray-400" fixed-width aria-hidden="true" />
			<span class="whitespace-nowrap font-semibold" :class="{ 'text-xs': compact }">{{ ctrans("Last 12 months") }}</span>
			<span
				class="text-xs text-gray-500"
				:class="{ 'min-w-0 truncate !text-[11px]': compact }"
				:title="compact ? comparisonLabel : undefined">
				{{ comparisonLabel }}
			</span>
			<span v-if="hasNoSales" class="text-xs text-gray-400" :class="{ 'whitespace-nowrap !text-[11px]': compact }">· {{ ctrans("No data available") }}</span>
			<span class="ml-auto" :class="{ 'shrink-0': compact }" @click.stop>
				<component
					:is="onOpenAnalysis ? 'button' : Link"
					v-bind="onOpenAnalysis ? { type: 'button' } : { href: analysisUrl }"
					class="group flex items-center gap-1 rounded px-1.5 py-0.5 text-xs text-[var(--app-accent)] transition-colors hover:bg-[var(--app-accent-soft)] hover:text-[var(--app-accent-strong)]"
					:class="{ 'whitespace-nowrap !text-[11px]': compact }"
					@click="onOpenAnalysis?.()">
					{{ ctrans("Sales analysis") }}
					<FontAwesomeIcon :icon="faArrowRight" class="transition-transform group-hover:translate-x-0.5" fixed-width aria-hidden="true" />
				</component>
			</span>
			<button
				type="button"
				class="flex h-6 w-6 items-center justify-center rounded text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-700"
				@click.stop="isOpenByUser = !isOpen">
				<FontAwesomeIcon :icon="faChevronDown" class="transition-transform" :class="{ 'rotate-180': isOpen }" fixed-width aria-hidden="true" />
			</button>
		</div>

		<template v-if="!isOpen" />
		<template v-else-if="teaser">
			<div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 tabular-nums">
				<span>
					<span class="font-semibold text-gray-900">{{ money(teaser.totals.current.sales) }}</span>
					<span class="ml-1 text-xs" :class="(salesChange ?? 0) < 0 ? 'text-red-600' : 'text-green-600'">{{ formatChange(salesChange) }}</span>
				</span>
				<span class="text-xs text-gray-500" :class="{ '!text-[11px]': compact }">{{ teaser.totals.current.orders.toLocaleString() }} {{ ctrans("orders") }} · {{ teaser.totals.current.customers.toLocaleString() }} {{ ctrans("customers") }}</span>
			</div>

			<div class="relative mt-2 h-40">
				<Chart type="line" class="h-full" :data="chartData" :options="chartOptions" />
			</div>

			<div class="mt-2 space-y-0.5 text-xs tabular-nums">
				<div v-if="teaser.stock_level === 'organisation'" class="text-gray-500">
					{{ teaser.totals.current.out_of_stock_percentage }}% {{ ctrans("of SKOs out of stock") }} ({{ ctrans("was") }} {{ teaser.totals.previous.out_of_stock_percentage }}%)
					· {{ ctransChoice(":number new registration|:number new registrations", teaser.totals.current.registrations ?? 0, { number: (teaser.totals.current.registrations ?? 0).toLocaleString() }) }}
				</div>
				<div v-else :class="teaser.totals.current.stock_out_days ? 'text-red-600' : 'text-gray-500'">
					{{ ctransChoice(":number day out of stock|:number days out of stock", teaser.totals.current.stock_out_days, { number: teaser.totals.current.stock_out_days.toLocaleString() }) }} ({{ teaser.totals.current.stock_outs }}×)
					<span v-if="teaser.totals.current.lost_sales"> · ~{{ money(teaser.totals.current.lost_sales) }} {{ ctrans("lost") }}</span>
					<span v-if="teaser.totals.current.stock_outs_no_order"> · {{ teaser.totals.current.stock_outs_no_order }} {{ ctrans("ran out with nothing ordered") }}</span>
				</div>
			</div>
		</template>

		<div v-else class="space-y-2">
			<div class="skeleton h-5 w-40 rounded" />
			<div class="skeleton h-40 rounded" />
			<div class="skeleton h-4 w-56 rounded" />
		</div>
	</div>
</template>

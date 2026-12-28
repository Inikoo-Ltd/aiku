<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { computed } from "vue"
import Chart from "@/Components/Utils/Chart.vue"
import DashboardWidgetBox from "@/Components/DataDisplay/Dashboard/Widget/DashboardWidgetBox.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faReceipt, faChartLine, faListUl, faArrowRight, faInboxIn, faTrophy, faUserLock } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faReceipt, faChartLine, faListUl, faArrowRight, faInboxIn, faTrophy, faUserLock)

type Line = "services" | "other" | "bank_fees" | "unassigned" | "tax" | "left_out" | "total"
type Month = Record<Line, number> & { month: string; documents: number }
type Vendor = { bank_payee_id: number | null; name: string; line: string; amount: number; last_three_months: number; documents: number; last_issue_date: string | null }

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	documentsUrl: string
	vendorsHidden: boolean
	runningCosts: {
		currency: string
		months: Month[]
		vendors: Vendor[]
		waiting: { without_vendor: number; not_read: number; not_converted: number; copies: number }
		first_received_at: string | null
	}
}>()

const locale = useLocaleStore()
const currency = computed(() => props.runningCosts.currency)
const money = (amount: number) => locale.currencyFormat(currency.value, Math.abs(amount) < 0.005 ? 0 : amount)
const shortMoney = (amount: number) =>
	new Intl.NumberFormat(undefined, { style: "currency", currency: currency.value, currencyDisplay: "narrowSymbol", notation: "compact", maximumFractionDigits: 1 }).format(amount)
const monthLabel = (month: string) => useFormatTime(`${month}-01`, { formatTime: "MMM yy" })

const lineLabels: Record<string, string> = {
	services: ctrans("Services and subscriptions"),
	other: ctrans("Other costs"),
	bank_fees: ctrans("Bank fees"),
	unassigned: ctrans("No vendor yet"),
	tax: ctrans("Tax and duty"),
}

const months = computed(() => props.runningCosts.months)
const hasDocuments = (month: Month) => month.documents > 0
const thisMonth = computed(() => months.value[months.value.length - 1])
const lastMonth = computed(() => months.value[months.value.length - 2])
const yearTotal = computed(() => months.value.reduce((sum, month) => sum + month.total, 0))
const monthsWithDocuments = computed(() => months.value.filter(hasDocuments).length)
const waitingTotal = computed(() => props.runningCosts.waiting.without_vendor + props.runningCosts.waiting.not_read + props.runningCosts.waiting.not_converted)

const cards = computed(() => [
	{
		key: "last_month",
		label: lastMonth.value ? ctrans("Last month (:month)", { month: monthLabel(lastMonth.value.month) }) : ctrans("Last month"),
		amount: lastMonth.value && hasDocuments(lastMonth.value) ? lastMonth.value.total : null,
		note: lastMonth.value && hasDocuments(lastMonth.value) ? ctrans("Invoices: :count", { count: lastMonth.value.documents }) : ctrans("No invoices received for it"),
	},
	{
		key: "this_month",
		label: ctrans("This month so far"),
		amount: thisMonth.value && hasDocuments(thisMonth.value) ? thisMonth.value.total : null,
		note: thisMonth.value && hasDocuments(thisMonth.value) ? ctrans("Invoices: :count", { count: thisMonth.value.documents }) : ctrans("No invoices received for it"),
	},
	{
		key: "year",
		label: ctrans("Last 12 months"),
		amount: monthsWithDocuments.value ? yearTotal.value : null,
		note: ctrans("Invoices in :count of 12 months", { count: monthsWithDocuments.value }),
	},
])

const lineChart = computed(() => ({
	labels: months.value.map((month) => monthLabel(month.month)),
	datasets: [
		{
			label: ctrans("Running costs"),
			data: months.value.map((month) => (hasDocuments(month) ? month.total : null)),
			borderColor: "#2563eb",
			backgroundColor: "#2563eb",
			borderWidth: 2,
			pointRadius: 4,
			pointHoverRadius: 6,
			pointBorderColor: "#ffffff",
			pointBorderWidth: 2,
			fill: false,
			spanGaps: false,
			tension: 0,
		},
	],
}))
const lineOptions = {
	responsive: true,
	maintainAspectRatio: false,
	interaction: { mode: "index", intersect: false },
	plugins: {
		legend: { display: false },
		tooltip: { callbacks: { label: (item: { raw: unknown }) => ` ${money(Number(item.raw))}` } },
	},
	scales: {
		x: { grid: { display: false } },
		y: { beginAtZero: true, grid: { color: "#f3f4f6" }, ticks: { callback: (value: number | string) => shortMoney(Number(value)) } },
	},
}

const statementRows = computed(() =>
	(["services", "other", "bank_fees", "unassigned"] as Line[]).filter((line) => months.value.some((month) => month[line] !== 0)),
)
const showTax = computed(() => months.value.some((month) => month.tax !== 0))
const showLeftOut = computed(() => months.value.some((month) => month.left_out !== 0))

const topVendorAmount = computed(() => Math.max(...props.runningCosts.vendors.map((vendor) => Math.abs(vendor.amount)), 1))
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />

	<div class="space-y-5 px-4 py-4">
		<p class="text-xs text-gray-500">
			{{ ctrans("What it costs to run this organisation, from the invoices its vendors send to the accounts payable mailbox and over Peppol: net of VAT, by invoice date, in :currency. Stock purchases are in the cost of goods and are left out.", { currency }) }}
			<template v-if="runningCosts.first_received_at">
				{{ ctrans("Invoices are received since :date: earlier months only hold what was forwarded.", { date: useFormatTime(runningCosts.first_received_at) }) }}
			</template>
		</p>

		<div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
			<div v-for="card in cards" :key="card.key" class="rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm">
				<div class="whitespace-nowrap text-xs text-gray-500">{{ card.label }}</div>
				<div class="mt-1 text-xl font-semibold tabular-nums" :class="card.amount === null ? 'text-gray-300' : ''">{{ card.amount === null ? "—" : money(card.amount) }}</div>
				<div class="mt-0.5 flex flex-wrap gap-x-2 text-xs tabular-nums text-gray-500">
					<span>{{ card.note }}</span>
				</div>
			</div>
			<Link :href="documentsUrl" class="group rounded-lg border bg-white px-4 py-3 shadow-sm transition hover:shadow" :class="waitingTotal ? 'border-amber-300' : 'border-gray-200'">
				<div class="flex items-center justify-between whitespace-nowrap text-xs text-gray-500">
					{{ ctrans("Waiting for a person") }}
					<FontAwesomeIcon icon="fal fa-arrow-right" class="text-gray-400 group-hover:text-gray-700" aria-hidden="true" />
				</div>
				<div class="mt-1 text-xl font-semibold tabular-nums" :class="waitingTotal ? 'text-amber-700' : 'text-gray-300'">{{ locale.number(waitingTotal) }}</div>
				<div class="mt-0.5 space-y-0.5 text-xs text-gray-500">
					<div v-if="runningCosts.waiting.without_vendor">{{ ctrans("Without a vendor: :count", { count: runningCosts.waiting.without_vendor }) }}</div>
					<div v-if="runningCosts.waiting.not_read">{{ ctrans("Could not be read: :count", { count: runningCosts.waiting.not_read }) }}</div>
					<div v-if="runningCosts.waiting.not_converted">{{ ctrans("Currency not converted: :count", { count: runningCosts.waiting.not_converted }) }}</div>
					<div v-if="!waitingTotal">{{ ctrans("Every invoice has a vendor") }}</div>
					<div v-if="runningCosts.waiting.copies" class="text-gray-400">{{ ctrans("Copies not counted twice: :count", { count: runningCosts.waiting.copies }) }}</div>
				</div>
			</Link>
		</div>

		<div v-if="!monthsWithDocuments && !runningCosts.vendors.length" class="flex flex-col items-center gap-2 rounded-lg border border-dashed border-gray-300 bg-white px-6 py-12 text-center text-sm text-gray-500">
			<FontAwesomeIcon icon="fal fa-inbox-in" class="text-3xl text-gray-300" aria-hidden="true" />
			<p class="font-medium text-gray-700">{{ ctrans("No invoices from vendors yet") }}</p>
			<p class="max-w-md">{{ ctrans("Running costs fill in as vendors' invoices arrive in the accounts payable mailbox (Organisation settings) or over Peppol, and each gets a vendor in E-invoices received.") }}</p>
			<Link :href="documentsUrl" class="mt-1 text-xs text-gray-600 underline hover:text-gray-900">{{ ctrans("E-invoices received") }}</Link>
		</div>

		<template v-else>
		<div class="grid gap-5 xl:grid-cols-3">
			<DashboardWidgetBox storageKey="running_costs_chart_collapsed" class="xl:col-span-2">
				<template #header>
					<span class="flex items-center gap-2 text-sm font-semibold text-gray-600">
						<FontAwesomeIcon icon="fal fa-chart-line" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
						{{ ctrans("Running costs by month") }}
					</span>
					<span class="text-xs text-gray-400">{{ ctrans("Gaps are months with no invoices received") }}</span>
				</template>
				<div class="h-72">
					<Chart type="line" :data="lineChart" :options="lineOptions" class="h-full" />
				</div>
			</DashboardWidgetBox>

			<DashboardWidgetBox storageKey="running_costs_vendors_collapsed">
				<template #header>
					<span class="flex items-center gap-2 text-sm font-semibold text-gray-600">
						<FontAwesomeIcon icon="fal fa-trophy" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
						{{ ctrans("Vendors, last 12 months") }}
					</span>
				</template>
				<ol v-if="runningCosts.vendors.length" class="space-y-2.5 text-sm">
					<li v-for="vendor in runningCosts.vendors" :key="`${vendor.bank_payee_id}-${vendor.name}`">
						<div class="flex items-baseline justify-between gap-3">
							<span class="truncate" :title="vendor.name">{{ vendor.name }}</span>
							<span class="whitespace-nowrap tabular-nums">{{ money(vendor.amount) }}</span>
						</div>
						<div class="mt-1 h-1.5 rounded-full bg-gray-100">
							<div class="h-1.5 rounded-full" :class="vendor.line === 'unassigned' ? 'bg-amber-400' : 'bg-blue-600'" :style="{ width: `${Math.max(2, (Math.abs(vendor.amount) / topVendorAmount) * 100)}%` }" />
						</div>
						<div class="mt-0.5 flex justify-between gap-3 text-xs text-gray-400">
							<span class="whitespace-nowrap">{{ lineLabels[vendor.line] ?? vendor.line }}</span>
							<span class="whitespace-nowrap">{{ ctrans("Invoices: :count · last :date", { count: vendor.documents, date: useFormatTime(vendor.last_issue_date) }) }}</span>
						</div>
					</li>
				</ol>
				<div v-else-if="vendorsHidden" class="flex flex-col items-center gap-2 py-8 text-center text-sm text-gray-500">
					<FontAwesomeIcon icon="fal fa-user-lock" class="text-2xl text-gray-300" aria-hidden="true" />
					{{ ctrans("Vendor names are shown only to people given sensitive information for this organisation.") }}
				</div>
				<div v-else class="flex flex-col items-center gap-2 py-8 text-center text-sm text-gray-500">
					<FontAwesomeIcon icon="fal fa-inbox-in" class="text-2xl text-gray-300" aria-hidden="true" />
					{{ ctrans("No invoices received yet. Vendors forward their invoices to the accounts payable mailbox.") }}
				</div>
			</DashboardWidgetBox>
		</div>

		<DashboardWidgetBox storageKey="running_costs_statement_collapsed">
			<template #header>
				<span class="flex items-center gap-2 text-sm font-semibold text-gray-600">
					<FontAwesomeIcon icon="fal fa-list-ul" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
					{{ ctrans("By cost category") }}
				</span>
				<span class="text-xs text-gray-400">{{ ctrans("— means no invoices received for that month") }}</span>
			</template>
			<div class="overflow-x-auto">
				<table class="w-full text-sm tabular-nums">
					<thead class="whitespace-nowrap text-xs uppercase text-gray-500">
						<tr>
							<th class="sticky left-0 bg-white py-1.5 pr-4 text-left font-medium" />
							<th v-for="month in months" :key="month.month" class="px-2 py-1.5 text-right font-medium">{{ monthLabel(month.month) }}</th>
							<th class="border-l border-gray-200 py-1.5 pl-2 text-right font-medium">{{ ctrans("12 months") }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="line in statementRows" :key="line" class="border-t border-gray-100">
							<td class="sticky left-0 whitespace-nowrap bg-white py-1.5 pr-4 text-gray-700" :class="line === 'unassigned' ? 'text-amber-700' : ''">{{ lineLabels[line] }}</td>
							<td v-for="month in months" :key="month.month" class="whitespace-nowrap px-2 py-1.5 text-right" :class="!hasDocuments(month) || month[line] === 0 ? 'text-gray-300' : ''">
								{{ hasDocuments(month) ? money(month[line]) : "—" }}
							</td>
							<td class="whitespace-nowrap border-l border-gray-200 py-1.5 pl-2 text-right">{{ money(months.reduce((sum, month) => sum + month[line], 0)) }}</td>
						</tr>
						<tr class="border-y border-gray-300 bg-gray-50 font-semibold">
							<td class="sticky left-0 whitespace-nowrap bg-gray-50 py-1.5 pr-4">{{ ctrans("Running costs") }}</td>
							<td v-for="month in months" :key="month.month" class="whitespace-nowrap px-2 py-1.5 text-right" :class="hasDocuments(month) ? '' : 'font-normal text-gray-300'">
								{{ hasDocuments(month) ? money(month.total) : "—" }}
							</td>
							<td class="whitespace-nowrap border-l border-gray-200 py-1.5 pl-2 text-right">{{ money(yearTotal) }}</td>
						</tr>
						<tr v-if="showLeftOut" class="border-t border-gray-100 text-xs text-gray-400">
							<td class="sticky left-0 whitespace-nowrap bg-white py-1.5 pr-4">{{ ctrans("Stock suppliers and our companies (not in running costs)") }}</td>
							<td v-for="month in months" :key="month.month" class="whitespace-nowrap px-2 py-1.5 text-right">{{ month.left_out ? money(month.left_out) : "" }}</td>
							<td class="whitespace-nowrap border-l border-gray-200 py-1.5 pl-2 text-right">{{ money(months.reduce((sum, month) => sum + month.left_out, 0)) }}</td>
						</tr>
						<tr v-if="showTax" class="border-t border-gray-100 text-xs text-gray-400">
							<td class="sticky left-0 whitespace-nowrap bg-white py-1.5 pr-4">{{ ctrans("Tax and duty (not in running costs)") }}</td>
							<td v-for="month in months" :key="month.month" class="whitespace-nowrap px-2 py-1.5 text-right">{{ month.tax ? money(month.tax) : "" }}</td>
							<td class="whitespace-nowrap border-l border-gray-200 py-1.5 pl-2 text-right">{{ money(months.reduce((sum, month) => sum + month.tax, 0)) }}</td>
						</tr>
					</tbody>
				</table>
			</div>
		</DashboardWidgetBox>
		</template>
	</div>
</template>

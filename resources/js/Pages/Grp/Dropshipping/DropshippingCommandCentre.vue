<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 27 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Tabs from "@/Components/Navigation/Tabs.vue"
import Table from "@/Components/Table/Table.vue"
import CustomerFlowSankey, { type CustomerFlow } from "@/Components/CRM/CustomerFlowSankey.vue"
import { capitalize } from "@/Composables/capitalize"
import { useTabChange } from "@/Composables/tab-change"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Tabs as TSTabs } from "@/types/Tabs"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTachometerAlt, faUsers, faPlug, faLanguage, faCoins, faChartLine } from "@fal"

library.add(faTachometerAlt, faUsers, faPlug, faLanguage, faCoins, faChartLine)

type RouteRef = { name: string; parameters: Record<string, string | number> }
type Row = Record<string, any> & { shop_code?: string; route?: RouteRef; is_total?: boolean }
type TabData = { data: Row[] }

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	tabs: TSTabs
	currency_codes: string[]
	overview?: TabData
	customers?: TabData
	channels?: TabData
	languages?: TabData
	currencies?: TabData
	sales?: TabData
}>()

const locale = useLocaleStore()
const currentTab = ref(props.tabs.current)
const handleTabUpdate = (tabSlug: string) =>
	useTabChange(tabSlug, currentTab, tabSlug === "overview" ? ["overview", "customers", "channels", "languages", "currencies", "sales"] : [tabSlug])

const shopRows = (tab: string): Row[] | undefined => (props as Record<string, any>)[tab]?.data.filter((row: Row) => !row.is_total)
const totalOf = (tab: string): Row | undefined => (props as Record<string, any>)[tab]?.data.find((row: Row) => row.is_total)
const topBy = (rows: Row[], groupKey: string, sumKeys: string[], limit = 5) =>
	Object.values(
		rows.reduce((groups: Record<string, Row>, row) => {
			const group = (groups[row[groupKey]] ??= { label: row[groupKey] })
			sumKeys.forEach((key) => (group[key] = (group[key] ?? 0) + (row[key] ?? 0)))
			return groups
		}, {})
	)
		.sort((a, b) => b[sumKeys[0]] - a[sumKeys[0]])
		.slice(0, limit)

const widgets = computed(() => {
	const channels = shopRows("channels")
	const languages = shopRows("languages")
	const currencies = shopRows("currencies")
	const sales = totalOf("sales")

	return [
		{
			tab: "channels",
			title: ctrans("Channels"),
			icon: "fal fa-plug",
			lines: channels && topBy(channels, "platform", ["stores", "not_working"]).map((row) => ({ label: row.label, value: locale.number(row.stores), alert: row.not_working })),
		},
		{
			tab: "languages",
			title: ctrans("Languages"),
			icon: "fal fa-language",
			lines: languages && topBy(languages, "language", ["customers"]).map((row) => ({ label: row.label, value: locale.number(row.customers) })),
		},
		{
			tab: "currencies",
			title: ctrans("Currencies"),
			icon: "fal fa-coins",
			lines: currencies && topBy(currencies.filter((row) => row.customers), "currency", ["customers"]).map((row) => ({ label: row.label, value: locale.number(row.customers) })),
		},
		{
			tab: "sales",
			title: ctrans("Orders and sales"),
			icon: "fal fa-chart-line",
			lines: sales && [
				{ label: ctrans("Sales, last 12 months"), value: money(sales.sales_12m, mainCurrency.value), sub: otherCurrencies.value.map((code) => money(sales.sales_12m, code)).filter(Boolean).join(" ") },
				{ label: ctrans("Orders, last 12 months"), value: locale.number(sales.orders_12m) },
				{ label: ctrans("Invoices, last 12 months"), value: locale.number(sales.invoices_12m) },
			],
		},
	]
})
const tabData = computed<TabData | undefined>(() => (props as Record<string, any>)[currentTab.value])

const moneyKeys = ["sales_30d", "sales_12m"]
const countKeys = ["orders_30d", "orders_12m", "invoices_30d", "invoices_12m", "active_customers", "stores", "portfolios", "customers", "active", "new", "new_ordered", "products"]

const overviewColumns = [
	{ key: "sales_30d", label: ctrans("Sales, last 30 days") },
	{ key: "orders_30d", label: ctrans("Orders, last 30 days") },
	{ key: "active_customers", label: ctrans("Active customers") },
	{ key: "stores", label: ctrans("Open stores") },
	{ key: "not_working", label: ctrans("Not working") },
	{ key: "portfolios", label: ctrans("Products in portfolios") },
]

const mainCurrency = computed(() => props.currency_codes[0])
const otherCurrencies = computed(() => props.currency_codes.slice(1))
const money = (amounts: Record<string, number | null> | undefined, code: string) => (amounts?.[code] == null ? null : locale.currencyFormat(code, amounts[code]!))

const tiles = computed(() => {
	const rows = props.overview?.data ?? []
	const total = rows.find((row) => row.is_total)
	if (!total) {
		return []
	}
	const shops = rows.filter((row) => !row.is_total)
	const figure = (row: Row, key: string) => (moneyKeys.includes(key) ? money(row[key], mainCurrency.value) : locale.number(row[key] ?? 0))

	return [
		{ key: "sales_30d", label: ctrans("Sales, last 30 days") },
		{ key: "orders_30d", label: ctrans("Orders, last 30 days") },
		{ key: "active_customers", label: ctrans("Active customers") },
		{ key: "stores", label: ctrans("Open stores") },
		{ key: "portfolios", label: ctrans("Products in portfolios") },
	].map((tile) => ({
		...tile,
		value: figure(total, tile.key),
		notWorking: tile.key === "stores" ? total.not_working : 0,
		split: shops.map((row) => ({ code: row.shop_code, figure: figure(row, tile.key) })),
	}))
})
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />
	<Tabs :current="currentTab" :navigation="tabs.navigation" @update:tab="handleTabUpdate" />

	<div v-if="currentTab === 'overview'" class="grid grid-cols-2 gap-3 px-4 pt-4 sm:grid-cols-3 lg:grid-cols-5">
		<template v-if="!tiles.length">
			<div v-for="index in 5" :key="index" class="skeleton h-[4.5rem] rounded-lg" />
		</template>
		<div v-for="tile in tiles" v-else :key="tile.key" class="rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm">
			<div class="truncate text-xs text-gray-500">{{ tile.label }}</div>
			<div class="mt-1 text-lg font-semibold tabular-nums text-gray-900">
				{{ tile.value }}
				<span v-if="tile.notWorking" class="ml-1 text-xs font-normal text-red-600">{{ ctrans(":count not working", { count: locale.number(tile.notWorking) }) }}</span>
			</div>
			<div class="mt-0.5 flex flex-wrap gap-x-2 text-xs tabular-nums text-gray-500">
				<span v-for="part in tile.split" :key="part.code" class="whitespace-nowrap">{{ part.code }} {{ part.figure }}</span>
			</div>
		</div>
	</div>

	<div v-if="!tabData" class="space-y-2 p-4">
		<div v-for="line in 6" :key="line" class="skeleton h-6 rounded" />
	</div>
	<div v-else-if="currentTab === 'overview'" class="px-4 py-4">
		<div class="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm">
			<table class="w-full text-sm tabular-nums">
				<thead class="whitespace-nowrap border-b border-gray-200 text-xs font-medium text-gray-500">
					<tr>
						<th class="px-4 py-2.5 text-left font-medium">{{ ctrans("Shop") }}</th>
						<th v-for="column in overviewColumns" :key="column.key" class="px-4 py-2.5 text-right font-medium">{{ column.label }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="row in tabData.data" :key="row.is_total ? 'total' : row.shop_id" :class="row.is_total ? 'border-t border-gray-200 bg-gray-50 font-semibold text-gray-900' : 'border-t border-gray-100 text-gray-700 first:border-t-0 hover:bg-gray-50'">
						<td class="px-4 py-2.5">
							<span v-if="row.is_total">{{ ctrans("Total") }}</span>
							<Link v-else :href="route(row.route.name, row.route.parameters)" class="group block whitespace-nowrap">
								<span class="font-medium text-gray-900 group-hover:underline">{{ row.shop_code }}</span>
								<span class="ml-2 text-xs text-gray-500">{{ row.shop_name }}</span>
							</Link>
						</td>
						<td v-for="column in overviewColumns" :key="column.key" class="whitespace-nowrap px-4 py-2.5 text-right">
							<template v-if="column.key === 'sales_30d'">
								{{ money(row.sales_30d, mainCurrency) }}
								<div v-for="code in otherCurrencies.filter((code) => money(row.sales_30d, code))" :key="code" class="text-xs font-normal text-gray-500">{{ money(row.sales_30d, code) }}</div>
							</template>
							<span v-else :class="column.key === 'not_working' && row[column.key] ? 'text-red-600' : ''">{{ locale.number(row[column.key] ?? 0) }}</span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div class="mt-4 rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm">
			<div class="flex items-center justify-between gap-2">
				<div class="flex items-center gap-2 text-xs font-medium text-gray-600">
					<FontAwesomeIcon icon="fal fa-users" class="text-gray-400" fixed-width aria-hidden="true" />
					{{ ctrans("Customers") }}
				</div>
				<button type="button" data-track="tab:customers" class="whitespace-nowrap text-xs text-gray-500 hover:text-gray-800 hover:underline" @click="handleTabUpdate('customers')">{{ ctrans("See all") }}</button>
			</div>
			<CustomerFlowSankey v-if="totalOf('customers')" class="mt-2" :flow="totalOf('customers') as CustomerFlow" />
			<div v-else class="skeleton mt-2 h-52 rounded" />
		</div>

		<div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
			<div v-for="widget in widgets" :key="widget.tab" class="rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm">
				<div class="flex items-center justify-between gap-2">
					<div class="flex items-center gap-2 text-xs font-medium text-gray-600">
						<FontAwesomeIcon :icon="widget.icon" class="text-gray-400" fixed-width aria-hidden="true" />
						{{ widget.title }}
					</div>
					<button type="button" :data-track="`tab:${widget.tab}`" class="whitespace-nowrap text-xs text-gray-500 hover:text-gray-800 hover:underline" @click="handleTabUpdate(widget.tab)">{{ ctrans("See all") }}</button>
				</div>
				<div v-if="!widget.lines" class="mt-2 space-y-1.5">
					<div v-for="line in 3" :key="line" class="skeleton h-4 rounded" />
				</div>
				<div v-else-if="!widget.lines.length" class="mt-2 text-xs text-gray-400">{{ ctrans("None yet") }}</div>
				<table v-else class="mt-2 w-full text-sm tabular-nums">
					<thead v-if="widget.tab === 'channels'" class="whitespace-nowrap text-xs text-gray-400">
						<tr>
							<th />
							<th class="pb-0.5 text-right font-normal">{{ ctrans("Open stores") }}</th>
							<th class="pb-0.5 pl-2 text-right font-normal">{{ ctrans("Not working") }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="line in widget.lines" :key="line.label">
							<td class="truncate py-0.5 pr-2 text-gray-600">{{ line.label }}</td>
							<td class="whitespace-nowrap py-0.5 text-right font-medium text-gray-900">
								{{ line.value }}
								<div v-if="line.sub" class="text-xs font-normal text-gray-500">{{ line.sub }}</div>
							</td>
							<td v-if="widget.tab === 'channels'" class="whitespace-nowrap py-0.5 pl-2 text-right" :class="line.alert ? 'text-red-600' : 'text-gray-300'">{{ locale.number(line.alert ?? 0) }}</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>
	<Table v-else :key="currentTab" :resource="tabData" :name="currentTab" class="mt-2">
		<template #cell(shop_code)="{ item }">
			<span v-if="item.is_total" class="font-semibold">{{ ctrans("Total") }}</span>
			<Link v-else-if="item.route" :href="route(item.route.name, item.route.parameters)" class="whitespace-nowrap hover:underline">{{ item.shop_code }}</Link>
		</template>

		<template v-for="key in moneyKeys" :key="key" #[`cell(${key})`]="{ item }">
			<div :class="{ 'font-semibold': item.is_total }">{{ money(item[key], mainCurrency) ?? "—" }}</div>
			<div v-for="code in otherCurrencies.filter((code) => money(item[key], code))" :key="code" class="text-xs text-gray-500">{{ money(item[key], code) }}</div>
		</template>

		<template v-for="key in countKeys" :key="key" #[`cell(${key})`]="{ item }">
			<span :class="item.is_total ? 'font-semibold' : item[key] ? '' : 'text-gray-400'">{{ locale.number(item[key] ?? 0) }}</span>
		</template>

		<template #cell(not_working)="{ item }">
			<span v-if="item.not_working == null" class="text-gray-400">—</span>
			<span v-else :class="[item.not_working ? 'text-red-600' : 'text-gray-400', { 'font-semibold': item.is_total }]">{{ locale.number(item.not_working) }}</span>
		</template>

		<template #cell(status)="{ item }">
			<span v-if="item.status === 'live'" class="text-green-700">{{ ctrans("Live") }}</span>
			<span v-else-if="item.status === 'preview'" class="text-amber-700">{{ ctrans("preview") }}</span>
			<span v-else-if="!item.is_total" class="text-gray-400">{{ ctrans("Not offered") }}</span>
		</template>

		<template #cell(translated)="{ item }">
			<span v-if="item.translated != null">{{ locale.number(item.translated) }}%</span>
		</template>
	</Table>
</template>

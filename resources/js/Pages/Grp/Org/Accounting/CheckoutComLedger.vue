<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 16 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import DatePicker from "primevue/datepicker"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCreditCard } from "@fal"
library.add(faCreditCard)

type View = "payments" | "not_in_aiku" | "fees_only"

const props = defineProps<{
	data: object
	title: string
	pageHead: PageHeadingTypes
	range: { from: string; to: string }
	view: View
	totals: Array<{ currency: string; captured: number; refunded: number; fees: number; fee_percentage: number | null; paid_out: number; not_in_aiku: number }>
	lastDayRead: string | null
}>()

const locale = useLocaleStore()

const range = ref({ ...props.range })

const reload = (query: Record<string, string | null>) => {
	const current = Object.fromEntries(new URLSearchParams(window.location.search).entries())
	delete current.page
	const wanted: Record<string, string | null> = { ...current, ...range.value, view: props.view === "payments" ? null : props.view, ...query }
	router.get(route(route().current() as string, { organisation: route().params.organisation }), Object.fromEntries(Object.entries(wanted).filter(([, value]) => value !== null)) as Record<string, string>, { preserveState: true, preserveScroll: true, replace: true })
}

const fromIsoDate = (iso: string): Date => {
	const [year, month, day] = iso.split("-").map(Number)
	return new Date(year, month - 1, day)
}
const toLocalIsoDate = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const dateModel = (key: "from" | "to") =>
	computed<Date | null>({
		get: () => (range.value[key] ? fromIsoDate(range.value[key]) : null),
		set: (value) => {
			if (!value) return
			range.value = { ...range.value, [key]: toLocalIsoDate(value) }
			reload({})
		},
	})
const rangeFrom = dateModel("from")
const rangeTo = dateModel("to")

const datePickerPt = { pcInputText: { root: { class: "!w-32 !py-1 !text-xs" } } }
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"

const notInAiku = computed(() => props.totals.reduce((count, total) => count + total.not_in_aiku, 0))

const viewOptions = computed(() => [
	{ value: "payments" as View, label: ctrans("Payments") },
	{ value: "not_in_aiku" as View, label: ctrans("Not in Aiku"), count: notInAiku.value || undefined, tone: notInAiku.value ? ("amber" as const) : undefined },
	{ value: "fees_only" as View, label: ctrans("Fees only"), help: ctrans("Attempts that were not captured and still cost a fee") },
])

const money = (currency: string, amount: number) => locale.currencyFormat(currency, amount)
const percentage = (value: number | null) => (value === null ? "—" : value.toFixed(2) + "%")
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />

	<div class="space-y-4 px-4 py-4">
		<div v-if="lastDayRead" class="flex flex-wrap items-center justify-between gap-3">
			<div class="flex flex-wrap items-center gap-2 text-xs text-gray-500">
				<span>{{ ctrans("From") }}</span>
				<DatePicker v-model="rangeFrom" :maxDate="rangeTo ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldFocusClass" :pt="datePickerPt" :aria-label="ctrans('From')" />
				<span>{{ ctrans("To") }}</span>
				<DatePicker v-model="rangeTo" :minDate="rangeFrom ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :class="fieldFocusClass" :pt="datePickerPt" :aria-label="ctrans('To')" />
				<span v-if="lastDayRead" class="whitespace-nowrap">{{ ctrans("Read from Checkout.com up to :date", { date: useFormatTime(fromIsoDate(lastDayRead)) }) }}</span>
			</div>
			<SegmentedToggle :model-value="view" :options="viewOptions" :aria-label="ctrans('Show')" @update:model-value="(value: View) => reload({ view: value === 'payments' ? null : value })" />
		</div>

		<div v-if="!lastDayRead" class="rounded-lg border border-gray-200 bg-white px-6 py-12 text-center">
			<div class="text-lg font-light text-gray-600">{{ ctrans("Nothing has been read from Checkout.com yet") }}</div>
		</div>

		<div v-else-if="totals.length" class="overflow-x-auto rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm">
			<table class="w-full text-sm tabular-nums">
				<thead class="whitespace-nowrap text-left text-xs uppercase text-gray-500">
					<tr>
						<th class="py-1.5 pr-4 font-medium">{{ ctrans("Currency") }}</th>
						<th class="py-1.5 pr-4 text-right font-medium">{{ ctrans("Captured") }}</th>
						<th class="py-1.5 pr-4 text-right font-medium">{{ ctrans("Refunded") }}</th>
						<th class="py-1.5 pr-4 text-right font-medium">{{ ctrans("Fees") }}</th>
						<th class="py-1.5 pr-4 text-right font-medium">{{ ctrans("Fee %") }}</th>
						<th class="py-1.5 pr-4 text-right font-medium">{{ ctrans("Paid out") }}</th>
						<th class="py-1.5 text-right font-medium">{{ ctrans("Not in Aiku") }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="total in totals" :key="total.currency" class="whitespace-nowrap border-t border-gray-100">
						<td class="py-1.5 pr-4 font-medium">{{ total.currency }}</td>
						<td class="py-1.5 pr-4 text-right">{{ money(total.currency, total.captured) }}</td>
						<td class="py-1.5 pr-4 text-right">{{ money(total.currency, total.refunded) }}</td>
						<td class="py-1.5 pr-4 text-right">{{ money(total.currency, total.fees) }}</td>
						<td class="py-1.5 pr-4 text-right">{{ percentage(total.fee_percentage) }}</td>
						<td class="py-1.5 pr-4 text-right">{{ money(total.currency, total.paid_out) }}</td>
						<td class="py-1.5 text-right">
							<span v-if="total.not_in_aiku" class="text-amber-700">{{ locale.number(total.not_in_aiku) }}</span>
							<span v-else class="text-gray-400">—</span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>

	<Table v-if="lastDayRead" :resource="data">
		<template #cell(processed_at)="{ item }">
			<span class="whitespace-nowrap">{{ useFormatTime(item.processed_at, { formatTime: "hm" }) }}</span>
		</template>
		<template #cell(payment_reference)="{ item }">
			<div class="whitespace-nowrap">
				<Link v-if="item.payment_route" :href="route(item.payment_route.name, item.payment_route.parameters)" class="text-gray-700 underline decoration-dotted hover:text-gray-900">{{ item.payment_reference }}</Link>
				<span v-else>{{ item.payment_reference }}</span>
			</div>
			<div v-if="!item.in_aiku && ((item.captured > 0 && view !== 'not_in_aiku') || item.reference)" class="whitespace-nowrap text-xs text-gray-500">
				<span v-if="item.captured > 0 && view !== 'not_in_aiku'" class="text-amber-700">{{ ctrans("Not in Aiku") }}</span>
				<template v-if="item.captured > 0 && view !== 'not_in_aiku' && item.reference"> · </template>
				{{ item.reference }}
			</div>
		</template>
		<template #cell(order_reference)="{ item }">
			<span class="whitespace-nowrap">{{ item.order_reference ?? (item.is_top_up ? ctrans("Top up") : "—") }}</span>
		</template>
		<template #cell(invoice_reference)="{ item }">
			<span class="whitespace-nowrap">{{ item.invoice_reference ?? "—" }}</span>
		</template>
		<template #cell(captured)="{ item }">
			<span class="whitespace-nowrap tabular-nums">{{ money(item.currency_code, item.captured) }}</span>
		</template>
		<template #cell(refunded)="{ item }">
			<span v-if="item.refunded" class="whitespace-nowrap tabular-nums">{{ money(item.currency_code, item.refunded) }}</span>
			<span v-else class="text-gray-400">—</span>
			<div v-if="item.taken_back_as" class="whitespace-nowrap text-xs text-red-700">{{ item.taken_back_as }}</div>
		</template>
		<template #cell(fees)="{ item }">
			<span class="whitespace-nowrap tabular-nums">{{ money(item.currency_code, item.fees) }}</span>
		</template>
		<template #cell(fee_percentage)="{ item }">
			<span class="whitespace-nowrap tabular-nums">{{ percentage(item.fee_percentage) }}</span>
		</template>
	</Table>
</template>

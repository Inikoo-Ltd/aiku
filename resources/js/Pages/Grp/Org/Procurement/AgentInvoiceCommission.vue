<!--
* Author: Vika Aqordi
* Created on: 2026-12-10 10:06
* Github: https://github.com/aqordeon
* Copyright: 2026
-->

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import { usePrimeVue } from "primevue/config"
import DatePicker from "primevue/datepicker"
import Select from "primevue/select"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronLeft, faChevronRight, faFileInvoiceDollar } from "@fal"
import { faFilePdf } from "@fas"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import AgentDepositsEmptyState from "@/Components/Procurement/AgentDepositsEmptyState.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"

library.add(faChevronLeft, faChevronRight, faFileInvoiceDollar, faFilePdf)

interface CommissionRow {
	id: number
	reference: string
	date: string
	organisation: string | null
	currency_code: string
	goods_amount: number
	commission_amount: number
	percentage: number | null
	charges: { description: string; amount: number }[]
	pdf_route: routeType
	container: { reference: string; route: routeType }
}

interface CurrencyTotal {
	currency_code: string
	invoices: number
	goods_amount: number
	commission_amount: number
	percentage: number | null
}

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	from: string
	to: string
	invoices: CommissionRow[]
	totals: CurrencyTotal[]
}>()

const locale = useLocaleStore()
const isLoading = ref(false)

const monthNamesIn = (month: "long" | "short"): string[] =>
	Array.from({ length: 12 }, (_, index) => new Date(2000, index, 1).toLocaleDateString(locale.language.code, { month }))

const primeVue = usePrimeVue()
const appMonthNames = primeVue.config.locale?.monthNames
const appMonthNamesShort = primeVue.config.locale?.monthNamesShort
onMounted(() => {
	if (primeVue.config.locale) {
		primeVue.config.locale.monthNames = monthNamesIn("long")
		primeVue.config.locale.monthNamesShort = monthNamesIn("short")
	}
})
onBeforeUnmount(() => {
	if (primeVue.config.locale) {
		primeVue.config.locale.monthNames = appMonthNames
		primeVue.config.locale.monthNamesShort = appMonthNamesShort
	}
})

const monthToDate = (month: string): Date => {
	const [year, monthNumber] = month.split("-").map(Number)
	return new Date(year, monthNumber - 1, 1)
}

const dateToMonth = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`

const addMonths = (month: string, count: number): string => {
	const date = monthToDate(month)
	return dateToMonth(new Date(date.getFullYear(), date.getMonth() + count, 1))
}

const monthsBetween = (from: string, to: string): number => {
	const start = monthToDate(from)
	const end = monthToDate(to)
	return (end.getFullYear() - start.getFullYear()) * 12 + end.getMonth() - start.getMonth()
}

const visit = (from: string, to: string) => {
	const [first, last] = from <= to ? [from, to] : [to, from]
	const { from: _from, to: _to, ...routeParams } = route().params
	router.get(route(route().current() as string, routeParams), first === last ? { from: first } : { from: first, to: last }, {
		preserveState: true,
		preserveScroll: true,
		replace: true,
		onStart: () => (isLoading.value = true),
		onFinish: () => (isLoading.value = false),
	})
}

const pickerValueOf = (from: string, to: string): (Date | null)[] => [monthToDate(from), from === to ? null : monthToDate(to)]

const pickerValue = ref<(Date | null)[] | null>(pickerValueOf(props.from, props.to))
watch(() => [props.from, props.to], () => (pickerValue.value = pickerValueOf(props.from, props.to)))

const firstClickedMonth = ref<string | null>(null)
const datePicker = ref<InstanceType<typeof DatePicker> & { overlayVisible: boolean } | null>(null)

const onPickerShow = () => (firstClickedMonth.value = null)

const onMonthClick = (date: Date) => {
	const month = dateToMonth(date)
	if (firstClickedMonth.value === null) {
		firstClickedMonth.value = month
		pickerValue.value = [date, null]
		return
	}
	const first = firstClickedMonth.value
	firstClickedMonth.value = null
	pickerValue.value = pickerValueOf(first <= month ? first : month, first <= month ? month : first)
	visit(first, month)
	if (datePicker.value) datePicker.value.overlayVisible = false
}

const onPickerHide = () => {
	const month = firstClickedMonth.value
	firstClickedMonth.value = null
	if (month !== null && (month !== props.from || props.from !== props.to)) {
		visit(month, month)
	}
}

const shiftPeriod = (direction: 1 | -1) => {
	const length = monthsBetween(props.from, props.to) + 1
	visit(addMonths(props.from, direction * length), addMonths(props.to, direction * length))
}

const currentMonth = dateToMonth(new Date())
const quickPeriods = computed(() => [
	{ label: ctrans("This month"), from: currentMonth, to: currentMonth },
	{ label: ctrans("Last month"), from: addMonths(currentMonth, -1), to: addMonths(currentMonth, -1) },
	{ label: ctrans("Last 3 months"), from: addMonths(currentMonth, -2), to: currentMonth },
	{ label: ctrans("Last 6 months"), from: addMonths(currentMonth, -5), to: currentMonth },
	{ label: ctrans("This year"), from: `${currentMonth.slice(0, 4)}-01`, to: currentMonth },
	{ label: ctrans("Last year"), from: `${Number(currentMonth.slice(0, 4)) - 1}-01`, to: `${Number(currentMonth.slice(0, 4)) - 1}-12` },
])

const selectedQuickPeriod = computed(() => quickPeriods.value.findIndex((period) => period.from === props.from && period.to === props.to))
const quickPeriodOptions = computed(() => quickPeriods.value.map((period, index) => ({ label: period.label, value: index })))
const onQuickPeriod = (index: number | null) => {
	if (index === null || index < 0) return
	visit(quickPeriods.value[index].from, quickPeriods.value[index].to)
}

const datePickerPt = { pcInputText: { root: { class: "!w-80 max-w-full !py-1.5 !text-sm" } } }
const selectPt = { label: { class: "!py-1.5 !text-sm" } }
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"

const periodLabel = computed(() => {
	const format = (month: string) => monthToDate(month).toLocaleDateString(locale.language.code, { month: "long", year: "numeric" })
	return props.from === props.to ? format(props.from) : `${format(props.from)} – ${format(props.to)}`
})

const formatPercentage = (percentage: number | null) => (percentage === null ? "—" : `${percentage.toFixed(2)}%`)
</script>

<template>
	<div>
		<Head :title="capitalize(title)" />
		<PageHeading :data="pageHead" />

		<div class="mx-4 mt-4 space-y-4">
			<div class="flex flex-wrap items-center gap-2 text-sm">
				<div class="flex items-center gap-1">
					<Button type="tertiary" size="xs" :tooltip="ctrans('Previous period')" :aria-label="ctrans('Previous period')" @click="shiftPeriod(-1)">
						<template #icon><FontAwesomeIcon icon="fal fa-chevron-left" fixed-width aria-hidden="true" /></template>
					</Button>
					<DatePicker
						ref="datePicker"
						:modelValue="pickerValue"
						selectionMode="range"
						view="month"
						dateFormat="MM yy"
						:manualInput="false"
						showIcon
						iconDisplay="input"
						:class="fieldFocusClass"
						:pt="datePickerPt"
						:aria-label="ctrans('Month or range of months')"
						@date-select="onMonthClick"
						@show="onPickerShow"
						@hide="onPickerHide" />
					<Button type="tertiary" size="xs" :tooltip="ctrans('Next period')" :aria-label="ctrans('Next period')" @click="shiftPeriod(1)">
						<template #icon><FontAwesomeIcon icon="fal fa-chevron-right" fixed-width aria-hidden="true" /></template>
					</Button>
				</div>
				<Select
					:modelValue="selectedQuickPeriod < 0 ? null : selectedQuickPeriod"
					:options="quickPeriodOptions"
					optionLabel="label"
					optionValue="value"
					:placeholder="ctrans('Quick period')"
					:class="fieldFocusClass"
					:pt="selectPt"
					@update:modelValue="onQuickPeriod" />
				<LoadingIcon v-if="isLoading" />
				<span class="text-xs text-gray-500 sm:ml-auto">{{ ctrans("Click one month, or two months for a range") }}</span>
			</div>

			<div v-if="totals.length" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
				<div v-for="total in totals" :key="total.currency_code" class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
					<div class="text-xs font-medium uppercase tracking-wide text-gray-500">{{ ctrans("Commission") }} · {{ periodLabel }}</div>
					<div class="mt-1 text-2xl font-semibold tabular-nums text-gray-900">{{ locale.currencyFormat(total.currency_code, total.commission_amount) }}</div>
					<div class="mt-1 text-sm text-gray-500">
						{{ ctrans(":count invoices, :percentage of :goods goods", { count: total.invoices, percentage: formatPercentage(total.percentage), goods: locale.currencyFormat(total.currency_code, total.goods_amount) }) }}
					</div>
				</div>
			</div>

			<div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
				<AgentDepositsEmptyState
					v-if="!invoices.length"
					icon="fal fa-file-invoice-dollar"
					:title="ctrans('No invoices in :period', { period: periodLabel })"
					:filtered="false"
					:description="ctrans('The commission charged on each container invoice dated in the chosen month or months shows here, against the goods of the invoice.')" />
				<table v-else class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
						<tr>
							<th class="px-4 py-2">{{ ctrans("Reference") }}</th>
							<th class="px-4 py-2">{{ ctrans("Container") }}</th>
							<th class="px-4 py-2">{{ ctrans("Organisation") }}</th>
							<th class="px-4 py-2">{{ ctrans("Date") }}</th>
							<th class="px-4 py-2 text-right">{{ ctrans("Goods") }}</th>
							<th class="px-4 py-2 text-right">{{ ctrans("Commission") }}</th>
							<th class="px-4 py-2 text-right">%</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<tr v-for="row in invoices" :key="row.id" class="hover:bg-gray-50">
							<td class="whitespace-nowrap px-4 py-2.5">
								<a :href="route(row.pdf_route.name, row.pdf_route.parameters)" target="_blank" rel="noopener" class="inline-flex items-center gap-x-1.5 font-medium text-gray-900 hover:underline">
									<FontAwesomeIcon icon="fas fa-file-pdf" class="text-red-500" fixed-width aria-hidden="true" />
									{{ row.reference }}
								</a>
							</td>
							<td class="whitespace-nowrap px-4 py-2.5">
								<Link :href="route(row.container.route.name, row.container.route.parameters)" class="text-gray-900 hover:underline">
									{{ row.container.reference }}
								</Link>
							</td>
							<td class="px-4 py-2.5 text-gray-700">{{ row.organisation ?? "—" }}</td>
							<td class="whitespace-nowrap px-4 py-2.5 text-gray-500">{{ useFormatTime(row.date) }}</td>
							<td class="px-4 py-2.5 text-right tabular-nums text-gray-800">{{ locale.currencyFormat(row.currency_code, row.goods_amount) }}</td>
							<td class="px-4 py-2.5 text-right font-semibold tabular-nums" :class="row.commission_amount > 0 ? 'text-gray-900' : 'text-gray-400'">
								<span v-tooltip="row.charges.map((charge) => charge.description).join('\n') || undefined">
									{{ locale.currencyFormat(row.currency_code, row.commission_amount) }}
								</span>
							</td>
							<td class="px-4 py-2.5 text-right tabular-nums text-gray-500">{{ formatPercentage(row.percentage) }}</td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>
</template>

<!--
    * Author: Vika Aqordi
    * Created on: 2026-11-16 14:30
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import qs from "qs"
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"
import Dialog from "primevue/dialog"
import Table from "@/Components/Table/Table.vue"
import PillFilterBar from "@/Components/Utils/PillFilterBar.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SupplierPortalForms, { type EditedSubmission, type PortalForms } from "@/Components/Procurement/SupplierPortalForms.vue"
import Image from "@common/Components/Image.vue"
import SupplierPortalStatCard from "@/Components/Procurement/SupplierPortalStatCard.vue"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { ctrans } from "@/Composables/useTrans"
import type { Image as ImageProxy } from "@/types/Image"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCalendarAlt, faInfoCircle, faBoxes, faCoins, faCube, faExclamationTriangle, faClipboard, faTree, faPen, faPaperclip } from "@fal"

library.add(faCalendarAlt, faInfoCircle, faBoxes, faCoins, faCube, faExclamationTriangle, faClipboard, faTree, faPen, faPaperclip)

type PlanStatus = "estimate" | "no_order"
type NoOrderReason = "covered" | "out_of_season" | "no_sales" | "no_forecast"
type PlanFlag = "little_history" | "irregular_sales" | "stale_forecast" | "lead_time_estimated" | "no_carton_size"

export interface OrderPlanProduct {
	id: number
	code: string | null
	name: string | null
	image: ImageProxy | null
	status: PlanStatus
	reason: NoOrderReason | null
	flags: PlanFlag[]
	order_on: string | null
	order_from: string | null
	order_to: string | null
	arrive_from: string | null
	arrive_to: string | null
	order_month: string | null
	units_low: number
	units: number
	units_high: number
	cartons_low: number | null
	cartons: number | null
	cartons_high: number | null
	value_low: number
	value: number
	value_high: number
	units_per_carton: number | null
	monthly_units: number
	organisations: { name: string; status: PlanStatus; reason: NoOrderReason | null; order_on: string | null; order_from: string | null; order_to: string | null; units_low: number; units_high: number }[]
	open_orders: { id: number; reference: string; units: number }[]
	planning_notes: PlanningNote[]
	compliance_attention?: boolean
}

export interface PlanningNote extends EditedSubmission {
	state_label: string
	editable: boolean
	sent_at: string | null
	files: number
	data: { material?: string; reserve_by?: string; note?: string; supplier_product_id?: number }
}

export interface OrderPlan {
	as_of: string | null
	currency: string | null
	horizon_days: number
	months: { key: string; products: number; cartons: number; units: number; value: number; value_low: number; value_high: number }[]
	totals: { products: number; cartons: number; cartons_low: number; cartons_high: number; units: number; value: number; value_low: number; value_high: number }
}

export interface OrderPlanProducts {
	data?: OrderPlanProduct[]
	facets?: { state: { value: string; label: string; count: number }[] }
	active_facets?: { state: string | null }
}

const props = defineProps<{
	plan?: OrderPlan
	products?: OrderPlanProducts
	tab: string
	accent: { colour: string; tint: string }
	forms?: PortalForms
}>()

const planningFor = ref<OrderPlanProduct | null>(null)
const editingNote = ref<PlanningNote | null>(null)
const isPlanningOpen = computed({
	get: () => planningFor.value !== null,
	set: (open: boolean) => {
		if (!open) {
			planningFor.value = null
			editingNote.value = null
		}
	},
})
const planMaterials = (product: OrderPlanProduct, note: PlanningNote | null = null) => {
	planningFor.value = product
	editingNote.value = note
}

const emit = defineEmits<{ open: [purchaseOrderId: number]; compliance: [] }>()

const locale = useLocaleStore()

const isPhone = useMediaQuery("(max-width: 767px)")

const shownProducts = ref<OrderPlanProducts | undefined>(props.products)
watch(() => props.products, (products) => products && (shownProducts.value = products))

const productCount = computed(() => (shownProducts.value?.facets?.state ?? []).reduce((total, option) => total + option.count, 0))

const selectWindow = (value: string | null) => {
	const query = qs.parse(location.search.substring(1)) as Record<string, any>
	query[`${props.tab}_facets`] = { ...(query[`${props.tab}_facets`] ?? {}), state: value }
	delete query[`${props.tab}Page`]

	router.get(location.pathname + "?" + qs.stringify(query, { skipNulls: true, encodeValuesOnly: true }), {}, { preserveState: true, preserveScroll: true, replace: true, only: [props.tab] })
}

const horizon = computed(() => props.plan?.horizon_days ?? 90)

const monthLabel = (key: string, index: number) => (index === 0 ? ctrans("This month") : useFormatTime(`${key}-01`, { formatTime: "LLLL yyyy" }))

const money = (amount: number) => (props.plan?.currency ? String(locale.currencyFormat(props.plan.currency, amount)) : locale.number(amount))

const span = (low: number, high: number, format: (value: number) => string) => (low === high ? format(low) : `${format(low)} – ${format(high)}`)

const day = (date: string) => useFormatTime(date, { formatTime: "dd MMM yyyy" })

const dateSpan = (from: string | null, to: string | null) => {
	if (!from) {
		return "—"
	}
	if (!to || from === to) {
		return day(from)
	}

	return `${useFormatTime(from, { formatTime: from.slice(0, 4) === to.slice(0, 4) ? "dd MMM" : "dd MMM yyyy" })} – ${day(to)}`
}

const flagLabels = computed<Record<PlanFlag, string>>(() => ({
	little_history: ctrans("Little sales history: estimated from similar products"),
	irregular_sales: ctrans("Irregular sales"),
	stale_forecast: ctrans("Forecast not recent"),
	lead_time_estimated: ctrans("Lead time estimated"),
	no_carton_size: ctrans("Carton size missing"),
}))

const reasonLabels = computed<Record<NoOrderReason, string>>(() => ({
	covered: ctrans("Enough stock for the next :days days", { days: horizon.value }),
	out_of_season: ctrans("Out of season"),
	no_sales: ctrans("No recent sales"),
	no_forecast: ctrans("No forecast yet"),
}))

const totals = computed(() => props.plan?.totals ?? { products: 0, cartons: 0, cartons_low: 0, cartons_high: 0, units: 0, value: 0, value_low: 0, value_high: 0 })

const busiestMonth = computed(() => {
	const months = props.plan?.months ?? []
	const index = months.reduce((top, month, position) => (month.value > months[top].value ? position : top), 0)

	return months[index]?.value ? monthLabel(months[index].key, index) : null
})

const quantity = (product: OrderPlanProduct) => span(product.units_low, product.units_high, (units) => locale.number(units))

const cartons = (product: OrderPlanProduct) =>
	product.cartons_high ? span(product.cartons_low ?? 0, product.cartons_high, (count) => locale.number(count)) : null

const noteLine = (note: PlanningNote) =>
	[
		note.sent_at ? day(note.sent_at) : null,
		note.state_label,
		note.data.reserve_by ? ctrans("reserved until :date", { date: day(note.data.reserve_by) }) : null,
		note.files ? ctrans(":count files", { count: String(note.files) }) : null,
	]
		.filter(Boolean)
		.join(" · ")

const organisationLine = (organisation: OrderPlanProduct["organisations"][number]) =>
	organisation.status === "estimate"
		? `${dateSpan(organisation.order_from, organisation.order_to)} · ${span(organisation.units_low, organisation.units_high, (units) => locale.number(units))}`
		: organisation.reason
			? reasonLabels.value[organisation.reason]
			: ""
</script>

<template>
	<div class="flex flex-col gap-4 lg:gap-6">
		<div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
			<div class="flex items-start gap-3">
				<FontAwesomeIcon icon="fal fa-exclamation-triangle" class="mt-0.5 shrink-0" fixed-width aria-hidden="true" />
				<p class="font-medium">{{ ctrans("For planning only. This is not a purchase order or authority to buy materials or begin production. Quantities and dates may change.") }}</p>
			</div>
		</div>

		<div class="flex items-start gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600 shadow-sm">
			<FontAwesomeIcon icon="fal fa-info-circle" class="mt-0.5 shrink-0" :style="{ color: accent.colour }" fixed-width aria-hidden="true" />
			<div class="space-y-2">
				<p class="font-medium text-gray-800">{{ ctrans("What AW Group may order from you in the next :days days, so you can plan raw materials and production capacity.", { days: horizon }) }}</p>
				<ol class="list-decimal space-y-0.5 pl-4">
					<li>{{ ctrans("Check which products AW Group may order, when, and roughly how many.") }}</li>
					<li>{{ ctrans("If a product needs raw material that takes time to get, click Plan materials to tell AW Group buyers what you will buy or reserve, and until when you can hold it.") }}</li>
					<li>{{ ctrans("AW Group buyers reply in the Material planning column. Only a purchase order is a commitment to buy.") }}</li>
				</ol>
				<p class="text-xs text-gray-500">
					{{ ctrans("System estimate from the sales forecast of each AW Group company, not yet reviewed by AW Group. Each range covers about 8 in 10 likely outcomes; the order window is when AW Group may place the order, the delivery window when the goods would reach AW Group.") }}
					<template v-if="plan?.as_of">{{ ctrans("Calculated :date.", { date: useFormatTime(plan.as_of) }) }}</template>
				</p>
			</div>
		</div>

		<div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
			<SupplierPortalStatCard :label="ctrans('Products to order')" icon="fal fa-cube" :accent="accent" :loading="!plan">
				<div class="text-2xl font-semibold tabular-nums text-gray-900">{{ locale.number(totals.products) }}</div>
			</SupplierPortalStatCard>
			<SupplierPortalStatCard :label="ctrans('Cartons')" icon="fal fa-boxes" :accent="accent" :loading="!plan">
				<div class="text-2xl font-semibold tabular-nums text-gray-900">{{ locale.number(totals.cartons) }}</div>
				<div class="text-xs tabular-nums text-gray-500">{{ ctrans("Range :range", { range: span(totals.cartons_low, totals.cartons_high, (count) => locale.number(count)) }) }}</div>
			</SupplierPortalStatCard>
			<SupplierPortalStatCard :label="ctrans('Value at your prices')" icon="fal fa-coins" :accent="accent" :loading="!plan">
				<div class="truncate text-2xl font-semibold tabular-nums text-gray-900">{{ money(totals.value) }}</div>
				<div class="truncate text-xs tabular-nums text-gray-500">{{ ctrans("Range :range", { range: span(totals.value_low, totals.value_high, money) }) }}</div>
			</SupplierPortalStatCard>
			<SupplierPortalStatCard :label="ctrans('Busiest month')" icon="fal fa-calendar-alt" :accent="accent" :loading="!plan">
				<div v-if="busiestMonth" class="truncate text-2xl font-semibold text-gray-900">{{ busiestMonth }}</div>
				<div v-else class="text-2xl font-semibold text-gray-300">—</div>
			</SupplierPortalStatCard>
		</div>

		<div v-if="plan" class="grid grid-cols-2 gap-3 lg:grid-cols-4">
			<div v-for="(month, index) in plan.months" :key="month.key" class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ monthLabel(month.key, index) }}</div>
				<div class="mt-2 truncate text-lg font-semibold tabular-nums text-gray-900">{{ money(month.value) }}</div>
				<div class="truncate text-xs tabular-nums text-gray-400">{{ span(month.value_low, month.value_high, money) }}</div>
				<div class="mt-1 text-xs text-gray-500">
					{{ ctrans(":products products · :cartons cartons", { products: locale.number(month.products), cartons: locale.number(month.cartons) }) }}
				</div>
				<div class="mt-3 h-1.5 overflow-hidden rounded-full bg-gray-100">
					<div class="h-full rounded-full" :style="{ width: `${totals.value ? Math.round((month.value / totals.value) * 100) : 0}%`, backgroundColor: accent.colour }" />
				</div>
			</div>
		</div>
		<div v-else class="skeleton h-28 rounded-lg" />

		<div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
			<div v-if="!shownProducts" class="space-y-2 p-4">
				<div v-for="index in 5" :key="index" class="skeleton h-12 rounded" />
			</div>
			<p v-else-if="!productCount" class="px-4 py-10 text-center text-sm text-gray-500">{{ ctrans("We do not expect to order from you in the next :days days.", { days: horizon }) }}</p>
			<template v-else>
				<div v-if="shownProducts.facets" class="mx-4 mt-4">
					<PillFilterBar :label="ctrans('Order window')" :options="shownProducts.facets.state" :selected="shownProducts.active_facets?.state ?? null" @select="selectWindow" />
				</div>
				<Table :resource="shownProducts" :name="tab" withScrollArrows>
					<template v-if="isPhone" #table>
						<ul class="divide-y divide-gray-100 border-t border-gray-100">
							<li v-for="product in shownProducts.data ?? []" :key="product.id" class="space-y-3 p-4">
								<div class="flex items-start gap-3">
									<div class="h-12 w-12 shrink-0 overflow-hidden rounded border border-gray-100 bg-gray-50">
										<Image v-if="product.image" :src="product.image" class="h-full w-full object-cover" :alt="product.code ?? ''" />
									</div>
									<div class="min-w-0 flex-1">
										<div class="whitespace-nowrap font-medium text-gray-900">{{ product.code }}</div>
										<div class="text-xs text-gray-500">{{ product.name }}</div>
										<button v-if="product.compliance_attention" type="button" class="mt-1 inline-flex items-center gap-1 whitespace-nowrap rounded bg-amber-50 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 hover:bg-amber-100" v-tooltip="ctrans('A compliance document expires soon, has expired or was sent back to you')" @click="emit('compliance')"><FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />{{ ctrans("Compliance needs attention") }}</button>
										<div class="mt-1 text-xs" :class="product.status === 'estimate' ? 'text-gray-700' : 'text-gray-400'">
											{{ product.status === "estimate" ? `${ctrans("System estimate")} · ${ctrans("Not yet reviewed by AW")}` : `${ctrans("No order currently indicated")}${product.reason ? ` · ${reasonLabels[product.reason]}` : ""}` }}
										</div>
									</div>
								</div>
								<dl v-if="product.status === 'estimate'" class="grid grid-cols-2 gap-x-4 gap-y-2 text-xs">
									<div>
										<dt class="text-gray-400">{{ ctrans("Order window") }}</dt>
										<dd class="text-gray-800">{{ dateSpan(product.order_from, product.order_to) }}</dd>
									</div>
									<div>
										<dt class="text-gray-400">{{ ctrans("Delivery window") }}</dt>
										<dd class="text-gray-800">{{ dateSpan(product.arrive_from, product.arrive_to) }}</dd>
									</div>
									<div>
										<dt class="text-gray-400">{{ ctrans("Quantity") }}</dt>
										<dd class="tabular-nums text-gray-800">
											{{ ctrans(":units units", { units: quantity(product) }) }}
											<span v-if="cartons(product)" class="text-gray-500">({{ ctrans(":cartons cartons of :per", { cartons: cartons(product) ?? "", per: locale.number(product.units_per_carton ?? 0) }) }})</span>
										</dd>
									</div>
									<div>
										<dt class="text-gray-400">{{ ctrans("Value at your price") }}</dt>
										<dd class="tabular-nums text-gray-800">{{ span(product.value_low, product.value_high, money) }}</dd>
									</div>
								</dl>
								<div class="space-y-0.5 text-xs">
									<div v-for="organisation in product.organisations" :key="organisation.name">
										<span class="text-gray-700">{{ organisation.name }}</span>
										<span class="text-gray-400"> · {{ organisationLine(organisation) }}</span>
									</div>
								</div>
								<div v-if="product.flags.length || product.open_orders.length" class="flex flex-wrap gap-1">
									<span v-for="flag in product.flags" :key="flag" class="rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">{{ flagLabels[flag] }}</span>
									<button
										v-for="order in product.open_orders"
										:key="order.id"
										type="button"
										class="flex items-center gap-1 whitespace-nowrap rounded border border-gray-200 px-1.5 py-0.5 text-[11px] text-gray-700 hover:bg-gray-50"
										@click="emit('open', order.id)">
										<FontAwesomeIcon icon="fal fa-clipboard" fixed-width aria-hidden="true" />
										{{ order.reference }} · {{ locale.number(order.units) }}
									</button>
								</div>
								<div class="space-y-2 text-xs">
									<div v-for="note in product.planning_notes" :key="note.id" class="space-y-0.5 rounded border border-gray-100 p-2">
										<div class="text-gray-800">{{ note.data.material }}</div>
										<div class="text-gray-400">{{ noteLine(note) }}</div>
										<div v-if="note.feedback" class="text-gray-600">{{ ctrans("Our reply: :reply", { reply: note.feedback }) }}</div>
										<Button v-if="note.editable && forms" type="tertiary" size="xxs" :label="ctrans('Edit')" @click="planMaterials(product, note)">
											<template #icon><FontAwesomeIcon icon="fal fa-pen" fixed-width aria-hidden="true" /></template>
										</Button>
									</div>
									<Button v-if="forms" type="tertiary" size="xxs" :label="ctrans('Plan materials')" @click="planMaterials(product)">
										<template #icon><FontAwesomeIcon icon="fal fa-tree" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
									</Button>
								</div>
							</li>
						</ul>
					</template>
					<template #cell(code)="{ item: product }: { item: OrderPlanProduct }">
						<div class="flex min-w-[14rem] items-start gap-3">
							<div class="h-10 w-10 shrink-0 overflow-hidden rounded border border-gray-100 bg-gray-50">
								<Image v-if="product.image" :src="product.image" class="h-full w-full object-cover" :alt="product.code ?? ''" />
							</div>
							<div class="min-w-0">
								<div class="whitespace-nowrap font-medium text-gray-900">{{ product.code }}</div>
								<div class="text-xs text-gray-500">{{ product.name }}</div>
								<button v-if="product.compliance_attention" type="button" class="mt-1 inline-flex items-center gap-1 whitespace-nowrap rounded bg-amber-50 px-1.5 py-0.5 text-[11px] font-medium text-amber-800 hover:bg-amber-100" v-tooltip="ctrans('A compliance document expires soon, has expired or was sent back to you')" @click="emit('compliance')"><FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />{{ ctrans("Compliance needs attention") }}</button>
								<div v-if="product.flags.length" class="mt-1 flex flex-wrap gap-1">
									<span v-for="flag in product.flags" :key="flag" class="rounded bg-amber-50 px-1.5 py-0.5 text-[11px] text-amber-800">{{ flagLabels[flag] }}</span>
								</div>
							</div>
						</div>
					</template>
					<template #cell(status)="{ item: product }: { item: OrderPlanProduct }">
						<template v-if="product.status === 'estimate'">
							<div class="whitespace-nowrap font-medium text-gray-800">{{ ctrans("System estimate") }}</div>
							<div class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Not yet reviewed by AW") }}</div>
						</template>
						<template v-else>
							<div class="whitespace-nowrap font-medium text-gray-500">{{ ctrans("No order currently indicated") }}</div>
							<div v-if="product.reason" class="text-xs text-gray-400">{{ reasonLabels[product.reason] }}</div>
						</template>
					</template>
					<template #cell(order_window)="{ item: product }: { item: OrderPlanProduct }">
						<div class="whitespace-nowrap text-gray-700">{{ dateSpan(product.order_from, product.order_to) }}</div>
						<div v-if="product.order_on" class="whitespace-nowrap text-xs text-gray-400">{{ ctrans("Most likely :date", { date: day(product.order_on) }) }}</div>
					</template>
					<template #cell(delivery_window)="{ item: product }: { item: OrderPlanProduct }">
						<span class="whitespace-nowrap text-gray-700">{{ dateSpan(product.arrive_from, product.arrive_to) }}</span>
					</template>
					<template #cell(quantity)="{ item: product }: { item: OrderPlanProduct }">
						<div class="whitespace-nowrap tabular-nums">
							<template v-if="product.status === 'estimate'">
								<div class="font-medium text-gray-900">{{ ctrans(":units units", { units: quantity(product) }) }}</div>
								<div v-if="cartons(product)" class="text-xs text-gray-500">{{ ctrans(":cartons cartons of :per", { cartons: cartons(product) ?? "", per: locale.number(product.units_per_carton ?? 0) }) }}</div>
							</template>
							<span v-else class="text-gray-300">—</span>
						</div>
					</template>
					<template #cell(value)="{ item: product }: { item: OrderPlanProduct }">
						<span class="whitespace-nowrap tabular-nums text-gray-700">{{ product.status === "estimate" ? span(product.value_low, product.value_high, money) : "—" }}</span>
					</template>
					<template #cell(monthly_units)="{ item: product }: { item: OrderPlanProduct }">
						<span class="whitespace-nowrap tabular-nums text-gray-700">{{ ctrans(":units units", { units: locale.number(product.monthly_units) }) }}</span>
					</template>
					<template #cell(organisations)="{ item: product }: { item: OrderPlanProduct }">
						<div class="text-xs">
							<div v-for="organisation in product.organisations" :key="organisation.name" class="whitespace-nowrap">
								<span class="text-gray-700">{{ organisation.name }}</span>
								<span class="text-gray-400"> · {{ organisationLine(organisation) }}</span>
							</div>
						</div>
					</template>
					<template #cell(open_orders)="{ item: product }: { item: OrderPlanProduct }">
						<button
							v-for="order in product.open_orders"
							:key="order.id"
							type="button"
							class="block whitespace-nowrap text-xs text-gray-700 hover:underline"
							@click="emit('open', order.id)">
							{{ order.reference }} · {{ locale.number(order.units) }}
						</button>
						<span v-if="!product.open_orders.length" class="text-gray-300">—</span>
					</template>
					<template #cell(planning_notes)="{ item: product }: { item: OrderPlanProduct }">
						<div class="min-w-[12rem] space-y-2 text-xs">
							<div v-for="note in product.planning_notes" :key="note.id" class="space-y-0.5">
								<div class="text-gray-800">{{ note.data.material }}</div>
								<div class="text-gray-400">{{ noteLine(note) }}</div>
								<div v-if="note.feedback" class="text-gray-600">{{ ctrans("Our reply: :reply", { reply: note.feedback }) }}</div>
								<Button v-if="note.editable && forms" type="tertiary" size="xxs" :label="ctrans('Edit')" @click="planMaterials(product, note)">
									<template #icon><FontAwesomeIcon icon="fal fa-pen" fixed-width aria-hidden="true" /></template>
								</Button>
							</div>
							<Button v-if="forms" type="tertiary" size="xxs" :label="ctrans('Plan materials')" @click="planMaterials(product)">
								<template #icon><FontAwesomeIcon icon="fal fa-tree" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
							</Button>
						</div>
					</template>
				</Table>
			</template>
		</div>

		<Dialog v-model:visible="isPlanningOpen" modal :header="planningFor ? `${ctrans('Material planning')} · ${planningFor.code ?? ''}` : ''" class="w-[calc(100vw-2rem)] max-w-2xl">
			<div v-if="planningFor" class="mb-4 space-y-0.5 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600">
				<p class="text-sm font-medium text-gray-900">{{ planningFor.name }}</p>
				<p v-if="planningFor.status === 'estimate'">{{ ctrans("Order window") }}: {{ dateSpan(planningFor.order_from, planningFor.order_to) }} · {{ ctrans(":units units", { units: quantity(planningFor) }) }}</p>
				<p v-else>{{ ctrans("No order currently indicated") }}<template v-if="planningFor.reason"> · {{ reasonLabels[planningFor.reason] }}</template></p>
				<p class="text-gray-400">{{ ctrans("For planning only. This is not a purchase order or authority to buy materials or begin production. Quantities and dates may change.") }}</p>
			</div>
			<SupplierPortalForms
				v-if="planningFor && forms"
				:key="`${planningFor.id}-${editingNote?.id ?? 'new'}`"
				:forms="forms"
				:products="[{ id: planningFor.id, code: planningFor.code ?? '', name: planningFor.name ?? '' }]"
				:currency="plan?.currency ?? null"
				:editing="editingNote"
				locked-type="material_planning"
				@done="isPlanningOpen = false" />
		</Dialog>
	</div>
</template>

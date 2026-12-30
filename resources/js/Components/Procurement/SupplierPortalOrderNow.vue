<!--
    * Author: Vika Aqordi
    * Created on: 2026-11-27 10:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import qs from "qs"
import { computed, ref, watch } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import PillFilterBar from "@/Components/Utils/PillFilterBar.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ZoomableImage from "@/Components/Utils/ZoomableImage.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import type { Image as ImageProxy } from "@/types/Image"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle, faPaperPlane, faCheckCircle, faClock, faTimesCircle, faExclamationTriangle, faTimes } from "@fal"

export interface OrderNowLine {
	id: number
	supplier_product_id: number | null
	code: string | null
	name: string | null
	image: ImageProxy | null
	image_full: { original_url: string; download_url: string } | null
	organisation: string
	organisation_code: string
	bucket: string
	quantity_units: number
	units_per_carton: number | null
	unit_cost: number
	minimum_carton_order: number | null
	value: number
}

export interface OrderNowProposal {
	id: number
	code: string | null
	name: string | null
	organisation: string
	quantity_units: number
	accepted_quantity_units: number | null
	value: number
	unit_cost: number
	proposed_unit_cost: number | null
	proposed_moq: number | null
	state: "pending" | "accepted" | "rejected"
	state_label: string
	reject_reason: string | null
	proposed_at: string | null
	decided_at: string | null
}

export interface OrderNow {
	currency: string | null
	horizon_months: number
	max_horizon_months: number
	organisations: { code: string; name: string }[]
	lines: OrderNowLine[]
}

const HIGH_PRICE_TOLERANCE = 0.05
const ALL_ORGANISATIONS = "all"

const props = defineProps<{
	data?: OrderNow
	proposals: {
		data?: OrderNowProposal[]
		facets?: { state: { value: string; label: string; count: number }[] }
		active_facets?: { state: string | null }
	}
	proposalsTab: string
	submitUrl: string | null
	accent: { colour: string; tint: string }
}>()

const emit = defineEmits<{
	sent: []
}>()

const locale = useLocaleStore()
const current = ref<OrderNow | undefined>(props.data)
watch(() => props.data, (data) => data && (current.value = data))

const selected = ref<number[]>([])
const quantities = ref<Record<number, number | null>>({})
const prices = ref<Record<number, number | null>>({})
const minimums = ref<Record<number, number | null>>({})
const note = ref("")
const isSending = ref(false)
const isReloading = ref(false)
const isConfirmingHighPrice = ref(false)
const error = ref<string | null>(null)
const sentMessage = ref<string | null>(null)

const organisationFilter = ref<string>(ALL_ORGANISATIONS)
const horizon = ref<string>(String(props.data?.horizon_months ?? 1))

const resetChoices = (lines: OrderNowLine[]) => {
	selected.value = lines.map((line) => line.id)
	quantities.value = Object.fromEntries(lines.map((line) => [line.id, line.quantity_units]))
	prices.value = Object.fromEntries(lines.filter((line) => line.supplier_product_id).map((line) => [line.supplier_product_id, line.unit_cost]))
	minimums.value = Object.fromEntries(lines.filter((line) => line.supplier_product_id).map((line) => [line.supplier_product_id, line.minimum_carton_order]))
}
watch(() => current.value?.lines.map((line) => `${line.id}:${line.quantity_units}`).join(","), () => current.value && resetChoices(current.value.lines), { immediate: true })
watch([prices, minimums], () => (isConfirmingHighPrice.value = false), { deep: true })

const organisationOptions = computed(() => [
	{ label: ctrans("All"), value: ALL_ORGANISATIONS },
	...(current.value?.organisations ?? []).map((organisation) => ({ label: organisation.code, value: organisation.code, help: organisation.name })),
])

const horizonOptions = computed(() =>
	Array.from({ length: current.value?.max_horizon_months ?? 3 }, (_, index) => ({
		label: index === 0 ? ctrans("1 month") : ctrans(":count months", { count: String(index + 1) }),
		value: String(index + 1),
	})),
)

watch(horizon, (months) => {
	if (!current.value || Number(months) === current.value.horizon_months) {
		return
	}
	isReloading.value = true
	router.reload({
		only: ["order_now"],
		data: { order_now_months: months },
		onFinish: () => (isReloading.value = false),
	})
})

const visibleLines = computed(() => (current.value?.lines ?? []).filter((line) => organisationFilter.value === ALL_ORGANISATIONS || line.organisation_code === organisationFilter.value))

const money = (amount: number) => (current.value?.currency ? String(locale.currencyFormatUnitCost(current.value.currency, amount)) : locale.number(amount))
const total = (amount: number) => (current.value?.currency ? String(locale.currencyFormat(current.value.currency, amount)) : locale.number(amount))

const bucketLabel = (bucket: string) => {
	if (bucket === "out") {
		return ctrans("Out of stock")
	}
	if (bucket === "w1") {
		return ctrans("Runs out before a new order can arrive")
	}
	return current.value?.horizon_months === 1 ? ctrans("Needed within the next month") : ctrans("Needed within the next :count months", { count: String(current.value?.horizon_months ?? 1) })
}

const bucketClass = (bucket: string) => ({ out: "bg-red-50 text-red-700", w1: "bg-amber-50 text-amber-800" })[bucket] ?? "bg-gray-100 text-gray-700"

const stateStyles: Record<OrderNowProposal["state"], { icon: object; class: string }> = {
	pending: { icon: faClock, class: "text-amber-600" },
	accepted: { icon: faCheckCircle, class: "text-green-600" },
	rejected: { icon: faTimesCircle, class: "text-red-600" },
}

const proposalCount = computed(() => (props.proposals.facets?.state ?? []).reduce((total, option) => total + option.count, 0))

const selectState = (value: string | null) => {
	const query = qs.parse(location.search.substring(1)) as Record<string, any>
	query[`${props.proposalsTab}_facets`] = { ...(query[`${props.proposalsTab}_facets`] ?? {}), state: value }
	delete query[`${props.proposalsTab}Page`]

	router.get(location.pathname + "?" + qs.stringify(query, { skipNulls: true, encodeValuesOnly: true }), {}, { preserveState: true, preserveScroll: true, replace: true, only: [props.proposalsTab] })
}

const quantityOf = (line: OrderNowLine) => quantities.value[line.id] ?? 0
const priceOf = (line: OrderNowLine) => (line.supplier_product_id ? prices.value[line.supplier_product_id] ?? 0 : line.unit_cost)
const minimumOf = (line: OrderNowLine) => (line.supplier_product_id ? minimums.value[line.supplier_product_id] ?? null : line.minimum_carton_order)
const cartonsOf = (line: OrderNowLine) => (line.units_per_carton && line.units_per_carton > 1 ? quantityOf(line) / line.units_per_carton : null)
const lineValue = (line: OrderNowLine) => Math.round(quantityOf(line) * priceOf(line) * 100) / 100
const isPriceChanged = (line: OrderNowLine) => Math.round(priceOf(line) * 10000) !== Math.round(line.unit_cost * 10000)
const isMinimumChanged = (line: OrderNowLine) => (minimumOf(line) ?? null) !== (line.minimum_carton_order ?? null)
const isPriceTooHigh = (line: OrderNowLine) => line.unit_cost > 0 && priceOf(line) > line.unit_cost * (1 + HIGH_PRICE_TOLERANCE)
const priceChangePercent = (line: OrderNowLine) => (line.unit_cost > 0 ? Math.round(((priceOf(line) - line.unit_cost) / line.unit_cost) * 1000) / 10 : 0)

const chosenLines = computed(() => visibleLines.value.filter((line) => selected.value.includes(line.id)))
const chosenValue = computed(() => chosenLines.value.reduce((sum, line) => sum + lineValue(line), 0))
const withoutQuantity = computed(() => chosenLines.value.find((line) => quantityOf(line) <= 0))
const withoutPrice = computed(() => chosenLines.value.find((line) => priceOf(line) <= 0))

const uniqueByProduct = (lines: OrderNowLine[]) => [...new Map(lines.filter((line) => line.supplier_product_id).map((line) => [line.supplier_product_id, line])).values()]

const chosenTerms = computed(() =>
	uniqueByProduct(chosenLines.value.filter((line) => isPriceChanged(line) || isMinimumChanged(line))).map((line) => ({
		supplier_product_id: line.supplier_product_id,
		unit_cost: priceOf(line),
		minimum_carton_order: minimumOf(line),
	})),
)

const highPricedLines = computed(() => uniqueByProduct(chosenLines.value.filter(isPriceTooHigh)))

const sendBlockedReason = computed(() => {
	if (!props.submitUrl) {
		return ctrans("This is a staff preview: only the supplier can send a proposal, from its own page.")
	}
	if (!chosenLines.value.length) {
		return ctrans("Tick at least one line to send a proposal.")
	}
	if (withoutQuantity.value) {
		return ctrans(":code: enter a quantity, or untick the line", { code: withoutQuantity.value.code ?? "" })
	}
	if (withoutPrice.value) {
		return ctrans(":code: enter a unit price, or untick the line", { code: withoutPrice.value.code ?? "" })
	}
	return null
})

const allSelected = computed({
	get: () => !!visibleLines.value.length && visibleLines.value.every((line) => selected.value.includes(line.id)),
	set: (value: boolean) => {
		const visibleIds = visibleLines.value.map((line) => line.id)
		selected.value = value ? [...new Set([...selected.value, ...visibleIds])] : selected.value.filter((id) => !visibleIds.includes(id))
	},
})

async function send() {
	if (sendBlockedReason.value || !props.submitUrl) {
		return
	}
	if (highPricedLines.value.length && !isConfirmingHighPrice.value) {
		isConfirmingHighPrice.value = true
		return
	}
	isSending.value = true
	error.value = null
	sentMessage.value = null
	try {
		const response = await axios.post(
			props.submitUrl,
			{
				lines: chosenLines.value.map((line) => ({ id: line.id, quantity_units: quantityOf(line) })),
				horizon_months: current.value?.horizon_months ?? 1,
				terms: chosenTerms.value,
				note: note.value.trim() || null,
			},
			{ headers: { Accept: "application/json" } },
		)
		current.value = response.data.order_now
		isConfirmingHighPrice.value = false
		note.value = ""
		sentMessage.value = ctrans(":count lines sent. The buyer accepts each one onto the next purchase order, or tells you why not, below.", { count: String(response.data.proposed) })
		router.reload({ only: [props.proposalsTab] })
		emit("sent")
	} catch (exception: any) {
		const fieldErrors = exception?.response?.data?.errors
		error.value = fieldErrors ? (Object.values(fieldErrors).flat()[0] as string) : exception?.response?.data?.message ?? ctrans("Something went wrong")
	} finally {
		isSending.value = false
	}
}
</script>

<template>
	<div class="space-y-4">
		<div class="flex items-start gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600 shadow-sm">
			<FontAwesomeIcon :icon="faInfoCircle" class="mt-0.5 shrink-0" :style="{ color: accent.colour }" fixed-width aria-hidden="true" />
			<div class="space-y-1">
				<p class="font-medium text-gray-800">{{ ctrans("Products our companies will need from you within the months you choose.") }}</p>
				<p>{{ ctrans("The quantity is what we would order to last the delivery time plus those months. Change the quantity, your unit price or your MOQ if you need to: a lower price for a higher MOQ is welcome. Tick the lines and send the proposal. A proposal is not an order: the buyer accepts it onto the next purchase order or tells you why not.") }}</p>
			</div>
		</div>

		<div v-if="current" class="flex flex-wrap items-end gap-x-6 gap-y-3">
			<div class="space-y-1">
				<div class="text-xs font-medium text-gray-600">{{ ctrans("Company") }}</div>
				<SegmentedToggle v-model="organisationFilter" :options="organisationOptions" :aria-label="ctrans('Company')" data-track="filter:order-now-organisation" />
			</div>
			<div class="space-y-1">
				<div class="text-xs font-medium text-gray-600">{{ ctrans("Calculate for the next") }}</div>
				<div class="flex items-center gap-2">
					<SegmentedToggle v-model="horizon" :options="horizonOptions" :aria-label="ctrans('Calculate for the next')" data-track="filter:order-now-horizon" />
					<LoadingIcon v-if="isReloading" />
				</div>
			</div>
		</div>

		<section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
			<div v-if="!current || isReloading" class="space-y-2 p-4">
				<div v-for="index in 4" :key="index" class="skeleton h-12 rounded" />
			</div>
			<p v-else-if="!visibleLines.length" class="px-4 py-8 text-center text-sm text-gray-400">{{ ctrans("Nothing to propose right now: no product of yours needs ordering within the months you chose.") }}</p>
			<template v-else>
				<div class="overflow-x-auto">
					<table class="min-w-full divide-y divide-gray-100 text-sm">
						<thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
							<tr>
								<th class="w-10 py-2.5 pl-4 pr-2"><Checkbox v-model="allSelected" binary :aria-label="ctrans('Select all')" /></th>
								<th class="px-3 py-2.5">{{ ctrans("Product") }}</th>
								<th class="px-3 py-2.5">{{ ctrans("Company") }}</th>
								<th class="px-3 py-2.5">{{ ctrans("Stock") }}</th>
								<th class="px-3 py-2.5 text-right"><span v-tooltip="ctrans('Quantity in units')">{{ ctrans("Units") }}</span></th>
								<th class="px-3 py-2.5 text-right"><span v-tooltip="ctrans('Your unit price')">{{ ctrans("Your price") }}</span></th>
								<th class="px-3 py-2.5 text-right"><span v-tooltip="ctrans('Minimum order quantity, in cartons')">{{ ctrans("MOQ") }}</span></th>
								<th class="py-2.5 pl-3 pr-4 text-right"><span v-tooltip="ctrans('Value at your price')">{{ ctrans("Value") }}</span></th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<tr v-for="line in visibleLines" :key="line.id" class="align-top" :class="selected.includes(line.id) ? '' : 'opacity-60'">
								<td class="py-3 pl-4 pr-2"><Checkbox v-model="selected" :value="line.id" :aria-label="line.code ?? ''" /></td>
								<td class="px-3 py-3">
									<div class="flex min-w-[13rem] items-start gap-3">
										<ZoomableImage v-if="line.image" :src="line.image" :full="line.image_full" :alt="line.code" class="h-10 w-10 shrink-0 bg-gray-50" />
										<div v-else class="h-10 w-10 shrink-0 rounded border border-gray-100 bg-gray-50" />
										<div class="min-w-0">
											<div class="whitespace-nowrap font-medium text-gray-900">{{ line.code }}</div>
											<div class="text-xs text-gray-500">{{ line.name }}</div>
										</div>
									</div>
								</td>
								<td class="whitespace-nowrap px-3 py-3 text-gray-700"><span v-tooltip="line.organisation">{{ line.organisation_code }}</span></td>
								<td class="px-3 py-3">
									<span class="inline-block max-w-[10rem] rounded px-1.5 py-0.5 text-xs font-medium" :class="bucketClass(line.bucket)">{{ bucketLabel(line.bucket) }}</span>
								</td>
								<td class="px-3 py-3 text-right">
									<InputNumber
										:modelValue="quantities[line.id]"
										:min="0"
										:maxFractionDigits="3"
										size="small"
										inputClass="w-24 text-right"
										@update:modelValue="(value: number | null) => (quantities[line.id] = value)"
										@input="(event: InputNumberInputEvent) => (quantities[line.id] = typeof event.value === 'number' ? event.value : null)"
									/>
									<div v-if="cartonsOf(line) !== null" class="mt-1 whitespace-nowrap text-xs text-gray-500">{{ ctrans(":cartons cartons of :per", { cartons: locale.number(cartonsOf(line) ?? 0), per: locale.number(line.units_per_carton ?? 0) }) }}</div>
									<div class="mt-0.5 whitespace-nowrap text-xs text-gray-400">{{ ctrans("we suggest :units", { units: locale.number(line.quantity_units) }) }}</div>
								</td>
								<td class="px-3 py-3 text-right">
									<InputNumber
										v-if="line.supplier_product_id"
										:modelValue="prices[line.supplier_product_id]"
										:min="0"
										v-bind="locale.unitCostInputOptions(current.currency)"
										size="small"
										inputClass="w-28 text-right"
										:invalid="isPriceTooHigh(line)"
										@update:modelValue="(value: number | null) => (prices[line.supplier_product_id!] = value)"
										@input="(event: InputNumberInputEvent) => (prices[line.supplier_product_id!] = typeof event.value === 'number' ? event.value : null)"
									/>
									<div v-if="isPriceChanged(line)" class="mt-1 whitespace-nowrap text-xs" :class="isPriceTooHigh(line) ? 'text-amber-700' : 'text-gray-500'">
										<FontAwesomeIcon v-if="isPriceTooHigh(line)" :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
										{{ ctrans("now :price (:change%)", { price: money(line.unit_cost), change: (priceChangePercent(line) > 0 ? "+" : "") + locale.number(priceChangePercent(line)) }) }}
									</div>
								</td>
								<td class="px-3 py-3 text-right">
									<InputNumber
										v-if="line.supplier_product_id"
										:modelValue="minimums[line.supplier_product_id]"
										:min="1"
										:maxFractionDigits="0"
										size="small"
										inputClass="w-16 text-right"
										@update:modelValue="(value: number | null) => (minimums[line.supplier_product_id!] = value)"
										@input="(event: InputNumberInputEvent) => (minimums[line.supplier_product_id!] = typeof event.value === 'number' ? event.value : null)"
									/>
									<div v-if="isMinimumChanged(line)" class="mt-1 whitespace-nowrap text-xs text-gray-500">{{ ctrans("now :moq", { moq: line.minimum_carton_order ? locale.number(line.minimum_carton_order) : "—" }) }}</div>
								</td>
								<td class="whitespace-nowrap py-3 pl-3 pr-4 text-right tabular-nums text-gray-800">{{ total(lineValue(line)) }}</td>
							</tr>
						</tbody>
					</table>
				</div>
				<div class="space-y-2 border-t border-gray-100 p-4">
					<label class="flex flex-col gap-1">
						<span class="text-xs font-medium text-gray-600">{{ ctrans("Note for the buyer (optional)") }}</span>
						<Textarea v-model="note" rows="2" autoResize maxlength="2000" class="w-full" />
					</label>
					<div class="flex flex-wrap items-center gap-3">
						<span v-tooltip="sendBlockedReason ?? undefined">
							<Button type="primary" :label="ctrans('Send proposal')" :loading="isSending" :disabled="!!sendBlockedReason" @click="send">
								<template #icon><FontAwesomeIcon :icon="faPaperPlane" fixed-width aria-hidden="true" /></template>
							</Button>
						</span>
						<span class="text-sm text-gray-600">{{ ctrans(":count lines · :amount", { count: String(chosenLines.length), amount: total(chosenValue) }) }}</span>
					</div>
					<p v-if="(current.organisations?.length ?? 0) > 1" class="text-xs text-gray-500">{{ ctrans("Price and MOQ are per product: a change applies to every company's line of that product.") }}</p>
					<div v-if="isConfirmingHighPrice" class="space-y-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
						<p class="flex items-start gap-2 font-medium">
							<FontAwesomeIcon :icon="faExclamationTriangle" class="mt-0.5 shrink-0" fixed-width aria-hidden="true" />
							{{ ctrans("Organisation may reject your suggestion because your price is too high") }}
						</p>
						<p class="text-xs">{{ ctrans("More than :percent% above the current price: :codes", { percent: String(HIGH_PRICE_TOLERANCE * 100), codes: highPricedLines.map((line) => line.code).join(", ") }) }}</p>
						<div class="flex flex-wrap gap-2">
							<Button type="tertiary" :label="ctrans('Change prices')" @click="isConfirmingHighPrice = false">
								<template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
							</Button>
							<Button type="primary" :label="ctrans('Send anyway')" :loading="isSending" @click="send">
								<template #icon><FontAwesomeIcon :icon="faPaperPlane" fixed-width aria-hidden="true" /></template>
							</Button>
						</div>
					</div>
					<p v-if="sendBlockedReason" class="flex items-center gap-1.5 text-sm text-amber-700">
						<FontAwesomeIcon :icon="faInfoCircle" fixed-width aria-hidden="true" />
						{{ sendBlockedReason }}
					</p>
					<p v-if="error" class="text-xs text-red-600">{{ error }}</p>
					<p v-if="sentMessage" class="text-xs text-green-700">{{ sentMessage }}</p>
				</div>
			</template>
		</section>

		<hr class="border-t border-gray-300 border-dashed pb-4 !mt-8" />

		<section v-if="proposalCount" class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
			<h2 class="border-b border-gray-100 px-4 py-3 text-sm font-semibold text-gray-700">{{ ctrans("Your proposals") }}</h2>
			<div v-if="proposals.facets" class="mx-4 mt-4">
				<PillFilterBar :label="ctrans('Answer')" :options="proposals.facets.state" :selected="proposals.active_facets?.state ?? null" @select="selectState" />
			</div>
			<Table :resource="proposals" :name="proposalsTab" withScrollArrows>
				<template #cell(proposed_at)="{ item }: { item: OrderNowProposal }">
					<span class="whitespace-nowrap text-gray-500">{{ item.proposed_at ? useFormatTime(item.proposed_at) : "" }}</span>
				</template>
				<template #cell(code)="{ item }: { item: OrderNowProposal }">
					<div class="whitespace-nowrap font-medium text-gray-900">{{ item.code }}</div>
					<div class="text-xs text-gray-500">{{ item.name }}</div>
				</template>
				<template #cell(organisation)="{ item }: { item: OrderNowProposal }">
					<span class="whitespace-nowrap">{{ item.organisation }}</span>
				</template>
				<template #cell(quantity_units)="{ item }: { item: OrderNowProposal }">
					<span class="whitespace-nowrap tabular-nums">
						<template v-if="item.accepted_quantity_units !== null && item.accepted_quantity_units !== item.quantity_units">
							<s class="text-gray-400">{{ locale.number(item.quantity_units) }}</s>
							<span class="ml-1.5 font-semibold text-gray-900">{{ locale.number(item.accepted_quantity_units) }}</span>
							<div class="text-xs font-normal text-gray-500">{{ ctrans("changed by the buyer") }}</div>
						</template>
						<template v-else>{{ locale.number(item.quantity_units) }}</template>
					</span>
				</template>
				<template #cell(proposed_unit_cost)="{ item }: { item: OrderNowProposal }">
					<div class="whitespace-nowrap tabular-nums">
						<template v-if="item.proposed_unit_cost !== null">
							<s class="text-gray-400">{{ money(item.unit_cost) }}</s>
							<span class="ml-1.5 font-medium text-gray-900">{{ money(item.proposed_unit_cost) }}</span>
						</template>
						<span v-else-if="!item.proposed_moq" class="text-gray-400">—</span>
					</div>
					<div v-if="item.proposed_moq" class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("MOQ :moq cartons", { moq: locale.number(item.proposed_moq) }) }}</div>
				</template>
				<template #cell(value)="{ item }: { item: OrderNowProposal }">
					<span class="whitespace-nowrap tabular-nums">{{ total(item.value) }}</span>
				</template>
				<template #cell(state)="{ item }: { item: OrderNowProposal }">
					<div class="flex items-center gap-1.5 whitespace-nowrap font-medium" :class="stateStyles[item.state].class">
						<FontAwesomeIcon :icon="stateStyles[item.state].icon" fixed-width aria-hidden="true" />
						{{ item.state_label }}
					</div>
					<p v-if="item.reject_reason" class="mt-1 max-w-sm whitespace-pre-line text-xs text-gray-600">{{ item.reject_reason }}</p>
				</template>
			</Table>
		</section>
	</div>
</template>

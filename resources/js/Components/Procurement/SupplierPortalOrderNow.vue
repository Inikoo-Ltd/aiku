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
import Checkbox from "primevue/checkbox"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Textarea from "primevue/textarea"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ZoomableImage from "@/Components/Utils/ZoomableImage.vue"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import type { Image as ImageProxy } from "@/types/Image"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle, faPaperPlane, faCheckCircle, faClock, faTimesCircle } from "@fal"

export interface OrderNowLine {
	id: number
	code: string | null
	name: string | null
	image: ImageProxy | null
	image_full: { original_url: string; download_url: string } | null
	organisation: string
	bucket: "out" | "w1"
	quantity_units: number
	units_per_carton: number | null
	unit_cost: number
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
	state: "pending" | "accepted" | "rejected"
	state_label: string
	reject_reason: string | null
	proposed_at: string | null
	decided_at: string | null
}

export interface OrderNow {
	currency: string | null
	lines: OrderNowLine[]
}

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
const note = ref("")
const isSending = ref(false)
const error = ref<string | null>(null)
const sentMessage = ref<string | null>(null)

const resetChoices = (lines: OrderNowLine[]) => {
	selected.value = lines.map((line) => line.id)
	quantities.value = Object.fromEntries(lines.map((line) => [line.id, line.quantity_units]))
}
watch(() => current.value?.lines.map((line) => line.id).join(","), () => current.value && resetChoices(current.value.lines), { immediate: true })

const money = (amount: number) => (current.value?.currency ? String(locale.currencyFormat(current.value.currency, amount)) : locale.number(amount))

const bucketLabels = computed<Record<OrderNowLine["bucket"], string>>(() => ({
	out: ctrans("Out of stock"),
	w1: ctrans("Runs out before a new order can arrive"),
}))

const bucketClasses: Record<OrderNowLine["bucket"], string> = {
	out: "bg-red-50 text-red-700",
	w1: "bg-amber-50 text-amber-800",
}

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
const cartonsOf = (line: OrderNowLine) => (line.units_per_carton && line.units_per_carton > 1 ? quantityOf(line) / line.units_per_carton : null)
const lineValue = (line: OrderNowLine) => Math.round(quantityOf(line) * line.unit_cost * 100) / 100

const chosenLines = computed(() => (current.value?.lines ?? []).filter((line) => selected.value.includes(line.id)))
const chosenValue = computed(() => chosenLines.value.reduce((sum, line) => sum + lineValue(line), 0))
const withoutQuantity = computed(() => chosenLines.value.find((line) => quantityOf(line) <= 0))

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
	return null
})

const allSelected = computed({
	get: () => !!current.value?.lines.length && selected.value.length === current.value.lines.length,
	set: (value: boolean) => (selected.value = value ? (current.value?.lines ?? []).map((line) => line.id) : []),
})

async function send() {
	if (sendBlockedReason.value) {
		return
	}
	isSending.value = true
	error.value = null
	sentMessage.value = null
	try {
		const response = await axios.post(
			props.submitUrl,
			{ lines: chosenLines.value.map((line) => ({ id: line.id, quantity_units: quantityOf(line) })), note: note.value.trim() || null },
			{ headers: { Accept: "application/json" } },
		)
		current.value = response.data.order_now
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
				<p class="font-medium text-gray-800">{{ ctrans("Products our companies are out of, or will run out of before a new order can arrive.") }}</p>
				<p>{{ ctrans("The quantity is what we would order to last until the next delivery. Change it if you need to, tick the lines and send the proposal. A proposal is not an order: the buyer accepts it onto the next purchase order or tells you why not.") }}</p>
			</div>
		</div>

		<section class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-sm">
			<div v-if="!current" class="space-y-2 p-4">
				<div v-for="index in 4" :key="index" class="skeleton h-12 rounded" />
			</div>
			<p v-else-if="!current.lines.length" class="px-4 py-8 text-center text-sm text-gray-400">{{ ctrans("Nothing to propose right now: no product of yours is out of stock or about to run out before a new order can arrive.") }}</p>
			<template v-else>
				<div class="overflow-x-auto">
					<table class="min-w-full divide-y divide-gray-100 text-sm">
						<thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
							<tr>
								<th class="w-10 px-4 py-2.5"><Checkbox v-model="allSelected" binary :aria-label="ctrans('Select all')" /></th>
								<th class="px-4 py-2.5">{{ ctrans("Product") }}</th>
								<th class="px-4 py-2.5">{{ ctrans("Company") }}</th>
								<th class="px-4 py-2.5">{{ ctrans("Stock") }}</th>
								<th class="px-4 py-2.5 text-right">{{ ctrans("Quantity (units)") }}</th>
								<th class="px-4 py-2.5 text-right">{{ ctrans("Your unit price") }}</th>
								<th class="px-4 py-2.5 text-right">{{ ctrans("Value at your price") }}</th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<tr v-for="line in current.lines" :key="line.id" class="align-top" :class="selected.includes(line.id) ? '' : 'opacity-60'">
								<td class="px-4 py-3"><Checkbox v-model="selected" :value="line.id" :aria-label="line.code ?? ''" /></td>
								<td class="px-4 py-3">
									<div class="flex min-w-[14rem] items-start gap-3">
										<ZoomableImage v-if="line.image" :src="line.image" :full="line.image_full" :alt="line.code" class="h-10 w-10 shrink-0 bg-gray-50" />
										<div v-else class="h-10 w-10 shrink-0 rounded border border-gray-100 bg-gray-50" />
										<div class="min-w-0">
											<div class="whitespace-nowrap font-medium text-gray-900">{{ line.code }}</div>
											<div class="text-xs text-gray-500">{{ line.name }}</div>
										</div>
									</div>
								</td>
								<td class="whitespace-nowrap px-4 py-3 text-gray-700">{{ line.organisation }}</td>
								<td class="px-4 py-3">
									<span class="inline-block whitespace-nowrap rounded px-1.5 py-0.5 text-xs font-medium" :class="bucketClasses[line.bucket]">{{ bucketLabels[line.bucket] }}</span>
								</td>
								<td class="px-4 py-3 text-right">
									<InputNumber
										:modelValue="quantities[line.id]"
										:min="0"
										:maxFractionDigits="3"
										size="small"
										inputClass="w-28 text-right"
										@update:modelValue="(value: number | null) => (quantities[line.id] = value)"
										@input="(event: InputNumberInputEvent) => (quantities[line.id] = typeof event.value === 'number' ? event.value : null)"
									/>
									<div v-if="cartonsOf(line) !== null" class="mt-1 whitespace-nowrap text-xs text-gray-500">{{ ctrans(":cartons cartons of :per", { cartons: locale.number(cartonsOf(line) ?? 0), per: locale.number(line.units_per_carton ?? 0) }) }}</div>
									<div class="mt-0.5 whitespace-nowrap text-xs text-gray-400">{{ ctrans("we suggest :units", { units: locale.number(line.quantity_units) }) }}</div>
								</td>
								<td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-700">{{ money(line.unit_cost) }}</td>
								<td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-gray-800">{{ money(lineValue(line)) }}</td>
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
						<span class="text-sm text-gray-600">{{ ctrans(":count lines · :amount", { count: String(chosenLines.length), amount: money(chosenValue) }) }}</span>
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
				<template #cell(value)="{ item }: { item: OrderNowProposal }">
					<span class="whitespace-nowrap tabular-nums">{{ money(item.value) }}</span>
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

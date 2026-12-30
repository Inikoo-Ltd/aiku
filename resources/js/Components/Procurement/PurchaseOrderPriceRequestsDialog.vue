<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Mijas, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import DataTable from "primevue/datatable"
import Column from "primevue/column"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Image from "@common/Components/Image.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

type PriceRequest = {
	id: number
	code: string
	name: string | null
	image_thumbnail: object | null
	currency: string | null
	unit_cost: number
	new_unit_cost: number
	note: string | null
	asked_by: string | null
	can_accept: boolean
	can_update_supplier_cost: boolean
}

type Answer = "accepted" | "rejected"

const props = defineProps<{
	indexRoute: routeType
	answerRoute: routeType
}>()

const visible = defineModel<boolean>("visible", { default: false })

const locale = useLocaleStore()

const requests = ref<PriceRequest[]>([])
const selected = ref<PriceRequest[]>([])
const updateSupplierCost = ref(true)
const isLoading = ref(false)
const answeringWith = ref<Answer | null>(null)
const error = ref<string | null>(null)

const canUpdateSupplierCost = computed(() => selected.value.some((request) => request.can_update_supplier_cost))
const keepsSomeSupplierCosts = computed(() => canUpdateSupplierCost.value && selected.value.some((request) => !request.can_update_supplier_cost))
const shippedSelected = computed(() => selected.value.filter((request) => !request.can_accept))

const money = (request: PriceRequest, unitCost: number) => locale.currencyFormatUnitCost(request.currency ?? "EUR", unitCost)

function changePercent(request: PriceRequest): number | null {
	return request.unit_cost ? Math.round((request.new_unit_cost / request.unit_cost - 1) * 1000) / 10 : null
}

function changeLabel(request: PriceRequest): string {
	const percent = changePercent(request)

	return percent === null ? "" : `${percent > 0 ? "+" : ""}${locale.number(percent)}%`
}

function changeClass(request: PriceRequest): string {
	const percent = changePercent(request) ?? 0

	return percent > 0 ? "text-red-600" : percent < 0 ? "text-green-600" : "text-gray-500"
}

async function load() {
	requests.value = []
	selected.value = []
	updateSupplierCost.value = true
	error.value = null
	isLoading.value = true
	try {
		const response = await axios.get(route(props.indexRoute.name, props.indexRoute.parameters))
		requests.value = response.data
	} catch {
		error.value = ctrans("The new prices could not be loaded. Close this window and open it again")
	} finally {
		isLoading.value = false
	}
}

watch(visible, (isVisible) => isVisible && load(), { immediate: true })

function answer(answerValue: Answer) {
	router.patch(
		route(props.answerRoute.name, props.answerRoute.parameters),
		{
			answer: answerValue,
			transactions: selected.value.map((request) => ({ id: request.id, unit_cost: request.new_unit_cost })),
			update_supplier_cost: answerValue === "accepted" && canUpdateSupplierCost.value && updateSupplierCost.value,
		},
		{
			preserveScroll: true,
			preserveState: true,
			onStart: () => {
				answeringWith.value = answerValue
				error.value = null
			},
			onFinish: () => (answeringWith.value = null),
			onSuccess: () => (visible.value = false),
			onError: (errors: Record<string, string>) => (error.value = Object.values(errors)[0] ?? ctrans("Something went wrong")),
		}
	)
}
</script>

<template>
	<Dialog v-model:visible="visible" modal :header="ctrans('New prices waiting for your answer')" :style="{ width: '52rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
		<div class="space-y-3 text-sm">
			<div v-if="isLoading" class="space-y-2">
				<div v-for="row in 4" :key="row" class="skeleton h-12 rounded" />
			</div>
			<DataTable v-else v-model:selection="selected" :value="requests" dataKey="id" size="small" scrollable scrollHeight="50vh">
				<template #empty>{{ error ? "" : ctrans("No new prices are waiting for an answer") }}</template>
				<Column selectionMode="multiple" headerStyle="width: 3rem" />
				<Column :header="ctrans('Product')">
					<template #body="{ data: request }">
						<div class="flex items-center gap-2">
							<Image :src="request.image_thumbnail" imageCover class="h-10 w-10 shrink-0 overflow-hidden rounded border border-gray-200" />
							<div class="min-w-0">
								<div class="whitespace-nowrap font-medium">{{ request.code }}</div>
								<div class="text-xs text-gray-500">{{ request.name }}</div>
								<div v-if="request.note" class="text-xs italic text-gray-500">{{ request.note }}</div>
								<div v-if="request.asked_by" class="text-xs text-gray-500">{{ ctrans("Asked by :name", { name: request.asked_by }) }}</div>
								<div v-if="!request.can_accept" class="text-xs text-amber-700">{{ ctrans("Shipped, the price can only be kept") }}</div>
							</div>
						</div>
					</template>
				</Column>
				<Column :header="ctrans('Current price')" headerClass="whitespace-nowrap" bodyClass="whitespace-nowrap tabular-nums">
					<template #body="{ data: request }">{{ money(request, request.unit_cost) }}</template>
				</Column>
				<Column :header="ctrans('Requested price')" headerClass="whitespace-nowrap" bodyClass="whitespace-nowrap font-semibold tabular-nums">
					<template #body="{ data: request }">{{ money(request, request.new_unit_cost) }}</template>
				</Column>
				<Column :header="ctrans('Change')" headerClass="whitespace-nowrap" bodyClass="whitespace-nowrap tabular-nums">
					<template #body="{ data: request }"><span :class="changeClass(request)">{{ changeLabel(request) }}</span></template>
				</Column>
			</DataTable>

			<p class="text-xs text-gray-500">{{ ctrans("Prices are per unit. Selling prices do not change.") }}</p>
			<label v-if="canUpdateSupplierCost" class="flex cursor-pointer select-none items-center gap-2 text-xs text-gray-600">
				<Checkbox v-model="updateSupplierCost" binary size="small" />
				{{ ctrans("Also update supplier price when I accept") }}
			</label>
			<p v-if="keepsSomeSupplierCosts && updateSupplierCost" class="text-xs text-gray-500">
				{{ ctrans("The supplier price stays as it is for products priced in another currency.") }}
			</p>
			<p v-if="shippedSelected.length" class="text-xs text-amber-700">
				{{ ctrans("To accept, untick the shipped products: :codes", { codes: shippedSelected.map((request) => request.code).join(", ") }) }}
			</p>
			<p v-if="error" class="text-xs text-red-600">{{ error }}</p>
		</div>

		<template #footer>
			<div class="flex w-full flex-wrap gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					type="tertiary"
					class="shrink-0"
					:label="ctransChoice('Keep :count old price|Keep :count old prices', selected.length)"
					:loading="answeringWith === 'rejected'"
					:disabled="!selected.length || !!answeringWith"
					@click="answer('rejected')"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					type="primary"
					class="flex-1"
					full
					:label="ctransChoice('Accept :count new price|Accept :count new prices', selected.length)"
					:loading="answeringWith === 'accepted'"
					:disabled="!selected.length || !!shippedSelected.length || !!answeringWith"
					@click="answer('accepted')"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>

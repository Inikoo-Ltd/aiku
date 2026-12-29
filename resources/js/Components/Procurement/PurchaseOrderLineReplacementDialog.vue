<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-07 10:24
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Checkbox from "primevue/checkbox"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Image from "@common/Components/Image.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faPlus, faMinus, faPaperPlane } from "@fal"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

type ReplacementRoute = routeType & {
	checked_quantity: number
	max_quantity: number
	unit_cost: number | null
	currency_code: string | null
	purchase_order: string
}

type ReplaceableItem = {
	id: number
	code: string
	name?: string | null
	image_preview?: object | null
	image_thumbnail?: object | null
	replacementRoute: ReplacementRoute
}

type ReplacementLine = {
	quantity: number | null
	isFree: boolean
}

const props = defineProps<{
	items: ReplaceableItem[]
}>()

const emit = defineEmits<{
	(e: "replaced"): void
}>()

const visible = defineModel<boolean>("visible", { default: false })

const locale = useLocaleStore()

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"

const checkboxAccentClass = "[&.p-checkbox-checked_.p-checkbox-box]:!border-[var(--app-accent)] [&.p-checkbox-checked_.p-checkbox-box]:!bg-[var(--app-accent)] [&.p-checkbox-checked_.p-checkbox-icon]:!text-[var(--app-accent-text)]"

const lines = ref<Record<number, ReplacementLine>>({})
const isSaving = ref(false)
const isSubmitNow = ref(false)
const errors = ref<Record<string, string>>({})

const isMany = computed(() => props.items.length > 1)
const firstItem = computed(() => props.items[0] ?? null)
const replacementReference = computed(() => firstItem.value?.replacementRoute.purchase_order ?? "")

const paymentOptions = computed(() => [
	{ label: ctrans("Paid"), value: false, help: ctrans("We pay the supplier for these units at the current supplier price, like any other line") },
	{ label: ctrans("Free"), value: true, help: ctrans("Free means we do not pay the supplier: the units are made again at their cost, priced 0 on the order and the invoice") },
])

watch(
	visible,
	(isVisible) => {
		if (!isVisible) {
			return
		}
		lines.value = Object.fromEntries(props.items.map((item) => [item.id, { quantity: 0, isFree: false }]))
		errors.value = {}
		isSubmitNow.value = false
	},
	{ immediate: true }
)

const typedQuantity = (item: ReplaceableItem, event: InputNumberInputEvent) => (lines.value[item.id].quantity = typeof event.value === "number" ? event.value : null)

const fillMaxQuantity = (item: ReplaceableItem) => (lines.value[item.id].quantity = item.replacementRoute.max_quantity)

const lineAmount = (item: ReplaceableItem) => {
	const line = lines.value[item.id]
	if (!line || line.isFree || item.replacementRoute.unit_cost === null) {
		return 0
	}

	return (line.quantity ?? 0) * item.replacementRoute.unit_cost
}

const totalsByCurrency = computed(() => {
	const totals: Record<string, number> = {}
	props.items.forEach((item) => {
		const currency = item.replacementRoute.currency_code
		if (!currency) {
			return
		}
		totals[currency] = (totals[currency] ?? 0) + lineAmount(item)
	})

	return Object.entries(totals).map(([currency, amount]) => locale.currencyFormat(currency, amount)).join(" + ")
})

const isLineValid = (item: ReplaceableItem) => {
	const quantity = lines.value[item.id]?.quantity ?? 0

	return quantity > 0 && quantity <= item.replacementRoute.max_quantity
}

const canSubmit = computed(() => !isSaving.value && props.items.length > 0 && props.items.every(isLineValid))

const submitLabel = computed(() => {
	if (isSubmitNow.value) {
		return isMany.value ? ctransChoice("Order and submit :count replacement|Order and submit :count replacements", props.items.length) : ctrans("Order and submit replacement")
	}

	return isMany.value ? ctransChoice("Order :count replacement|Order :count replacements", props.items.length) : ctrans("Order replacement")
})

const lineError = (index: number) => errors.value[`lines.${index}.quantity`] ?? errors.value[`lines.${index}.is_free`] ?? null

const otherErrors = computed(() => Object.entries(errors.value).filter(([key]) => !/^lines\.\d+\./.test(key)).map(([, message]) => message))

function submit() {
	if (!canSubmit.value || !firstItem.value) {
		return
	}

	router.post(
		route("grp.models.purchase-order.transaction.replacement_many", { purchaseOrder: firstItem.value.replacementRoute.parameters.purchaseOrder }),
		{
			lines: props.items.map((item) => ({
				purchase_order_transaction_id: item.id,
				quantity: lines.value[item.id].quantity,
				is_free: lines.value[item.id].isFree,
			})),
			submit: isSubmitNow.value,
		},
		{
			preserveScroll: true,
			onStart: () => {
				isSaving.value = true
				errors.value = {}
			},
			onFinish: () => (isSaving.value = false),
			onSuccess: () => {
				visible.value = false
				emit("replaced")
			},
			onError: (responseErrors: Record<string, string>) => (errors.value = Object.keys(responseErrors ?? {}).length ? responseErrors : { general: ctrans("Something went wrong") }),
		}
	)
}
</script>

<template>
	<Dialog
		v-model:visible="visible"
		modal
		:header="isMany ? ctransChoice('Order a replacement of :count item|Order a replacement of :count items', items.length) : ctrans('Order a replacement of :code', { code: firstItem?.code ?? '' })"
		:style="{ width: isMany ? '36rem' : '28rem', maxWidth: 'calc(100vw - 2rem)' }"
		:draggable="false"
	>
		<div class="space-y-4 text-sm">
			<ProductDialogHeader v-if="!isMany && firstItem" :code="firstItem.code" :name="firstItem.name" :image="firstItem.image_preview ?? firstItem.image_thumbnail" />

			<p class="text-gray-600">
				<template v-if="isSubmitNow">{{ ctrans("The supplier makes the damaged units again. They go on :reference, submitted at once.", { reference: replacementReference }) }}</template>
				<template v-else>{{ ctrans("The supplier makes the damaged units again. They go on :reference, a draft you review before submitting.", { reference: replacementReference }) }}</template>
			</p>

			<div :class="isMany ? 'max-h-[50vh] space-y-3 overflow-y-auto pr-1' : 'space-y-4'">
				<div v-for="(item, index) in items" :key="item.id" :class="isMany ? 'space-y-3 rounded-md border border-gray-200 p-3' : 'space-y-4'">
					<div v-if="isMany" class="flex min-w-0 items-center gap-2">
						<Image v-if="item.image_thumbnail" :src="item.image_thumbnail" :alt="item.code" class="h-8 w-8 shrink-0 overflow-hidden rounded" imageCover />
						<span class="whitespace-nowrap font-medium">{{ item.code }}</span>
						<span v-if="item.name" class="truncate text-xs text-gray-500">{{ item.name }}</span>
					</div>

					<template v-if="lines[item.id]">
						<div class="space-y-1">
							<span class="block text-xs font-medium text-gray-700">{{ ctrans("Damaged units") }} <span class="text-red-500">*</span></span>
							<div class="flex items-center gap-2">
								<InputNumber
									v-model="lines[item.id].quantity"
									:min="0"
									:max="item.replacementRoute.max_quantity"
									:maxFractionDigits="3"
									:step="1"
									showButtons
									buttonLayout="horizontal"
									inputClass="text-center"
									:class="fieldFocusClass"
									:ariaLabel="ctrans('Damaged units')"
									fluid
									@input="(event: InputNumberInputEvent) => typedQuantity(item, event)"
								>
									<template #incrementbuttonicon>
										<FontAwesomeIcon :icon="faPlus" fixed-width aria-hidden="true" />
									</template>
									<template #decrementbuttonicon>
										<FontAwesomeIcon :icon="faMinus" fixed-width aria-hidden="true" />
									</template>
								</InputNumber>
								<Button
									type="tertiary"
									size="xs"
									class="shrink-0"
									:label="ctrans('Max')"
									:tooltip="ctrans('Replace all :max units that can still be replaced', { max: locale.number(item.replacementRoute.max_quantity) })"
									:disabled="lines[item.id].quantity === item.replacementRoute.max_quantity"
									@click="fillMaxQuantity(item)"
								/>
							</div>
							<span class="block text-xs text-gray-500">
								{{ ctrans(":checked units checked on delivery, up to :max can still be replaced", { checked: locale.number(item.replacementRoute.checked_quantity), max: locale.number(item.replacementRoute.max_quantity) }) }}
							</span>
						</div>

						<div class="space-y-1">
							<span class="block text-xs font-medium text-gray-700">{{ ctrans("Payment") }} <span class="text-red-500">*</span></span>
							<SegmentedToggle v-model="lines[item.id].isFree" :options="paymentOptions" :ariaLabel="ctrans('Payment')" />
							<span class="block text-xs text-gray-500">
								<template v-if="lines[item.id].isFree">{{ ctrans("The supplier sends them free: price 0, no deposit, agent fee or commission.") }}</template>
								<template v-else-if="item.replacementRoute.unit_cost !== null && item.replacementRoute.currency_code">
									{{ ctrans("Current supplier price :price, total :total", { price: locale.currencyFormatUnitCost(item.replacementRoute.currency_code, item.replacementRoute.unit_cost), total: locale.currencyFormat(item.replacementRoute.currency_code, lineAmount(item)) }) }}
								</template>
							</span>
						</div>

						<p v-if="lineError(index)" class="text-xs text-red-500">{{ lineError(index) }}</p>
					</template>
				</div>
			</div>

			<p v-if="isMany && totalsByCurrency" class="text-right text-xs font-medium text-gray-700">
				{{ ctrans("Total :total", { total: totalsByCurrency }) }}
			</p>

			<div class="space-y-1 rounded-md border border-gray-200 bg-gray-50 p-3">
				<label class="flex w-fit cursor-pointer items-center gap-2 text-xs font-medium text-gray-700">
					<Checkbox v-model="isSubmitNow" binary size="small" :class="checkboxAccentClass" />
					{{ ctrans("Submit :reference now", { reference: replacementReference }) }}
				</label>
				<span class="block text-xs text-gray-500">
					<template v-if="isSubmitNow">{{ ctrans("Everything on :reference is submitted, also replacements added to it before. If it cannot be submitted, nothing is replaced.", { reference: replacementReference }) }}</template>
					<template v-else>{{ ctrans("Leave it unticked to collect more replacements on the same draft and submit it later from :reference.", { reference: replacementReference }) }}</template>
				</span>
			</div>

			<p v-for="(message, index) in otherErrors" :key="index" class="text-xs text-red-500">{{ message }}</p>
		</div>

		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full :label="submitLabel" :loading="isSaving" :disabled="!canSubmit" @click="submit">
					<template #icon>
						<FontAwesomeIcon :icon="isSubmitNow ? faPaperPlane : faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>

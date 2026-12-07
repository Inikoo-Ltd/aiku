<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-07 10:24
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "primevue/dialog"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faGift, faMoneyBill } from "@fal"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

const props = defineProps<{
	code: string
	name?: string | null
	image?: object | null
	replacement: routeType & {
		checked_quantity: number
		max_quantity: number
		unit_cost: number | null
		currency_code: string | null
		purchase_order: string
	}
}>()

const visible = defineModel<boolean>("visible", { default: false })

const locale = useLocaleStore()

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)] focus:!border-[var(--app-accent)]"

const quantity = ref<number | null>(null)
const isFree = ref(false)
const isSaving = ref(false)
const error = ref<string | null>(null)

const paymentOptions = computed(() => [
	{ label: ctrans("Paid"), value: false, icon: faMoneyBill },
	{ label: ctrans("Free"), value: true, icon: faGift },
])

watch(
	visible,
	(isVisible) => {
		if (!isVisible) {
			return
		}
		quantity.value = null
		isFree.value = false
		error.value = null
	},
	{ immediate: true }
)

const typedQuantity = (event: InputNumberInputEvent) => (quantity.value = typeof event.value === "number" ? event.value : null)

const amount = computed(() => {
	if (isFree.value || props.replacement.unit_cost === null) {
		return 0
	}

	return (quantity.value ?? 0) * props.replacement.unit_cost
})

const canSubmit = computed(
	() => !isSaving.value
		&& (quantity.value ?? 0) > 0
		&& (quantity.value ?? 0) <= props.replacement.max_quantity
)

function submit() {
	if (!canSubmit.value) {
		return
	}

	router.post(
		route(props.replacement.name, props.replacement.parameters),
		{ quantity: quantity.value, is_free: isFree.value },
		{
			preserveScroll: true,
			onStart: () => {
				isSaving.value = true
				error.value = null
			},
			onFinish: () => (isSaving.value = false),
			onSuccess: () => (visible.value = false),
			onError: (errors: Record<string, string>) => (error.value = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")),
		}
	)
}
</script>

<template>
	<Dialog v-model:visible="visible" modal :header="ctrans('Order a replacement of :code', { code })" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
		<div class="space-y-4 text-sm">
			<ProductDialogHeader :code="code" :name="name" :image="image" />

			<p class="text-gray-600">
				{{ ctrans("The supplier makes the damaged units again. They go on :reference, a draft you review before submitting.", { reference: replacement.purchase_order }) }}
			</p>

			<label class="block space-y-1">
				<span class="text-xs font-medium text-gray-700">{{ ctrans("Damaged units") }} <span class="text-red-500">*</span></span>
				<InputNumber
					v-model="quantity"
					:min="0"
					:max="replacement.max_quantity"
					:maxFractionDigits="3"
					:class="fieldFocusClass"
					fluid
					@input="typedQuantity"
				/>
				<span class="block text-xs text-gray-500">
					{{ ctrans(":checked units checked on delivery, up to :max can still be replaced", { checked: locale.number(replacement.checked_quantity), max: locale.number(replacement.max_quantity) }) }}
				</span>
			</label>

			<div class="space-y-1">
				<span class="block text-xs font-medium text-gray-700">{{ ctrans("Payment") }} <span class="text-red-500">*</span></span>
				<SegmentedToggle v-model="isFree" :options="paymentOptions" :ariaLabel="ctrans('Payment')" />
				<span class="block text-xs text-gray-500">
					<template v-if="isFree">{{ ctrans("The supplier sends them free: price 0, no deposit, agent fee or commission.") }}</template>
					<template v-else-if="replacement.unit_cost !== null && replacement.currency_code">
						{{ ctrans("Current supplier price :price, total :total", { price: locale.currencyFormatUnitCost(replacement.currency_code, replacement.unit_cost), total: locale.currencyFormat(replacement.currency_code, amount) }) }}
					</template>
				</span>
			</div>

			<p v-if="error" class="text-xs text-red-500">{{ error }}</p>
		</div>

		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full :label="ctrans('Order replacement')" :loading="isSaving" :disabled="!canSubmit" @click="submit">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>

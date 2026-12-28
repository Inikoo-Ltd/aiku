<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 23 Oct 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script lang="ts">
import { ref as sharedRef } from "vue"

const lastNote = sharedRef<string | null>(null)
</script>

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router, useForm } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Textarea from "primevue/textarea"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faBoxes, faExclamationTriangle } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PingIcon from "@/Components/Utils/PingIcon.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { getOrderingLevels, unitsPerOrderingLevel, type OrderingLevel } from "@/Composables/useOrderingLevel"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { routeType } from "@/types/route"

type QuantityQuery = {
	state: "pending" | "accepted" | "rejected"
	label: string
	quantity: number | string
	previous_quantity: number | string | null
	note: string | null
	asked_by: string | null
	asked_at: string | null
	applied_at_once?: boolean
}

const props = defineProps<{
	item: {
		code: string
		name?: string | null
		image_thumbnail?: object | null
		image_preview?: object | null
		quantity_ordered: number | string
		quantity_query: QuantityQuery | null
		askQuantityRoute: routeType | null
		cancelQuantityRequestRoute?: routeType | null
		answerQuantityRoute: routeType | null
		quantity_changed_by_buyer?: boolean
		quantity_change_applies_at_once?: boolean
		units_per_carton?: number | string | null
		units_per_pack?: number | string | null
	}
	level: OrderingLevel
}>()

const locale = useLocaleStore()

const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"

const levels = getOrderingLevels()
const levelOptions = levels.map((level) => ({ label: level.quantity, value: level.key, icon: level.icon }))
const quantityLabelOf = (level: OrderingLevel) => levels.find((option) => option.key === level)?.quantity ?? ""

const atLevel = (units: number | string | null, level: OrderingLevel = props.level) =>
	Math.round((Number(units ?? 0) / unitsPerOrderingLevel(props.item, level)) * 1000) / 1000
const quantity = (units: number | string | null, level: OrderingLevel = props.level) => `${locale.number(atLevel(units, level))} ${quantityLabelOf(level)}`

const query = computed(() => props.item.quantity_query)
const isPending = computed(() => query.value?.state === "pending")
const isChangedByBuyer = computed(() => !!props.item.quantity_changed_by_buyer)
const appliesAtOnce = computed(() => isChangedByBuyer.value || !!props.item.quantity_change_applies_at_once)
const isDirectChange = computed(() => isChangedByBuyer.value || !!query.value?.applied_at_once)
const directChangeLabel = computed(() => (isChangedByBuyer.value ? ctrans("Changed after agreed") : ctrans("Quantity changed")))

const stateStyles: Record<QuantityQuery["state"], { icon: typeof faBoxes; iconClass: string; boxClass: string }> = {
	pending: { icon: faBoxes, iconClass: "text-amber-600", boxClass: "border-amber-300 bg-amber-50 text-amber-800" },
	accepted: { icon: faCheck, iconClass: "text-green-600", boxClass: "border-green-200 bg-green-50 text-green-800" },
	rejected: { icon: faTimes, iconClass: "text-red-500", boxClass: "border-red-200 bg-red-50 text-red-800" },
}

const stateStyle = computed(() => (query.value ? stateStyles[query.value.state] : null))

const quickNotes = [
	ctrans("Supplier can not make it"),
	ctrans("Supplier short of stock"),
	ctrans("Supplier confirmed this quantity"),
	ctrans("To fill the container"),
]

const isDialogOpen = ref(false)
const dialogLevel = ref<OrderingLevel>("cartons")
const answeringWith = ref<"accepted" | "rejected" | null>(null)
const isCancellingRequest = ref(false)

const form = useForm<{ quantity: number | null; note: string | null }>({
	quantity: null,
	note: null,
})

const formError = computed(() => Object.values(form.errors)[0] as string | undefined)

const startUnits = () => Number(isPending.value ? query.value?.quantity : props.item.quantity_ordered)

function openDialog() {
	form.reset()
	form.clearErrors()
	dialogLevel.value = levels.some((level) => level.key === props.level) ? props.level : "cartons"
	form.quantity = atLevel(startUnits(), dialogLevel.value)
	form.note = isPending.value ? query.value?.note ?? null : lastNote.value
	isDialogOpen.value = true
}

const unitsAt = (quantityAtLevel: number | null, level: OrderingLevel) =>
	Number(((quantityAtLevel ?? 0) * unitsPerOrderingLevel(props.item, level)).toFixed(3))

watch(dialogLevel, (newLevel, oldLevel) => {
	if (!isDialogOpen.value || form.quantity === null) {
		return
	}

	const units = form.quantity === atLevel(startUnits(), oldLevel) ? startUnits() : unitsAt(form.quantity, oldLevel)
	form.quantity = atLevel(units, newLevel)
})

function unitsToAsk() {
	if (form.quantity === atLevel(startUnits(), dialogLevel.value)) {
		return startUnits()
	}

	return unitsAt(form.quantity, dialogLevel.value)
}

const askedUnits = computed(() => (form.quantity === null ? null : unitsToAsk()))

const preview = computed(() =>
	levels.map((level) => {
		const asked = askedUnits.value === null ? null : atLevel(askedUnits.value, level.key)

		return {
			key: level.key,
			label: level.quantity,
			ordered: atLevel(props.item.quantity_ordered, level.key),
			asked,
			isPartCarton: level.key === "cartons" && asked !== null && !Number.isInteger(asked),
		}
	})
)

const changeInUnits = computed(() => (askedUnits.value === null ? null : Math.round((askedUnits.value - Number(props.item.quantity_ordered)) * 1000) / 1000))

const canSave = computed(() => changeInUnits.value !== null && (changeInUnits.value !== 0 || isPending.value))

function ask() {
	const askRoute = props.item.askQuantityRoute
	if (!askRoute) {
		return
	}

	if (!canSave.value) {
		return
	}

	lastNote.value = form.note || null
	form
		.transform(() => ({ quantity_ordered: unitsToAsk(), note: form.note || null }))
		.post(route(askRoute.name, askRoute.parameters), {
			preserveScroll: true,
			onSuccess: () => (isDialogOpen.value = false),
		})
}

function cancelRequest() {
	const cancelRoute = props.item.cancelQuantityRequestRoute
	if (!cancelRoute) {
		return
	}

	form.clearErrors()
	router.delete(route(cancelRoute.name, cancelRoute.parameters), {
		preserveScroll: true,
		onStart: () => (isCancellingRequest.value = true),
		onError: (errors) => form.setError(errors as Record<string, string>),
		onFinish: () => (isCancellingRequest.value = false),
	})
}

function answer(answerValue: "accepted" | "rejected") {
	const answerRoute = props.item.answerQuantityRoute
	if (!answerRoute) {
		return
	}

	answeringWith.value = answerValue
	form
		.transform(() => ({ answer: answerValue, quantity_ordered: query.value?.quantity }))
		.patch(route(answerRoute.name, answerRoute.parameters), {
			preserveScroll: true,
			onFinish: () => (answeringWith.value = null),
		})
}
</script>

<template>
	<div>
		<div v-if="query || item.askQuantityRoute || item.cancelQuantityRequestRoute" class="space-y-1 pt-1 text-left text-xs">
			<div v-if="query && stateStyle" class="relative space-y-0.5 rounded border px-2 py-1" :class="stateStyle.boxClass">
				<PingIcon
					v-if="isPending && item.answerQuantityRoute"
					v-tooltip="ctrans('Waiting for your answer')"
					class="!absolute -right-1 -top-1 text-[7px] text-amber-500"
					aria-hidden="true"
				/>
				<div class="flex items-center gap-1.5 font-medium">
					<FontAwesomeIcon :icon="stateStyle.icon" :class="stateStyle.iconClass" fixed-width aria-hidden="true" />
					{{ isDirectChange ? directChangeLabel : query.label }}
				</div>
				<div class="tabular-nums">
					{{ isDirectChange
						? ctrans("Now :new, was :old", { new: quantity(query.quantity), old: quantity(query.previous_quantity) })
						: ctrans("The agent asks for :new, was :old", { new: quantity(query.quantity), old: quantity(query.previous_quantity) }) }}
				</div>
				<div v-if="query.note" class="italic opacity-60">{{ query.note }}</div>
				<div v-if="query.asked_by || query.asked_at" class="text-gray-500">
					<span v-if="query.asked_by">{{ isDirectChange ? ctrans("Changed by :name", { name: query.asked_by }) : ctrans("Asked by :name", { name: query.asked_by }) }}</span>
					{{ " " }}
					<span v-if="query.asked_at" v-tooltip="useFormatTime(query.asked_at, { formatTime: 'hm' })">{{
						query.asked_by
							? ctrans("on :date", { date: useFormatTime(query.asked_at, { formatTime: "aiku" }) })
							: isDirectChange
								? ctrans("Changed on :date", { date: useFormatTime(query.asked_at, { formatTime: "aiku" }) })
								: ctrans("Asked on :date", { date: useFormatTime(query.asked_at, { formatTime: "aiku" }) })
					}}</span>
				</div>
			</div>

			<div v-if="item.answerQuantityRoute" class="flex flex-wrap items-center gap-1.5">
				<Button
					type="tertiary"
					size="xs"
					:label="ctrans('Accept')"
					:loading="answeringWith === 'accepted'"
					:disabled="!!answeringWith && answeringWith !== 'accepted'"
					@click="answer('accepted')"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					type="tertiary"
					size="xs"
					:label="ctrans('Keep old quantity')"
					:loading="answeringWith === 'rejected'"
					:disabled="!!answeringWith && answeringWith !== 'rejected'"
					@click="answer('rejected')"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
			<p v-if="formError && !isDialogOpen" class="text-xs text-red-600">{{ formError }}</p>

			<div v-if="item.askQuantityRoute || item.cancelQuantityRequestRoute" class="flex flex-wrap items-center gap-1.5">
				<Button
					v-if="item.askQuantityRoute"
					type="tertiary"
					size="xs"
					:label="appliesAtOnce ? ctrans('Change quantity') : isPending ? ctrans('Change the asked quantity') : ctrans('Ask for another quantity')"
					:tooltip="isChangedByBuyer
						? ctrans('Set the quantity the supplier confirmed, possible until the line is shipped')
						: appliesAtOnce
						? ctrans('You also edit purchasing for the buying organisation, so the new quantity applies at once, possible until the line is shipped')
						: ctrans('Ask the organisation to accept or reject a new quantity for this line, possible until it is shipped')"
					@click="openDialog"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faBoxes" class="text-amber-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					v-if="item.cancelQuantityRequestRoute"
					type="tertiary"
					size="xs"
					:label="ctrans('Cancel request')"
					:tooltip="ctrans('Take back the new quantity you asked for, the line keeps its current quantity')"
					:loading="isCancellingRequest"
					@click="cancelRequest"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</div>

		<Dialog
			:visible="isDialogOpen"
			modal
			:header="ctrans('New quantity for :code', { code: item.code })"
			:style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
			:draggable="false"
			@update:visible="(visible) => !visible && (isDialogOpen = false)"
		>
			<div class="space-y-3 text-sm">
				<ProductDialogHeader :code="item.code" :name="item.name" :image="item.image_preview ?? item.image_thumbnail" />
				<SegmentedToggle v-model="dialogLevel" :options="levelOptions" :ariaLabel="ctrans('Ask in cartons, SKOs or units')" />
				<p class="text-gray-600">{{ ctrans("Ordered now: :quantity", { quantity: quantity(item.quantity_ordered, dialogLevel) }) }}</p>
				<label class="block space-y-1">
					<span class="text-xs text-gray-500">{{ ctrans("Quantity to order") }} ({{ quantityLabelOf(dialogLevel) }}) <span class="text-red-500">*</span></span>
					<InputNumber v-model="form.quantity" @input="(event: InputNumberInputEvent) => (form.quantity = typeof event.value === 'number' ? event.value : null)" :min="0" :maxFractionDigits="3" :class="fieldFocusClass" fluid @keydown.enter="ask" />
				</label>
				<div class="rounded border border-gray-200 text-xs">
					<table class="w-full tabular-nums">
						<thead class="whitespace-nowrap bg-gray-50 text-gray-500">
							<tr>
								<th class="px-2 py-1 text-left font-medium">{{ ctrans("Preview") }}</th>
								<th class="px-2 py-1 text-right font-medium">{{ ctrans("Ordered now") }}</th>
								<th class="px-2 py-1 text-right font-medium">{{ appliesAtOnce ? ctrans("New") : ctrans("Asked") }}</th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<tr v-for="row in preview" :key="row.key" :class="row.key === dialogLevel ? 'bg-[var(--app-accent-soft)]' : ''">
								<td class="px-2 py-1 text-gray-600">{{ row.label }}</td>
								<td class="px-2 py-1 text-right text-gray-500">{{ locale.number(row.ordered) }}</td>
								<td class="px-2 py-1 text-right font-medium" :class="row.isPartCarton ? 'text-amber-700' : 'text-gray-900'">
									<FontAwesomeIcon
										v-if="row.isPartCarton"
										:icon="faExclamationTriangle"
										v-tooltip="ctrans('Not a whole number of cartons')"
										class="mr-1"
										fixed-width
										aria-hidden="true"
									/>
									{{ row.asked === null ? "-" : locale.number(row.asked) }}
								</td>
							</tr>
						</tbody>
					</table>
					<p class="border-t border-gray-100 px-2 py-1" :class="askedUnits === 0 ? 'text-amber-700' : 'text-gray-500'">
						{{ askedUnits === 0
							? ctrans("Zero cancels this line")
							: !changeInUnits
							? ctrans("No change yet")
							: changeInUnits > 0
								? ctrans(":count more units than ordered now", { count: locale.number(changeInUnits) })
								: ctrans(":count fewer units than ordered now", { count: locale.number(-changeInUnits) }) }}
					</p>
				</div>
				<div class="space-y-1">
					<span class="text-xs text-gray-500">{{ appliesAtOnce ? ctrans("Note (optional)") : ctrans("Note for the organisation (optional)") }}</span>
					<div class="flex flex-wrap gap-1">
						<button
							v-for="quickNote in quickNotes"
							:key="quickNote"
							type="button"
							class="inline-flex h-6 items-center whitespace-nowrap rounded-full border px-2.5 text-xs leading-none"
							:class="form.note === quickNote ? 'border-[var(--app-accent-muted)] bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]' : 'border-gray-300 text-gray-700 hover:bg-gray-100'"
							@click="form.note = quickNote"
						>
							{{ quickNote }}
						</button>
					</div>
					<Textarea v-model="form.note" rows="2" autoResize fluid :class="fieldFocusClass" :aria-label="ctrans('Note')" />
				</div>
				<p v-if="formError" class="text-xs text-red-600">{{ formError }}</p>
			</div>
			<template #footer>
				<div class="flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isDialogOpen = false">
						<template #icon>
							<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
					<Button
						type="primary"
						full
						:label="appliesAtOnce ? ctrans('Change quantity') : ctrans('Ask the organisation')"
						:loading="form.processing"
						:disabled="!canSave"
						@click="ask"
					>
						<template #icon>
							<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</template>
		</Dialog>
	</div>
</template>

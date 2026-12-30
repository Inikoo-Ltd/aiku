<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 20 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->
<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import Select from "@/Components/Pure/Select.vue"
import ToggleSwitch from "primevue/toggleswitch"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import TableHistories from "@/Components/Tables/Grp/Helpers/TableHistories.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faTimes, faPencil, faTruckContainer, faFileInvoiceDollar } from "@fal"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

library.add(faTruckContainer)

type Direction = {
	id: number
	is_origin: boolean
	origin_name: string
	dispatcher_name: string
	is_on: boolean
	goods_price_basis: string
	dispatch_fee_per_parcel: number
	currency_code: string
	shipping_pass_through: string
	settlement_period: string
	allow_customs_crossing: boolean
	tax_treatment: string
	invoice_automatically: boolean
	statement_route: { name: string; parameters: (string | number)[] }
	switch_request: string | null
	request_route: { name: string; parameters: (string | number)[] }
	update_route: { name: string; parameters: (string | number)[] }
}

const props = defineProps<{
	title: string
	pageHead: object
	data: object
	history: object
	options: Record<string, string[]>
}>()

const locale = useLocaleStore()
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"

const optionLabels = computed<Record<string, string>>(() => ({
	dispatcher_cost: ctrans("Dispatching company's cost"),
	at_cost: ctrans("At cost"),
	weekly: ctrans("Weekly"),
	monthly: ctrans("Monthly"),
	quarterly: ctrans("Quarterly"),
	origin_shop_rules: ctrans("Shop's own rules, unchanged"),
}))
const labelOf = (value: string) => optionLabels.value[value] ?? value
const selectOptions = (key: string) => (props.options[key] ?? []).map((value) => ({ value, label: labelOf(value) }))

const savingId = ref<number | null>(null)
const rowErrors = ref<Record<number, string>>({})

const firstError = (errors: Record<string, string>) => Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")

function requestSwitch(direction: Direction) {
	router.post(
		route(direction.request_route.name, direction.request_route.parameters),
		{},
		{
			preserveScroll: true,
			onStart: () => {
				savingId.value = direction.id
				delete rowErrors.value[direction.id]
			},
			onFinish: () => (savingId.value = null),
			onError: (errors: Record<string, string>) => (rowErrors.value[direction.id] = firstError(errors)),
		}
	)
}

const editing = ref<Direction | null>(null)
const isDialogVisible = computed({
	get: () => editing.value !== null,
	set: (visible: boolean) => {
		if (!visible) {
			editing.value = null
		}
	},
})
const form = ref({
	goods_price_basis: "",
	dispatch_fee_per_parcel: 0 as number | null,
	shipping_pass_through: "",
	settlement_period: "",
	invoice_automatically: false,
})
const isSaving = ref(false)
const dialogError = ref<string | null>(null)

function edit(direction: Direction) {
	dialogError.value = null
	form.value = {
		goods_price_basis: direction.goods_price_basis,
		dispatch_fee_per_parcel: direction.dispatch_fee_per_parcel,
		shipping_pass_through: direction.shipping_pass_through,
		settlement_period: direction.settlement_period,
		invoice_automatically: direction.invoice_automatically,
	}
	editing.value = direction
}

function save() {
	if (!editing.value) {
		return
	}

	router.patch(
		route(editing.value.update_route.name, editing.value.update_route.parameters),
		{
			...form.value,
			dispatch_fee_per_parcel: form.value.dispatch_fee_per_parcel ?? 0,
			...(editing.value.is_origin ? { invoice_automatically: undefined } : {}),
		},
		{
			preserveScroll: true,
			onStart: () => {
				isSaving.value = true
				dialogError.value = null
			},
			onFinish: () => (isSaving.value = false),
			onSuccess: () => (editing.value = null),
			onError: (errors: Record<string, string>) => (dialogError.value = firstError(errors)),
		}
	)
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />

	<div class="mx-4 mt-4 space-y-1 text-sm text-gray-600">
		<p>{{ ctrans("When this is on, another company's warehouse can ship our dropshipping orders, or ours can ship theirs.") }}</p>
		<p>{{ ctrans("Want it on? Press the button. We get a ticket and do it for you.") }}</p>
	</div>

	<Table :resource="data" class="mt-4">
		<template #cell(origin_name)="{ item: direction }">
			<span :class="direction.is_origin ? 'font-medium' : ''">{{ direction.origin_name }}</span>
			<span v-if="direction.is_origin" class="ml-1 text-xs text-gray-500">({{ ctrans("this company") }})</span>
		</template>

		<template #cell(dispatcher_name)="{ item: direction }">
			<span :class="direction.is_origin ? '' : 'font-medium'">{{ direction.dispatcher_name }}</span>
			<span v-if="!direction.is_origin" class="ml-1 text-xs text-gray-500">({{ ctrans("this company") }})</span>
		</template>

		<template #cell(is_on)="{ item: direction }">
			<span class="whitespace-nowrap rounded px-2 py-0.5 text-xs font-medium" :class="direction.is_on ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600'">
				{{ direction.is_on ? ctrans("Switched on") : ctrans("Switched off") }}
			</span>
			<div class="mt-1 whitespace-nowrap text-xs">
				<span v-if="direction.switch_request" class="text-gray-600">{{ ctrans("Asked: :ticket", { ticket: direction.switch_request }) }}</span>
				<Button
					v-else
					type="tertiary"
					size="xs"
					:label="direction.is_on ? ctrans('Ask to turn it off') : ctrans('Ask to turn it on')"
					:loading="savingId === direction.id"
					:disabled="savingId !== null"
					@click="requestSwitch(direction)"
				/>
			</div>
			<div v-if="rowErrors[direction.id]" role="alert" class="mt-1 text-xs text-red-500">{{ rowErrors[direction.id] }}</div>
		</template>

		<template #cell(goods_price_basis)="{ item: direction }">{{ labelOf(direction.goods_price_basis) }}</template>

		<template #cell(dispatch_fee_per_parcel)="{ item: direction }">
			<span class="whitespace-nowrap tabular-nums">{{ locale.currencyFormat(direction.currency_code, direction.dispatch_fee_per_parcel) }}</span>
		</template>

		<template #cell(shipping_pass_through)="{ item: direction }">{{ labelOf(direction.shipping_pass_through) }}</template>

		<template #cell(settlement_period)="{ item: direction }">{{ labelOf(direction.settlement_period) }}</template>

		<template #cell(allow_customs_crossing)="{ item: direction }">
			<span class="whitespace-nowrap">{{ direction.allow_customs_crossing ? ctrans("May cross") : ctrans("Never crosses") }}</span>
		</template>

		<template #cell(actions)="{ item: direction }">
			<div class="flex gap-2">
				<Link :href="route(direction.statement_route.name, direction.statement_route.parameters)">
					<Button type="tertiary" size="xs" :label="ctrans('Statement')">
						<template #icon>
							<FontAwesomeIcon :icon="faFileInvoiceDollar" fixed-width aria-hidden="true" class="text-gray-500" />
						</template>
					</Button>
				</Link>
				<Button type="tertiary" size="xs" :label="ctrans('Terms')" @click="edit(direction)">
					<template #icon>
						<FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" class="text-gray-500" />
					</template>
				</Button>
			</div>
		</template>
	</Table>

	<h2 class="mx-4 mt-8 text-sm font-semibold text-gray-600">{{ ctrans("History of changes") }}</h2>
	<TableHistories :data="history" tab="history" />

	<Dialog
		v-model:visible="isDialogVisible"
		modal
		:header="editing ? ctrans(':origin orders dispatched by :dispatcher', { origin: editing.origin_name, dispatcher: editing.dispatcher_name }) : ''"
		:style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }"
		:draggable="false"
	>
		<div v-if="editing" class="space-y-4 text-sm">
			<label class="block">
				<span class="mb-1 block text-gray-700">{{ ctrans("Goods charged at") }} <span class="text-red-500">*</span></span>
				<Select v-model="form.goods_price_basis" :options="selectOptions('goods_price_basis')" optionLabel="label" optionValue="value" :class="fieldFocusClass" fluid />
			</label>

			<label class="block">
				<span class="mb-1 block text-gray-700">{{ ctrans("Dispatch fee per parcel") }} <span class="text-red-500">*</span></span>
				<InputNumber v-model="form.dispatch_fee_per_parcel" v-bind="locale.currencyInputOptions(editing.currency_code)" :min="0" :class="fieldFocusClass" fluid />
				<span class="mt-1 block text-xs text-gray-500">{{ ctrans("In the dispatching company's currency, as it issues the invoice.") }}</span>
			</label>

			<label class="block">
				<span class="mb-1 block text-gray-700">{{ ctrans("Shipping charged") }} <span class="text-red-500">*</span></span>
				<Select v-model="form.shipping_pass_through" :options="selectOptions('shipping_pass_through')" optionLabel="label" optionValue="value" :class="fieldFocusClass" fluid />
			</label>

			<label class="block">
				<span class="mb-1 block text-gray-700">{{ ctrans("Invoiced between the companies") }} <span class="text-red-500">*</span></span>
				<Select v-model="form.settlement_period" :options="selectOptions('settlement_period')" optionLabel="label" optionValue="value" :class="fieldFocusClass" fluid />
			</label>

			<label v-if="!editing.is_origin" class="flex items-center justify-between gap-3">
				<span class="text-gray-700">
					{{ ctrans("Invoice automatically each period") }}
					<span class="block text-xs text-gray-500">{{ ctrans("Off: accounts issue each invoice from the statement.") }}</span>
				</span>
				<ToggleSwitch v-model="form.invoice_automatically" />
			</label>

			<div v-if="dialogError" class="text-xs text-red-500">{{ dialogError }}</div>
		</div>

		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="editing = null">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" class="text-red-500" />
					</template>
				</Button>
				<Button type="primary" full :label="ctrans('Save terms')" :loading="isSaving" @click="save">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>

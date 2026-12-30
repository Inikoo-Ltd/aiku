<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 10 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { ref } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTruck, faUpload, faCheck, faTimes, faGavel, faLink } from "@fal"
library.add(faTruck, faUpload, faCheck, faTimes, faGavel, faLink)

const props = defineProps<{
	pageHead: PageHeadingTypes
	title: string
	currency_code: string
	routes: {
		upload: routeType
		update_line: { name: string }
	}
	data: {}
}>()

const locale = useLocaleStore()

const fileInput = ref<HTMLInputElement | null>(null)
const uploading = ref(false)
const uploadError = ref("")

const onFileChosen = (event: Event) => {
	const file = (event.target as HTMLInputElement).files?.[0]
	if (!file) {
		return
	}
	uploadError.value = ""
	router.post(route(props.routes.upload.name, props.routes.upload.parameters), { file }, {
		forceFormData: true,
		preserveScroll: true,
		onStart: () => (uploading.value = true),
		onFinish: () => {
			uploading.value = false
			if (fileInput.value) {
				fileInput.value.value = ""
			}
		},
		onError: (errors) => (uploadError.value = errors.file ?? ctrans("The invoice could not be uploaded.")),
	})
}

const orderReference = ref<Record<number, string>>({})
const rememberReference = ref<Record<number, boolean>>({})
const lineErrors = ref<Record<number, string>>({})
const savingLine = ref<number | null>(null)

const updateLine = (lineId: number, data: Record<string, unknown>) => {
	lineErrors.value[lineId] = ""
	router.patch(route(props.routes.update_line.name, { courierInvoiceLine: lineId }), data, {
		preserveScroll: true,
		onStart: () => (savingLine.value = lineId),
		onFinish: () => (savingLine.value = null),
		onError: (errors) => (lineErrors.value[lineId] = Object.values(errors)[0] as string),
	})
}

const setOrder = (lineId: number) =>
	updateLine(lineId, { order_reference: orderReference.value[lineId] ?? "", remember_reference: rememberReference.value[lineId] ?? false })

const stateClass: Record<string, string> = {
	to_charge: "text-green-700 bg-green-50",
	charged: "text-green-700 bg-green-50",
	review: "text-amber-700 bg-amber-50",
	unmatched: "text-red-600 bg-red-50",
	disputed: "text-amber-700 bg-amber-50",
	not_recharged: "text-gray-500 bg-gray-100",
	skipped: "text-gray-500 bg-gray-100",
}

const needsDecision = (line: { state: string }) => ["review", "unmatched"].includes(line.state)
</script>

<template>
	<Head :title="title" />
	<PageHeading :data="pageHead">
		<template #other>
			<input ref="fileInput" type="file" accept="application/pdf" class="hidden" @change="onFileChosen" />
			<Button type="tertiary" :icon="faUpload" :label="ctrans('Upload courier invoice')" :loading="uploading" @click="fileInput?.click()" />
		</template>
	</PageHeading>
	<p v-if="uploadError" class="px-4 pt-2 text-xs text-red-600">{{ uploadError }}</p>

	<Table :resource="data" class="mt-5">
		<template #cell(state)="{ item: line }">
			<div class="flex flex-col gap-0.5">
				<span class="w-fit whitespace-nowrap rounded px-1.5 py-0.5 text-xs font-medium" :class="stateClass[line.state]">
					{{ line.state_label }}
				</span>
				<span v-if="line.review_reason" class="text-xs text-gray-500">{{ line.review_reason }}</span>
			</div>
		</template>

		<template #cell(consignment)="{ item: line }">
			<div class="whitespace-nowrap">{{ line.consignment }}</div>
			<div v-if="line.kind !== 'consignment'" class="text-xs text-gray-500">{{ line.description }}</div>
		</template>

		<template #cell(your_ref)="{ item: line }">
			<span class="whitespace-nowrap">{{ line.your_ref ?? "—" }}</span>
		</template>

		<template #cell(customer_name)="{ item: line }">
			<Link
				v-if="line.fulfilment_customer_slug"
				:href="route('grp.org.fulfilments.show.crm.customers.show', [route().params['organisation'], route().params['fulfilment'], line.fulfilment_customer_slug])"
				class="font-medium text-gray-700 hover:underline">
				{{ line.customer_name }}
			</Link>
		</template>

		<template #cell(pallet_return_reference)="{ item: line }">
			<Link
				v-if="line.pallet_return_slug"
				:href="route('grp.org.fulfilments.show.crm.customers.show.pallet_returns.show', [route().params['organisation'], route().params['fulfilment'], line.fulfilment_customer_slug, line.pallet_return_slug])"
				class="whitespace-nowrap font-medium text-gray-700 hover:underline">
				{{ line.pallet_return_reference }}
			</Link>
		</template>

		<template #cell(cost)="{ item: line }">
			<div class="text-right tabular-nums text-gray-500">{{ locale.currencyFormat(currency_code, line.cost) }}</div>
		</template>

		<template #cell(fuel)="{ item: line }">
			<div class="text-right tabular-nums text-gray-500">{{ locale.currencyFormat(currency_code, line.fuel) }}</div>
		</template>

		<template #cell(recharge_amount)="{ item: line }">
			<div class="text-right tabular-nums">{{ line.recharge_amount === null ? "—" : locale.currencyFormat(currency_code, line.recharge_amount) }}</div>
		</template>

		<template #cell(actions)="{ item: line }">
			<div v-if="needsDecision(line)" class="flex min-w-[18rem] flex-col gap-1">
				<div class="flex items-center gap-1">
					<InputText
						v-model="orderReference[line.id]"
						size="small"
						:placeholder="line.pallet_return_reference ? ctrans('Another order') : ctrans('Order reference')"
						class="w-36"
						@keydown.enter="setOrder(line.id)" />
					<Button type="tertiary" size="xs" :icon="faLink" :label="ctrans('Set order')" :disabled="!orderReference[line.id]" :loading="savingLine === line.id" @click="setOrder(line.id)" />
				</div>
				<label v-if="orderReference[line.id] && line.your_ref" class="flex items-center gap-1 text-xs text-gray-500">
					<Checkbox v-model="rememberReference[line.id]" binary :inputId="`remember-${line.id}`" />
					{{ ctrans("Remember :word for this customer", { word: line.your_ref.split(" ")[0] }) }}
				</label>
				<div class="flex gap-1">
					<Button v-if="line.state !== 'to_charge' && line.pallet_return_reference" type="tertiary" size="xs" :label="ctrans('Charge')" @click="updateLine(line.id, { state: 'to_charge' })">
						<template #icon><FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width /></template>
					</Button>
					<Button type="tertiary" size="xs" :label="ctrans('Dispute')" @click="updateLine(line.id, { state: 'disputed' })">
						<template #icon><FontAwesomeIcon :icon="faGavel" class="text-amber-600" fixed-width /></template>
					</Button>
					<Button type="tertiary" size="xs" :label="ctrans('Don\'t charge')" @click="updateLine(line.id, { state: 'skipped' })">
						<template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width /></template>
					</Button>
				</div>
				<p v-if="lineErrors[line.id]" class="text-xs text-red-600">{{ lineErrors[line.id] }}</p>
			</div>
			<Button v-else-if="line.state === 'to_charge'" type="tertiary" size="xs" :label="ctrans('Review')" @click="updateLine(line.id, { state: 'review' })" />
			<template v-else-if="line.state === 'charged'">
				<Button type="tertiary" size="xs" :label="ctrans('Remove charge')" @click="updateLine(line.id, { state: 'review' })">
					<template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width /></template>
				</Button>
				<p v-if="lineErrors[line.id]" class="mt-1 text-xs text-red-600">{{ lineErrors[line.id] }}</p>
			</template>
			<Button v-else-if="['disputed', 'skipped'].includes(line.state)" type="tertiary" size="xs" :label="ctrans('Back to review')" @click="updateLine(line.id, { state: 'review' })" />
		</template>
	</Table>
</template>

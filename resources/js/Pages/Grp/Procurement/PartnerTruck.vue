<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import ConfirmDialog from "@/Components/Utils/ConfirmDialog.vue"
import { useConfirm } from "@/Composables/useConfirm"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import TableStockDeliveryItems from "@/Components/Tables/Grp/Org/Procurement/TableStockDeliveryItems.vue"
import CloseDeliveryNoteDialog from "@/Components/Procurement/CloseDeliveryNoteDialog.vue"
import ReceiveWithPalletsDialog from "@/Components/Pallet/ReceiveWithPalletsDialog.vue"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	deliveries: { reference: string, state: string, state_label: string, route: routeType }[]
	pending_items: {}
	pallet_types: { id: number, code: string, name: string }[]
	pallets_required: boolean
}>()

const confirm = useConfirm()
const receiveLoading = ref(false)
const receivePalletsAction = ref<any>(null)
const closeAction = ref<any>(null)

const receiveTruck = (action: any) => {
	if (props.pallet_types?.length) {
		receivePalletsAction.value = action.route
		return
	}
	confirm.require({
		group: "stock-delivery",
		header: action.label,
		message: ctrans("Mark every delivery of this truck as received?"),
		rejectProps: { label: ctrans("Cancel") },
		acceptProps: { label: action.label },
		accept: () => router.patch(route(action.route.name, action.route.parameters), {}, {
			preserveScroll: true,
			onStart: () => { receiveLoading.value = true },
			onFinish: () => { receiveLoading.value = false },
		}),
	})
}

const pageCloseAction = computed(() => (props.pageHead.actions as any[] | undefined)?.find((action: any) => action?.key === "close_stock_delivery_booking_in"))

watch(pageCloseAction, (action, previous) => {
	if (action && !previous) {
		closeAction.value = action
	}
})
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead">
		<template #button-receive-partner-truck="{ action }">
			<Button :style="action.style" :label="action.label" :icon="action.icon" :loading="receiveLoading" @click="() => receiveTruck(action)" />
		</template>
		<template #button-close-stock-delivery-booking-in="{ action }">
			<Button :style="action.style" :label="action.label" :icon="action.icon" @click="() => (closeAction = action)" />
		</template>
	</PageHeading>

	<div class="flex flex-wrap items-center gap-2 border-b border-gray-200 px-4 py-3 text-sm">
		<span class="text-gray-500">{{ ctrans("Deliveries on this truck") }}:</span>
		<Link
			v-for="delivery in deliveries"
			:key="delivery.reference"
			:href="route(delivery.route.name, delivery.route.parameters)"
			class="rounded border border-gray-200 px-2 py-0.5 text-gray-700 hover:bg-gray-50"
		>
			{{ delivery.reference }} <span class="text-xs text-gray-500">{{ delivery.state_label }}</span>
		</Link>
	</div>

	<TableStockDeliveryItems :data="pending_items" tab="pending_items" />

	<ConfirmDialog group="stock-delivery" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" />
	<CloseDeliveryNoteDialog :action="closeAction" @close="closeAction = null" />
	<ReceiveWithPalletsDialog
		v-if="receivePalletsAction"
		:visible="!!receivePalletsAction"
		:header="ctrans('Receive truck')"
		:submitLabel="ctrans('Mark as Received')"
		:action="{ ...receivePalletsAction, method: 'patch' }"
		:palletTypes="pallet_types ?? []"
		:required="pallets_required"
		@close="receivePalletsAction = null"
	/>
</template>

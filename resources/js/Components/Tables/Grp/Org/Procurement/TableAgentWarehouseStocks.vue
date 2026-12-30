<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 14 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Link, router } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faDolly, faBoxCheck, faBoxes, faBoxOpen, faExclamationTriangle, faTruckContainer, faInfoCircle, faLink, faTrashAlt } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import ConfirmDialog from "@/Components/Utils/ConfirmDialog.vue"
import { useConfirm } from "@/Composables/useConfirm"
import Table from "@/Components/Table/Table.vue"
import Icon from "@/Components/Icon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ZoomableImage from "@/Components/Utils/ZoomableImage.vue"
import PingIcon from "@/Components/Utils/PingIcon.vue"
import PurchaseOrderLineAddToContainerDialog from "@/Components/Procurement/PurchaseOrderLineAddToContainerDialog.vue"
import AgentWarehouseStockPackDialog from "@/Components/Procurement/AgentWarehouseStockPackDialog.vue"
import AgentWarehouseStockLinkPurchaseOrderDialog from "@/Components/Procurement/AgentWarehouseStockLinkPurchaseOrderDialog.vue"
import AgentWarehouseStockDeleteImportedDialog from "@/Components/Procurement/AgentWarehouseStockDeleteImportedDialog.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

library.add(faDolly, faBoxCheck, faBoxes, faBoxOpen)

const props = defineProps<{
	data: {}
	tab?: string
	canPack?: boolean
}>()

const locale = useLocaleStore()
const organisation = route().params["organisation"]
const productRoute = (slug: string) => route("grp.org.agent.org_supplier_products.show", [organisation, slug])
const supplierRoute = (slug: string) => route("grp.org.agent.org_suppliers.show", [organisation, slug])
const purchaseOrderRoute = (slug: string) => route("grp.org.agent.purchase_orders.show", [organisation, slug])

const _table = ref<InstanceType<typeof Table> | null>(null)
const selectedRows = ref<Record<string, boolean>>({})
const isPackable = (stock: any) => !!props.canPack && stock.state === "received"
const canAddToContainer = (stock: any) => stock.state !== "received" && !!stock.agent_warehouse?.containers_route
const isSelectable = (stock: any) => isPackable(stock) || canAddToContainer(stock)
const tableRows = computed<any[]>(() => (props.data as any)?.data ?? [])
const hasPackableRows = computed(() => tableRows.value.some(isPackable))
const hasAddableRows = computed(() => tableRows.value.some(canAddToContainer))
const rowsSelectedForPacking = computed(() => tableRows.value.filter((stock) => selectedRows.value[stock.id] && isPackable(stock)))
const rowsSelectedForContainer = computed(() => tableRows.value.filter((stock) => selectedRows.value[stock.id] && canAddToContainer(stock)))
const selectedOrganisationsForContainer = computed(() => new Set(rowsSelectedForContainer.value.map((stock) => stock.organisation_code)))

const containerDialogItems = ref<any[]>([])
const isContainerDialogVisible = ref(false)

function openContainerDialog(stocks: any[]) {
	const lines = new Map<number, any>()
	stocks.forEach((stock) => {
		if (!lines.has(stock.purchase_order_transaction_id)) {
			lines.set(stock.purchase_order_transaction_id, {
				id: stock.purchase_order_transaction_id,
				code: stock.code,
				name: stock.name,
				image_thumbnail: stock.image_thumbnail,
				agent_warehouse: stock.agent_warehouse,
			})
		}
	})
	containerDialogItems.value = [...lines.values()]
	isContainerDialogVisible.value = true
}

function onAddedToContainer() {
	_table.value?.clearSelection()
	selectedRows.value = {}
}

function bulkContainerTooltip() {
	if (selectedOrganisationsForContainer.value.size > 1) {
		return ctrans("A container is for one AW company: select the lines of one company only")
	}

	return rowsSelectedForContainer.value.length
		? ctrans("Put the selected packed lines in a container")
		: ctrans("Tick the packed lines in the table to put them in a container at once")
}
function onSelectRow(rows: Record<string, boolean>) {
	selectedRows.value = { ...rows }
}

const packDialogStocks = ref<any[]>([])
const isPackDialogVisible = ref(false)

function openPackDialog(stocks: any[]) {
	packDialogStocks.value = stocks
	isPackDialogVisible.value = true
}

function onPacked() {
	_table.value?.clearSelection()
	selectedRows.value = {}
}

const isGuessedPurchaseOrder = (stock: any) => stock.purchase_order_warning?.kind === "guessed"
const isWithoutPurchaseOrder = (stock: any) => stock.is_unlinked_import && !stock.purchase_order_reference
const isLinkableToPurchaseOrder = (stock: any) => !!props.canPack && (isGuessedPurchaseOrder(stock) || isWithoutPurchaseOrder(stock))
const linkDialogStock = ref<any | null>(null)
const isLinkDialogVisible = ref(false)

function openLinkDialog(stock: any) {
	linkDialogStock.value = stock
	isLinkDialogVisible.value = true
}

const isDeletableImport = (stock: any) => !!props.canPack && stock.is_unlinked_import && stock.state === "received" && stock.goods_receipts?.length > 0
const deleteDialogStock = ref<any | null>(null)
const isDeleteDialogVisible = ref(false)

function openDeleteDialog(stock: any) {
	isLinkDialogVisible.value = false
	deleteDialogStock.value = stock
	isDeleteDialogVisible.value = true
}

function onDeleted() {
	_table.value?.clearSelection()
	selectedRows.value = {}
}

const confirm = useConfirm()
const isUnpackable = (stock: any) => !!props.canPack && stock.state !== "received"
const unpackingId = ref<number | null>(null)
const unpackErrors = ref<Record<number, string>>({})

function confirmUnpack(stock: any) {
	confirm.require({
		group: "agent-warehouse-stocks",
		header: ctrans("Unpack :code", { code: stock.code }),
		message: ctrans("These :units units go back to received, not packed yet, waiting to be packed again.", { units: locale.number(stock.quantity) }),
		rejectProps: { label: ctrans("Cancel") },
		acceptProps: { label: ctrans("Unpack") },
		accept: () => unpack(stock),
	})
}

function unpack(stock: any) {
	router.patch(
		route("grp.org.agent.warehouse.unpack", [organisation, stock.id]),
		{},
		{
			preserveScroll: true,
			onStart: () => {
				unpackingId.value = stock.id
				delete unpackErrors.value[stock.id]
			},
			onFinish: () => (unpackingId.value = null),
			onError: (errors: Record<string, string>) => (unpackErrors.value[stock.id] = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")),
		}
	)
}
</script>

<template>
	<div>
		<Table
			ref="_table"
			:resource="data"
			:name="tab"
			class="mt-5"
			:isCheckBox="hasPackableRows || hasAddableRows"
			checkboxKey="id"
			:disabledCheckbox="(stock: any) => !isSelectable(stock)"
			@onSelectRow="onSelectRow"
		>
			<template #before-table>
				<div v-if="(canPack && hasPackableRows) || hasAddableRows" class="flex flex-wrap items-center justify-end gap-2 border-b border-gray-200 px-3 py-1.5 sm:px-4">
					<span v-if="hasAddableRows" v-tooltip="bulkContainerTooltip()">
						<Button
							:label="ctransChoice('Add :count line to container|Add :count lines to container', rowsSelectedForContainer.length, { count: locale.number(rowsSelectedForContainer.length) })"
							type="tertiary"
							size="xs"
							:disabled="!rowsSelectedForContainer.length || selectedOrganisationsForContainer.size > 1"
							@click="openContainerDialog(rowsSelectedForContainer)"
						>
							<template #icon>
								<FontAwesomeIcon :icon="faTruckContainer" class="text-gray-500" fixed-width aria-hidden="true" />
							</template>
						</Button>
					</span>
					<span v-if="canPack && hasPackableRows" v-tooltip="rowsSelectedForPacking.length ? ctrans('Mark the selected lines as packed for the next container') : ctrans('Tick the received lines in the table to mark them as packed at once')">
						<Button
							:label="ctransChoice('Mark :count line packed|Mark :count lines packed', rowsSelectedForPacking.length, { count: locale.number(rowsSelectedForPacking.length) })"
							type="tertiary"
							size="xs"
							:disabled="!rowsSelectedForPacking.length"
							@click="openPackDialog(rowsSelectedForPacking)"
						>
							<template #icon>
								<FontAwesomeIcon :icon="faBoxCheck" class="text-green-600" fixed-width aria-hidden="true" />
							</template>
						</Button>
					</span>
				</div>
			</template>
			<template #cell(state)="{ item: stock }"><Icon :data="stock.state_icon" /></template>
			<template #cell(image_thumbnail)="{ item: stock }">
				<ZoomableImage :src="stock.image_thumbnail" :full="stock.image_full" :alt="stock.code" class="h-12 w-12" />
			</template>
			<template #cell(code)="{ item: stock }">
				<Link v-if="stock.org_supplier_product_slug" :href="productRoute(stock.org_supplier_product_slug)" class="primaryLink whitespace-nowrap">{{ stock.code }}</Link>
				<span v-else class="whitespace-nowrap">{{ stock.code }}</span>
			</template>
			<template #cell(supplier_code)="{ item: stock }">
				<Link v-if="stock.org_supplier_slug" :href="supplierRoute(stock.org_supplier_slug)" class="secondaryLink">{{ stock.supplier_code }}</Link>
				<span v-else>{{ stock.supplier_code }}</span>
			</template>
			<template #cell(purchase_order_reference)="{ item: stock }">
				<div class="space-y-1">
					<div v-if="isGuessedPurchaseOrder(stock)" class="max-w-xs space-y-1">
						<p class="text-xs italic text-gray-500">
							{{ ctrans("No purchase order linked: this line was imported from the stock spreadsheet, which names \":order\", not found in aiku.", { order: stock.purchase_order_warning.sheet_order }) }}
						</p>
						<div v-tooltip="stock.purchase_order_warning.tooltip" class="cursor-help rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-800">
							<div class="flex items-center gap-1">
								<FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
								{{ ctrans("Guessed, may be wrong") }}
							</div>
							<Link v-if="stock.purchase_order_slug" :href="purchaseOrderRoute(stock.purchase_order_slug)" class="secondaryLink whitespace-nowrap font-semibold">{{ stock.purchase_order_reference }}</Link>
							<p class="text-amber-700">{{ ctrans("The newest order with this product, picked automatically. Check it is the right one before relying on it.") }}</p>
						</div>
					</div>
					<span v-else-if="stock.purchase_order_reference" class="inline-flex items-center gap-1 whitespace-nowrap">
						<Link v-if="stock.purchase_order_slug" :href="purchaseOrderRoute(stock.purchase_order_slug)" class="secondaryLink whitespace-nowrap">{{ stock.purchase_order_reference }}</Link>
						<span v-if="stock.purchase_order_warning" v-tooltip="stock.purchase_order_warning.tooltip" class="inline-flex cursor-help items-center gap-1 rounded border border-amber-300 bg-amber-50 px-1.5 text-xs text-amber-700">
							<FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
							{{ stock.purchase_order_warning.label }}
						</span>
					</span>
					<div v-if="isLinkableToPurchaseOrder(stock)" class="relative w-full" :class="{ '!mt-2': isGuessedPurchaseOrder(stock) }">
						<Button
							:label="isGuessedPurchaseOrder(stock) ? ctrans('Link to correct PO') : ctrans('Link to PO')"
							:tooltip="ctrans('Click to choose the purchase order these units belong to')"
							type="dashed"
							full
							key="2"
							size="xs"
							class="whitespace-nowrap"
							@click="openLinkDialog(stock)"
						>
							<template #icon>
								<FontAwesomeIcon :icon="faLink" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
							</template>
						</Button>
						<PingIcon v-if="isGuessedPurchaseOrder(stock)" class="!absolute right-0 top-0 text-[7px] text-amber-500" aria-hidden="true" />
					</div>
				</div>
			</template>
			<template #cell(quantity)="{ item: stock }">
				<div class="space-y-1">
					<span class="tabular-nums">{{ locale.number(stock.quantity) }}</span>
					<span
						v-if="stock.quantity_request?.state === 'pending'"
						v-tooltip="ctrans('Units ordered on the purchase order, and the new quantity asked for, waiting for an answer')"
						class="block w-fit cursor-help whitespace-nowrap rounded border border-amber-300 bg-amber-50 px-1.5 text-xs text-amber-700"
					>
						{{ ctrans("Ordered :ordered · new request :requested", { ordered: locale.number(stock.quantity_request.previous), requested: locale.number(stock.quantity_request.requested) }) }}
					</span>
					<span
						v-else-if="stock.quantity_request?.state === 'accepted'"
						v-tooltip="ctrans('The units ordered were changed on request and the change was accepted')"
						class="block w-fit cursor-help whitespace-nowrap rounded bg-gray-100 px-1.5 text-xs text-gray-600"
					>
						{{ ctrans("Ordered :previous → :requested", { previous: locale.number(stock.quantity_request.previous), requested: locale.number(stock.quantity_request.requested) }) }}
					</span>
				</div>
			</template>
			<template #cell(containers)="{ item: stock }">
				<div v-if="stock.agent_warehouse?.containers?.length" class="flex flex-wrap gap-1">
					<span v-for="container in stock.agent_warehouse.containers" :key="container.id" class="inline-flex items-center gap-1 whitespace-nowrap text-xs">
						<Link v-if="container.show_route" :href="route(container.show_route.name, container.show_route.parameters)" class="secondaryLink">
							{{ container.reference }} ({{ locale.number(container.unit_quantity) }})
						</Link>
						<span v-else>{{ container.reference }} ({{ locale.number(container.unit_quantity) }})</span>
						<span
							v-if="container.cbm !== null && container.cbm !== undefined"
							v-tooltip="ctrans('Space already taken in container :container', { container: container.reference })"
							class="rounded bg-gray-100 px-1.5 py-0.5 tabular-nums text-gray-600">
							{{ ctrans(":cbm CBM", { cbm: locale.number(container.cbm) }) }}
						</span>
					</span>
				</div>
			</template>
			<template #cell(actions)="{ item: stock }">
				<Button
					v-if="canAddToContainer(stock)"
					:label="ctrans('Add to container')"
					:tooltip="ctrans(':units units of this purchase order line are ready to go in a container', { units: locale.number(stock.agent_warehouse.quantity_ready_to_ship) })"
					type="tertiary"
					size="xs"
					@click="openContainerDialog([stock])"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faTruckContainer" class="text-gray-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<p v-if="stock.container_blocked_reason" v-tooltip="ctrans('Why this line can not go in a container')" class="flex max-w-xs cursor-help gap-1 text-xs text-gray-500">
					<FontAwesomeIcon :icon="faInfoCircle" class="mt-0.5 shrink-0 text-gray-400" fixed-width aria-hidden="true" />
					<span>{{ stock.container_blocked_reason }}</span>
				</p>
				<Button
					v-if="isPackable(stock)"
					:label="ctrans('Packed')"
					:tooltip="ctrans('Choose how many of these :units units to mark as packed for the next container', { units: locale.number(stock.quantity) })"
					type="tertiary"
					size="xs"
					@click="openPackDialog([stock])"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faBoxCheck" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					v-if="isUnpackable(stock)"
					:label="ctrans('Unpack')"
					:tooltip="ctrans('Click to put these units back to \'received, not packed yet\'')"
					type="tertiary"
					size="xs"
					:loading="unpackingId === stock.id"
					@click="confirmUnpack(stock)"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faBoxOpen" class="text-amber-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					v-if="isDeletableImport(stock)"
					:label="ctrans('Delete')"
					:tooltip="ctrans('This line was imported, and :code also has a goods receipt: compare them, and delete this line if its units are counted twice', { code: stock.code })"
					type="tertiary"
					size="xs"
					@click="openDeleteDialog(stock)"
				>
					<template #icon>
						<FontAwesomeIcon :icon="faTrashAlt" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<p v-if="unpackErrors[stock.id]" class="mt-1 text-xs text-red-500">{{ unpackErrors[stock.id] }}</p>
			</template>
		</Table>

		<AgentWarehouseStockLinkPurchaseOrderDialog
			v-if="linkDialogStock"
			v-model:visible="isLinkDialogVisible"
			:stock="linkDialogStock"
			:organisation="organisation"
			:canDelete="isDeletableImport(linkDialogStock)"
			@delete="openDeleteDialog(linkDialogStock)"
		/>

		<AgentWarehouseStockDeleteImportedDialog
			v-if="deleteDialogStock"
			v-model:visible="isDeleteDialogVisible"
			:stock="deleteDialogStock"
			:organisation="organisation"
			@deleted="onDeleted"
		/>

		<ConfirmDialog group="agent-warehouse-stocks" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }">
			<template #container="{ message, acceptCallback, rejectCallback }">
				<div class="rounded-lg bg-white p-5">
					<div class="flex items-center gap-2 font-semibold text-gray-900">
						<FontAwesomeIcon :icon="faBoxOpen" class="text-amber-500" fixed-width aria-hidden="true" />
						{{ message.header }}
					</div>
					<p class="mt-3 text-sm text-gray-600">{{ message.message }}</p>
					<div class="mt-5 flex justify-end gap-2">
						<Button type="tertiary" :label="message.rejectProps?.label ?? ctrans('Cancel')" @click="rejectCallback">
							<template #icon>
								<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
							</template>
						</Button>
						<Button type="tertiary" :label="message.acceptProps?.label ?? ctrans('Confirm')" @click="acceptCallback">
							<template #icon>
								<FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" />
							</template>
						</Button>
					</div>
				</div>
			</template>
		</ConfirmDialog>

		<PurchaseOrderLineAddToContainerDialog
			v-if="containerDialogItems.length"
			v-model:visible="isContainerDialogVisible"
			:items="containerDialogItems"
			@added="onAddedToContainer"
		/>

		<AgentWarehouseStockPackDialog
			v-if="packDialogStocks.length"
			v-model:visible="isPackDialogVisible"
			:stocks="packDialogStocks"
			:organisation="organisation"
			@packed="onPacked"
		/>
	</div>
</template>

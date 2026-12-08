<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import qs from "qs"
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import PillFilterBar from "@/Components/Utils/PillFilterBar.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ZoomableImage from "@/Components/Utils/ZoomableImage.vue"
import SupplierProductLabelsDialog from "@/Components/SupplyChain/SupplierProductLabelsDialog.vue"
import SupplierPortalProductWebsitesDialog from "@/Components/Procurement/SupplierPortalProductWebsitesDialog.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBarcodeRead, faImage } from "@fal"
import { routeType } from "@/types/route"

library.add(faBarcodeRead, faImage)

interface ProductRow {
	id: number
	code: string
	name: string
	image: object | null
	image_full: { original_url: string; download_url: string } | null
	status: "active" | "on_hold" | "discontinued"
	status_label: string
	status_reason: string | null
	cost: number
	units_per_pack: number
	packs: number
	sold: number
	change: number | null
}

const props = defineProps<{
	data: {
		data?: ProductRow[]
		facets?: { state: { value: string; label: string; count: number }[] }
		active_facets?: { state: string | null }
	}
	tab: string
	currency: string | null
	productWebsitesRoute?: string
	labelsPrint?: {
		plan_route: routeType
		pdf_route: routeType
	}
}>()

const selectState = (value: string | null) => {
	const query = qs.parse(location.search.substring(1)) as Record<string, any>
	query[`${props.tab}_facets`] = { ...(query[`${props.tab}_facets`] ?? {}), state: value }
	delete query[`${props.tab}Page`]

	router.get(location.pathname + "?" + qs.stringify(query, { skipNulls: true, encodeValuesOnly: true }), {}, { preserveState: true, preserveScroll: true, replace: true, only: [props.tab] })
}

const selectedRows = ref<Record<string, boolean>>({})
const selectedIds = computed(() => Object.keys(selectedRows.value).filter((id) => selectedRows.value[id]).map(Number))
const isLabelsDialogOpen = ref(false)
const openedProductId = ref<number | null>(null)

const locale = useLocaleStore()
const money = (amount: number) => locale.currencyFormat(props.currency, amount)
const statusClass = { active: "text-green-700", on_hold: "text-amber-700", discontinued: "text-red-600" }
</script>

<template>
	<div>
		<div v-if="data.facets" class="mx-4 mt-4">
			<PillFilterBar :label="ctrans('Status')" :options="data.facets.state" :selected="data.active_facets?.state ?? null" @select="selectState" />
		</div>
		<Table :resource="data" :name="tab" withScrollArrows :isCheckBox="Boolean(labelsPrint)" @onSelectRow="(rows) => (selectedRows = { ...rows })">
			<template v-if="labelsPrint" #add-on-button>
				<Button type="tertiary" size="s" :label="ctrans('Print barcodes (:count)', { count: String(selectedIds.length) })" :disabled="!selectedIds.length" @click="isLabelsDialogOpen = true">
					<template #icon><FontAwesomeIcon icon="fal fa-barcode-read" fixed-width aria-hidden="true" /></template>
				</Button>
			</template>
			<template #cell(code)="{ item }: { item: ProductRow }">
				<div class="flex items-center gap-2">
					<ZoomableImage v-if="item.image" :src="item.image" :full="item.image_full" :alt="item.code" class="h-8 w-8 shrink-0" />
					<div v-else class="flex h-8 w-8 shrink-0 items-center justify-center rounded bg-gray-100">
						<FontAwesomeIcon icon="fal fa-image" class="text-xs text-gray-400" fixed-width aria-hidden="true" />
					</div>
					<button v-if="productWebsitesRoute" type="button" class="group text-left" @click="openedProductId = item.id">
						<span class="mr-1.5 whitespace-nowrap font-medium text-gray-900 group-hover:underline">{{ item.code }}</span>
						<span class="text-gray-500">{{ item.name }}</span>
					</button>
					<span v-else>
						<span class="mr-1.5 whitespace-nowrap font-medium text-gray-900">{{ item.code }}</span>
						<span class="text-gray-500">{{ item.name }}</span>
					</span>
				</div>
			</template>
			<template #cell(status)="{ item }: { item: ProductRow }">
				<span
					v-if="item.status_reason"
					v-tooltip="item.status_reason"
					tabindex="0"
					class="cursor-help whitespace-nowrap underline decoration-dotted underline-offset-2"
					:class="statusClass[item.status]"
					:aria-label="`${item.status_label}: ${item.status_reason}`"
				>{{ item.status_label }}</span>
				<span v-else class="whitespace-nowrap" :class="statusClass[item.status]">{{ item.status_label }}</span>
			</template>
			<template #cell(cost)="{ item }: { item: ProductRow }">
				<span class="whitespace-nowrap tabular-nums">
					{{ money(item.cost) }}
					<span v-if="item.units_per_pack > 1" class="text-xs text-gray-400"> × {{ item.units_per_pack }}</span>
				</span>
			</template>
			<template #cell(packs)="{ item }: { item: ProductRow }">
				<span class="tabular-nums">{{ item.packs }}</span>
			</template>
			<template #cell(sold)="{ item }: { item: ProductRow }">
				<span class="whitespace-nowrap tabular-nums">{{ money(item.sold) }}</span>
			</template>
			<template #cell(change)="{ item }: { item: ProductRow }">
				<span v-if="item.change === null" class="text-xs text-gray-400">{{ item.packs > 0 ? ctrans("New") : "—" }}</span>
				<span v-else class="tabular-nums" :class="item.change >= 0 ? 'text-green-700' : 'text-red-600'">{{ item.change >= 0 ? "+" : "" }}{{ item.change }}%</span>
			</template>
		</Table>
		<SupplierPortalProductWebsitesDialog v-if="productWebsitesRoute" v-model="openedProductId" :product-websites-route="productWebsitesRoute" />
		<SupplierProductLabelsDialog
			v-if="labelsPrint"
			v-model:visible="isLabelsDialogOpen"
			:selectedIds="selectedIds"
			:planRoute="labelsPrint.plan_route"
			:pdfRoute="labelsPrint.pdf_route"
		/>
	</div>
</template>

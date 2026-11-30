<!--
    * Author: Vika Aqordi
    * Created on: 2026-11-30 10:48
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExternalLink } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import type { AgentWarehouseGoodsReceipt } from "@/types/agent-warehouse-goods-receipt"

const props = defineProps<{
	goodsReceipts: AgentWarehouseGoodsReceipt[]
	organisation: string
}>()

const locale = useLocaleStore()
const goodsReceiptUrl = (receipt: AgentWarehouseGoodsReceipt) => route("grp.org.agent.warehouse.received.goods_receipts.show", [props.organisation, receipt.slug])
const purchaseOrderUrl = (slug: string) => route("grp.org.agent.purchase_orders.show", [props.organisation, slug])
</script>

<template>
	<ul class="max-h-48 space-y-2 overflow-y-auto">
		<li
			v-for="receipt in goodsReceipts"
			:key="`${receipt.slug}-${receipt.supplier_code}-${receipt.purchase_order_slug}`"
			class="flex items-start justify-between gap-3 rounded-md border border-gray-200 p-3"
		>
			<div class="min-w-0 space-y-1">
				<a
					:href="goodsReceiptUrl(receipt)"
					target="_blank"
					rel="noopener"
					v-tooltip="ctrans('Open this goods receipt in a new tab')"
					class="secondaryLink inline-flex items-center gap-1 whitespace-nowrap font-medium"
				>
					{{ receipt.reference }}
					<FontAwesomeIcon :icon="faExternalLink" class="text-xs" fixed-width aria-hidden="true" />
				</a>
				<p class="text-xs text-gray-500">
					<template v-if="receipt.supplier_code">{{ receipt.supplier_code }} · </template>{{ useFormatTime(receipt.received_at) }}
				</p>
				<a
					v-if="receipt.purchase_order_slug"
					:href="purchaseOrderUrl(receipt.purchase_order_slug)"
					target="_blank"
					rel="noopener"
					v-tooltip="ctrans('Open this purchase order in a new tab')"
					class="secondaryLink whitespace-nowrap text-xs"
				>
					{{ receipt.purchase_order_reference }}
				</a>
			</div>
			<span class="whitespace-nowrap font-medium tabular-nums text-gray-800">{{ ctrans(":units units", { units: locale.number(receipt.quantity) }) }}</span>
		</li>
	</ul>
</template>

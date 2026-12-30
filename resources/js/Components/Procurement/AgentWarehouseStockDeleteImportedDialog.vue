<!--
    * Author: Vika Aqordi
    * Created on: 2026-11-30 10:48
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ProductDialogHeader from "@/Components/Product/ProductDialogHeader.vue"
import AgentWarehouseGoodsReceiptList from "@/Components/Procurement/AgentWarehouseGoodsReceiptList.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import type { AgentWarehouseGoodsReceipt } from "@/types/agent-warehouse-goods-receipt"

const props = defineProps<{
	stock: {
		id: number
		code: string
		name?: string | null
		image_thumbnail?: object | null
		quantity: number
		supplier_code?: string | null
		organisation_code?: string | null
		notes?: string | null
		goods_receipts: AgentWarehouseGoodsReceipt[]
	}
	organisation: string
}>()

const emit = defineEmits<{
	(e: "deleted"): void
}>()

const visible = defineModel<boolean>("visible", { default: false })

const locale = useLocaleStore()
const fieldFocusClass = "focus:!border-[var(--app-accent)]"

const reason = ref("")
const isStockCounted = ref(false)
const isDeleting = ref(false)
const error = ref<string | null>(null)

const canSubmit = computed(() => isStockCounted.value && reason.value.trim() !== "" && !isDeleting.value)

watch(
	[visible, () => props.stock.id],
	([isVisible]) => {
		if (isVisible) {
			reason.value = ""
			isStockCounted.value = false
			error.value = null
		}
	},
	{ immediate: true }
)

function submit() {
	if (!canSubmit.value) {
		return
	}

	router.delete(route("grp.org.agent.warehouse.delete_imported", [props.organisation, props.stock.id]), {
		data: {
			quantity: props.stock.quantity,
			reason: reason.value.trim(),
			is_stock_counted: isStockCounted.value,
		},
		preserveScroll: true,
		onStart: () => {
			isDeleting.value = true
			error.value = null
		},
		onFinish: () => (isDeleting.value = false),
		onSuccess: () => {
			visible.value = false
			emit("deleted")
		},
		onError: (errors: Record<string, string>) => (error.value = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")),
	})
}
</script>

<template>
	<Dialog
		v-model:visible="visible"
		modal
		:header="ctrans('Delete imported line of :code', { code: stock.code })"
		:style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }"
		:draggable="false"
	>
		<div class="space-y-4 text-sm">
			<ProductDialogHeader :code="stock.code" :name="stock.name" :image="stock.image_thumbnail" />

			<div class="space-y-2">
				<p class="text-xs font-medium text-gray-500">{{ ctrans("Imported line, will be deleted") }}</p>
				<div class="flex items-start justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-amber-800">
					<div class="min-w-0 space-y-1 text-xs">
						<p><template v-if="stock.supplier_code">{{ stock.supplier_code }} · </template>{{ ctrans("for :organisation", { organisation: stock.organisation_code ?? "" }) }}</p>
						<p v-if="stock.notes">{{ stock.notes }}</p>
					</div>
					<span class="whitespace-nowrap font-medium tabular-nums">{{ ctrans(":units units", { units: locale.number(stock.quantity) }) }}</span>
				</div>
			</div>

			<div class="space-y-2">
				<p class="text-xs font-medium text-gray-500">{{ ctrans("Goods receipts of the same code, will be kept") }}</p>
				<AgentWarehouseGoodsReceiptList :goodsReceipts="stock.goods_receipts" :organisation="organisation" />
			</div>

			<p class="flex gap-2 text-xs text-gray-500">
				<FontAwesomeIcon :icon="faExclamationTriangle" class="mt-0.5 text-amber-500" fixed-width aria-hidden="true" />
				<span>{{ ctrans("The same code can also be goods of another order. Delete this line only when its units are already in a goods receipt above.") }}</span>
			</p>

			<label class="block space-y-1">
				<span class="text-xs text-gray-500">{{ ctrans("Reason") }} <span class="text-red-500">*</span></span>
				<Textarea v-model="reason" rows="2" autoResize fluid maxlength="500" :class="fieldFocusClass" />
			</label>

			<label class="flex cursor-pointer items-start gap-2">
				<Checkbox v-model="isStockCounted" inputId="delete-imported-stock-counted" binary class="mt-0.5" />
				<span class="text-gray-700">{{ ctrans("I counted the goods in the warehouse: these units are counted twice") }} <span class="text-red-500">*</span></span>
			</label>

			<p v-if="error" class="text-xs text-red-500">{{ error }}</p>
		</div>

		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="tertiary" full :label="ctrans('Delete imported line')" :loading="isDeleting" :disabled="!canSubmit" @click="submit">
					<template #icon>
						<FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>

<script setup lang="ts">
import { ref } from "vue"
import { Link } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faMoneyCheckAlt, faPaperclip, faHandHoldingUsd, faTrashAlt, faArrowCircleDown, faArrowCircleUp, faClipboardList } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import RemoveStockDeliveryAttachmentDialog from "@/Components/Procurement/RemoveStockDeliveryAttachmentDialog.vue"
import { routeType } from "@/types/route"
import AgentPurchaseOrderPaySupplierDialog, { type PaySupplierForm } from "@/Components/Procurement/AgentPurchaseOrderPaySupplierDialog.vue"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"

library.add(faMoneyCheckAlt, faPaperclip, faHandHoldingUsd, faTrashAlt, faArrowCircleDown, faArrowCircleUp, faClipboardList)

export interface AgentPurchaseOrderMoneyData {
	currency_code: string
	goods: number
	requested: number
	received: number
	paid_to_suppliers: number
	held: number
	to_pay: number
	client_money_without_deposit: { amount: number; received_at: string | null; viewed_by_agent: boolean } | null
	requests: {
		id: number
		number: string
		reference: string
		kind: string
		amount: number
		state: string
		state_label: string
		requested_at: string | null
		paid_at: string | null
	}[]
	supplier_payments: {
		id: number
		date: string | null
		type: string
		amount: number
		reference: string | null
		receipt: string | null
		remove_route: routeType | null
	}[]
	route: { name: string; parameters: Record<string, unknown>; label: string; tooltip?: string } | null
	requests_route: { name: string; parameters: Record<string, unknown> } | null
	pay_form: PaySupplierForm | null
}

const props = defineProps<{
	money: AgentPurchaseOrderMoneyData
}>()

const locale = useLocaleStore()
const format = (amount: number) => locale.currencyFormat(props.money.currency_code, amount)

const isPaying = ref(false)
const paymentToRemove = ref<{ name: string; removeRoute: routeType } | null>(null)

const requestStateClass = (line: AgentPurchaseOrderMoneyData["requests"][number]) =>
	line.paid_at ? "text-green-600" : line.state === "requested" ? "text-amber-600" : "text-gray-500"
</script>

<template>
	<div class="mt-2 w-0 min-w-full space-y-3 border-t border-gray-200 pt-2 text-xs">
		<div class="flex items-baseline justify-between gap-2">
			<span class="font-medium text-gray-600">{{ ctrans("Goods") }}</span>
			<span class="tabular-nums font-medium text-gray-700">{{ format(money.goods) }}</span>
		</div>

		<section class="space-y-1">
			<div class="flex items-center justify-between gap-2">
				<h4 class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-gray-500">
					<FontAwesomeIcon icon="fal fa-arrow-circle-down" class="text-green-600" fixed-width aria-hidden="true" />
					{{ ctrans("Money in · from the client") }}
				</h4>
				<Link v-if="money.requests_route" :href="route(money.requests_route.name, money.requests_route.parameters)" class="text-gray-500 underline decoration-gray-300 hover:text-gray-800">
					{{ ctrans("Open") }}
				</Link>
			</div>
			<div class="flex items-baseline justify-between gap-2">
				<span class="text-gray-500">{{ ctrans("Requested") }}</span>
				<span class="tabular-nums text-gray-700">{{ format(money.requested) }}</span>
			</div>
			<div class="flex items-baseline justify-between gap-2">
				<span class="text-gray-500">{{ ctrans("Received") }}</span>
				<span class="tabular-nums" :class="money.received > 0 && money.received >= money.requested ? 'text-green-600' : 'text-gray-700'">{{ format(money.received) }}</span>
			</div>
			<div v-if="money.requests.length" class="space-y-0.5 border-l-2 border-gray-100 pl-2">
				<div v-for="line in money.requests" :key="line.id" class="flex items-baseline justify-between gap-2 text-gray-400">
					<span class="min-w-0 truncate" :title="line.reference">
						<span class="whitespace-nowrap">{{ line.number }}</span><span v-if="line.requested_at"> · {{ useFormatTime(line.requested_at) }}</span>
						<span :class="requestStateClass(line)">
							· {{ line.paid_at ? ctrans("received :date", { date: useFormatTime(line.paid_at) }) : line.state_label }}
						</span>
					</span>
					<span class="shrink-0 tabular-nums">{{ format(line.amount) }}</span>
				</div>
			</div>
		</section>

		<section class="space-y-1">
			<h4 class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-gray-500">
				<FontAwesomeIcon icon="fal fa-arrow-circle-up" class="text-gray-500" fixed-width aria-hidden="true" />
				{{ ctrans("Money out · to suppliers") }}
			</h4>
			<div class="flex items-baseline justify-between gap-2">
				<span class="text-gray-500">{{ ctrans("Paid") }}</span>
				<span class="tabular-nums" :class="money.to_pay <= 0 ? 'text-green-600' : 'text-gray-700'">{{ format(money.paid_to_suppliers) }}</span>
			</div>
			<div v-if="money.supplier_payments.length" class="space-y-0.5 border-l-2 border-gray-100 pl-2">
				<div v-for="payment in money.supplier_payments" :key="payment.id" class="flex items-baseline justify-between gap-2 text-gray-400">
					<span class="min-w-0 truncate" :title="payment.reference ?? undefined">
						{{ payment.type }}<span v-if="payment.date"> · {{ useFormatTime(payment.date) }}</span>
						<a v-if="payment.receipt" :href="route('grp.media.download', { media: payment.receipt, inline: 1 })" target="_blank" rel="noopener" class="ml-1 text-gray-400 hover:text-gray-700" :title="ctrans('Receipt')">
							<FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" />
						</a>
						<span v-else class="ml-1 text-amber-600">{{ ctrans("No receipt") }}</span>
					</span>
					<span class="flex shrink-0 items-baseline gap-1 tabular-nums">
						{{ format(payment.amount) }}
						<button
							v-if="payment.remove_route"
							type="button"
							class="text-gray-400 hover:text-red-600"
							:title="ctrans('Remove')"
							:aria-label="ctrans('Remove')"
							@click="paymentToRemove = { name: `${payment.type} · ${format(payment.amount)}`, removeRoute: payment.remove_route }">
							<FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
						</button>
					</span>
				</div>
			</div>
		</section>

		<section class="space-y-1 rounded bg-gray-50 p-2">
			<h4 class="flex items-center gap-1 text-[10px] font-semibold uppercase tracking-wide text-gray-500">
				<FontAwesomeIcon icon="fal fa-clipboard-list" class="text-gray-500" fixed-width aria-hidden="true" />
				{{ ctrans("To do") }}
			</h4>
			<div class="flex items-baseline justify-between gap-2 font-medium">
				<span class="text-gray-600">{{ ctrans("Still to pay the supplier") }}</span>
				<span class="tabular-nums" :class="money.to_pay <= 0 ? 'text-green-600' : 'text-amber-600'">{{ format(money.to_pay) }}</span>
			</div>
			<div v-if="money.held > 0" class="flex items-baseline justify-between gap-2" v-tooltip="ctrans('Received from the client for this order and not yet paid to the supplier')">
				<span class="text-gray-500">{{ ctrans("Already with the agent, ready to pay") }}</span>
				<span class="tabular-nums text-amber-600">{{ format(money.held) }}</span>
			</div>
			<div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1">
				<Button v-if="money.pay_form" type="tertiary" size="xs" :label="ctrans('Pay supplier')" @click="isPaying = true">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-hand-holding-usd" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Link
					v-if="money.route"
					:href="route(money.route.name, money.route.parameters)"
					v-tooltip="money.route.tooltip"
					class="inline-flex items-center gap-1 text-gray-500 underline decoration-gray-300 hover:text-gray-800">
					<FontAwesomeIcon icon="fal fa-money-check-alt" class="text-gray-400" fixed-width aria-hidden="true" />
					{{ money.route.label }}
				</Link>
			</div>
		</section>

		<RemoveStockDeliveryAttachmentDialog v-model:file="paymentToRemove" :title="ctrans('Remove this payment')" :note="ctrans('The order\'s paid dates are worked out again. The receipt stays in Attachments. Your name and the reason are kept in the order\'s history.')" />
		<AgentPurchaseOrderPaySupplierDialog v-if="money.pay_form" v-model:visible="isPaying" :payForm="money.pay_form" :currency="money.currency_code" />
	</div>
</template>

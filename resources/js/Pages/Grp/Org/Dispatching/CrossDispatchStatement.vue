<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->
<script setup lang="ts">
import { ref } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFileInvoiceDollar } from "@fal"
import { capitalize } from "@/Composables/capitalize"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"

library.add(faFileInvoiceDollar)

type RouteRef = { name: string; parameters: (string | number)[] }

const props = defineProps<{
	title: string
	pageHead: object
	data: object
	summary: {
		currency_code: string
		notes_shipped: number
		charged: number
		credited: number
		invoiced: number
		paid: number
		invoice_automatically: boolean
		ready: {
			until: string
			notes: number
			credits: number
			total: number
			without_shipping: number
			waiting_for_cost: number
			can_issue: boolean
			issue_route: RouteRef | null
		}
	}
}>()

const locale = useLocaleStore()
const money = (amount: number | string | null) => (amount === null ? "" : locale.currencyFormat(props.summary.currency_code, Number(amount)))

const isIssuing = ref(false)
const issueError = ref<string | null>(null)

function issueInvoice() {
	const issueRoute = props.summary.ready.issue_route
	if (!issueRoute) {
		return
	}

	router.post(
		route(issueRoute.name, issueRoute.parameters),
		{},
		{
			onStart: () => {
				isIssuing.value = true
				issueError.value = null
			},
			onFinish: () => (isIssuing.value = false),
			onError: (errors: Record<string, string>) => (issueError.value = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")),
		}
	)
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />

	<div class="mx-4 mt-4 grid grid-cols-2 gap-3 md:grid-cols-5">
		<div class="rounded border border-gray-200 p-3">
			<div class="text-xs text-gray-500">{{ ctrans("Delivery notes shipped") }}</div>
			<div class="mt-1 text-lg font-semibold tabular-nums">{{ summary.notes_shipped }}</div>
		</div>
		<div class="rounded border border-gray-200 p-3">
			<div class="text-xs text-gray-500">{{ ctrans("Charged") }}</div>
			<div class="mt-1 text-lg font-semibold tabular-nums">{{ money(summary.charged) }}</div>
		</div>
		<div class="rounded border border-gray-200 p-3">
			<div class="text-xs text-gray-500">{{ ctrans("Came back") }}</div>
			<div class="mt-1 text-lg font-semibold tabular-nums">{{ money(summary.credited) }}</div>
		</div>
		<div class="rounded border border-gray-200 p-3">
			<div class="text-xs text-gray-500">{{ ctrans("Invoiced, tax included") }}</div>
			<div class="mt-1 text-lg font-semibold tabular-nums">{{ money(summary.invoiced) }}</div>
		</div>
		<div class="rounded border border-gray-200 p-3">
			<div class="text-xs text-gray-500">{{ ctrans("Paid") }}</div>
			<div class="mt-1 text-lg font-semibold tabular-nums">{{ money(summary.paid) }}</div>
		</div>
	</div>

	<div class="mx-4 mt-3 rounded border border-gray-200 p-3 text-sm">
		<div class="flex flex-wrap items-center justify-between gap-3">
			<div>
				<div class="font-semibold text-gray-700">{{ ctrans("Ready to invoice, shipped until :date", { date: summary.ready.until }) }}</div>
				<div class="mt-1 text-gray-600">
					{{ ctrans(":notes, :returns, total :total", { notes: ctransChoice(":count delivery note|:count delivery notes", summary.ready.notes), returns: ctransChoice(":count return|:count returns", summary.ready.credits), total: money(summary.ready.total) }) }}
				</div>
				<div v-if="summary.ready.without_shipping" class="mt-1 text-xs text-amber-600">
					{{ ctransChoice(":count of them has no shipping cost recorded, so its shipping is not charged.|:count of them have no shipping cost recorded, so their shipping is not charged.", summary.ready.without_shipping) }}
				</div>
				<div v-if="summary.ready.waiting_for_cost" class="mt-1 text-xs text-gray-500">
					{{ ctransChoice(":count waits for its goods cost and goes on the next invoice.|:count wait for their goods cost and go on the next invoice.", summary.ready.waiting_for_cost) }}
				</div>
				<div class="mt-1 text-xs text-gray-500">
					{{ summary.invoice_automatically ? ctrans("Invoiced by itself when each period ends.") : ctrans("Nothing is invoiced until an accounts user presses Issue invoice.") }}
				</div>
			</div>
			<div v-if="summary.ready.issue_route">
				<Button type="tertiary" :label="ctrans('Issue invoice')" :loading="isIssuing" :disabled="!summary.ready.can_issue" @click="issueInvoice">
					<template #icon>
						<FontAwesomeIcon :icon="faFileInvoiceDollar" fixed-width aria-hidden="true" class="text-green-600" />
					</template>
				</Button>
				<div v-if="issueError" role="alert" class="mt-1 text-xs text-red-500">{{ issueError }}</div>
			</div>
		</div>
	</div>

	<Table :resource="data" class="mt-4">
		<template #cell(dispatched_at)="{ item: charge }">
			<span class="whitespace-nowrap">{{ useFormatTime(charge.dispatched_at) }}</span>
			<span v-if="charge.state === 'reversed'" class="ml-1 text-xs text-gray-500">({{ ctrans("dispatch undone") }})</span>
		</template>

		<template #cell(order_reference)="{ item: charge }">
			<span class="whitespace-nowrap">{{ charge.order_reference }}</span>
		</template>

		<template #cell(delivery_note_reference)="{ item: charge }">
			<span class="whitespace-nowrap">{{ charge.delivery_note_reference }}</span>
		</template>

		<template #cell(goods_amount)="{ item: charge }">
			<span v-if="charge.is_costed" class="whitespace-nowrap tabular-nums">{{ money(charge.goods_amount) }}</span>
			<span v-else class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Waiting for cost") }}</span>
		</template>

		<template #cell(dispatch_fee)="{ item: charge }">
			<span class="whitespace-nowrap tabular-nums">{{ money(charge.dispatch_fee) }}</span>
		</template>

		<template #cell(shipping_amount)="{ item: charge }">
			<span v-if="charge.shipping_amount !== null" class="whitespace-nowrap tabular-nums">{{ money(charge.shipping_amount) }}</span>
			<span v-else-if="charge.is_costed" class="whitespace-nowrap text-xs text-amber-600">{{ ctrans("Not recorded") }}</span>
		</template>

		<template #cell(credited_amount)="{ item: charge }">
			<span v-if="charge.credited_amount" class="whitespace-nowrap tabular-nums">{{ money(-charge.credited_amount) }}</span>
		</template>

		<template #cell(invoice_reference)="{ item: charge }">
			<Link v-if="charge.invoice_route" :href="route(charge.invoice_route.name, charge.invoice_route.parameters)" class="whitespace-nowrap font-medium hover:underline">
				{{ charge.invoice_reference }}
			</Link>
			<span v-else class="whitespace-nowrap">{{ charge.invoice_reference }}</span>
			<span v-if="charge.invoice_pay_status === 'paid'" class="ml-1 rounded bg-green-50 px-1.5 py-0.5 text-xs text-green-700">{{ ctrans("Paid") }}</span>
		</template>
	</Table>
</template>

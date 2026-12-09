<script setup lang="ts">
import { ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPercent } from "@fal"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import AgentMonthlyInvoicesTable from "@/Components/Procurement/AgentMonthlyInvoicesTable.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faPercent)

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	data: object
	commission_now?: {
		amount: number | null
		currency_code: string | null
		store_route: { name: string; parameters: number[] } | null
	} | null
}>()

const locale = useLocaleStore()
const issuing = ref(false)
const error = ref<string | null>(null)

const invoiceNow = () => {
	if (issuing.value || !props.commission_now?.store_route) {
		return
	}
	issuing.value = true
	error.value = null
	router.post(route(props.commission_now.store_route.name, props.commission_now.store_route.parameters), {}, {
		preserveScroll: true,
		onError: (errors) => {
			error.value = errors.commission ?? Object.values(errors)[0] ?? null
		},
		onFinish: () => {
			issuing.value = false
		},
	})
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />
	<div v-if="commission_now" class="mx-4 mt-4 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm">
		<div>
			<div class="font-semibold text-gray-800">
				{{ ctrans("Commission not invoiced yet:") }}
				{{ commission_now.amount !== null ? locale.currencyFormat(commission_now.currency_code ?? "USD", commission_now.amount) : ctrans("no exchange rate yet") }}
			</div>
			<div class="text-xs text-gray-500">{{ ctrans("On the orders in the containers dispatched so far. Invoice it now, or it goes on the next invoice day.") }}</div>
			<div v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</div>
		</div>
		<Button
			v-if="commission_now.store_route"
			class="ml-auto"
			type="tertiary"
			:label="ctrans('Invoice it now')"
			:loading="issuing"
			:disabled="issuing || !commission_now.amount"
			@click="invoiceNow" />
	</div>
	<AgentMonthlyInvoicesTable :resource="data" />
</template>

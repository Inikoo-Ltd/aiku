<script setup lang="ts">
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faFilePdf, faPaperclip } from "@fal"
import Table from "@/Components/Table/Table.vue"
import AgentMonthlyInvoicePaidButton from "@/Components/Procurement/AgentMonthlyInvoicePaidButton.vue"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

library.add(faFilePdf, faPaperclip)

defineProps<{
	resource: object
	name?: string
}>()

const locale = useLocaleStore()
</script>

<template>
	<Table :resource="resource" :name="name">
		<template #cell(reference)="{ item }">
			<a :href="item.pdf_url" target="_blank" rel="noopener" class="whitespace-nowrap font-medium text-gray-900 hover:underline">
				<FontAwesomeIcon icon="fal fa-file-pdf" class="mr-1 text-red-500" fixed-width aria-hidden="true" />{{ item.reference }}
			</a>
		</template>
		<template #cell(month)="{ item }">
			<span class="whitespace-nowrap">{{ useFormatTime(item.month, { formatTime: "MMM yyyy" }) }}</span>
		</template>
		<template #cell(amount)="{ item }">
			<span class="whitespace-nowrap font-semibold tabular-nums">{{ locale.currencyFormat(item.currency_code, item.amount) }}</span>
		</template>
		<template #cell(notified)="{ item }">
			<span v-if="item.notified" class="text-gray-700">{{ item.notified }}</span>
			<span v-else-if="item.notified_at" class="text-amber-600">{{ ctrans("Nobody pays this agent’s money requests there") }}</span>
			<span v-else class="text-gray-400">—</span>
		</template>
		<template #cell(paid_at)="{ item }">
			<span v-if="item.paid_at" class="whitespace-nowrap text-green-600">{{ useFormatTime(item.paid_at) }}</span>
			<span v-else class="whitespace-nowrap text-amber-600">{{ ctrans("Not paid") }}</span>
			<a v-if="item.proof_url" :href="item.proof_url" target="_blank" rel="noopener" class="ml-2 text-gray-500 hover:text-gray-800" :title="ctrans('Payment proof')">
				<FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" />
			</a>
		</template>
		<template #cell(actions)="{ item }">
			<AgentMonthlyInvoicePaidButton v-if="item.pay_url && !item.paid_at" :invoice="item" />
		</template>
	</Table>
</template>

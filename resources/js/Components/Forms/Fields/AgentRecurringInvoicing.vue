<script setup lang="ts">
import { computed, ref, watch } from "vue"
import Select from "@/Components/Pure/Select.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import InputNumber from "primevue/inputnumber"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheckCircle, faCheckSquare } from "@fas"
import { faSquare } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"

library.add(faCheckCircle, faCheckSquare, faSquare)

interface RecurringInvoicing {
	monthly_billing_currency_id: number | null
	charges_retainer: boolean
	monthly_retainer_amount: number | null
	agent_fee_monthly: boolean
	monthly_billing_mode: string | null
	monthly_billing_organisation_id: number | null
	monthly_invoice_day: number | null
}

const props = defineProps<{
	form: Record<string, any>
	fieldName: string
	submit: () => void
	fieldData: {
		readonly?: boolean
		currencies: { value: number; label: string; code: string }[]
		organisations: { value: number; label: string }[]
		modes: { value: string; title: string; description: string }[]
		default_fee: string
		next_invoice: { date: string; commission_month: string | null; commission: number | null; partial: boolean; retainer: number; total: number | null; currency_code: string | null } | null
	}
}>()

const value = computed<RecurringInvoicing>(() => props.form[props.fieldName])
const selectedCurrencyId = computed(() => value.value.monthly_billing_currency_id ?? props.fieldData.currencies.find((currency) => currency.code === "USD")?.value)
const currencyCode = computed(() => props.fieldData.currencies.find((currency) => currency.value === selectedCurrencyId.value)?.code ?? "USD")
const anyCharged = computed(() => value.value.charges_retainer || value.value.agent_fee_monthly)
const error = (key: string) => props.form.errors?.[`${props.fieldName}.${key}`] ?? props.form.errors?.[key]

watch(value, () => props.form.clearErrors(), { deep: true })

const saving = ref(false)
watch(() => props.form.processing, (processing) => {
	if (!processing) {
		saving.value = false
	}
})
const save = () => {
	if (saving.value || props.form.processing) {
		return
	}
	saving.value = true
	props.submit()
}

const setInvoiceDay = (day: number | null) => {
	value.value.monthly_invoice_day = day === null ? null : Math.min(28, Math.max(1, Math.round(day)))
}
const locale = useLocaleStore()
const money = (amount: number) => locale.currencyFormat(props.fieldData.next_invoice?.currency_code ?? "USD", amount)
const tick = (on: boolean) => (on ? "fas fa-check-square" : "fal fa-square")
const tickClass = (on: boolean) => (on ? "text-[var(--app-accent)]" : "text-gray-400 hover:text-gray-600")
const fieldPt = { root: { class: "!w-full" } }
const cardClass = (selected: boolean) => [
	"relative flex cursor-pointer flex-col rounded-lg border p-3 text-left shadow-sm transition-all",
	selected ? "border-[var(--app-accent)] bg-[var(--app-accent-soft)] ring-1 ring-[var(--app-accent)]" : "border-gray-300 hover:bg-gray-50",
]
</script>

<template>
	<div class="w-full space-y-5">
		<div>
			<div class="mb-2 text-sm text-gray-500">{{ ctrans("Invoice currency") }}</div>
			<div class="flex flex-wrap gap-2">
				<button v-for="currency in fieldData.currencies" :key="currency.value" type="button" :title="currency.label" :disabled="fieldData.readonly" :class="[cardClass(selectedCurrencyId === currency.value), 'min-w-20 items-center !py-2']" @click="value.monthly_billing_currency_id = currency.value">
					<span class="text-sm font-semibold text-gray-800">{{ currency.code }}</span>
					<FontAwesomeIcon v-if="selectedCurrencyId === currency.value" icon="fas fa-check-circle" class="absolute -right-1.5 -top-1.5 text-xs text-green-500" fixed-width aria-hidden="true" />
				</button>
			</div>
		</div>

		<table class="w-full overflow-hidden rounded-lg border border-gray-200 text-sm">
			<thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
				<tr>
					<th class="w-12 px-4 py-2.5"></th>
					<th class="w-48 whitespace-nowrap px-4 py-2.5">{{ ctrans("Charge") }}</th>
					<th class="w-72 whitespace-nowrap px-4 py-2.5">{{ ctrans("Amount") }}</th>
					<th class="px-4 py-2.5">{{ ctrans("How") }}</th>
				</tr>
			</thead>
			<tbody class="divide-y divide-gray-100">
				<tr>
					<td class="px-4 py-3"><button type="button" class="rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]" :disabled="fieldData.readonly" :aria-pressed="value.charges_retainer" :aria-label="ctrans('Retainer')" @click="value.charges_retainer = !value.charges_retainer"><FontAwesomeIcon :icon="tick(value.charges_retainer)" :class="tickClass(value.charges_retainer)" class="text-lg" fixed-width aria-hidden="true" /></button></td>
					<td class="whitespace-nowrap px-4 py-3 font-medium text-gray-800"><button type="button" class="focus:outline-none" :disabled="fieldData.readonly" @click="value.charges_retainer = !value.charges_retainer">{{ ctrans("Retainer") }}</button></td>
					<td class="px-4 py-3"><div class="flex items-center gap-2">
						<InputNumber v-model="value.monthly_retainer_amount" @input="form.clearErrors()" mode="currency" :currency="currencyCode" :min="0" :minFractionDigits="2" :maxFractionDigits="2" :disabled="fieldData.readonly || !value.charges_retainer" :class="value.charges_retainer ? '' : 'opacity-40'" :pt="{ root: { class: '!w-36' }, pcInputText: { root: { class: '!w-36' } } }" />
						<p v-if="error('monthly_retainer_amount')" class="text-xs leading-tight text-red-600">{{ error("monthly_retainer_amount") }}</p>
					</div></td>
					<td class="px-4 py-3 text-xs text-gray-500">{{ ctrans("A fixed fee each month, never in a container or its costing.") }}</td>
				</tr>
				<tr>
					<td class="px-4 py-3"><button type="button" class="rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]" :disabled="fieldData.readonly" :aria-pressed="value.agent_fee_monthly" :aria-label="ctrans('% commission')" @click="value.agent_fee_monthly = !value.agent_fee_monthly"><FontAwesomeIcon :icon="tick(value.agent_fee_monthly)" :class="tickClass(value.agent_fee_monthly)" class="text-lg" fixed-width aria-hidden="true" /></button></td>
					<td class="whitespace-nowrap px-4 py-3 font-medium text-gray-800"><button type="button" class="focus:outline-none" :disabled="fieldData.readonly" @click="value.agent_fee_monthly = !value.agent_fee_monthly">{{ ctrans("% commission") }}</button></td>
					<td class="whitespace-nowrap px-4 py-3 text-gray-700">{{ ctrans("Agent fee rates (:fee if not set)", { fee: fieldData.default_fee }) }}</td>
					<td class="px-4 py-3 text-xs text-gray-500">
						{{ value.agent_fee_monthly
							? ctrans("On the goods of the orders in the containers dispatched each month; containers carry no agent fee, their costing still includes it.")
							: ctrans("Off: the agent fee stays on each container invoice.") }}
					</td>
				</tr>
			</tbody>
		</table>

		<template v-if="anyCharged">
			<div>
				<div class="mb-2 text-sm text-gray-500">{{ ctrans("Invoice to") }}</div>
				<div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
					<button v-for="mode in fieldData.modes" :key="mode.value" type="button" :class="cardClass(value.monthly_billing_mode === mode.value)" :disabled="fieldData.readonly" @click="value.monthly_billing_mode = mode.value">
						<span class="pr-6 text-sm font-medium text-gray-800">{{ mode.title }}</span>
						<span class="mt-1 text-xs text-gray-500">{{ mode.description }}</span>
						<FontAwesomeIcon v-if="value.monthly_billing_mode === mode.value" icon="fas fa-check-circle" class="absolute right-2.5 top-2.5 text-green-500" fixed-width aria-hidden="true" />
					</button>
				</div>
				<p v-if="error('monthly_billing_mode')" class="mt-1 text-xs text-red-600">{{ error("monthly_billing_mode") }}</p>
				<div v-if="value.monthly_billing_mode === 'one_organisation'" class="mt-2 sm:w-1/2 sm:pr-1">
					<Select v-model="value.monthly_billing_organisation_id" :options="fieldData.organisations" optionLabel="label" optionValue="value" :placeholder="ctrans('Choose the organisation')" :disabled="fieldData.readonly" :pt="fieldPt" />
					<p v-if="error('monthly_billing_organisation_id')" class="mt-1 text-xs text-red-600">{{ error("monthly_billing_organisation_id") }}</p>
				</div>
			</div>

			<div>
				<div class="mb-2 text-sm text-gray-500">{{ ctrans("Invoice day") }}</div>
				<div class="flex flex-wrap items-center gap-2 text-sm text-gray-700">
					<span>{{ ctrans("On day") }}</span>
					<InputNumber :modelValue="value.monthly_invoice_day" @input="setInvoiceDay($event.value)" @update:modelValue="setInvoiceDay" :min="1" :max="28" :useGrouping="false" :disabled="fieldData.readonly" :pt="{ root: { class: '!w-16 shrink-0' }, pcInputText: { root: { class: '!w-16 text-center' } } }" />
					<span>{{ ctrans("of each month (1 to 28)") }}</span>
				</div>
				<p class="mt-1 text-xs text-gray-500">
					{{ value.charges_retainer && value.agent_fee_monthly ? ctrans("One invoice with last month’s commission and this month’s retainer.") : ctrans("The invoices are issued that day.") }}
				</p>
				<p v-if="error('monthly_invoice_day')" class="mt-1 text-xs text-red-600">{{ error("monthly_invoice_day") }}</p>
				<div v-if="fieldData.next_invoice && form.isDirty" class="mt-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm">
					<div class="font-semibold text-gray-800">{{ ctrans("Next invoice") }}</div>
					<div class="mt-0.5 text-xs text-gray-500">{{ ctrans("Save to see the estimate with these settings.") }}</div>
				</div>
				<div v-else-if="fieldData.next_invoice" class="mt-3 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm">
					<div class="font-semibold text-gray-800">
						{{ value.monthly_billing_mode === "each_organisation" ? ctrans("Next invoices on :date", { date: useFormatTime(fieldData.next_invoice.date) }) : ctrans("Next invoice on :date", { date: useFormatTime(fieldData.next_invoice.date) }) }}:
						<template v-if="fieldData.next_invoice.total !== null">{{ value.monthly_billing_mode === "each_organisation" ? ctrans("about :amount in total", { amount: money(fieldData.next_invoice.total) }) : ctrans("about :amount", { amount: money(fieldData.next_invoice.total) }) }}</template>
						<template v-else>{{ ctrans("no exchange rate yet") }}</template>
					</div>
					<div class="mt-0.5 text-xs text-gray-500">
						<template v-if="fieldData.next_invoice.commission_month">
							{{ fieldData.next_invoice.partial ? ctrans("Commission to date") : ctrans("Commission to the end of :month", { month: useFormatTime(fieldData.next_invoice.commission_month, { formatTime: "MMMM" }) }) }}
							{{ fieldData.next_invoice.commission !== null ? money(fieldData.next_invoice.commission) : "—" }}
						</template>
						<template v-if="fieldData.next_invoice.commission_month && fieldData.next_invoice.retainer"> + </template>
						<template v-if="fieldData.next_invoice.retainer">{{ ctrans("retainer") }} {{ money(fieldData.next_invoice.retainer) }}</template>
					</div>
				</div>
			</div>
		</template>

		<div v-if="!fieldData.readonly" class="flex justify-end border-t border-gray-100 pt-4">
			<Button type="save" :label="ctrans('Save')" :disabled="!form.isDirty || form.processing" :loading="form.processing" @click="save" />
		</div>
	</div>
</template>

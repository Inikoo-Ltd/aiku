<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 21 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { onMounted, ref } from "vue"
import axios from "axios"
import { router } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFileInvoice } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
library.add(faFileInvoice)

const props = defineProps<{
	offer: { customer_id: number; adoszam?: string; checking?: boolean }
}>()

const declinedKey = `aiku-eu-vat-offer-declined-${props.offer.customer_id}-${props.offer.adoszam}`

const vatNumber = ref<string | null>(null)
const error = ref<string | null>(null)
const isSaving = ref(false)

const wasDeclined = () => {
	try {
		return localStorage.getItem(declinedKey) !== null
	} catch {
		return false
	}
}

onMounted(async () => {
	if (!props.offer.adoszam || wasDeclined() || !route().has("iris.json.eu_vat_number_from_adoszam")) {
		return
	}
	try {
		const { data } = await axios.get(route("iris.json.eu_vat_number_from_adoszam"), { params: { adoszam: props.offer.adoszam } })
		vatNumber.value = data?.vat_number ?? null
	} catch {
		vatNumber.value = null
	}
})

const accept = () => {
	isSaving.value = true
	error.value = null
	router.patch(
		route("retina.models.customer.update", { customer: props.offer.customer_id }),
		{ tax_number: { number: vatNumber.value, country_code: "HU", adoszam: props.offer.adoszam } },
		{
			preserveScroll: true,
			onSuccess: () => (vatNumber.value = null),
			onError: (errors) => (error.value = Object.values(errors)[0] ?? ctrans("Could not save, please try again.")),
			onFinish: () => (isSaving.value = false),
		}
	)
}

const decline = () => {
	vatNumber.value = null
	try {
		localStorage.setItem(declinedKey, String(Date.now()))
	} catch {
		return
	}
}
</script>

<template>
	<div v-if="offer.checking" class="mx-3 mt-3 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-600 md:mx-6">
		<FontAwesomeIcon icon="fal fa-file-invoice" class="mr-2 text-gray-500" fixed-width aria-hidden="true" />
		{{ ctrans("We are checking your EU VAT number with the EU register. Your basket will be without VAT once it is confirmed.") }}
	</div>
	<div v-else-if="vatNumber" class="mx-3 mt-3 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm md:mx-6">
		<div class="flex items-start gap-3">
			<FontAwesomeIcon icon="fal fa-file-invoice" class="mt-0.5 text-gray-500" fixed-width aria-hidden="true" />
			<div class="min-w-0 flex-1">
				<div class="font-medium text-gray-900">{{ ctrans("Buy without VAT with your EU VAT number?") }}</div>
				<p class="mt-0.5 text-gray-600">
					{{ ctrans("You gave us your adószám, :adoszam, so your invoices include VAT. Your company also has the EU VAT number :number. With it, invoices are issued without VAT (reverse charge) and you account for the VAT in Hungary. Your adószám stays on your invoices.", { adoszam: offer.adoszam, number: vatNumber }) }}
				</p>
				<div class="mt-2 flex flex-wrap items-center gap-2">
					<Button type="tertiary" :label="ctrans('Yes, use :number', { number: vatNumber })" :loading="isSaving" @click="accept" />
					<Button type="tertiary" :label="ctrans('No, keep paying VAT')" :disabled="isSaving" @click="decline" />
				</div>
				<p v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>
			</div>
		</div>
	</div>
</template>

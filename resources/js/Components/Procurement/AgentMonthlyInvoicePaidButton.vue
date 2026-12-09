<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 08 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { router } from "@inertiajs/vue3"
import DatePicker from "primevue/datepicker"
import Dialog from "primevue/dialog"
import FileUpload from "primevue/fileupload"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faPaperclip, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

library.add(faCheck, faPaperclip, faTimes)

const props = defineProps<{
	invoice: { reference: string; type: string; amount: number; currency_code: string; pay_url: string }
}>()

const locale = useLocaleStore()
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const chooseFilePt = { pcChooseButton: { root: { class: "!border !border-gray-300 !bg-white !text-gray-700 hover:!bg-gray-50" } } }

const isOpen = ref(false)
const paidAt = ref<Date>(new Date())
const proof = ref<File | null>(null)
const saving = ref(false)
const error = ref<string | null>(null)

const open = () => {
	paidAt.value = new Date()
	proof.value = null
	error.value = null
	isOpen.value = true
}

const toIsoDate = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const save = () => {
	router.post(
		props.invoice.pay_url,
		{ paid_at: toIsoDate(paidAt.value), proof: proof.value },
		{
			preserveScroll: true,
			forceFormData: true,
			onStart: () => (saving.value = true),
			onFinish: () => (saving.value = false),
			onSuccess: () => (isOpen.value = false),
			onError: (errors) => (error.value = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")),
		}
	)
}
</script>

<template>
	<div class="inline-block">
		<Button type="tertiary" size="xs" :label="ctrans('Mark paid')" @click="open">
			<template #icon>
				<FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" />
			</template>
		</Button>

		<Dialog v-model:visible="isOpen" modal :header="ctrans('Mark :reference paid', { reference: invoice.reference })" :style="{ width: '24rem', maxWidth: 'calc(100vw - 2rem)' }">
			<div class="space-y-3 text-left">
				<p class="text-sm text-gray-700">{{ invoice.type }} · {{ locale.currencyFormat(invoice.currency_code, invoice.amount) }}</p>
				<label class="block text-sm">
					<span class="text-gray-600">{{ ctrans("Paid on") }} <span class="text-red-500">*</span></span>
					<DatePicker v-model="paidAt" dateFormat="dd/mm/yy" :maxDate="new Date()" :manualInput="false" showIcon iconDisplay="input" class="mt-1 w-full" :class="fieldFocusClass" />
				</label>
				<div class="block text-sm">
					<span class="text-gray-600">{{ ctrans("Payment proof (optional)") }}</span>
					<div class="mt-1">
						<FileUpload mode="basic" :auto="false" customUpload accept=".pdf,image/*" :maxFileSize="20000000" :chooseLabel="ctrans('Choose file')" :pt="chooseFilePt" @select="(event: { files: File[] }) => (proof = event.files[0] ?? null)">
							<template #chooseicon>
								<FontAwesomeIcon icon="fal fa-paperclip" class="text-gray-500" fixed-width aria-hidden="true" />
							</template>
						</FileUpload>
					</div>
				</div>
				<p v-if="error" class="text-xs text-red-600">{{ error }}</p>
			</div>
			<template #footer>
				<div class="flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
						<template #icon>
							<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
					<Button type="tertiary" full :label="ctrans('Mark paid')" :loading="saving" @click="save">
						<template #icon>
							<FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</template>
		</Dialog>
	</div>
</template>

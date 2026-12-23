<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 22 Dec 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { useForm } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"

const props = defineProps<{
	shipment: {
		id: number
		name: string
		shipper_id?: number
		tracking: string
	}
	shippersRoute: routeType
}>()

const emits = defineEmits<{
	(e: "close"): void
	(e: "saved"): void
}>()

const form = useForm({ shipper_id: props.shipment.shipper_id, tracking: props.shipment.tracking })

const shippers = ref([{ value: props.shipment.shipper_id, label: props.shipment.name }])
const isLoadingShippers = ref(true)
const shippersError = ref<string | null>(null)

onMounted(async () => {
	try {
		const response = await axios.get(route(props.shippersRoute.name, props.shippersRoute.parameters), { params: { perPage: 500 } })
		const others = response.data.data
			.filter((shipper) => !shipper.api_shipper && shipper.id !== props.shipment.shipper_id)
			.map((shipper) => ({ value: shipper.id, label: shipper.name }))
		shippers.value = [...shippers.value, ...others]
	} catch {
		shippersError.value = ctrans("Failed to retrieve shipper list")
	} finally {
		isLoadingShippers.value = false
	}
})

const canSave = computed(() => !!form.shipper_id && !!form.tracking?.trim() && form.isDirty)
const errorMessages = computed(() => [...new Set(Object.values(form.errors))])

const onSave = () => {
	form.patch(route("grp.models.shipment.tracking.correct", { shipment: props.shipment.id }), {
		preserveScroll: true,
		onSuccess: () => {
			emits("saved")
			emits("close")
		},
	})
}
</script>

<template>
	<Modal :isOpen="true" width="w-full max-w-md" @onClose="emits('close')">
		<div class="text-sm font-semibold text-gray-600">{{ ctrans("Correct tracking") }}</div>

		<div class="mt-4 space-y-4">
			<div>
				<div class="mb-1 text-sm text-gray-700">{{ ctrans("Carrier") }} <span class="text-red-500">*</span></div>
				<PureMultiselect
					v-model="form.shipper_id"
					:options="shippers"
					:isLoading="isLoadingShippers"
					searchable
					required />
				<p v-if="shippersError" class="mt-1 text-xs text-red-600">{{ shippersError }}</p>
			</div>

			<div>
				<label for="correct-tracking-number" class="mb-1 block text-sm text-gray-700">
					{{ ctrans("Tracking number") }} <span class="text-red-500">*</span>
				</label>
				<PureInput v-model="form.tracking" inputName="correct-tracking-number" />
			</div>

			<p class="text-xs text-gray-500">{{ ctrans("The customer gets the dispatch email again with these details.") }}</p>
			<p v-for="message in errorMessages" :key="message" class="text-xs text-red-600">{{ message }}</p>
		</div>

		<div class="mt-5 flex w-full gap-2">
			<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emits('close')">
				<template #icon>
					<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
				</template>
			</Button>
			<Button type="primary" full :label="ctrans('Save and email the customer')" :loading="form.processing" :disabled="!canSave" @click="onSave">
				<template #icon>
					<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
				</template>
			</Button>
		</div>
	</Modal>
</template>

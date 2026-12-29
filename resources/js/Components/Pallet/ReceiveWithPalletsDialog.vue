<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

const props = defineProps<{
	visible: boolean
	header: string
	submitLabel: string
	action: routeType & { method?: string }
	palletTypes: { id: number; code: string; name: string }[]
	required: boolean
}>()

const emit = defineEmits<{
	(e: "close"): void
}>()

const quantities = ref<Record<number, number | null>>({})
const errors = ref<string[]>([])
const isLoading = ref(false)

watch(() => props.visible, (visible) => {
	if (visible) {
		quantities.value = Object.fromEntries(props.palletTypes.map((type) => [type.id, null]))
		errors.value = []
	}
})

const pallets = computed(() => props.palletTypes.map((type) => ({ org_stock_id: type.id, quantity: quantities.value[type.id] ?? 0 })))

const submit = () => {
	if (props.required && props.palletTypes.some((type) => quantities.value[type.id] === null || quantities.value[type.id] === undefined)) {
		errors.value = [ctrans("Enter the pallets used for each type, 0 if none.")]
		return
	}
	const method = (props.action.method ?? "post") as "post" | "patch"
	router[method](route(props.action.name, props.action.parameters), { pallets: pallets.value }, {
		onStart: () => { isLoading.value = true },
		onFinish: () => { isLoading.value = false },
		onSuccess: () => emit("close"),
		onError: (formErrors: Record<string, string>) => { errors.value = Object.values(formErrors) },
	})
}
</script>

<template>
	<Dialog
		:visible="visible"
		modal
		:header="header"
		:style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
		:draggable="false"
		@update:visible="(value: boolean) => { if (!value) emit('close') }"
	>
		<div class="flex flex-col gap-3">
			<div class="text-sm font-medium text-gray-700">
				{{ ctrans("Pallets used for storage") }}
				<span v-if="required" class="text-red-500">*</span>
			</div>
			<div v-for="type in palletTypes" :key="type.id" class="flex items-center justify-between gap-3">
				<label :for="`receive-pallets-${type.id}`" class="min-w-0 truncate text-sm text-gray-600">
					<span class="whitespace-nowrap font-medium">{{ type.code }}</span> · {{ type.name }}
				</label>
				<InputNumber
					v-model="quantities[type.id]"
					:inputId="`receive-pallets-${type.id}`"
					:min="0"
					:useGrouping="false"
					inputClass="!w-20 !text-center"
					@input="(event: InputNumberInputEvent) => (quantities[type.id] = typeof event.value === 'number' ? event.value : null)"
				/>
			</div>
			<div v-if="errors.length" class="text-xs text-red-500">
				<div v-for="(error, index) in errors" :key="index">{{ error }}</div>
			</div>
			<div class="mt-2 flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="emit('close')">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full :loading="isLoading" :label="submitLabel" @click="submit">
					<template #icon>
						<FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</div>
	</Dialog>
</template>

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputText from "@/Components/Pure/InputText.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBuilding, faUser, faEnvelope, faPhone, faTimes, faCheck, faPencil } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

type Recipient = {
	company_name: string | null
	contact_name: string | null
	email: string | null
	phone: string | null
	is_editable: boolean
}

const props = defineProps<{
	recipient: Recipient
	updateRoute: routeType
}>()

const fields = [
	{ key: "company_name", label: ctrans("Company"), icon: faBuilding, type: "text" },
	{ key: "contact_name", label: ctrans("Contact name"), icon: faUser, type: "text" },
	{ key: "email", label: ctrans("Email for tracking"), icon: faEnvelope, type: "email" },
	{ key: "phone", label: ctrans("Phone"), icon: faPhone, type: "tel" },
] as const

const isEmpty = computed(() => fields.every((field) => !props.recipient?.[field.key]))

const visible = ref(false)
const isSaving = ref(false)
const errors = ref<Record<string, string>>({})
const form = ref<Record<string, string>>({})

const open = () => {
	form.value = Object.fromEntries(fields.map((field) => [field.key, props.recipient?.[field.key] ?? ""]))
	errors.value = {}
	visible.value = true
}

const submit = () => {
	router.patch(
		route(props.updateRoute.name, props.updateRoute.parameters),
		{ recipient: form.value },
		{
			preserveScroll: true,
			onStart: () => (isSaving.value = true),
			onFinish: () => (isSaving.value = false),
			onSuccess: () => (visible.value = false),
			onError: (formErrors) => (errors.value = formErrors),
		}
	)
}
</script>

<template>
	<div class="text-xs text-gray-500">
		<div class="flex items-center gap-x-2">
			<span>{{ ctrans("Recipient") }}:</span>
			<button v-if="recipient?.is_editable" type="button" class="flex items-center gap-x-1 text-gray-500 hover:text-gray-700 hover:underline" @click="open">
				<FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
				{{ isEmpty ? ctrans("Add") : ctrans("Edit") }}
			</button>
		</div>
		<div v-if="!isEmpty" class="mt-1 space-y-0.5 px-2.5 py-2 ring-1 ring-gray-300 rounded bg-gray-50">
			<template v-for="field in fields" :key="field.key">
				<div v-if="recipient[field.key]" class="flex items-center gap-x-2 break-all">
					<FontAwesomeIcon :icon="field.icon" class="text-gray-400" fixed-width aria-hidden="true" />
					<span>{{ recipient[field.key] }}</span>
				</div>
			</template>
		</div>
		<div v-else class="mt-1 text-gray-400">
			{{ ctrans("Who receives the parcel, for the courier label and tracking emails") }}
		</div>

		<Dialog v-model:visible="visible" modal :header="ctrans('Recipient')" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
			<div class="space-y-3">
				<label v-for="field in fields" :key="field.key" class="block">
					<span class="mb-1 block text-xs font-medium text-gray-600">{{ ctrans(field.label) }}</span>
					<InputText v-model="form[field.key]" :type="field.type" size="small" class="w-full" :invalid="!!errors[`recipient.${field.key}`]" />
					<p v-if="errors[`recipient.${field.key}`]" class="mt-1 text-xs text-red-500">{{ errors[`recipient.${field.key}`] }}</p>
				</label>
			</div>

			<template #footer>
				<div class="flex w-full gap-2">
					<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
						<template #icon>
							<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
						</template>
					</Button>
					<Button type="primary" full :label="ctrans('Save')" :loading="isSaving" @click="submit">
						<template #icon>
							<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
						</template>
					</Button>
				</div>
			</template>
		</Dialog>
	</div>
</template>

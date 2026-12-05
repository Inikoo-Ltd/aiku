<!--
    * Author: Raul Perusquia <raul@inikoo.com>
    * Created: Sat, 05 Dec 2026 19:15:00 Malaysia Time, Kuala Lumpur, Malaysia
    * Copyright (c) 2026, Raul A Perusquia Flores
-->

<script setup lang="ts">
import { nextTick, ref } from "vue"
import { router } from "@inertiajs/vue3"
import InputText from "primevue/inputtext"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPencil, faPlus, faCheck, faTimes } from "@fal"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"

library.add(faPencil, faPlus, faCheck, faTimes)

const props = defineProps<{
	description: string | null
	canEdit: boolean
	updateRoute: routeType
	inHeader?: boolean
}>()

const isEditing = ref(false)
const draft = ref("")
const isSaving = ref(false)
const errorMessage = ref<string | null>(null)
const inputElement = ref<InstanceType<typeof InputText> | null>(null)

const startEditing = async () => {
	draft.value = props.description ?? ""
	errorMessage.value = null
	isEditing.value = true
	await nextTick()
	;(inputElement.value as unknown as { $el: HTMLInputElement } | null)?.$el?.focus()
}

const save = () => {
	isSaving.value = true
	router.patch(route(props.updateRoute.name, props.updateRoute.parameters), { description: draft.value.trim() || null }, {
		preserveScroll: true,
		onSuccess: () => { isEditing.value = false },
		onError: (errors) => { errorMessage.value = errors.description ?? ctrans("Could not save the description") },
		onFinish: () => { isSaving.value = false },
	})
}

defineExpose({ startEditing })
</script>

<template>
	<div v-if="isEditing" class="flex flex-wrap items-center gap-1 text-xs" :class="inHeader ? 'w-[32rem] max-w-[70vw] font-normal tracking-normal' : 'mt-2'">
		<InputText
			ref="inputElement"
			v-model="draft"
			size="small"
			maxlength="255"
			class="min-w-0 flex-1"
			:placeholder="ctrans('e.g. Special order for a customer')"
			@keydown.enter="save"
			@keydown.esc="isEditing = false"
		/>
		<div class="flex gap-1">
			<Button type="primary" size="xs" :label="ctrans('Save')" :loading="isSaving" @click="save">
				<template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
			</Button>
			<Button type="tertiary" size="xs" :label="ctrans('Cancel')" @click="isEditing = false">
				<template #icon><FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" /></template>
			</Button>
		</div>
		<p v-if="errorMessage" class="basis-full text-red-600">{{ errorMessage }}</p>
	</div>
	<div v-else-if="description" class="group" :class="inHeader ? 'max-w-[60vw] whitespace-nowrap font-normal tracking-normal' : 'mt-2'" v-tooltip="ctrans('Seen by your team and the agent, never by the supplier')">
		<div v-if="!inHeader" class="text-xs text-gray-500">{{ ctrans("Description") }}</div>
		<div class="flex items-start gap-1" :class="inHeader ? 'text-xs leading-4 text-gray-600' : 'text-sm text-gray-700'">
			<span class="min-w-0" :class="inHeader ? 'truncate' : 'break-words'">{{ description }}</span>
			<button v-if="canEdit" type="button" class="shrink-0 text-gray-400 opacity-0 hover:text-[var(--app-accent)] focus:opacity-100 group-hover:opacity-100" :aria-label="ctrans('Edit description')" @click="startEditing">
				<FontAwesomeIcon icon="fal fa-pencil" class="text-xs" fixed-width aria-hidden="true" />
			</button>
		</div>
	</div>
	<button v-else-if="canEdit && !inHeader" type="button" class="flex items-center gap-1 text-xs font-normal tracking-normal text-gray-500 hover:text-[var(--app-accent)]" :class="inHeader ? '' : 'mt-2'" v-tooltip="ctrans('A short description to tell this order apart, seen by your team and the agent, never by the supplier')" @click="startEditing">
		<FontAwesomeIcon icon="fal fa-plus" fixed-width aria-hidden="true" />
		{{ ctrans("Add description") }}
	</button>
</template>

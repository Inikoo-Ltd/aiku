<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Select from "@/Components/Pure/Select.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTrash, faUserShield, faPlus, faCheck, faTimes } from "@fal"

library.add(faTrash, faUserShield, faPlus)

const props = defineProps<{
	pageHead: PageHeadingTypes
	title: string
	data: any
	employeeOptions: {
		value: number
		label: string
		email?: string | null
		employee_id: number
	}[]
	departmentOptions: { label: string; value: string }[]
}>()

const showCreateModal = ref(false)

const levelOptions = computed(() => [1, 2, 3, 4, 5].map((level) => ({ value: level, label: ctrans("Level :level", { level }) })))

const departmentLabel = (department: string | null) =>
	props.departmentOptions.find((option) => option.value === department)?.label ?? department

const form = useForm<{
	user_id: number | null
	sequence_number: number
	department: string | null
	description: string | null
}>({
	user_id: null,
	sequence_number: 1,
	department: null,
	description: null,
})

const resetForm = () => {
	form.reset()
	form.clearErrors()
}

const openModal = () => {
	resetForm()
	showCreateModal.value = true
}

const submit = () => {
	form.post(route("grp.org.hr.leave_approvers.store", route().params), {
		preserveScroll: true,
		onSuccess: () => {
			resetForm()
			showCreateModal.value = false
		},
	})
}
</script>

<template>
	<Head :title="capitalize(title)" />

	<PageHeading :data="pageHead">
		<template #button-leave-approver="{ action }">
			<Button
				:icon="action.icon"
				:label="action.label"
				:style="action.style"
				@click="openModal" />
		</template>
	</PageHeading>

	<Table :resource="data" class="mt-5">
		<template #cell(user_contact_name)="{ item }">
			<span class="font-medium text-gray-900">{{ item.user_contact_name || "-" }}</span>
		</template>

		<template #cell(user_email)="{ item }">
			<span class="text-gray-600">{{ item.user_email || "-" }}</span>
		</template>

		<template #cell(department)="{ item }">
			<span v-if="item.department">{{ departmentLabel(item.department) }}</span>
			<span v-else class="text-gray-500">{{ ctrans("All departments") }}</span>
		</template>

		<template #cell(sequence_number)="{ item }">
			<div class="flex justify-end">
				<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-700 whitespace-nowrap">
					{{ ctrans("Level :level", { level: item.sequence_number }) }}
				</span>
			</div>
		</template>

		<template #cell(action)="{ item }">
			<div class="flex justify-end gap-2">
				<ModalConfirmationDelete
					:routeDelete="{
						name: 'grp.org.hr.leave_approvers.delete',
						parameters: {
							...route().params,
							leaveApprover: item.id,
						},
					}"
					:isFullLoading="false"
					:title="ctrans('Are you sure you want to delete this leave approver?')"
					:description="ctrans('They will no longer be asked about leave requests. You can add them again later.')"
					:noLabel="ctrans('Delete')"
					noIcon="fal fa-trash">
					<template #default="{ changeModel }">
						<Button type="tertiary" size="xs" :label="ctrans('Delete')" @click="changeModel()">
							<template #icon>
								<FontAwesomeIcon :icon="faTrash" class="text-red-500" fixed-width aria-hidden="true" />
							</template>
						</Button>
					</template>
				</ModalConfirmationDelete>
			</div>
		</template>
	</Table>

	<Dialog v-model:visible="showCreateModal" modal :header="ctrans('New leave approver')" :style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
		<form class="space-y-4" @submit.prevent="submit">
			<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
				<div>
					<label class="block text-sm font-medium text-gray-700">
						{{ ctrans("Employee") }} <span class="text-red-500">*</span>
					</label>
					<Select v-model="form.user_id" :options="employeeOptions" optionLabel="label" optionValue="value" filter autoFilterFocus :filterFields="['label', 'email']" :placeholder="ctrans('Select employee...')" class="mt-1 w-full" @update:modelValue="() => form.clearErrors('user_id')">
						<template #option="{ option }">
							<div class="truncate">
								{{ option.label }}
								<span v-if="option.email" class="text-sm text-gray-400">({{ option.email }})</span>
							</div>
						</template>
					</Select>
					<div v-if="form.errors.user_id" class="mt-1 text-xs text-red-600">
						{{ form.errors.user_id }}
					</div>
				</div>

				<div>
					<label class="block text-sm font-medium text-gray-700">
						{{ ctrans("Level") }} <span class="text-red-500">*</span>
					</label>
					<Select v-model="form.sequence_number" :options="levelOptions" optionLabel="label" optionValue="value" class="mt-1 w-full" />
					<p class="mt-1 text-xs text-gray-500">
						{{ ctrans("Level 1 is asked first. Higher levels are backups, asked when nobody at the level before is available. One approval settles a request, from any level.") }}
					</p>
					<div v-if="form.errors.sequence_number" class="mt-1 text-xs text-red-600">
						{{ form.errors.sequence_number }}
					</div>
				</div>
			</div>

			<div>
				<label class="block text-sm font-medium text-gray-700">
					{{ ctrans("Department") }}
				</label>
				<Select v-model="form.department" :options="departmentOptions" optionLabel="label" optionValue="value" showClear filter autoFilterFocus :placeholder="ctrans('All departments')" class="mt-1 w-full" />
				<p class="mt-1 text-xs text-gray-500">
					{{ ctrans("Requests go to the approver of the employee's department. Leave it empty for someone who can approve every department: they are only told when a department has no approver of its own, or that approver is on leave.") }}
				</p>
				<div v-if="form.errors.department" class="mt-1 text-xs text-red-600">
					{{ form.errors.department }}
				</div>
			</div>

			<div>
				<label class="block text-sm font-medium text-gray-700">
					{{ ctrans("Description") }}
				</label>
				<Textarea v-model="form.description" rows="3" class="mt-1 w-full" />
				<div v-if="form.errors.description" class="mt-1 text-xs text-red-600">
					{{ form.errors.description }}
				</div>
			</div>
		</form>

		<template #footer>
			<div class="flex w-full gap-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="showCreateModal = false">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full :label="ctrans('Save')" :loading="form.processing" :disabled="!form.user_id" @click="submit">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</template>
	</Dialog>
</template>

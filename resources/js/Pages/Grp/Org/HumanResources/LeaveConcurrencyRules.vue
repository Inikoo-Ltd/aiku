<script setup lang="ts">
import { Head, useForm } from "@inertiajs/vue3"
import { computed, ref, watch } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Modal from "@/Components/Utils/Modal.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Select from "@/Components/Pure/Select.vue"
import InputText from "primevue/inputtext"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Checkbox from "primevue/checkbox"
import { checkboxAccentClass, fieldFocusClass, inputFocusClass } from "@/Composables/useHrFormControls"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { ctrans } from "@/Composables/useTrans"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTrash, faProjectDiagram } from "@fal"

library.add(faTrash, faProjectDiagram)

const props = defineProps<{
	pageHead: PageHeadingTypes
	title: string
	data: any
	employees: { value: number; label: string }[]
	jobPositions: { value: number; label: string }[]
	jobPositionEmployees: Record<number, string[]>
	ruleTypeOptions: { value: string; label: string }[]
	targetTypeOptions: { value: string; label: string }[]
	roleOptions: { value: string; label: string }[]
}>()

const showCreateModal = ref(false)
const isEditMode = ref(false)
const editingLeaveConcurrencyRuleId = ref<number | null>(null)
const showTargetModal = ref(false)
const editingLeaveConcurrencyRuleIdForTargets = ref<number | null>(null)
const targetError = ref<string | null>(null)

const form = useForm<{
	name: string
	rule_type: string
	limit: number | null
	max_overlap_days: number | null
	is_active: boolean
}>({
	name: "",
	rule_type: "quota",
	limit: 1,
	max_overlap_days: 0,
	is_active: true,
})

const targetForm = useForm<{
	target_type: string
	target_id: number | null
	role: string | null
}>({
	target_type: "Employee",
	target_id: null,
	role: null,
})

const resetForm = () => {
	form.reset()
	form.clearErrors()
	isEditMode.value = false
	editingLeaveConcurrencyRuleId.value = null
}

const resetTargetForm = () => {
	targetForm.reset()
	targetForm.clearErrors()
	showTargetModal.value = false
	editingLeaveConcurrencyRuleIdForTargets.value = null
}

const resetTargetFields = () => {
	targetForm.reset()
	targetForm.clearErrors()
	targetError.value = null
}

const openModal = () => {
	resetForm()
	showCreateModal.value = true
}

const openEdit = (row: any) => {
	form.reset()
	form.clearErrors()
	isEditMode.value = true
	editingLeaveConcurrencyRuleId.value = row.id ?? null

	form.name = row.name ?? ""
	form.rule_type = row.rule_type ?? "quota"
	form.limit = row.limit ?? 1
	form.max_overlap_days = row.max_overlap_days ?? 0
	form.is_active = Boolean(row.is_active)

	showCreateModal.value = true
}

const openTargetModal = (row: any) => {
	resetTargetFields()
	editingLeaveConcurrencyRuleIdForTargets.value = row.id ?? null
	showTargetModal.value = true
}

watch(
	() => targetForm.target_type,
	() => {
		targetForm.target_id = null
		targetForm.clearErrors("target_id")
		targetError.value = null
	}
)

const closeModal = () => {
	showCreateModal.value = false
	resetForm()
}

const submit = () => {
	if (isEditMode.value && editingLeaveConcurrencyRuleId.value) {
		form.patch(
			route("grp.org.hr.leave_concurrency_rules.update", {
				...route().params,
				leaveConcurrencyRule: editingLeaveConcurrencyRuleId.value,
			}),
			{
				preserveScroll: true,
				onSuccess: () => {
					showCreateModal.value = false
					resetForm()
				},
			}
		)
	} else {
		form.post(route("grp.org.hr.leave_concurrency_rules.store", route().params), {
			preserveScroll: true,
			onSuccess: () => {
				resetForm()
				showCreateModal.value = false
			},
		})
	}
}

const submitTarget = () => {
	if (editingLeaveConcurrencyRuleIdForTargets.value) {
		targetError.value = null
		targetForm.post(
			route("grp.org.hr.leave_concurrency_rules.targets.store", {
				...route().params,
				leaveConcurrencyRule: editingLeaveConcurrencyRuleIdForTargets.value,
			}),
			{
				preserveScroll: true,
				onSuccess: () => {
					resetTargetFields()
				},
				onError: (errors) => {
					const firstError = Object.values(errors)[0]
					const message = Array.isArray(firstError)
						? firstError[0]
						: firstError ?? ctrans("Target not found.")

					targetError.value = String(message)
				},
			}
		)
	}
}

const deleteTarget = (leaveConcurrencyRuleId: number, targetId: number) => {
	targetForm.delete(
		route("grp.org.hr.leave_concurrency_rules.targets.delete", {
			...route().params,
			leaveConcurrencyRule: leaveConcurrencyRuleId,
			leaveConcurrencyTarget: targetId,
		}),
		{
			preserveScroll: true,
		}
	)
}

const editingRuleForTargets = computed(() =>
	props.data.data.find((rule: any) => rule.id === editingLeaveConcurrencyRuleIdForTargets.value)
)

const targetOptions = computed(() =>
	targetForm.target_type === "JobPosition" ? props.jobPositions : props.employees
)

const targetPlaceholder = computed(() =>
	targetForm.target_type === "JobPosition" ? ctrans("Select job position") : ctrans("Select employee")
)

const targetTypeLabel = (targetType: string): string =>
	props.targetTypeOptions.find((option) => option.value === targetType)?.label ?? targetType

const roleLabel = (role: string): string =>
	props.roleOptions.find((option) => option.value === role)?.label ?? role

const modalTitle = computed(() =>
	isEditMode.value ? ctrans("Edit leave concurrency rule") : ctrans("Create leave concurrency rule")
)
</script>

<template>
	<Head :title="capitalize(title)" />

	<PageHeading :data="pageHead">
		<template #button-leave-concurrency-rule="{ action }">
			<Button
				:icon="action.icon"
				:label="action.label"
				:style="action.style"
				@click="openModal" />
		</template>
	</PageHeading>

	<Table :resource="data" class="mt-5">
		<template #cell(targets)="{ item }">
			<div v-if="item.targets && item.targets.length > 0" class="flex flex-wrap gap-1">
				<span
					v-for="target in item.targets.slice(0, 3)"
					:key="target.id"
					class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]">
					{{ target.target_type === "Employee" ? employees.find((e) => e.value === target.target_id)?.label ?? target.target_id : jobPositions.find((j) => j.value === target.target_id)?.label ?? target.target_id }}
					<span v-if="target.role" class="ml-1 text-[var(--app-accent)]">({{ roleLabel(target.role) }})</span>
				</span>
				<span
					v-if="item.targets.length > 3"
					class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-800">
					+{{ item.targets.length - 3 }}
				</span>
			</div>
			<span v-else class="text-gray-400 text-sm">{{ ctrans("No targets") }}</span>
		</template>
		<template #cell(action)="{ item }">
			<div class="flex justify-end gap-2">
				<Button
					type="secondary"
					:label="ctrans('Edit')"
					icon="fal fa-pencil"
					size="xs"
					v-tooltip="ctrans('Edit leave concurrency rule')"
					@click="openEdit(item)" />
				<Button
					type="secondary"
					:label="ctrans('Targets')"
					icon="fal fa-users"
					size="xs"
					v-tooltip="ctrans('Manage targets')"
					@click="openTargetModal(item)" />
				<ModalConfirmationDelete
					:routeDelete="{
						name: 'grp.org.hr.leave_concurrency_rules.delete',
						parameters: {
							...route().params,
							leaveConcurrencyRule: item.id,
						},
					}"
					:isFullLoading="false"
					:title="ctrans('Are you sure you want to delete this leave concurrency rule?')"
					:noLabel="ctrans('Delete')"
					noIcon="fal fa-trash">
					<template #default="{ changeModel }">
						<Button
							type="negative"
							:label="ctrans('Delete')"
							:icon="faTrash"
							size="xs"
							v-tooltip="ctrans('Delete leave concurrency rule')"
							@click="changeModel()" />
					</template>
				</ModalConfirmationDelete>
			</div>
		</template>
	</Table>

	<Modal :isOpen="showCreateModal" @onClose="closeModal" width="w-full max-w-2xl">
		<h2 class="text-lg font-semibold text-gray-800 mb-4">
			{{ modalTitle }}
		</h2>

		<form class="space-y-4" @submit.prevent="submit">
			<div>
				<label for="leave-concurrency-rule-name" class="mb-1 block text-sm font-medium text-gray-700">
					{{ ctrans("Name") }} <span class="text-red-500">*</span>
				</label>
				<InputText
					id="leave-concurrency-rule-name"
					v-model="form.name"
					fluid
					:invalid="!!form.errors.name"
					:class="inputFocusClass" />
				<div v-if="form.errors.name" class="mt-1 text-sm text-red-600">
					{{ form.errors.name }}
				</div>
			</div>

			<div>
				<label for="leave-concurrency-rule-type" class="mb-1 block text-sm font-medium text-gray-700">
					{{ ctrans("Rule Type") }} <span class="text-red-500">*</span>
				</label>
				<Select
					v-model="form.rule_type"
					inputId="leave-concurrency-rule-type"
					:options="props.ruleTypeOptions"
					optionLabel="label"
					optionValue="value"
					fluid
					:invalid="!!form.errors.rule_type"
					:class="fieldFocusClass" />
				<div v-if="form.errors.rule_type" class="mt-1 text-sm text-red-600">
					{{ form.errors.rule_type }}
				</div>
			</div>

			<div class="grid grid-cols-1 sm:grid-cols-2 gap-4" v-if="form.rule_type === 'quota'">
				<div>
					<label for="leave-concurrency-rule-limit" class="mb-1 block text-sm font-medium text-gray-700">
						{{ ctrans("Limit") }} <span class="text-red-500">*</span>
					</label>
					<InputNumber
						v-model="form.limit"
						inputId="leave-concurrency-rule-limit"
						:min="1"
						:useGrouping="false"
						fluid
						:invalid="!!form.errors.limit"
						:class="fieldFocusClass"
						@input="(event: InputNumberInputEvent) => (form.limit = typeof event.value === 'number' ? event.value : null)" />
					<div v-if="form.errors.limit" class="mt-1 text-sm text-red-600">
						{{ form.errors.limit }}
					</div>
				</div>

				<div>
					<label for="leave-concurrency-rule-max-overlap" class="mb-1 block text-sm font-medium text-gray-700">
						{{ ctrans("Max Overlap Days") }}
					</label>
					<InputNumber
						v-model="form.max_overlap_days"
						inputId="leave-concurrency-rule-max-overlap"
						:min="0"
						:useGrouping="false"
						fluid
						:invalid="!!form.errors.max_overlap_days"
						:class="fieldFocusClass"
						@input="(event: InputNumberInputEvent) => (form.max_overlap_days = typeof event.value === 'number' ? event.value : null)" />
					<div v-if="form.errors.max_overlap_days" class="mt-1 text-sm text-red-600">
						{{ form.errors.max_overlap_days }}
					</div>
				</div>
			</div>

			<div class="flex items-center mt-6">
				<Checkbox v-model="form.is_active" inputId="is_active" binary :class="checkboxAccentClass" />
				<label for="is_active" class="ml-2 block text-sm text-gray-700">
					{{ ctrans("Active") }}
				</label>
			</div>

			<div class="mt-6 flex justify-end gap-2">
				<Button type="tertiary" @click="closeModal">
					{{ ctrans("Cancel") }}
				</Button>
				<Button type="save" :loading="form.processing" @click="submit">
					{{ ctrans("Save") }}
				</Button>
			</div>
		</form>
	</Modal>

	<Modal :isOpen="showTargetModal" @onClose="resetTargetForm" width="w-full max-w-2xl">
		<h2 class="text-lg font-semibold text-gray-800 mb-4">
			{{ ctrans("Manage Targets") }}
		</h2>

		<form class="space-y-4" @submit.prevent="submitTarget">
			<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
				<div>
					<label for="leave-concurrency-target-type" class="mb-1 block text-sm font-medium text-gray-700">
						{{ ctrans("Target Type") }} <span class="text-red-500">*</span>
					</label>
					<Select
						v-model="targetForm.target_type"
						inputId="leave-concurrency-target-type"
						:options="props.targetTypeOptions"
						optionLabel="label"
						optionValue="value"
						fluid
						:placeholder="ctrans('Select target type')"
						:invalid="!!targetForm.errors.target_type"
						:class="fieldFocusClass" />
					<div v-if="targetForm.errors.target_type" class="mt-1 text-sm text-red-600">
						{{ targetForm.errors.target_type }}
					</div>
				</div>

				<div>
					<label for="leave-concurrency-target" class="mb-1 block text-sm font-medium text-gray-700">
						{{ ctrans("Target") }} <span class="text-red-500">*</span>
					</label>
					<Select
						v-model="targetForm.target_id"
						inputId="leave-concurrency-target"
						:options="targetOptions"
						optionLabel="label"
						optionValue="value"
						filter
						fluid
						:placeholder="targetPlaceholder"
						:invalid="!!targetForm.errors.target_id"
						:class="fieldFocusClass" />
					<div v-if="targetForm.errors.target_id" class="mt-1 text-sm text-red-600">
						{{ targetForm.errors.target_id }}
					</div>
				</div>
			</div>

			<div v-if="editingRuleForTargets?.rule_type === 'dependency'">
				<label for="leave-concurrency-target-role" class="mb-1 block text-sm font-medium text-gray-700">
					{{ ctrans("Role") }}
				</label>
				<Select
					v-model="targetForm.role"
					inputId="leave-concurrency-target-role"
					:options="props.roleOptions"
					optionLabel="label"
					optionValue="value"
					showClear
					fluid
					:placeholder="ctrans('Select role')"
					:invalid="!!targetForm.errors.role"
					:class="fieldFocusClass" />
				<div v-if="targetForm.errors.role" class="mt-1 text-sm text-red-600">
					{{ targetForm.errors.role }}
				</div>
			</div>

			<p v-if="targetError" class="text-sm text-red-600">{{ targetError }}</p>

			<div class="mt-6 flex justify-end gap-2">
				<Button type="tertiary" @click="resetTargetForm">
					{{ ctrans("Finish") }}
				</Button>
				<Button type="save" :loading="targetForm.processing" @click="submitTarget">
					{{ ctrans("Add Target") }}
				</Button>
			</div>
		</form>

		<div v-if="editingLeaveConcurrencyRuleIdForTargets" class="mt-6 border-t pt-4">
			<h3 class="text-md font-semibold text-gray-700 mb-3">
				{{ ctrans("Existing Targets") }}
			</h3>
			<div class="space-y-2">
				<div
					v-for="target in editingRuleForTargets?.targets || []"
					:key="target.id"
					class="flex items-center justify-between p-3 bg-gray-50 rounded-md">
					<div>
						<span class="font-medium text-gray-700">{{ targetTypeLabel(target.target_type) }}</span>
						<span v-if="target.target_type === 'Employee'" class="ml-2 text-gray-500">
							{{
								props.employees.find((e) => e.value === target.target_id)?.label ??
								target.target_id
							}}
						</span>
						<span v-else-if="target.target_type === 'JobPosition'" class="ml-2 text-gray-500">
							{{
								props.jobPositions.find((j) => j.value === target.target_id)?.label ??
								target.target_id
							}}
							<span
								v-if="props.jobPositionEmployees[target.target_id]"
								class="text-gray-400">
								({{ props.jobPositionEmployees[target.target_id].join(", ") }})
							</span>
						</span>
						<span v-else class="ml-2 text-gray-500">ID: {{ target.target_id }}</span>
						<span
							v-if="target.role"
							class="ml-2 px-2 py-1 bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)] rounded-full text-xs">
							{{ roleLabel(target.role) }}
						</span>
					</div>
					<Button
						type="negative"
						size="xs"
						icon="fal fa-trash"
						v-tooltip="ctrans('Remove target')"
						@click="deleteTarget(editingLeaveConcurrencyRuleIdForTargets, target.id)" />
				</div>
			</div>
		</div>
	</Modal>
</template>

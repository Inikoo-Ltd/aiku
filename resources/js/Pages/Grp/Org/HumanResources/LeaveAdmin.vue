<script setup lang="ts">
import { Head, router, useForm, Link } from "@inertiajs/vue3"
import { computed, onMounted, reactive, ref, watch } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import HrRequestFilters from "@/Components/HumanResources/HrRequestFilters.vue"
import HrConfirmDialog from "@/Components/HumanResources/HrConfirmDialog.vue"
import EmployeeAvatar from "@/Components/HumanResources/EmployeeAvatar.vue"
import RejectLeaveModal from "@/Components/HumanResources/RejectLeaveModal.vue"
import LeaveCoverSelect, { type LeaveCoverOption } from "@/Components/HumanResources/LeaveCoverSelect.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Select from "primevue/select"
import Dialog from "primevue/dialog"
import DatePicker from "primevue/datepicker"
import FileUpload from "primevue/fileupload"
import { useConfirm } from "primevue/useconfirm"
import Textarea from "primevue/textarea"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { ctrans } from "@/Composables/useTrans"
import { isOnLeaveDuring } from "@/Composables/useLeaveCovers"
import { dateToIso, fieldFocusClass, inputFocusClass, isoToDate } from "@/Composables/useHrFormControls"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes, faEdit, faPaperclip, faTrash, faPlus, faChartNetwork, faUserFriends, faCalendarAlt, faFileAlt } from "@fal"

library.add(faCheck, faTimes, faEdit, faPaperclip, faTrash, faPlus, faChartNetwork, faUserFriends, faCalendarAlt, faFileAlt)

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	leaves: any
	filters?: {
		search: string
		status: string | null
		type: string | null
		from: string | null
		to: string | null
	}
	can_delete?: boolean
	type_options: Record<string, string | { label: string; category?: string }>
	status_options: Record<string, string>
	status_counts?: Record<string, number>
	can_edit_admin: boolean
	can_record: boolean
	holidays: { date: string; label: string }[]
	employee_options: Record<string, string>
	employee_job_positions: Record<string, { id: number; name: string; department: string | null }[]>
	employee_ids_with_group_access: number[]
	employee_leave_periods: Record<string, [string, string][]>
}>()

const parsedEmployeeOptions = computed(() => props.employee_options ?? {})

const employeeSelectOptions = computed(() =>
	Object.entries(parsedEmployeeOptions.value).map(([value, label]) => ({ value, label }))
)

const employeeIdsWithGroupAccess = computed(() => new Set((props.employee_ids_with_group_access ?? []).map(String)))

const coverOptionsFor = (absentEmployeeId: string | number, startDate: string, endDate: string): LeaveCoverOption[] => {
	const absentHasGroupAccess = employeeIdsWithGroupAccess.value.has(String(absentEmployeeId))
	const absentPositions = props.employee_job_positions?.[absentEmployeeId] ?? []
	const absentPositionIds = new Set(absentPositions.map((position) => position.id))
	const absentDepartments = new Set(absentPositions.map((position) => position.department).filter(Boolean))

	return employeeSelectOptions.value
		.filter((option) => option.value !== String(absentEmployeeId))
		.map((option) => {
			const positions = props.employee_job_positions?.[option.value] ?? []
			const sharedRoles = positions.filter((position) => absentPositionIds.has(position.id)).map((position) => position.name)
			const sharedDepartments = [...new Set(positions.map((position) => position.department).filter((department) => department && absentDepartments.has(department)))]

			const lacksGroupAccess = absentHasGroupAccess && !employeeIdsWithGroupAccess.value.has(option.value)
			const disabled = isOnLeaveDuring(props.employee_leave_periods?.[option.value], startDate, endDate)
			const tooltip = disabled
				? ctrans("On leave during this period")
				: lacksGroupAccess
				? ctrans("No group access: cannot reach the group-wide sections the absent employee works in")
				: sharedRoles.length
				? ctrans("Same organisation and same role: :roles", { roles: sharedRoles.join(", ") })
				: sharedDepartments.length
				? ctrans("Same organisation and same department: :departments", { departments: sharedDepartments.join(", ") })
				: null

			return { ...option, sharedRoles, sharedDepartments, lacksGroupAccess, disabled, tooltip }
		})
		.sort((a, b) => Number(a.disabled) - Number(b.disabled) || Number(a.lacksGroupAccess) - Number(b.lacksGroupAccess) || b.sharedRoles.length - a.sharedRoles.length || b.sharedDepartments.length - a.sharedDepartments.length)
}

const parsedTypeOptions = computed(() => {
	return Object.entries(props.type_options ?? {}).map(([value, data]) => ({
		value,
		label: typeof data === "string" ? data : data.label || value,
	}))
})

const holidayMap = computed<Record<string, string>>(() => {
	const map: Record<string, string> = {}
	for (const h of props.holidays ?? []) {
		map[h.date] = h.label
	}
	return map
})

const holidayDates = computed(() => (props.holidays ?? []).map((holiday) => isoToDate(holiday.date)).filter((date): date is Date => !!date))

const holidayLabel = (date: { year: number; month: number; day: number }): string | undefined =>
	holidayMap.value[`${date.year}-${String(date.month + 1).padStart(2, "0")}-${String(date.day).padStart(2, "0")}`]

const locale = useLocaleStore()
const isEditModalOpen = ref(false)
const isRecordModalOpen = ref(false)
const isRejectModalOpen = ref(false)
const isApproveModalOpen = ref(false)
const selectedLeave = ref<any>(null)
const isSubmitting = ref(false)

const editForm = useForm({
	type: "",
	start_date: "",
	end_date: "",
	is_half_day: false,
	session: "Full",
	reason: "",
	attachments: [] as File[],
	cover_employee_id: "" as string | number,
})

const recordForm = useForm({
	employee_id: "" as string | number,
	type: "",
	start_date: "",
	end_date: "",
	reason: "",
	cover_employee_id: "" as string | number,
})

watch(
	() => recordForm.employee_id,
	() => (recordForm.cover_employee_id = "")
)

const isoDateModel = (form: Record<string, any>, key: string) =>
	computed<Date | null>({
		get: () => isoToDate(form[key]),
		set: (value) => {
			form[key] = dateToIso(value)
		},
	})

const recordStartDate = isoDateModel(recordForm, "start_date")
const recordEndDate = isoDateModel(recordForm, "end_date")
const editStartDate = isoDateModel(editForm, "start_date")
const editEndDate = isoDateModel(editForm, "end_date")

watch(
	() => editForm.start_date,
	(startDate) => {
		if (editForm.is_half_day && startDate) {
			editForm.end_date = startDate
		}
	}
)

const maxEditAttachments = 5
const maxAttachmentSize = 5 * 1024 * 1024
const editFileUpload = ref<InstanceType<typeof FileUpload> | null>(null)

const onEditAttachmentsChanged = (event: { files: File[] }) => {
	editForm.attachments = [...event.files]
	editForm.clearErrors("attachments")
}

const formatFileSize = (bytes: number) => (bytes < 1024 * 1024 ? `${Math.ceil(bytes / 1024)} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`)

const fileUploadPt = {
	root: { class: "!border-0 !bg-transparent" },
	header: { class: "!p-0 !border-0 !bg-transparent" },
	content: { class: "!p-0 !pt-2 !border-0 !bg-transparent" },
}

const closeRecordModal = () => {
	isRecordModalOpen.value = false
}

const recordCoverOptions = computed(() => coverOptionsFor(recordForm.employee_id, recordForm.start_date, recordForm.end_date))

const editCoverOptions = computed(() => coverOptionsFor(selectedLeave.value?.employee_id ?? "", editForm.start_date, editForm.end_date))

const approveForm = useForm({
	cover_employee_id: "" as string | number,
})

const approveCoverOptions = computed(() =>
	coverOptionsFor(selectedLeave.value?.employee_id ?? "", selectedLeave.value?.start_date ?? "", selectedLeave.value?.end_date ?? "")
)

const openApproveModal = (leave: any) => {
	selectedLeave.value = leave
	approveForm.clearErrors()
	approveForm.cover_employee_id = leave.cover_employee_id ? String(leave.cover_employee_id) : ""
	isApproveModalOpen.value = true
}

const closeApproveModal = () => {
	isApproveModalOpen.value = false
	selectedLeave.value = null
	approveForm.clearErrors()
}

const submitApprove = () => {
	if (!selectedLeave.value) return

	approveForm.post(route("grp.org.hr.leaves.approve", { ...route().params, leave: selectedLeave.value.id }), {
		preserveScroll: true,
		onSuccess: closeApproveModal,
	})
}

const submitRecord = () => {
	recordForm.post(
		route("grp.org.hr.leaves.store", { ...route().params, employee: recordForm.employee_id }),
		{
			preserveScroll: true,
			onSuccess: () => {
				isRecordModalOpen.value = false
				recordForm.reset()
			},
		}
	)
}

const canEditLeave = (leave: any): boolean => props.can_edit_admin && ["pending", "approved"].includes(leave.status)

onMounted(() => {
	const query = new URLSearchParams(window.location.search)

	if (props.can_record && query.get("record")) {
		isRecordModalOpen.value = true
	}

	const leaveIdToEdit = query.get("edit")
	if (!leaveIdToEdit) {
		return
	}

	const urlWithoutEdit = new URL(window.location.href)
	urlWithoutEdit.searchParams.delete("edit")
	window.history.replaceState(window.history.state, "", urlWithoutEdit.toString())

	const leaveToEdit = (props.leaves?.data ?? []).find((leave: any) => String(leave.id) === leaveIdToEdit)
	if (leaveToEdit && canEditLeave(leaveToEdit)) {
		openEditModal(leaveToEdit)
	}
})

const toNumber = (value: unknown): number => {
	if (typeof value === "number") {
		return Number.isFinite(value) ? value : 0
	}

	if (typeof value === "string") {
		const parsed = Number(value)
		return Number.isFinite(parsed) ? parsed : 0
	}

	return 0
}

const approvalTotalSteps = (leave: any): number => {
	return Math.max(0, toNumber(leave.approval_total_steps))
}

const approvalCompletedSteps = (leave: any): number => {
	const total = approvalTotalSteps(leave)
	if (total === 0) {
		return 0
	}

	if (leave.status === "approved") {
		return total
	}

	return Math.min(Math.max(0, toNumber(leave.approval_completed_steps)), total)
}

const approvalProgressText = (leave: any): string => {
	const total = approvalTotalSteps(leave)
	if (total === 0) {
		return ctrans("No steps")
	}

	if (leave.status === "approved") {
		return ctrans(":steps steps completed", { steps: String(total) })
	}

	const currentStep = Math.min(
		Math.max(1, toNumber(leave.approval_current_step) || approvalCompletedSteps(leave) + 1),
		total
	)

	return ctrans("Level :current of :total", {
		current: String(currentStep),
		total: String(total),
	})
}

const openEditModal = (leave: any) => {
	selectedLeave.value = leave
	editForm.type = leave.type ?? ""
	editForm.start_date = leave.start_date ?? ""
	editForm.end_date = leave.end_date ?? ""
	editForm.is_half_day = leave.is_half_day ?? false
	editForm.session = leave.session ?? "Full"
	editForm.reason = leave.reason ?? ""
	editForm.attachments = []
	editForm.cover_employee_id = leave.cover_employee_id ? String(leave.cover_employee_id) : ""
	editForm.clearErrors()
	isEditModalOpen.value = true
}

const closeEditModal = () => {
	isEditModalOpen.value = false
	editFileUpload.value?.clear()
	editForm.reset()
	editForm.clearErrors()
	selectedLeave.value = null
}

const submitEdit = () => {
	if (!selectedLeave.value) return

	const orgId = route().params.organisation
	isSubmitting.value = true
	editForm
		.transform((data) => ({ ...data, _method: "patch" }))
		.post(
			route("grp.org.hr.leaves.admin.update", {
				organisation: orgId,
				leave: selectedLeave.value.id,
			}),
			{
				preserveScroll: true,
				forceFormData: true,
				onSuccess: closeEditModal,
				onFinish: () => {
					isSubmitting.value = false
				},
			}
		)
}

const formatDate = (date: string) => {
	return useFormatTime(date, { localeCode: locale?.language?.code, formatTime: "d MMM yyyy" })
}

const openRejectModal = (leave: any) => {
	selectedLeave.value = leave
	isRejectModalOpen.value = true
}

const closeRejectModal = () => {
	isRejectModalOpen.value = false
	selectedLeave.value = null
}

const filterState = reactive({
	status: props.filters?.status ?? "all",
	type: props.filters?.type ?? "",
	from: props.filters?.from ?? "",
	to: props.filters?.to ?? "",
})
const isLoadingList = ref(false)

const statusCount = (status: string): number => Number(props.status_counts?.[status] ?? 0)

const statusFilterOptions = computed(() => [
	{ label: ctrans("All"), value: "all", count: Number(props.status_counts?.all ?? 0) },
	{ label: ctrans("Pending"), value: "pending", dot: "bg-amber-500", count: statusCount("pending") },
	{ label: ctrans("Approved"), value: "approved", dot: "bg-green-500", count: statusCount("approved") },
	{ label: ctrans("Rejected"), value: "rejected", dot: "bg-red-500", count: statusCount("rejected") },
])

const listVisitOptions = {
	preserveState: true,
	preserveScroll: true,
	replace: true,
	only: ["leaves", "filters"],
	onStart: () => {
		isLoadingList.value = true
	},
	onFinish: () => {
		isLoadingList.value = false
	},
}

const reloadList = (extraQuery: Record<string, any> = {}) => {
	const query: Record<string, any> = { ...extraQuery }
	const search = new URLSearchParams(window.location.search).get("filter[global]")

	if (search) query.filter = { global: search }

	query.status = filterState.status
	if (filterState.type) query.type = filterState.type
	if (filterState.from && filterState.status !== "pending") query.from = filterState.from
	if (filterState.to && filterState.status !== "pending") query.to = filterState.to

	router.get(route("grp.org.hr.leaves.index", { organisation: (route().params as Record<string, any>).organisation }), query, listVisitOptions)
}

const isoDay = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

watch(
	() => filterState.status,
	(status) => {
		if (status !== "pending" && !filterState.from && !filterState.to) {
			const today = new Date()
			filterState.from = isoDay(new Date(today.getFullYear(), today.getMonth(), 1))
			filterState.to = isoDay(new Date(today.getFullYear(), today.getMonth() + 1, 0))
		}
	},
	{ flush: "sync" }
)

watch(
	() => [filterState.status, filterState.type, filterState.from, filterState.to],
	() => reloadList()
)

const statusLabel = (status: string): string => props.status_options?.[status] ?? status

const daysLabel = (leave: any): string => {
	const days = toNumber(leave.duration_days)

	return days === 1 ? ctrans("1 day") : ctrans(":days days", { days: String(days) })
}

const decidedApprovals = (leave: any): any[] => (leave.approvals ?? []).filter((approval: any) => approval.status !== "pending")

const decidedApprovers = (leave: any): string =>
	decidedApprovals(leave).map((approval) => approval.approver_name).filter(Boolean).join(", ") || leave.approver_name || ""

const confirm = useConfirm()
const deletingLeaveId = ref<number | null>(null)

const deleteLeaveMessage = (leave: any): string => {
	const details = {
		name: leave.employee_name,
		type: leave.type_label,
		from: formatDate(leave.start_date),
		to: formatDate(leave.end_date),
	}

	if (leave.status === "approved") {
		return ctrans(
			"This leave was already approved. Deleting it takes :name's :type (:from – :to) off their leave record and the leave calendar, ends any absence cover assigned to it, and returns the days it used to their leave balance.",
			details
		)
	}

	if (leave.status === "rejected") {
		return ctrans(
			"This request was already rejected. Deleting it removes :name's :type request (:from – :to), and the reason it was rejected, from their leave record. Their leave balance is not affected.",
			details
		)
	}

	return ctrans("Delete :name's :type request (:from – :to)? It has not been approved or rejected yet, and the approvers will no longer see it.", details)
}

const confirmDeleteLeave = (leave: any) => {
	confirm.require({
		group: "leave-admin",
		header: leave.status === "approved" ? ctrans("Delete approved leave") : leave.status === "rejected" ? ctrans("Delete rejected leave request") : ctrans("Delete leave request"),
		message: deleteLeaveMessage(leave),
		rejectProps: { label: ctrans("Cancel") },
		acceptProps: { label: leave.status === "pending" ? ctrans("Delete") : ctrans("Delete anyway"), severity: "danger" },
		accept: () => {
			router.delete(route("grp.org.hr.leaves.delete", { organisation: route().params.organisation, leave: leave.id }), {
				preserveScroll: true,
				preserveState: true,
				onStart: () => (deletingLeaveId.value = leave.id),
				onFinish: () => (deletingLeaveId.value = null),
			})
		},
	})
}
</script>

<template>
	<Head :title="capitalize(title)" />

	<PageHeading :data="pageHead">
		<template #other>
			<Button
				v-if="can_record"
				type="tertiary"
				:icon="faPlus"
				:label="ctrans('Record leave')"
				@click="isRecordModalOpen = true" />
		</template>
	</PageHeading>

	<Dialog
		v-model:visible="isRecordModalOpen"
		modal
		:draggable="false"
		:header="ctrans('Record leave')"
		:style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }">
		<p class="mb-4 text-sm text-gray-500">{{ ctrans("Recorded by HR on behalf of the employee, approved immediately.") }}</p>

		<form class="space-y-4" @submit.prevent="submitRecord">
			<div>
				<label for="record-leave-employee" class="mb-1 block text-sm font-medium text-gray-700">
					{{ ctrans("Employee") }} <span class="text-red-500">*</span>
				</label>
				<Select
					v-model="recordForm.employee_id"
					inputId="record-leave-employee"
					:options="employeeSelectOptions"
					optionLabel="label"
					optionValue="value"
					filter
					fluid
					:invalid="!!(recordForm.errors as Record<string, string>).employee_id"
					:placeholder="ctrans('Select employee')"
					:class="fieldFocusClass" />
				<p v-if="(recordForm.errors as Record<string, string>).employee_id" class="mt-1 text-sm text-red-500">
					{{ (recordForm.errors as Record<string, string>).employee_id }}
				</p>
			</div>

			<div>
				<label for="record-leave-type" class="mb-1 block text-sm font-medium text-gray-700">
					{{ ctrans("Leave Type") }} <span class="text-red-500">*</span>
				</label>
				<Select
					v-model="recordForm.type"
					inputId="record-leave-type"
					:options="parsedTypeOptions"
					optionLabel="label"
					optionValue="value"
					filter
					fluid
					:invalid="!!recordForm.errors.type"
					:placeholder="ctrans('Select type')"
					:class="fieldFocusClass" />
				<p v-if="recordForm.errors.type" class="mt-1 text-sm text-red-500">{{ recordForm.errors.type }}</p>
			</div>

			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label for="record-leave-start" class="mb-1 block text-sm font-medium text-gray-700">
						{{ ctrans("Start Date") }} <span class="text-red-500">*</span>
					</label>
					<DatePicker
						v-model="recordStartDate"
						inputId="record-leave-start"
						:maxDate="recordEndDate ?? undefined"
						:manualInput="false"
						:invalid="!!recordForm.errors.start_date"
						dateFormat="d M yy"
						showIcon
						iconDisplay="input"
						fluid
						:placeholder="ctrans('Select start date')"
						:class="fieldFocusClass">
						<template #date="{ date }">
							<span :title="holidayLabel(date)" :class="holidayLabel(date) ? 'text-red-500 underline decoration-dotted' : ''">{{ date.day }}</span>
						</template>
					</DatePicker>
					<p v-if="recordForm.errors.start_date" class="mt-1 text-sm text-red-500">{{ recordForm.errors.start_date }}</p>
				</div>
				<div>
					<label for="record-leave-end" class="mb-1 block text-sm font-medium text-gray-700">
						{{ ctrans("End Date") }} <span class="text-red-500">*</span>
					</label>
					<DatePicker
						v-model="recordEndDate"
						inputId="record-leave-end"
						:minDate="recordStartDate ?? undefined"
						:manualInput="false"
						:invalid="!!recordForm.errors.end_date"
						dateFormat="d M yy"
						showIcon
						iconDisplay="input"
						fluid
						:placeholder="ctrans('Select end date')"
						:class="fieldFocusClass">
						<template #date="{ date }">
							<span :title="holidayLabel(date)" :class="holidayLabel(date) ? 'text-red-500 underline decoration-dotted' : ''">{{ date.day }}</span>
						</template>
					</DatePicker>
					<p v-if="recordForm.errors.end_date" class="mt-1 text-sm text-red-500">{{ recordForm.errors.end_date }}</p>
				</div>
			</div>

			<LeaveCoverSelect
				v-model="recordForm.cover_employee_id"
				:options="recordCoverOptions"
				:error="recordForm.errors.cover_employee_id" />

			<div>
				<label for="record-leave-reason" class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("Reason") }}</label>
				<Textarea
					v-model="recordForm.reason"
					id="record-leave-reason"
					rows="2"
					autoResize
					fluid
					maxlength="1000"
					:invalid="!!recordForm.errors.reason"
					:class="inputFocusClass" />
				<p v-if="recordForm.errors.reason" class="mt-1 text-sm text-red-500">{{ recordForm.errors.reason }}</p>
			</div>

			<div class="flex justify-end gap-2 pt-2">
				<Button type="tertiary" :label="ctrans('Cancel')" @click.prevent="closeRecordModal">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="tertiary" nativeType="submit" :label="ctrans('Record leave')" :loading="recordForm.processing" :disabled="!recordForm.employee_id">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</form>
	</Dialog>

	<HrRequestFilters
		v-model:status="filterState.status"
		v-model:from="filterState.from"
		v-model:to="filterState.to"
		:loading="isLoadingList"
		:statusOptions="statusFilterOptions"
		:withSearch="false"
		:withDates="filterState.status !== 'pending'" />

	<div class="transition-opacity" :class="{ 'pointer-events-none opacity-50': isLoadingList }" :aria-busy="isLoadingList">
		<Table :resource="leaves">
			<template #cell(employee_name)="{ item: leave }">
				<span class="inline-flex items-center gap-2 whitespace-nowrap">
					<EmployeeAvatar :name="leave.employee_name" :image="leave.employee_avatar" size="xs" />
					<Link v-if="leave.employee_slug" :href="route('grp.org.hr.employees.show', [route().params.organisation, leave.employee_slug])" class="text-gray-900 hover:underline">{{ leave.employee_name }}</Link>
					<template v-else>{{ leave.employee_name }}</template>
				</span>
			</template>
			<template #cell(type_label)="{ item: leave }">
				<span class="inline-flex items-center gap-1.5 whitespace-nowrap">
					<span class="h-2 w-2 rounded-full" :style="{ backgroundColor: leave.type_color_hex }" aria-hidden="true" />
					{{ leave.type_label }}
				</span>
			</template>
			<template #cell(start_date)="{ item: leave }">
				<span class="whitespace-nowrap tabular-nums">{{ formatDate(leave.start_date) }}</span>
			</template>
			<template #cell(end_date)="{ item: leave }">
				<span class="whitespace-nowrap tabular-nums">{{ leave.end_date ? formatDate(leave.end_date) : "" }}</span>
			</template>
			<template #cell(duration_days)="{ item: leave }">
				<span class="whitespace-nowrap tabular-nums">
					{{ daysLabel(leave) }}<template v-if="leave.is_half_day"> · {{ ctrans("Half day") }}<template v-if="leave.session && leave.session !== 'Full'"> {{ leave.session }}</template></template>
				</span>
			</template>
			<template #cell(status)="{ item: leave }">
				<span
					class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium"
					:class="{
						'bg-amber-100 text-amber-800': leave.status === 'pending',
						'bg-green-100 text-green-800': leave.status === 'approved',
						'bg-red-100 text-red-800': leave.status === 'rejected',
					}"
					:title="leave.status === 'rejected' && leave.rejection_reason ? leave.rejection_reason : undefined">
					{{ statusLabel(leave.status) }}
				</span>
			</template>
			<template #cell(approval_progress)="{ item: leave }">
				<span v-if="leave.status === 'pending'" class="whitespace-nowrap text-gray-600">{{ approvalTotalSteps(leave) ? approvalProgressText(leave) : "" }}</span>
				<span v-else-if="decidedApprovers(leave)" class="whitespace-nowrap text-gray-600">{{ decidedApprovers(leave) }}</span>
			</template>
			<template #cell(cover_employee_name)="{ item: leave }">
				<span v-if="leave.cover_employee_name" class="inline-flex items-center gap-1.5 whitespace-nowrap">
					<EmployeeAvatar :name="leave.cover_employee_name" :image="leave.cover_employee_avatar" size="xs" />
					{{ leave.cover_employee_name }}
				</span>
			</template>
			<template #cell(reason)="{ item: leave }">
				<span class="flex max-w-xs items-center gap-1.5 text-gray-600">
					<span class="truncate" :title="leave.reason ?? undefined">{{ leave.reason }}</span>
					<a
						v-for="attachment in leave.attachments ?? []"
						:key="attachment.id"
						:href="attachment.url"
						target="_blank"
						rel="noopener"
						v-tooltip="attachment.name"
						class="shrink-0 text-gray-500 hover:text-gray-800">
						<FontAwesomeIcon :icon="faPaperclip" fixed-width :aria-label="attachment.name" />
					</a>
				</span>
			</template>
			<template #cell(actions)="{ item: leave }">
				<span class="inline-flex items-center gap-1 whitespace-nowrap">
					<template v-if="leave.status === 'pending'">
						<Button v-if="leave.can_approve_current_user" type="tertiary" size="xs" :tooltip="ctrans('Approve')" @click="() => openApproveModal(leave)">
							<template #icon>
								<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width :aria-label="ctrans('Approve')" />
							</template>
						</Button>
						<Button v-if="leave.can_approve_current_user" type="tertiary" size="xs" :tooltip="ctrans('Reject')" @click="() => openRejectModal(leave)">
							<template #icon>
								<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width :aria-label="ctrans('Reject')" />
							</template>
						</Button>
					</template>
					<Button v-if="canEditLeave(leave)" type="tertiary" size="xs" :tooltip="ctrans('Edit')" @click="() => openEditModal(leave)">
						<template #icon>
							<FontAwesomeIcon :icon="faEdit" class="text-gray-600" fixed-width :aria-label="ctrans('Edit')" />
						</template>
					</Button>
					<Button
						v-if="can_delete !== false"
						type="tertiary"
						size="xs"
						:tooltip="ctrans('Delete')"
						:loading="deletingLeaveId === leave.id"
						@click="() => confirmDeleteLeave(leave)">
						<template #icon>
							<FontAwesomeIcon :icon="faTrash" class="text-red-500" fixed-width :aria-label="ctrans('Delete')" />
						</template>
					</Button>
				</span>
			</template>
		</Table>
	</div>

	<Dialog
		:visible="isEditModalOpen"
		modal
		:draggable="false"
		:header="ctrans('Edit Leave Request')"
		:style="{ width: '34rem', maxWidth: 'calc(100vw - 2rem)' }"
		@update:visible="(isVisible: boolean) => !isVisible && closeEditModal()">
		<form v-if="selectedLeave" class="space-y-4" @submit.prevent="submitEdit">
			<div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-900">
				{{ selectedLeave.employee_name }}
			</div>

			<p v-if="selectedLeave.status === 'approved'" class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
				{{ ctrans("This leave is already approved. Your changes apply at once, without a new approval, and its days in the leave balance are counted again.") }}
			</p>

			<div>
				<label for="edit-leave-type" class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("Leave Type") }}</label>
				<Select
					v-model="editForm.type"
					inputId="edit-leave-type"
					:options="parsedTypeOptions"
					optionLabel="label"
					optionValue="value"
					filter
					fluid
					:invalid="!!editForm.errors.type"
					:placeholder="ctrans('Select type')"
					:class="fieldFocusClass" />
				<p v-if="editForm.errors.type" class="mt-1 text-sm text-red-500">{{ editForm.errors.type }}</p>
			</div>

			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label for="edit-leave-start" class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("Start Date") }}</label>
					<DatePicker
						v-model="editStartDate"
						inputId="edit-leave-start"
						:disabledDays="[0, 6]"
						:disabledDates="holidayDates"
						:manualInput="false"
						:invalid="!!editForm.errors.start_date"
						dateFormat="d M yy"
						showIcon
						iconDisplay="input"
						showClear
						fluid
						:placeholder="ctrans('Select start date')"
						:class="fieldFocusClass">
						<template #date="{ date }">
							<span :title="holidayLabel(date)" :class="holidayLabel(date) ? 'text-red-500 underline decoration-dotted' : ''">{{ date.day }}</span>
						</template>
					</DatePicker>
					<p v-if="editForm.errors.start_date" class="mt-1 text-sm text-red-500">{{ editForm.errors.start_date }}</p>
				</div>
				<div>
					<label for="edit-leave-end" class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("End Date") }}</label>
					<DatePicker
						v-model="editEndDate"
						inputId="edit-leave-end"
						:disabled="editForm.is_half_day"
						:minDate="editStartDate ?? undefined"
						:disabledDays="[0, 6]"
						:disabledDates="holidayDates"
						:manualInput="false"
						:invalid="!!editForm.errors.end_date"
						dateFormat="d M yy"
						showIcon
						iconDisplay="input"
						showClear
						fluid
						:placeholder="ctrans('Select end date')"
						:class="fieldFocusClass">
						<template #date="{ date }">
							<span :title="holidayLabel(date)" :class="holidayLabel(date) ? 'text-red-500 underline decoration-dotted' : ''">{{ date.day }}</span>
						</template>
					</DatePicker>
					<p v-if="editForm.errors.end_date" class="mt-1 text-sm text-red-500">{{ editForm.errors.end_date }}</p>
				</div>
			</div>

			<p v-if="editForm.is_half_day" class="text-xs text-gray-500">
				{{ ctrans("Half day leave is applied to one date only.") }}
			</p>

			<div>
				<label for="edit-leave-reason" class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("Reason") }}</label>
				<Textarea
					v-model="editForm.reason"
					id="edit-leave-reason"
					rows="3"
					autoResize
					fluid
					maxlength="1000"
					:invalid="!!editForm.errors.reason"
					:placeholder="ctrans('Enter reason...')"
					:class="inputFocusClass" />
				<p v-if="editForm.errors.reason" class="mt-1 text-sm text-red-500">{{ editForm.errors.reason }}</p>
			</div>

			<LeaveCoverSelect
				v-model="editForm.cover_employee_id"
				:options="editCoverOptions"
				:error="editForm.errors.cover_employee_id"
				:hint="ctrans('The cover gets this employee\'s permissions from approval until the leave ends')" />

			<div>
				<span class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("Attachments") }}</span>
				<div v-if="selectedLeave.attachments?.length" class="mb-2 flex flex-wrap gap-1.5">
					<a
						v-for="attachment in selectedLeave.attachments"
						:key="attachment.id"
						:href="attachment.url"
						target="_blank"
						rel="noopener"
						class="inline-flex items-center gap-1 rounded bg-[var(--app-accent-soft)] px-2 py-0.5 text-xs font-medium text-[var(--app-accent-strong)] hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]">
						<FontAwesomeIcon :icon="faPaperclip" fixed-width aria-hidden="true" />
						{{ attachment.name }}
					</a>
				</div>
				<FileUpload
					ref="editFileUpload"
					multiple
					customUpload
					accept=".pdf,.jpg,.jpeg,.png"
					:maxFileSize="maxAttachmentSize"
					:fileLimit="maxEditAttachments"
					:pt="fileUploadPt"
					@select="onEditAttachmentsChanged"
					@remove="onEditAttachmentsChanged">
					<template #header="{ chooseCallback }">
						<Button type="tertiary" :label="ctrans('Choose file')" @click.prevent="chooseCallback">
							<template #icon>
								<FontAwesomeIcon :icon="faPaperclip" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
							</template>
						</Button>
					</template>
					<template #content="{ files, removeFileCallback }">
						<ul v-if="files.length" class="divide-y divide-gray-100 rounded-lg border border-gray-200">
							<li v-for="(file, index) in files" :key="file.name + file.size" class="flex items-center gap-2 px-3 py-2 text-sm">
								<FontAwesomeIcon :icon="faFileAlt" class="text-gray-400" fixed-width aria-hidden="true" />
								<span class="truncate text-gray-900">{{ file.name }}</span>
								<span class="ml-auto shrink-0 text-xs tabular-nums text-gray-500">{{ formatFileSize(file.size) }}</span>
								<button type="button" class="shrink-0 text-gray-400 hover:text-red-500" :aria-label="ctrans('Remove')" @click="removeFileCallback(index)">
									<FontAwesomeIcon :icon="faTimes" fixed-width aria-hidden="true" />
								</button>
							</li>
						</ul>
					</template>
					<template #empty>
						<p class="rounded-lg border border-dashed border-gray-300 px-3 py-4 text-center text-xs text-gray-500">
							{{ ctrans("Drop files here, or use the button above. PDF, JPG or PNG, up to :count files of 5 MB each. New files replace the existing attachments.", { count: maxEditAttachments }) }}
						</p>
					</template>
				</FileUpload>
				<p v-if="editForm.errors.attachments" class="mt-1 text-sm text-red-500">{{ editForm.errors.attachments }}</p>
			</div>

			<div class="flex w-full gap-2 pt-2">
				<Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click.prevent="closeEditModal">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="primary" full nativeType="submit" :label="ctrans('Save')" :loading="isSubmitting">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</form>
	</Dialog>


	<Dialog
		:visible="isApproveModalOpen"
		modal
		:draggable="false"
		:header="ctrans('Approve leave')"
		:style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }"
		@update:visible="(isVisible: boolean) => !isVisible && closeApproveModal()">
		<form v-if="selectedLeave" class="space-y-4" @submit.prevent="submitApprove">
			<div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">
				<div class="font-medium text-gray-900">{{ selectedLeave.employee_name }}</div>
				<div class="tabular-nums text-gray-600">
					{{ selectedLeave.type_label }}
					<span class="text-gray-300">Â·</span>
					{{ formatDate(selectedLeave.start_date) }} – {{ formatDate(selectedLeave.end_date) }}
				</div>
			</div>

			<LeaveCoverSelect
				v-model="approveForm.cover_employee_id"
				:options="approveCoverOptions"
				:error="approveForm.errors.cover_employee_id"
				:hint="ctrans('The cover gets this employee\'s permissions from approval until the leave ends')" />

			<p v-if="(approveForm.errors as Record<string, string>).status" class="text-sm text-red-500">
				{{ (approveForm.errors as Record<string, string>).status }}
			</p>

			<div class="flex justify-end gap-2 pt-2">
				<Button type="tertiary" :label="ctrans('Cancel')" @click.prevent="closeApproveModal">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="tertiary" nativeType="submit" :label="ctrans('Yes, approve')" :loading="approveForm.processing">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</form>
	</Dialog>

	<RejectLeaveModal
		:isOpen="isRejectModalOpen"
		:leave="selectedLeave"
		:route="{
			name: 'grp.org.hr.leaves.reject',
			parameters: { ...route().params, leave: selectedLeave?.id },
		}"
		@close="closeRejectModal" />

	<HrConfirmDialog group="leave-admin" />
</template>

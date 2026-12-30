<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue"
import { Head, router, useForm, Link } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import HrRequestFilters from "@/Components/HumanResources/HrRequestFilters.vue"
import HrConfirmDialog from "@/Components/HumanResources/HrConfirmDialog.vue"
import EmployeeAvatar from "@/Components/HumanResources/EmployeeAvatar.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import { useConfirm } from "@/Composables/useConfirm"
import { notify } from "@kyvg/vue3-notification"
import { useLocaleStore } from "@/Stores/locale"
import { useFormatTime } from "@/Composables/useFormatTime"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { faCheck, faTimes, faPaperclip } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faCheck, faTimes, faPaperclip)

interface Adjustment {
	id: number
	employee_name: string
	employee_avatar: string | null
	date: string
	original_start_time_local: string | null
	original_end_time_local: string | null
	requested_start_time_local: string | null
	requested_end_time_local: string | null
	timezone: string | null
	reason: string | null
	status: string
	status_label: string
	approver_name: string | null
	approver_avatar: string | null
	approved_at: string | null
	approval_comment: string | null
	attachments: { id: number; name: string; url: string }[] | null
}

const props = defineProps<{
	title: string
	pageHead: PageHeadingTypes
	adjustments: any
	status_options: Record<string, string>
	status_counts?: Record<string, number>
	can_edit?: boolean
	filters?: {
		search: string
		status: string | null
		from: string | null
		to: string | null
	}
}>()

const locale = useLocaleStore()
const confirm = useConfirm()
const confirmGroup = "clocking-adjustments"
const processingAdjustmentId = ref<number | null>(null)
const selectedAdjustment = ref<Adjustment | null>(null)

const rejectForm = useForm({
	approval_comment: "",
})

const filterState = reactive({
	status: props.filters?.status ?? "all",
	from: props.filters?.from ?? "",
	to: props.filters?.to ?? "",
})
const isLoadingList = ref(false)

const statusFilterOptions = computed(() => [
	{ label: ctrans("All"), value: "all", count: Number(props.status_counts?.all ?? 0) },
	{ label: ctrans("Pending"), value: "pending", dot: "bg-amber-500", count: Number(props.status_counts?.pending ?? 0) },
	{ label: ctrans("Approved"), value: "approved", dot: "bg-green-500", count: Number(props.status_counts?.approved ?? 0) },
	{ label: ctrans("Rejected"), value: "rejected", dot: "bg-red-500", count: Number(props.status_counts?.rejected ?? 0) },
])


const listVisitOptions = {
	preserveState: true,
	preserveScroll: true,
	replace: true,
	only: ["adjustments", "filters"],
	onStart: () => {
		isLoadingList.value = true
	},
	onFinish: () => {
		isLoadingList.value = false
	},
}

const organisationParameter = () => (route().params as Record<string, any>).organisation

const reloadList = (extraQuery: Record<string, any> = {}) => {
	const query: Record<string, any> = { ...extraQuery }
	const search = new URLSearchParams(window.location.search).get("filter[global]")

	if (search) query.filter = { global: search }
	query.status = filterState.status
	if (filterState.from && filterState.status !== "pending") query.from = filterState.from
	if (filterState.to && filterState.status !== "pending") query.to = filterState.to

	router.get(route("grp.org.hr.adjustments.index", { organisation: organisationParameter() }), query, listVisitOptions)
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
	() => [filterState.status, filterState.from, filterState.to],
	() => reloadList()
)

const isPending = (adjustment: Adjustment): boolean => adjustment.status === "pending"

const hasRecordedTimes = (adjustment: Adjustment): boolean =>
	Boolean(adjustment.original_start_time_local || adjustment.original_end_time_local)

const requestedStart = (adjustment: Adjustment): string | null =>
	adjustment.requested_start_time_local ?? adjustment.original_start_time_local

const requestedEnd = (adjustment: Adjustment): string | null =>
	adjustment.requested_end_time_local ?? adjustment.original_end_time_local

const startChanged = (adjustment: Adjustment): boolean =>
	!!adjustment.requested_start_time_local && adjustment.requested_start_time_local !== adjustment.original_start_time_local

const endChanged = (adjustment: Adjustment): boolean =>
	!!adjustment.requested_end_time_local && adjustment.requested_end_time_local !== adjustment.original_end_time_local

const adjustmentUrl = (routeName: string, adjustment: Adjustment): string =>
	route(routeName, { organisation: organisationParameter(), adjustment: adjustment.id })

const confirmApprove = (adjustment: Adjustment) => {
	confirm.require({
		group: confirmGroup,
		header: ctrans("Approve clocking adjustment"),
		message: ctrans("Approve the clocking adjustment of :name for :date? The timesheet for that day will be changed to the requested times.", {
			name: adjustment.employee_name,
			date: useFormatTime(adjustment.date, { localeCode: locale.language.code }),
		}),
		rejectProps: { label: ctrans("Cancel") },
		acceptProps: { label: ctrans("Yes, approve") },
		accept: () => postApprove(adjustment),
	})
}

const lockedApproval = ref<Adjustment | null>(null)
const approvalLockReason = ref("")

const postApprove = (adjustment: Adjustment, lockReason?: string) => {
	router.post(
		adjustmentUrl("grp.org.hr.adjustments.approve", adjustment),
		lockReason ? { lock_reason: lockReason } : {},
		{
			preserveScroll: true,
			onStart: () => {
				processingAdjustmentId.value = adjustment.id
			},
			onSuccess: () => {
				lockedApproval.value = null
			},
			onFinish: () => {
				processingAdjustmentId.value = null
			},
			onError: (errors: Record<string, string>) => {
				if (errors?.lock_reason && !lockReason) {
					approvalLockReason.value = ""
					lockedApproval.value = adjustment
					return
				}
				notify({
					title: ctrans("Something went wrong"),
					text: errors?.payroll_lock ?? errors?.lock_reason ?? errors?.status ?? ctrans("Failed to approve the clocking adjustment"),
					type: "error",
				})
			},
		}
	)
}

const isRejectDialogVisible = computed({
	get: () => !!selectedAdjustment.value,
	set: (visible: boolean) => {
		if (!visible) {
			closeRejectDialog()
		}
	},
})

const openRejectDialog = (adjustment: Adjustment) => {
	rejectForm.reset()
	rejectForm.clearErrors()
	selectedAdjustment.value = adjustment
}

const closeRejectDialog = () => {
	selectedAdjustment.value = null
	rejectForm.reset()
	rejectForm.clearErrors()
}

const submitReject = () => {
	if (!selectedAdjustment.value) return

	rejectForm.post(adjustmentUrl("grp.org.hr.adjustments.reject", selectedAdjustment.value), {
		preserveScroll: true,
		onSuccess: closeRejectDialog,
	})
}
</script>

<template>
	<Head :title="capitalize(title)" />
	<PageHeading :data="pageHead" />

	<HrRequestFilters
		v-model:status="filterState.status"
		v-model:from="filterState.from"
		v-model:to="filterState.to"
		:loading="isLoadingList"
		:statusOptions="statusFilterOptions"
		:withSearch="false"
		:withDates="filterState.status !== 'pending'" />

	<div class="transition-opacity" :class="{ 'pointer-events-none opacity-50': isLoadingList }" :aria-busy="isLoadingList">
		<Table :resource="adjustments">
			<template #cell(employee_name)="{ item: adjustment }">
				<span class="inline-flex items-center gap-2 whitespace-nowrap">
					<EmployeeAvatar :name="adjustment.employee_name" :image="adjustment.employee_avatar" size="xs" />
					<Link v-if="adjustment.employee_slug" :href="route('grp.org.hr.employees.show', [route().params.organisation, adjustment.employee_slug])" class="text-gray-900 hover:underline">{{ adjustment.employee_name }}</Link>
					<template v-else>{{ adjustment.employee_name }}</template>
				</span>
			</template>
			<template #cell(date)="{ item: adjustment }">
				<span class="whitespace-nowrap tabular-nums">{{ useFormatTime(adjustment.date, { formatTime: "d MMM yyyy", localeCode: locale.language.code }) }}</span>
			</template>
			<template #cell(original_times)="{ item: adjustment }">
				<span class="whitespace-nowrap tabular-nums" :title="adjustment.timezone ? ctrans('Times in :timezone', { timezone: adjustment.timezone }) : undefined">
					<template v-if="hasRecordedTimes(adjustment)">{{ adjustment.original_start_time_local ?? "—" }} → {{ adjustment.original_end_time_local ?? "—" }}</template>
					<span v-else class="text-gray-400">{{ ctrans("No clockings") }}</span>
				</span>
			</template>
			<template #cell(requested_times)="{ item: adjustment }">
				<span class="whitespace-nowrap tabular-nums" :title="adjustment.timezone ? ctrans('Times in :timezone', { timezone: adjustment.timezone }) : undefined">
					<span :class="startChanged(adjustment) ? 'font-semibold text-amber-700' : ''">{{ requestedStart(adjustment) ?? "—" }}</span>
					→
					<span :class="endChanged(adjustment) ? 'font-semibold text-amber-700' : ''">{{ requestedEnd(adjustment) ?? "—" }}</span>
				</span>
			</template>
			<template #cell(status_label)="{ item: adjustment }">
				<span
					class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium"
					:class="{
						'bg-amber-100 text-amber-800': adjustment.status === 'pending',
						'bg-green-100 text-green-800': adjustment.status === 'approved',
						'bg-red-100 text-red-800': adjustment.status === 'rejected',
					}"
					:title="adjustment.approval_comment ?? undefined">
					{{ adjustment.status_label }}
				</span>
			</template>
			<template #cell(approver_name)="{ item: adjustment }">
				<span v-if="!isPending(adjustment) && adjustment.approver_name" class="inline-flex items-center gap-1.5 whitespace-nowrap">
					<EmployeeAvatar :name="adjustment.approver_name" :image="adjustment.approver_avatar" size="xs" />
					{{ adjustment.approver_name }}
				</span>
			</template>
			<template #cell(reason)="{ item: adjustment }">
				<span class="flex max-w-xs items-center gap-1.5 text-gray-600">
					<span class="truncate" :title="adjustment.reason ?? undefined">{{ adjustment.reason }}</span>
					<a
						v-for="attachment in adjustment.attachments ?? []"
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
			<template #cell(actions)="{ item: adjustment }">
				<span v-if="isPending(adjustment) && can_edit" class="inline-flex items-center gap-1 whitespace-nowrap">
					<Button type="tertiary" size="xs" :tooltip="ctrans('Approve')" :loading="processingAdjustmentId === adjustment.id" @click="() => confirmApprove(adjustment)">
						<template #icon>
							<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width :aria-label="ctrans('Approve')" />
						</template>
					</Button>
					<Button type="tertiary" size="xs" :tooltip="ctrans('Reject')" :disabled="processingAdjustmentId === adjustment.id" @click="() => openRejectDialog(adjustment)">
						<template #icon>
							<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width :aria-label="ctrans('Reject')" />
						</template>
					</Button>
				</span>
			</template>
		</Table>
	</div>

	<Dialog
		v-model:visible="isRejectDialogVisible"
		modal
		:draggable="false"
		:header="ctrans('Reject clocking adjustment')"
		:style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }">
		<form v-if="selectedAdjustment" class="space-y-4" @submit.prevent="submitReject">
			<div class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm">
				<div class="font-medium text-gray-900">{{ selectedAdjustment.employee_name }}</div>
				<div class="tabular-nums text-gray-600">
					{{ useFormatTime(selectedAdjustment.date, { localeCode: locale.language.code }) }}
					<span class="text-gray-300">·</span>
					{{ requestedStart(selectedAdjustment) ?? "—" }} → {{ requestedEnd(selectedAdjustment) ?? "—" }}
				</div>
			</div>

			<div>
				<label for="adjustment-rejection-comment" class="mb-1 block text-sm font-medium text-gray-700">
					{{ ctrans("Reason for rejection") }} <span class="text-red-500">*</span>
				</label>
				<Textarea
					v-model="rejectForm.approval_comment"
					id="adjustment-rejection-comment"
					rows="3"
					autoResize
					fluid
					maxlength="500"
					:invalid="!!rejectForm.errors.approval_comment"
					:placeholder="ctrans('Please provide a reason for rejection')"
					class="focus:!border-[var(--app-accent)]" />
				<p v-if="rejectForm.errors.approval_comment" class="mt-1 text-sm text-red-500">
					{{ rejectForm.errors.approval_comment }}
				</p>
				<p v-if="(rejectForm.errors as Record<string, string>).status" class="mt-1 text-sm text-red-500">
					{{ (rejectForm.errors as Record<string, string>).status }}
				</p>
			</div>

			<div class="flex justify-end gap-2 pt-2">
				<Button type="tertiary" :label="ctrans('Cancel')" @click.prevent="closeRejectDialog">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button
					type="tertiary"
					nativeType="submit"
					:label="ctrans('Reject request')"
					:loading="rejectForm.processing"
					:disabled="!rejectForm.approval_comment.trim()">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</form>
	</Dialog>

	<Dialog
		:visible="!!lockedApproval"
		modal
		:draggable="false"
		:header="ctrans('Locked for payroll')"
		:style="{ width: '30rem', maxWidth: 'calc(100vw - 2rem)' }"
		@update:visible="(visible: boolean) => { if (!visible) lockedApproval = null }">
		<form v-if="lockedApproval" class="space-y-4" @submit.prevent="postApprove(lockedApproval, approvalLockReason.trim())">
			<p class="text-sm text-gray-600">
				{{ ctrans("This artisan was already paid for this day. The change is recorded with your reason and paid or deducted in the next pay run.") }}
			</p>
			<div>
				<label for="adjustment-lock-reason" class="mb-1 block text-sm font-medium text-gray-700">{{ ctrans("Reason") }} <span class="text-red-500">*</span></label>
				<Textarea v-model="approvalLockReason" id="adjustment-lock-reason" rows="2" autoResize fluid maxlength="1000" class="focus:!border-[var(--app-accent)]" />
			</div>
			<div class="flex justify-end gap-2 pt-2">
				<Button type="tertiary" :label="ctrans('Cancel')" @click.prevent="lockedApproval = null">
					<template #icon>
						<FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
					</template>
				</Button>
				<Button type="tertiary" nativeType="submit" :label="ctrans('Approve')" :loading="processingAdjustmentId === lockedApproval.id" :disabled="!approvalLockReason.trim()">
					<template #icon>
						<FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" />
					</template>
				</Button>
			</div>
		</form>
	</Dialog>

	<HrConfirmDialog :group="confirmGroup" />
</template>

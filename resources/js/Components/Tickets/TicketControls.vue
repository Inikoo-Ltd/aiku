<!--
 Author Louis Perez
 Created on 14-09-2026-16h-26m
 GitHub: https://github.com/louis-perez
 Copyright 2026
-->

<script setup lang="ts">
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { computed, onBeforeUnmount, ref, watch } from "vue"
import { ticketKindIcons } from "@/Composables/useTicketKindIcons"
import { router } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { Popover, Listbox, Dialog } from "primevue"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useTicketStatusActions } from "@/Composables/useTicketStatusActions"
import Button from "@/Components/Elements/Buttons/Button.vue"
import TicketAskReporterDialog from "@/Components/Tickets/TicketAskReporterDialog.vue"
import TicketStatusNoteDialog from "@/Components/Tickets/TicketStatusNoteDialog.vue"
import TicketComposer from "@/Components/Tickets/TicketComposer.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import TicketPersonChip from "@/Components/Tickets/TicketPersonChip.vue"
import TicketQaTarget from "@/Components/Tickets/TicketQaTarget.vue"
import TicketBody from "@/Components/Tickets/TicketBody.vue"
import TicketAttachmentPreview, { attachmentIconFor, isPreviewableAttachment } from "@/Components/Tickets/TicketAttachmentPreview.vue"
import ModalConfirmation from "@/Components/Utils/ModalConfirmation.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPaperclip, faCircle, faUserCheck, faSpinner, faClock, faCheckCircle, faBan, faPlay, faPause, faStop, faCheck, faUndo, faBug, faLightbulb, faLevelUp, faCube, faQuestionCircle, faEllipsisV, faTrashAlt, faUser, faPencil, faTimes, faPlus, faPlusCircle, faExchange, faHourglassHalf, faVial, faShieldCheck, faShield, faForward, faRocket, faUserPlus, faCheckSquare, faSquare, faBooks, faDatabase, faSearch, faTasks, faCommentDots, faBellSlash, faProjectDiagram, faFlag } from "@fal"

library.add(faFlag, faProjectDiagram, faBooks, faDatabase, faSearch, faTasks, faUserPlus, faCheckSquare, faSquare, faRocket, faVial, faShieldCheck, faShield, faForward, faHourglassHalf, faPlusCircle, faExchange, faEllipsisV, faTrashAlt, faUser, faPencil, faTimes, faPlus,faPaperclip, faCircle, faUserCheck, faSpinner, faClock, faCheckCircle, faBan, faPlay, faPause, faStop, faCheck, faUndo, faBug, faLightbulb, faLevelUp, faCube, faQuestionCircle, faCommentDots, faBellSlash)

type Option<Value> = { label: string; value: Value }

const props = defineProps<{
    ticket: any
    options: {
        statuses: Option<string>[]
        priorities: Option<string>[]
        assignees: (Option<number> & { avatar?: Record<string, string> | null; is_me?: boolean })[]
        qa_users?: (Option<number> & { avatar?: Record<string, string> | null })[]
        tags: string[]
        kinds: Option<string>[]
        modules: Option<string>[]
        projects?: Option<number>[]
        milestones?: Option<number>[]
        collaborators?: (Option<number> & { avatar?: Record<string, string> | null })[]
        developers?: { username: string; name: string }[]
        mentionable?: { username: string; name: string | null; suggested?: boolean; is_customer?: boolean }[]
    }
    can_manage: boolean
    can_assign: boolean
    can_take_over?: boolean
    can_flag_confidential: boolean
    can_qa: boolean
    can_claim_qa?: boolean
    qa_held_by_another?: boolean
    can_request_qa: boolean
    is_reporter: boolean
    can_change_kind_module: boolean
    can_change_project?: boolean
    can_update?: boolean
    can_cancel_as_reporter?: boolean
    can_reopen_as_reporter?: boolean
    can_contribute?: boolean
    can_manage_collaborators?: boolean
    hideConfidential?: boolean
    routes: {
        update: { name: string; parameters: Record<string, unknown> }
        collaborators?: { name: string; parameters: Record<string, unknown> }
        project?: { name: string; parameters: Record<string, unknown> }
        deploy_comment?: { name: string; parameters: Record<string, unknown> }
    }
}>()

const emit = defineEmits<{
    (e: "updated"): void
}>()

const kindIcons = ticketKindIcons

const kindPopover = ref()
const modulePopover = ref()
const assigneePopover = ref()
const isAssigneePickerOpen = ref(false)
const isKindPickerOpen = ref(false)
const isModulePickerOpen = ref(false)
const projectPopover = ref()
const isProjectPickerOpen = ref(false)
const milestonePopover = ref()
const isMilestonePickerOpen = ref(false)
const milestoneOptions = computed(() => [{ label: ctrans("No milestone"), value: null }, ...(props.options.milestones ?? [])])
const projectOptions = computed(() => [{ label: ctrans("No project"), value: null }, ...(props.options.projects ?? [])])
const isTagPickerOpen = ref(false)

const optionLabel = (options: { label: string; value: string | number }[], value: string | number | null) => options.find((option) => option.value === value)?.label

const statusBadgeClasses: Record<string, string> = {
    gray: "bg-gray-100 text-gray-700",
    blue: "bg-blue-100 text-blue-700",
    green: "bg-green-100 text-green-700",
    amber: "bg-amber-100 text-amber-700",
    red: "bg-red-100 text-red-700",
}

const { statusActions, actionsFor, cancel, reopenAsReporter } = useTicketStatusActions()

const selectableKinds = computed(() => props.options.kinds.filter((kind) => kind.value !== "escalation"))
const canChangeKind = computed(() => props.can_change_kind_module && props.ticket.kind !== "escalation")

const newTag = ref("")
const tagOptions = computed(() => Array.from(new Set([...props.options.tags, ...props.ticket.tags])))
const tagPopover = ref()
const availableTags = computed(() => tagOptions.value.filter((tag) => !props.ticket.tags.includes(tag) && tag.includes(newTag.value.trim().toLowerCase())))
const addTypedTag = () => {
    const tag = newTag.value.trim().toLowerCase()
    if (!tag || props.ticket.tags.includes(tag)) return
    update("tags", [...props.ticket.tags, tag], "tags:add")
    newTag.value = ""
}

// Who to name: the tooltip spells out the usernames, since @ in the comment box is the only
// thing that actually reaches somebody.
const developers = computed(() => props.options?.developers ?? [])

const developersTooltip = computed(() =>
    [ctrans("Type @ in a comment and pick:"), ...developers.value.map((person) => `@${person.username} (${person.name})`)].join("\n")
)

const pendingAction = ref<string | null>(null)
const isBusy = computed(() => pendingAction.value !== null)
const isPending = (action: string) => pendingAction.value === action

const isAskReporterOpen = ref(false)
const isStatusNoteOpen = ref(false)
const statusNoteAction = ref<"resolved" | "cancelled" | "answered">("resolved")

const openAskReporter = () => {
    isAskReporterOpen.value = true
}

const openStatusNote = (status: "resolved" | "cancelled" | "answered") => {
    statusNoteAction.value = status
    isStatusNoteOpen.value = true
}

defineExpose({ reopenAsReporter: () => openStatusNote("answered") })

const runStatusAction = (status: string) => {
    if (status === "waiting") openAskReporter()
    else if (status === "resolved" || status === "cancelled" || status === "answered") openStatusNote(status)
    else update("status", status, `status:${status}`)
}

const isQaVerdictOpen = ref(false)
type QaVerdict = "passed" | "failed" | "skipped"

const qaVerdict = ref<QaVerdict>("passed")
const qaNote = ref("")
const qaImages = ref<File[]>([])
const qaError = ref("")
const isSendingVerdict = ref(false)
const qaFailureReopensTicket = ref(true)
const canQaFailureReopenTicket = computed(() => qaVerdict.value === "failed" && props.ticket.status === "resolved")

const openQaVerdict = (verdict: QaVerdict) => {
    qaVerdict.value = verdict
    qaNote.value = ""
    qaImages.value = []
    qaError.value = ""
    qaFailureReopensTicket.value = true
    isQaVerdictOpen.value = true
}

const sendQaVerdict = () => {
    router.post(
        route(props.routes.update.name, props.routes.update.parameters),
        {
            _method: "patch",
            qa_status: qaVerdict.value,
            qa_note: qaNote.value,
            images: qaImages.value,
            ...(canQaFailureReopenTicket.value ? { reopen: qaFailureReopensTicket.value } : {}),
        },
        {
            preserveScroll: true,
            forceFormData: true,
            onStart: () => {
                isSendingVerdict.value = true
                qaError.value = ""
            },
            onError: (errors) => (qaError.value = Object.values(errors)[0] ?? ""),
            onFinish: () => (isSendingVerdict.value = false),
            onSuccess: () => {
                isQaVerdictOpen.value = false
                emit("updated")
            },
        }
    )
}

const isClosed = computed(() => ["resolved", "cancelled"].includes(props.ticket.status))
const canGiveQaVerdict = computed(() => isReadyForQa.value && props.can_qa && !props.qa_held_by_another && (!props.ticket.qa_status || ["requested", "checking"].includes(props.ticket.qa_status)))
const canSkipQa = computed(() => canGiveQaVerdict.value && !props.ticket.qa_requested_at)

const qaVerdictCopy = computed(() => ({
    passed: { header: ctrans("QA passed"), prompt: ctrans("What did you check?"), placeholder: ctrans("e.g. tried it on the SK shop with three orders, all fine"), label: ctrans("Pass QA"), icon: "fal fa-shield-check", type: "primary" },
    failed: { header: ctrans("QA failed"), prompt: ctrans("What is still wrong?"), placeholder: ctrans("e.g. the total is still wrong when the order has a voucher"), label: ctrans("Fail"), icon: "fal fa-shield", type: "negative" },
    skipped: { header: ctrans("QA skipped"), prompt: ctrans("Why does this not need a QA check?"), placeholder: ctrans("e.g. copy change only, nothing to test"), label: ctrans("Skip"), icon: "fal fa-forward", type: "secondary" },
}[qaVerdict.value]))

const showQaTarget = computed(() => props.ticket.qa_status === "requested" || Boolean(props.ticket.qa_user))

const isReadyForQa = computed(() => !["open", "assigned"].includes(props.ticket.status))

const canAskQa = computed(() => isReadyForQa.value && props.can_request_qa && props.ticket.qa_status !== "requested")

// Asking for a check is a question, and a question with nothing said about what changed makes
// QA guess. The note is optional, since sometimes the ticket already says it.
const isQaRequestOpen = ref(false)
const qaRequestNote = ref("")
const qaRequestImages = ref<File[]>([])
const qaRequestUserIds = ref<number[]>([])
const toggleQaRequestUser = (userId: number) => {
    qaRequestUserIds.value = qaRequestUserIds.value.includes(userId) ? qaRequestUserIds.value.filter((id) => id !== userId) : [...qaRequestUserIds.value, userId]
}
const qaRequestError = ref("")

const openQaRequest = () => {
    qaRequestNote.value = ""
    qaRequestImages.value = []
    qaRequestUserIds.value = []
    qaRequestError.value = ""
    isQaRequestOpen.value = true
}

const askQa = () => {
    router.post(
        route(props.routes.update.name, props.routes.update.parameters),
        { _method: "patch", qa_status: "requested", qa_user_ids: qaRequestUserIds.value, qa_note: qaRequestNote.value.trim(), images: qaRequestImages.value },
        {
            preserveScroll: true,
            forceFormData: true,
            onError: (errors) => (qaRequestError.value = Object.values(errors)[0] ?? ""),
            onStart: () => {
                pendingAction.value = "qa:request"
                qaRequestError.value = ""
            },
            onFinish: () => (pendingAction.value = null),
            onSuccess: () => {
                isQaRequestOpen.value = false
                emit("updated")
            },
        }
    )
}

const collaboratorPopover = ref()
const isCollaboratorPickerOpen = ref(false)

const collaboratorCandidates = computed(() => (props.options.collaborators ?? []).filter((person) => person.value !== props.ticket.assignee_id))

const savedCollaboratorIds = computed<number[]>(() => (props.ticket.collaborators ?? []).map((collaborator: { id: number }) => collaborator.id))
const draftCollaboratorIds = ref<number[] | null>(null)
const collaboratorIds = computed<number[]>(() => draftCollaboratorIds.value ?? savedCollaboratorIds.value)
let collaboratorSaveTimer: ReturnType<typeof setTimeout> | null = null

const saveCollaborators = () => {
    if (collaboratorSaveTimer) clearTimeout(collaboratorSaveTimer)
    collaboratorSaveTimer = null
    const nextIds = draftCollaboratorIds.value
    if (!nextIds || !props.routes.collaborators) return
    const isUnchanged = nextIds.length === savedCollaboratorIds.value.length && nextIds.every((id) => savedCollaboratorIds.value.includes(id))
    if (isUnchanged) {
        draftCollaboratorIds.value = null
        return
    }
    router.patch(route(props.routes.collaborators.name, props.routes.collaborators.parameters), { collaborator_ids: nextIds }, {
        preserveScroll: true,
        onStart: () => (pendingAction.value = "collaborators"),
        onFinish: () => {
            pendingAction.value = null
            draftCollaboratorIds.value = null
        },
        onSuccess: () => emit("updated"),
    })
}

const toggleCollaborator = (userId: number) => {
    if (isPending("collaborators")) return
    const currentIds = collaboratorIds.value
    draftCollaboratorIds.value = currentIds.includes(userId) ? currentIds.filter((id) => id !== userId) : [...currentIds, userId]
    if (collaboratorSaveTimer) clearTimeout(collaboratorSaveTimer)
    collaboratorSaveTimer = setTimeout(saveCollaborators, 800)
}

const onCollaboratorPickerHide = () => {
    isCollaboratorPickerOpen.value = false
    saveCollaborators()
}

const canEditCollaborators = computed(() => !!props.can_manage_collaborators && !isClosed.value && props.ticket.status !== "pending_deploy")
const removingCollaboratorId = ref<number | null>(null)

const removeCollaborator = (userId: number) => {
    if (isPending("collaborators") || !canEditCollaborators.value) return
    removingCollaboratorId.value = userId
    draftCollaboratorIds.value = collaboratorIds.value.filter((id) => id !== userId)
    saveCollaborators()
}

watch(() => pendingAction.value, (action) => {
    if (action !== "collaborators") removingCollaboratorId.value = null
})

onBeforeUnmount(saveCollaborators)

const me = computed(() => props.options.assignees.find((engineer: any) => engineer.is_me))
const otherAssignees = computed(() => props.options.assignees.filter((engineer: any) => !engineer.is_me))

const update = (field: string, value: unknown, action: string = field) => {
    if (isBusy.value) return
    router.patch(route(props.routes.update.name, props.routes.update.parameters), { [field]: value }, {
        preserveScroll: true,
        onStart: () => (pendingAction.value = action),
        onFinish: () => (pendingAction.value = null),
        onSuccess: () => emit("updated"),
    })
}

const updateProject = (field: "ticket_project_id" | "ticket_project_milestone_id", value: number | null) => {
    if (isBusy.value || !props.routes.project) return
    router.patch(route(props.routes.project.name, props.routes.project.parameters), { [field]: value }, {
        preserveScroll: true,
        onStart: () => (pendingAction.value = field),
        onFinish: () => (pendingAction.value = null),
        onSuccess: () => emit("updated"),
    })
}

const isEditingDeployComment = ref(false)
const deployCommentDraft = ref("")
const deployCommentImages = ref<File[]>([])
const deployCommentRemovedFiles = ref<string[]>([])
const deployCommentError = ref("")

type DeployCommentFile = { ulid: string; name: string; url: string; is_image: boolean }
const keptDeployCommentFiles = computed<DeployCommentFile[]>(() => (props.ticket.deploy_comment?.files ?? []).filter((file: DeployCommentFile) => !deployCommentRemovedFiles.value.includes(file.ulid)))
const deployCommentMaxImages = computed(() => Math.max(0, 5 - keptDeployCommentFiles.value.length))

// What is actually posted (not mid-edit): shown the same way as while editing, clickable
// into the same lightbox everywhere else in a ticket uses for its attachments.
const deployFilePreviewIndex = ref<number | null>(null)
const previewableDeployFiles = computed<DeployCommentFile[]>(() => (props.ticket.deploy_comment?.files ?? []).filter(isPreviewableAttachment))

const canEditDeployComment = computed(
    () => props.can_contribute && props.ticket.status === "pending_deploy" && !!props.routes.deploy_comment
)

const startEditDeployComment = () => {
    deployCommentDraft.value = props.ticket.deploy_comment?.body ?? ""
    deployCommentImages.value = []
    deployCommentRemovedFiles.value = []
    deployCommentError.value = ""
    isEditingDeployComment.value = true
}

// Removing a file here is only sent once Save is pressed, but it is still one-way enough
// (the undo is Cancel, which throws the whole edit away) to make somebody confirm it first.
const confirmRemoveDeployFile = (ulid: string, closeModal: () => void) => {
    deployCommentRemovedFiles.value.push(ulid)
    closeModal()
}

const cancelEditDeployComment = () => {
    isEditingDeployComment.value = false
    deployCommentDraft.value = ""
}

const saveDeployComment = () => {
    if (isBusy.value || !props.routes.deploy_comment) return

    router.post(
        route(props.routes.deploy_comment.name, props.routes.deploy_comment.parameters),
        { _method: "patch", body: deployCommentDraft.value, images: deployCommentImages.value, remove_media: deployCommentRemovedFiles.value },
        {
            preserveScroll: true,
            forceFormData: true,
            onStart: () => {
                pendingAction.value = "deploy_comment"
                deployCommentError.value = ""
            },
            onError: (errors) => (deployCommentError.value = Object.values(errors)[0] ?? ""),
            onFinish: () => (pendingAction.value = null),
            onSuccess: () => {
                isEditingDeployComment.value = false
                emit("updated")
            },
        }
    )
}
</script>

<template>
    <div class="space-y-4" :class="isBusy && 'pointer-events-none'" :aria-busy="isBusy">
            <div>
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Assignee") }}</p>
                <component :is="can_assign ? 'button' : 'div'" type="button" class="flex items-center gap-2 rounded p-2 transition duration-200" :class="[can_assign && 'hover:bg-gray-100 active:!bg-gray-200', isAssigneePickerOpen && '!bg-gray-200']" @click="can_assign && assigneePopover.toggle($event)">
                    <TicketUserAvatar v-if="ticket.assignee" :name="ticket.assignee" :avatar="ticket.assignee_avatar" />
                    <span v-else class="flex h-7 w-7 items-center justify-center rounded-full bg-gray-200 text-gray-500">
                        <FontAwesomeIcon icon="fal fa-user" fixed-width />
                    </span>
                    <span :class="ticket.assignee ? 'text-gray-800' : 'text-gray-400'">{{ ticket.assignee_short || ctrans("Unassigned") }}</span>
                    <LoadingIcon v-if="isPending('assignee_id')" class="text-gray-400" />
                </component>
                <Popover v-if="can_assign" ref="assigneePopover" @show="isAssigneePickerOpen = true" @hide="isAssigneePickerOpen = false">
                    <button
                        v-if="me && me.value !== ticket.assignee_id"
                        type="button"
                        class="mb-2 flex w-full items-center gap-2 rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-sm font-medium text-gray-700 hover:border-[--app-accent-muted] hover:text-[--app-accent-strong] active:!bg-gray-50 transition duration-200"
                        @click="update('assignee_id', me.value); assigneePopover.hide()">
                        <TicketUserAvatar :name="me.label" :avatar="me.avatar" />
                        {{ ctrans("Assign to me") }}
                    </button>
                    <div class="grid grid-cols-4 gap-2">
                        <button
                            v-for="engineer in otherAssignees"
                            :key="engineer.value"
                            type="button"
                            class="flex w-16 flex-col items-center gap-1 rounded p-1 text-xs hover:bg-gray-100 active:!bg-gray-200 transition duration-200"
                            :class="engineer.value === ticket.assignee_id && 'bg-[--app-accent-soft] text-[--app-accent-strong]'"
                            @click="update('assignee_id', engineer.value); assigneePopover.hide()">
                            <TicketUserAvatar :name="engineer.label" :avatar="engineer.avatar" size="lg" />
                            <span class="w-full truncate text-center">{{ engineer.label }}</span>
                        </button>
                    </div>
                    <button v-if="can_flag_confidential && ticket.assignee_id" type="button" class="mt-2 w-full rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100 active:!bg-gray-200 transition duration-200" @click="update('assignee_id', null); assigneePopover.hide()">
                        {{ ctrans("Unassign") }}
                    </button>
                </Popover>
                <button
                    v-if="!can_assign && can_take_over && me"
                    type="button"
                    class="mt-1 flex w-full items-center gap-2 rounded-lg border border-gray-200 bg-white px-2 py-1.5 text-sm font-medium text-gray-700 hover:border-[var(--app-accent-muted)] hover:text-[var(--app-accent-strong)] active:!bg-gray-50 disabled:opacity-60 transition duration-200"
                    :disabled="isPending('assignee_id')"
                    @click="update('assignee_id', me.value)">
                    <TicketUserAvatar :name="me.label" :avatar="me.avatar" />
                    {{ ctrans("Take over") }}
                </button>
            </div>
            <div v-if="ticket.collaborators?.length || canEditCollaborators">
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Collaborators") }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <TicketPersonChip
                        v-for="collaborator in ticket.collaborators"
                        :key="collaborator.id"
                        :name="collaborator.name"
                        :short="collaborator.short"
                        :avatar="collaborator.avatar"
                        :removable="canEditCollaborators && !isCollaboratorPickerOpen && !isPending('collaborators')"
                        :removing="removingCollaboratorId === collaborator.id"
                        @remove="removeCollaborator(collaborator.id)" />
                    <button
                        v-if="canEditCollaborators"
                        v-tooltip="ctrans('Add or remove collaborators')"
                        type="button"
                        class="flex h-8 w-8 items-center justify-center rounded-full border border-dashed text-sm border-gray-300 text-gray-500 transition duration-200 hover:border-[--app-accent] hover:text-[--app-accent-strong] active:!border-[--app-accent] active:!text-[--app-accent-strong]"
                        :class="isCollaboratorPickerOpen && '!border-[--app-accent] !bg-[--app-accent-soft] !text-[--app-accent-strong]'"
                        @click="collaboratorPopover.toggle($event)">
                        <LoadingIcon v-if="isPending('collaborators')" /><FontAwesomeIcon v-else icon="fal fa-user-plus" fixed-width />
                    </button>
                </div>
                <Popover v-if="canEditCollaborators" ref="collaboratorPopover" @show="isCollaboratorPickerOpen = true" @hide="onCollaboratorPickerHide">
                    <div class="flex max-h-72 w-60 flex-col overflow-y-auto text-sm">
                        <button
                            v-for="person in collaboratorCandidates"
                            :key="person.value"
                            type="button"
                            class="flex items-center gap-2 rounded p-2 text-left transition duration-200 hover:bg-gray-100 active:!bg-gray-200"
                            @click="toggleCollaborator(person.value)">
                            <FontAwesomeIcon :icon="collaboratorIds.includes(person.value) ? 'fal fa-check-square' : 'fal fa-square'" fixed-width :class="collaboratorIds.includes(person.value) ? 'text-[--app-accent-strong]' : 'text-gray-400'" />
                            <TicketUserAvatar :name="person.label" :avatar="person.avatar" size="sm" />
                            <span class="truncate">{{ person.label }}</span>
                        </button>
                        <p v-if="!collaboratorCandidates.length" class="p-2 text-gray-400">{{ ctrans("Nobody to add") }}</p>
                    </div>
                </Popover>
            </div>
            <div v-if="can_manage || is_reporter || (ticket.qa_status || (isReadyForQa && (can_qa || canAskQa)))" class="space-y-2">
                <div v-if="can_manage || is_reporter">
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Status") }}</p>
                <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-sm font-medium" :class="statusBadgeClasses[ticket.status_icon.color]">
                            <img v-if="ticket.status === 'in_progress'" src="/art/ticket-in-progress-icon.gif" alt="" class="-my-1 h-7 w-7 rounded-full" />
                            <FontAwesomeIcon v-else :icon="ticket.status_icon.icon" fixed-width />
                            {{ ticket.status_label }}
                        </span>
                        <span v-if="ticket.status === 'waiting' && ticket.waiting_until" v-tooltip="ctrans('Cancelled if no reply by then')" class="text-xs text-gray-500">
                            <FontAwesomeIcon icon="fal fa-hourglass-half" fixed-width />
                            {{ useFormatTime(ticket.waiting_until, { formatTime: "hm" }) }}
                        </span>
                        <button
                            v-for="action in can_update ? actionsFor(statusActions, ticket) : (can_cancel_as_reporter ? [cancel] : (can_reopen_as_reporter ? [reopenAsReporter] : []))"
                            :key="action.status"
                            v-tooltip="action.label"
                            type="button"
                            class="rounded-md p-1.5 hover:bg-gray-100 active:!bg-gray-200 transition duration-200"
                            :class="action.class"
                            @click="runStatusAction(action.status)">
                            <LoadingIcon v-if="isPending(`status:${action.status}`)" /><FontAwesomeIcon v-else :icon="action.icon" fixed-width />
                        </button>
                </div>
                </div>
                <div v-if="ticket.qa_status || (isReadyForQa && (can_qa || canAskQa))">
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("QA") }}</p>
                <div class="flex flex-wrap items-center gap-2">
                        <span v-if="ticket.qa_status" v-tooltip="ticket.qa_status_icon.tooltip" class="relative inline-flex items-center">
                            <span class="inline-flex items-center gap-1.5 rounded-md py-1 pl-2 text-sm font-medium" :class="[statusBadgeClasses[ticket.qa_status_icon.color], showQaTarget ? 'pr-5' : 'pr-2']">
                                <FontAwesomeIcon :icon="ticket.qa_status_icon.icon" fixed-width />
                                {{ ticket.qa_status_label }}
                            </span>
                            <TicketQaTarget v-if="showQaTarget" class="-ml-3" :name="ticket.qa_user" :avatar="ticket.qa_user_avatar" size="sm" />
                        </span>
                        <button v-if="canAskQa" v-tooltip="ticket.qa_status ? ctrans('Ask QA to check again') : ctrans('Ask QA to check')" type="button" class="rounded-md p-1.5 text-amber-600 hover:bg-gray-100 active:!bg-gray-200 transition duration-200" @click="openQaRequest"><LoadingIcon v-if="isPending('qa:request')" /><FontAwesomeIcon v-else icon="fal fa-vial" fixed-width /></button>
                        <button v-if="isReadyForQa && can_request_qa && ticket.qa_status === 'requested'" v-tooltip="ctrans('Withdraw QA request')" type="button" class="rounded-md p-1.5 text-gray-400 hover:bg-gray-100 active:!bg-gray-200 transition duration-200" @click="update('qa_status', null, 'qa:withdraw')"><LoadingIcon v-if="isPending('qa:withdraw')" /><FontAwesomeIcon v-else icon="fal fa-times" fixed-width /></button>
                        <span v-if="canGiveQaVerdict && (canAskQa || (isReadyForQa && can_request_qa && ticket.qa_status === 'requested'))" class="mx-1 h-5 w-px bg-gray-200" aria-hidden="true" />
                        <Button
                            v-if="isReadyForQa && can_claim_qa"
                            type="secondary"
                            size="xs"
                            icon="fal fa-search"
                            :label="ctrans('I\'ll check this')"
                            :loading="isPending('qa:claim')"
                            @click="update('qa_status', 'checking', 'qa:claim')" />
                        <template v-if="canGiveQaVerdict">
                            <button v-tooltip="ctrans('QA passed')" type="button" class="rounded-md p-1.5 text-green-600 hover:bg-gray-100 active:!bg-gray-200 transition duration-200" @click="openQaVerdict('passed')"><FontAwesomeIcon icon="fal fa-shield-check" fixed-width /></button>
                            <button v-tooltip="ctrans('QA failed')" type="button" class="rounded-md p-1.5 text-red-500 hover:bg-gray-100 active:!bg-gray-200 transition duration-200" @click="openQaVerdict('failed')"><FontAwesomeIcon icon="fal fa-shield" fixed-width /></button>
                            <button v-if="canSkipQa" v-tooltip="ctrans('QA skipped')" type="button" class="rounded-md p-1.5 text-gray-500 hover:bg-gray-100 active:!bg-gray-200 transition duration-200" @click="openQaVerdict('skipped')"><FontAwesomeIcon icon="fal fa-forward" fixed-width /></button>
                        </template>
                </div>
                </div>
                <div v-if="ticket.status === 'pending_deploy' && (ticket.deploy_comment || canEditDeployComment)" class="mt-2 rounded-md border border-green-200 bg-green-50 px-3 py-2 text-sm text-gray-700">
                    <div class="mb-1 flex items-start justify-between gap-2">
                        <div class="text-xs font-medium text-green-700">{{ ctrans("Posted to the reporter when the deployment lands") }}</div>
                        <button v-if="canEditDeployComment && !isEditingDeployComment" v-tooltip="ctrans('Edit')" type="button" class="p-0.5 text-green-700 hover:text-green-900" @click="startEditDeployComment">
                            <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                        </button>
                    </div>

                    <template v-if="isEditingDeployComment">
                        <TicketComposer class="mt-2" v-model:body="deployCommentDraft" v-model:images="deployCommentImages" :rows="4" :mentionable="options.mentionable" :max-images="deployCommentMaxImages" :placeholder="ctrans('Leave empty to post nothing when the deployment lands')" />
                        <div v-if="keptDeployCommentFiles.length" class="mt-2 flex flex-wrap gap-1.5">
                            <span v-for="file in keptDeployCommentFiles" :key="file.ulid" class="relative">
                                <img v-if="file.is_image" :src="file.url" :alt="file.name" class="h-12 w-12 rounded border border-green-200 object-cover" />
                                <span v-else class="flex h-12 w-12 flex-col items-center justify-center rounded border border-green-200 bg-white" :class="attachmentIconFor(file).class">
                                    <FontAwesomeIcon :icon="attachmentIconFor(file).icon" class="text-lg" fixed-width aria-hidden="true" />
                                    <span class="w-full truncate px-0.5 text-center text-[9px] text-gray-500">{{ file.name }}</span>
                                </span>
                                <ModalConfirmation :title="ctrans('Remove this file?')" :description="ctrans('It will be gone once you save. Cancelling the edit keeps it.')">
                                    <template #default="{ changeModel }">
                                        <button v-tooltip="ctrans('Remove')" type="button" class="absolute -top-1.5 -right-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-gray-500 text-white hover:bg-red-500" @click="changeModel">
                                            <FontAwesomeIcon icon="fal fa-times" class="text-[9px]" fixed-width aria-hidden="true" />
                                        </button>
                                    </template>
                                    <template #btn-yes="{ closeModal }">
                                        <Button type="red" :label="ctrans('Remove')" @click="confirmRemoveDeployFile(file.ulid, closeModal)" />
                                    </template>
                                </ModalConfirmation>
                            </span>
                        </div>
                        <div class="mt-1 text-xs text-gray-400">{{ ctrans("(markdown works: **bold**, lists, links)") }}</div>
                        <p v-if="deployCommentError" class="mt-1 text-xs text-red-600">{{ deployCommentError }}</p>
                        <div class="mt-2 flex justify-end gap-2">
                            <button type="button" class="rounded-md px-2 py-1 text-xs text-gray-500 hover:text-gray-700" @click="cancelEditDeployComment">
                                {{ ctrans("Cancel") }}
                            </button>
                            <button type="button" class="rounded-md bg-green-600 px-3 py-1 text-xs font-medium text-white hover:bg-green-700 disabled:opacity-60" :disabled="isPending('deploy_comment')" @click="saveDeployComment">
                                <LoadingIcon v-if="isPending('deploy_comment')" />
                                {{ ctrans("Save") }}
                            </button>
                        </div>
                    </template>

                    <template v-else-if="ticket.deploy_comment">
                        <TicketBody v-if="ticket.deploy_comment.body" :text="ticket.deploy_comment.body" />
                        <div v-if="ticket.deploy_comment.files.length" class="mt-2 flex flex-wrap gap-1.5">
                            <button v-for="file in ticket.deploy_comment.files" :key="file.ulid" type="button" class="block" :title="file.name" @click="deployFilePreviewIndex = previewableDeployFiles.indexOf(file)">
                                <img v-if="file.is_image" :src="file.url" :alt="file.name" class="h-12 w-12 rounded border border-green-200 object-cover transition hover:opacity-80" />
                                <span v-else class="flex h-12 w-12 flex-col items-center justify-center rounded border border-green-200 bg-white transition hover:opacity-80" :class="attachmentIconFor(file).class">
                                    <FontAwesomeIcon :icon="attachmentIconFor(file).icon" class="text-lg" fixed-width aria-hidden="true" />
                                    <span class="w-full truncate px-0.5 text-center text-[9px] text-gray-500">{{ file.name }}</span>
                                </span>
                            </button>
                        </div>
                        <TicketAttachmentPreview v-model:index="deployFilePreviewIndex" :files="previewableDeployFiles" />
                    </template>
                    <div v-else class="text-xs italic text-gray-500">{{ ctrans("Nothing will be posted when the deployment lands.") }}</div>
                </div>
            </div>
            <slot name="after-qa" />
            <div v-if="ticket.project || (can_change_project && options.projects?.length)">
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Project") }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-tooltip="can_change_project ? ctrans('Project · click to change') : ctrans('Project')"
                        class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2 py-1 select-none transition duration-200"
                        :class="[can_change_project && 'cursor-pointer hover:bg-gray-200 active:!bg-gray-300', isProjectPickerOpen && '!bg-gray-300']"
                        @click="can_change_project && projectPopover.toggle($event)"
                        :tabindex="can_change_project ? 0 : undefined"
                        @keydown.enter.prevent="can_change_project && projectPopover.toggle($event)">
                        <LoadingIcon v-if="isPending('ticket_project_id')" /><FontAwesomeIcon v-else icon="fal fa-project-diagram" fixed-width />
                        {{ ticket.project?.name ?? ctrans("No project") }}
                    </span>
                    <span
                        v-if="ticket.project && options.milestones?.length"
                        v-tooltip="can_change_project ? ctrans('Milestone · click to change') : ctrans('Milestone')"
                        class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2 py-1 select-none transition duration-200"
                        :class="[can_change_project && 'cursor-pointer hover:bg-gray-200 active:!bg-gray-300', isMilestonePickerOpen && '!bg-gray-300']"
                        @click="can_change_project && milestonePopover.toggle($event)"
                        :tabindex="can_change_project ? 0 : undefined"
                        @keydown.enter.prevent="can_change_project && milestonePopover.toggle($event)">
                        <LoadingIcon v-if="isPending('ticket_project_milestone_id')" /><FontAwesomeIcon v-else icon="fal fa-flag" fixed-width />
                        {{ optionLabel(options.milestones, ticket.ticket_project_milestone_id) ?? ctrans("No milestone") }}
                    </span>
                    <a v-if="ticket.project" :href="route('grp.projects.show', ticket.project.slug)" class="text-xs text-gray-500 underline hover:text-gray-700">{{ ctrans("Open project") }}</a>
                </div>
                <Popover v-if="can_change_project" ref="projectPopover" @show="isProjectPickerOpen = true" @hide="isProjectPickerOpen = false">
                    <Listbox :model-value="ticket.ticket_project_id ?? null" :options="projectOptions" option-label="label" option-value="value" filter scroll-height="16rem" class="border-0" @update:model-value="updateProject('ticket_project_id', $event); projectPopover.hide()" />
                </Popover>
                <Popover v-if="can_change_project" ref="milestonePopover" @show="isMilestonePickerOpen = true" @hide="isMilestonePickerOpen = false">
                    <Listbox :model-value="ticket.ticket_project_milestone_id ?? null" :options="milestoneOptions" option-label="label" option-value="value" scroll-height="16rem" class="border-0" @update:model-value="updateProject('ticket_project_milestone_id', $event); milestonePopover.hide()" />
                </Popover>
            </div>
            <template v-if="can_manage || can_contribute">
            <div v-if="ticket.type === 'help'">
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Kind and module") }}</p>
                <div class="flex flex-wrap gap-2">
                <span
                    v-tooltip="canChangeKind ? ctrans('Kind · click to change') : ctrans('Kind')"
                    class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2 py-1 select-none transition duration-200"
                    :class="[canChangeKind && 'cursor-pointer hover:bg-gray-200 active:!bg-gray-300', isKindPickerOpen && '!bg-gray-300']"
                    @click="canChangeKind && kindPopover.toggle($event)"
                    :tabindex="canChangeKind ? 0 : undefined"
                    @keydown.enter.prevent="canChangeKind && kindPopover.toggle($event)">
                    <LoadingIcon v-if="isPending('kind')" /><FontAwesomeIcon v-else :icon="kindIcons[ticket.kind] ?? 'fal fa-question-circle'" fixed-width />
                    {{ optionLabel(options.kinds, ticket.kind) ?? ctrans("No kind") }}
                </span>
                <span
                    v-tooltip="can_change_kind_module ? ctrans('Module · click to change') : ctrans('Module')"
                    class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-2 py-1 select-none transition duration-200"
                    :class="[can_change_kind_module && 'cursor-pointer hover:bg-gray-200 active:!bg-gray-300', isModulePickerOpen && '!bg-gray-300']"
                    @click="can_change_kind_module && modulePopover.toggle($event)"
                    :tabindex="can_change_kind_module ? 0 : undefined"
                    @keydown.enter.prevent="can_change_kind_module && modulePopover.toggle($event)">
                    <LoadingIcon v-if="isPending('module')" /><FontAwesomeIcon v-else icon="fal fa-cube" fixed-width />
                    {{ optionLabel(options.modules, ticket.module) ?? ctrans("No module") }}
                </span>
                <Popover v-if="canChangeKind" ref="kindPopover" @show="isKindPickerOpen = true" @hide="isKindPickerOpen = false">
                    <Listbox :model-value="ticket.kind" :options="selectableKinds" option-label="label" option-value="value" class="border-0" @update:model-value="update('kind', $event); kindPopover.hide()">
                        <template #option="{ option }">
                            <FontAwesomeIcon :icon="kindIcons[option.value]" fixed-width class="mr-2" />{{ option.label }}
                        </template>
                    </Listbox>
                </Popover>
                <Popover v-if="can_change_kind_module" ref="modulePopover" @show="isModulePickerOpen = true" @hide="isModulePickerOpen = false">
                    <Listbox :model-value="ticket.module" :options="options.modules" option-label="label" option-value="value" filter scroll-height="16rem" class="border-0" @update:model-value="update('module', $event); modulePopover.hide()" />
                </Popover>
                </div>
            </div>
            <div>
                <p class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Tags") }}</p>
                <div class="flex flex-wrap items-center gap-1.5">
                    <span v-for="tag in ticket.tags" :key="tag" class="inline-flex items-center gap-1 rounded-full bg-[--app-accent-soft] px-2.5 py-0.5 text-xs text-[--app-accent-strong]">
                        {{ tag }}
                        <button v-if="can_contribute" v-tooltip="ctrans('Remove')" type="button" class="text-[--app-accent-strong] hover:text-[--app-accent-strong] active:!text-[--app-accent-strong] transition duration-200" @click="update('tags', ticket.tags.filter((t: string) => t !== tag), `tags:remove:${tag}`)">
                            <LoadingIcon v-if="isPending(`tags:remove:${tag}`)" /><FontAwesomeIcon v-else icon="fal fa-times" fixed-width />
                        </button>
                    </span>
                    <button v-if="can_contribute" v-tooltip="ctrans('Add tag')" type="button" class="flex h-6 w-6 items-center justify-center rounded-full border border-dashed border-gray-300 text-gray-500 hover:border-[--app-accent] active:!border-[--app-accent] hover:text-[--app-accent-strong] active:!text-[--app-accent-strong] transition duration-200" :class="isTagPickerOpen && '!border-[--app-accent] !text-[--app-accent-strong] !bg-[--app-accent-soft]'" @click="tagPopover.toggle($event)">
                        <LoadingIcon v-if="isPending('tags:add')" /><FontAwesomeIcon v-else icon="fal fa-plus" fixed-width />
                    </button>
                </div>
                <Popover ref="tagPopover" @show="isTagPickerOpen = true" @hide="isTagPickerOpen = false">
                    <div class="w-60 space-y-2">
                        <input v-model="newTag" type="text" class="w-full rounded border-gray-300 text-sm" :placeholder="ctrans('Search or create a tag')" @keydown.enter.prevent="addTypedTag" />
                        <div class="max-h-60 overflow-y-auto">
                            <button
                                v-for="tag in availableTags"
                                :key="tag"
                                type="button"
                                class="block w-full rounded px-2 py-1 text-left text-sm hover:bg-gray-100 active:!bg-gray-200 transition duration-200"
                                @click="update('tags', [...ticket.tags, tag], 'tags:add'); newTag = ''">
                                {{ tag }}
                            </button>
                            <button v-if="newTag.trim() && !tagOptions.includes(newTag.trim().toLowerCase())" type="button" class="block w-full rounded px-2 py-1 text-left text-sm text-[--app-accent-strong] hover:bg-[--app-accent-soft] active:!bg-[--app-accent-muted] transition duration-200" @click="addTypedTag">
                                <FontAwesomeIcon icon="fal fa-plus" fixed-width /> {{ ctrans("Create") }} "{{ newTag.trim() }}"
                            </button>
                            <p v-if="!availableTags.length && !newTag.trim()" class="px-2 py-1 text-sm text-gray-400">{{ ctrans("No more tags") }}</p>
                        </div>
                    </div>
                </Popover>
            </div>
            <!-- A customer ticket used to be handed off to the help desk as a second ticket, which
                 split the thread in two. Naming the developer in this one keeps it whole. -->
            <p v-if="can_update && ticket.type === 'customer'" class="flex items-start gap-x-1.5 rounded-md bg-amber-50 px-2.5 py-2 text-xs text-amber-800">
                <span>{{ ctrans("Mention the developers if it's a bug that needs to be fixed ASAP") }}</span>
                <FontAwesomeIcon v-if="developers.length" icon="fal fa-question-circle" v-tooltip="developersTooltip"
                    class="mt-0.5 shrink-0 text-amber-500" fixed-width />
            </p>
            <label v-if="can_flag_confidential && !hideConfidential" class="flex items-center gap-x-2 text-gray-600 cursor-pointer">
                <input type="checkbox" :checked="ticket.is_confidential" :disabled="isBusy" class="rounded border-gray-300 cursor-pointer disabled:cursor-wait" @change="update('is_confidential', ($event.target as HTMLInputElement).checked, 'confidential')" />
                {{ ctrans("Confidential") }} <span class="text-xs text-gray-400">({{ ctrans("only reporter and lead engineers") }})</span>
                <LoadingIcon v-if="isPending('confidential')" class="text-gray-400" />
            </label>
            <label v-if="is_reporter" v-tooltip="ctrans('No sound, mini-modal or email when this ticket changes')" class="flex items-center gap-x-2 text-gray-600 cursor-pointer">
                <FontAwesomeIcon icon="fal fa-bell-slash" fixed-width :class="ticket.reporter_muted ? 'text-gray-500' : 'text-gray-300'" />
                <input type="checkbox" :checked="ticket.reporter_muted" :disabled="isBusy" class="rounded border-gray-300 cursor-pointer disabled:cursor-wait" @change="update('reporter_muted', ($event.target as HTMLInputElement).checked, 'reporter_muted')" />
                {{ ctrans("Mute this ticket for me") }}
                <LoadingIcon v-if="isPending('reporter_muted')" class="text-gray-400" />
            </label>
            </template>
    <Dialog v-model:visible="isQaRequestOpen" modal :header="ctrans('Ask QA to check')" :style="{ width: '32rem' }">
        <div class="space-y-4 text-sm">
            <div>
                <p class="mb-1 text-xs text-gray-500">{{ ctrans("What should they look at?") }} <span class="text-gray-400">{{ ctrans("(optional)") }}</span></p>
                <TicketComposer v-model:body="qaRequestNote" v-model:images="qaRequestImages" :mentionable="options.mentionable" :placeholder="ctrans('e.g. rounding on the invoice totals, worth trying a voucher order too')" />
                <p v-if="qaRequestError" class="mt-1 text-xs text-red-600">{{ qaRequestError }}</p>
                <p class="mt-1 text-xs text-gray-400">{{ ctrans("Posted as a comment on the ticket.") }}</p>
            </div>

            <div>
                <p class="mb-1 text-xs text-gray-500">{{ ctrans("Who should check it?") }} <span class="text-gray-400">{{ ctrans("(pick one or more)") }}</span></p>
                <div class="flex flex-wrap gap-2">
                    <button type="button"
                        class="rounded-md border px-2.5 py-1.5 text-sm transition duration-200"
                        :class="!qaRequestUserIds.length ? 'border-amber-300 bg-amber-50 font-medium text-amber-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50'"
                        @click="qaRequestUserIds = []">
                        {{ ctrans("Anyone in QA") }}
                    </button>
                    <button v-for="qaUser in options.qa_users ?? []" :key="qaUser.value" type="button"
                        class="flex items-center gap-2 rounded-md border px-2.5 py-1.5 text-sm transition duration-200"
                        :class="qaRequestUserIds.includes(qaUser.value) ? 'border-amber-300 bg-amber-50 font-medium text-amber-700' : 'border-gray-200 text-gray-600 hover:bg-gray-50'"
                        :aria-pressed="qaRequestUserIds.includes(qaUser.value)"
                        @click="toggleQaRequestUser(qaUser.value)">
                        <TicketUserAvatar :name="qaUser.label" :avatar="qaUser.avatar" size="sm" />
                        <span class="truncate">{{ qaUser.label }}</span>
                    </button>
                </div>
            </div>

            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="isQaRequestOpen = false" />
                <Button :label="ctrans('Ask QA')" icon="fal fa-vial" :loading="isPending('qa:request')" @click="askQa" />
            </div>
        </div>
    </Dialog>

    <Dialog v-model:visible="isQaVerdictOpen" modal :header="qaVerdictCopy.header" :style="{ width: '32rem' }">
        <div class="space-y-4 text-sm">
            <div>
                <p class="text-xs text-gray-500 mb-1">{{ qaVerdictCopy.prompt }} <span v-if="qaVerdict !== 'passed'" class="text-red-500">*</span></p>
                <TicketComposer v-model:body="qaNote" v-model:images="qaImages" :mentionable="options.mentionable" :placeholder="qaVerdictCopy.placeholder" />
                <p v-if="qaError" class="mt-1 text-xs text-red-600">{{ qaError }}</p>
            </div>
            <label v-if="canQaFailureReopenTicket" class="flex cursor-pointer items-center gap-x-2 text-gray-700">
                <input v-model="qaFailureReopensTicket" type="checkbox" class="cursor-pointer rounded border-gray-300" />
                {{ ctrans("Reopen ticket back") }}
            </label>
            <div class="flex justify-end gap-2">
                <Button type="tertiary" :label="ctrans('Cancel')" @click="isQaVerdictOpen = false" />
                <Button :type="qaVerdictCopy.type" :label="qaVerdictCopy.label" :icon="qaVerdictCopy.icon" :loading="isSendingVerdict" :disabled="qaVerdict !== 'passed' && !qaNote.trim()" @click="sendQaVerdict" />
            </div>
        </div>
    </Dialog>
    <TicketAskReporterDialog v-model:visible="isAskReporterOpen" :update-route="routes.update" :default-waiting-hours="ticket.default_waiting_hours" :mentionable="options.mentionable" @updated="emit('updated')" />
    <TicketStatusNoteDialog
        v-model:visible="isStatusNoteOpen"
        :status="statusNoteAction"
        :update-route="routes.update"
        :can-wait-for-deployment="can_update && ticket.status !== 'pending_deploy'"
        :closes-conversation="ticket.closes_source"
        :mentionable="options.mentionable"
        @updated="emit('updated')" />
    </div>
</template>

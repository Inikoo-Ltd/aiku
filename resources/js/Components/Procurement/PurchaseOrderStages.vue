<script setup lang="ts">
import { computed, ref, useId, useSlots } from "vue"
import { router } from "@inertiajs/vue3"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import InformationIcon from "@/Components/Utils/InformationIcon.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Select from "@/Components/Pure/Select.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import PurchaseOrderChoShipping, { type ChoShipping } from "@/Components/Procurement/PurchaseOrderChoShipping.vue"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faCircle, faCheckCircle, faPencil, faTimes, faTruck, faPaperclip, faUpload, faBan, faUndo, faExclamationCircle, faLock, faForward, faArchive, faChevronDown, faChevronUp } from "@fal"
library.add(faCheck, faCircle, faCheckCircle, faPencil, faTimes, faTruck, faPaperclip, faUpload, faBan, faUndo, faExclamationCircle, faLock, faForward, faArchive, faChevronDown, faChevronUp)

interface Step {
    key: string
    label: string
    date: string | null
    by: string | null
    note?: string | null
    expected?: string | null
    expected_note?: string | null
    days_to_cho?: number | null
}

interface Mark {
    field: string
    label: string
    date: string | null
    skipped: string[]
    planned?: boolean
    suggested?: string | null
    suggested_note?: string | null
    blocked?: string | null
}

interface Skip {
    key: string
    label: string
    description: string
    skipped: { at: string, by: string | null, reason: string } | null
    blocked: string | null
}

interface Check {
    key: string
    label: string
    done: boolean
    date: string | null
    skipped?: boolean
    required?: boolean
    note?: string
}

interface Evidence {
    scope: string
    label: string
    count: number
}

interface Stage {
    key: string
    number: number
    phase?: "agent" | "supplier" | "delivery"
    label: string
    description: string
    caption?: string | null
    reached: boolean
    current: boolean
    date: string | null
    by: string | null
    expected: string | null
    expected_note: string | null
    days_late: number
    planned?: string | null
    planned_note?: string | null
    deliveries: { reached: number, total: number } | null
    received_lines?: { received: number, total: number, quantity_received: number, quantity_ordered: number } | null
    not_required?: boolean
    unpaid?: boolean
    deposit_request?: { percentage: number, amount: number, currency_code: string | null, requested_at: string | null } | null
    note?: string | null
    steps: Step[]
    checks?: Check[] | null
    evidence: Evidence[]
    marks: Mark[]
    skips?: Skip[]
}

interface CloseOldStockDelivery {
    id: number
    reference: string
    state: string
    dispatched_at: string | null
    matching: number
}

interface CloseOld {
    close: {
        reason: string
        at: string
        by: string | null
        stock_delivery: string | null
    } | null
    route?: routeType
    undo_route?: routeType | null
    stock_deliveries?: CloseOldStockDelivery[]
}

const props = defineProps<{
    stages: Stage[]
    route: routeType
    uploadRoute?: routeType | null
    skipRoute?: routeType | null
    deposit?: { not_needed: boolean, agrees?: boolean, route: routeType } | null
    depositRequestRejectRoute?: routeType | null
    canAcceptDepositRequest?: boolean
    sample?: { required: boolean, approved: boolean, override_reason: string | null, skipped?: boolean, route: routeType | null } | null
    cho?: { passed: boolean, misses: string[], penalty_percentage: number } | null
    shipping?: ChoShipping | null
    closeOld?: CloseOld | null
    blockedChecks?: Record<string, string>
    view?: "compact" | "full"
    canSwitchView?: boolean
}>()

const emit = defineEmits<{
    (event: "blockedCheck", key: string): void
    (event: "acceptDepositRequest", amount: number): void
}>()

const slots = useSlots()

const view = ref<"compact" | "full">(props.view ?? "full")
const isFull = computed(() => view.value === "full")
const openedStageKey = ref<string | null>(null)
const openPanelId = `po-stage-open-${useId()}`
const viewOptions = [
    { label: ctrans("Compact"), value: "compact" as const },
    { label: ctrans("Full"), value: "full" as const },
]
const changeView = (value: "compact" | "full") => {
    view.value = value
    openedStageKey.value = null
    axios.patch(route("grp.models.profile.update"), { po_stages_view: value })
}
const openStage = computed(() => props.stages.find((stage) => stage.key === openedStageKey.value)
    ?? (openedStageKey.value === null ? props.stages.find((stage) => stage.current) : undefined)
    ?? null)
const isOpen = (stage: Stage): boolean => openStage.value?.key === stage.key
const toggleStage = (stage: Stage) => {
    openedStageKey.value = isOpen(stage) ? "" : stage.key
}

const phaseLabels: Record<string, string> = {
    procurement: "Procurement",
    agent: "Agent",
    supplier: "Supplier",
    delivery: "Delivery",
}

const stageGroups = computed(() => props.stages.reduce<{ phase: string, stages: Stage[] }[]>((groups, stage) => {
    const phase = stage.phase ?? "supplier"
    const lastGroup = groups[groups.length - 1]
    if (lastGroup && lastGroup.phase === phase) {
        lastGroup.stages.push(stage)
    } else {
        groups.push({ phase, stages: [stage] })
    }
    return groups
}, []))

const groupGridClass = (count: number): string => {
    const wideColumns: Record<number, string> = {
        1: "xl:grid-cols-1",
        2: "xl:grid-cols-2",
        3: "xl:grid-cols-3",
        4: "xl:grid-cols-4",
        5: "xl:grid-cols-5",
        6: "xl:grid-cols-6",
        7: "xl:grid-cols-7",
    }
    if (count <= 2) {
        return `grid-cols-2 ${wideColumns[count]}`
    }
    return `grid-cols-2 md:grid-cols-4 ${wideColumns[count] ?? "xl:grid-cols-7"}`
}

const isPartial = (stage: Stage): boolean => !!stage.received_lines
    && stage.current
    && stage.received_lines.quantity_received > 0
    && stage.received_lines.quantity_received < stage.received_lines.quantity_ordered
const isComplete = (stage: Stage): boolean => (stage.reached || !!stage.not_required) && !isPartial(stage)
const receivedPercentage = (stage: Stage): number => stage.received_lines?.quantity_ordered
    ? Math.min(100, Math.round(stage.received_lines.quantity_received / stage.received_lines.quantity_ordered * 100))
    : 0

const zeroDate = computed(() => props.stages.find((stage) => stage.number === 1)?.date ?? null)
const zeroOffsetLabel = (offset: number): string => offset < 0 ? `Z${offset}` : `Z+${offset}`
const zDay = (date: string): string => zeroDate.value ? zeroOffsetLabel(daysBetween(zeroDate.value, date)) : ""
const showsTarget = (stage: Stage): boolean => stage.number !== 1 && !!stage.planned
const doneDate = (stage: Stage): string | null => isComplete(stage) && !stage.unpaid ? stage.date : null
const doneDateClass = (stage: Stage): string => {
    const done = doneDate(stage)
    const difference = done && showsTarget(stage) ? daysBetween(stage.planned as string, done) : 0
    if (difference === 0) {
        return "text-gray-900"
    }
    return difference > 0 ? "text-red-600" : "text-green-700"
}

const stageMarks = (stage: Stage) => stage.marks.filter((mark) => !(mark.field === "compliance_complete_at" && stage.checks?.some((check) => check.key === "compliance")))
const isRequiredSkip = (check: Check) => check.skipped && check.required !== false
const checkMark = (stage: Stage, check: Check) => check.key === "compliance" ? stage.marks.find((mark) => mark.field === "compliance_complete_at") ?? null : null
const blockedReason = (check: Check): string | null => (!check.done && props.blockedChecks?.[check.key]) || null
const checkTooltip = (check: Check): string => blockedReason(check) ?? check.note ?? (check.skipped && check.date ? ctrans("Skipped :date", { date: formatDate(check.date) as string }) : check.skipped ? ctrans("Skipped") : check.date ? formatDate(check.date) as string : ctrans("Not done yet"))
const isCheckClickable = (check: Check, stage: Stage): boolean => !!blockedReason(check) || hasCheckDetail(check, stage)
const clickCheck = (stage: Stage, check: Check) => {
    if (blockedReason(check)) {
        emit("blockedCheck", check.key)
        return
    }
    if (hasCheckDetail(check, stage)) {
        openCheck(stage, check)
    }
}
const hasCheckDetail = (check: Check, stage?: Stage) => !!slots[`check-${check.key}`] || (!!stage && (!!checkMark(stage, check) || (!!props.skipRoute && !!stage.skips?.some((skip) => skip.key === check.key && skip.skipped))))

const openedCheck = ref<Check | null>(null)
const openedCheckMark = ref<Mark | null>(null)
const openedCheckSkip = ref<Skip | null>(null)
const openCheck = (stage: Stage, check: Check) => {
    openedCheck.value = check
    openedCheckMark.value = checkMark(stage, check)
    openedCheckSkip.value = props.skipRoute ? stage.skips?.find((skip) => skip.key === check.key && skip.skipped) ?? null : null
}
const undoSkipFromCheck = (skip: Skip) => {
    openedCheck.value = null
    openSkip(skip, false)
}
const markFromCheck = (mark: Mark) => {
    openedCheck.value = null
    openMark(mark)
}

const choStage = ref<Stage | null>(null)
const choChecks = computed(() => props.stages.find((stage) => stage.key === "ready")?.checks ?? [])
const expectedChoMark = computed(() => props.stages.flatMap((stage) => stage.marks).find((mark) => mark.field === "approved_ready_at" && !mark.blocked) ?? null)
const choMark = computed(() => choStage.value?.marks.find((mark) => mark.field === "handed_over_at") ?? null)
const startOfDay = (date: string | Date): Date => {
    const day = new Date(date)
    day.setHours(0, 0, 0, 0)
    return day
}
const daysBetween = (from: string | Date, to: string | Date): number => Math.round((startOfDay(to).getTime() - startOfDay(from).getTime()) / 86400000)
const expectedCho = computed<{ date: string, note: string | null } | null>(() => {
    if (!choStage.value) {
        return null
    }
    const approvedReady = props.stages.flatMap((stage) => stage.steps).find((step) => step.key === "approved_ready_at")
    if (approvedReady?.date) {
        return { date: approvedReady.date, note: ctrans("Expected Clean Hand Over date, set by the buyer's procurement team.") }
    }
    if (!choStage.value.reached && choStage.value.expected) {
        return { date: choStage.value.expected, note: choStage.value.expected_note ?? null }
    }
    if (choStage.value.planned) {
        return { date: choStage.value.planned, note: choStage.value.planned_note ?? null }
    }
    return null
})
const choLateness = computed<{ days: number, since: Date } | null>(() => {
    if (!expectedCho.value || !choStage.value) {
        return null
    }
    const until = choStage.value.reached ? choStage.value.date : new Date()
    if (!until) {
        return null
    }
    const days = daysBetween(expectedCho.value.date, until)
    if (days <= 0) {
        return null
    }
    const since = startOfDay(expectedCho.value.date)
    since.setDate(since.getDate() + 1)
    return { days, since }
})
const markFromCho = (mark: Mark, clearing = false) => {
    choStage.value = null
    clearing ? openClear(mark) : openMark(mark)
}

const savingDeposit = ref(false)
const depositError = ref<string | null>(null)

async function setDepositNotNeeded(notNeeded: boolean) {
    if (!props.deposit) {
        return
    }
    savingDeposit.value = true
    depositError.value = null
    try {
        await axios.patch(route(props.deposit.route.name, props.deposit.route.parameters), { deposit_amount: notNeeded ? 0 : null })
        router.reload()
    } catch (error: any) {
        depositError.value = error?.response?.data?.message || ctrans("Something went wrong")
    } finally {
        savingDeposit.value = false
    }
}

/* Sample required: the goods may not ship before the sample is approved, unless the buyer records why */

const savingSample = ref(false)
const overrideDialog = ref(false)
const overrideReason = ref("")
const overrideError = ref<string | null>(null)

async function updateSample(data: { sample_required?: boolean, sample_override_reason?: string | null }) {
    if (!props.sample?.route) {
        return false
    }
    savingSample.value = true
    overrideError.value = null
    try {
        await axios.patch(route(props.sample.route.name, props.sample.route.parameters), data)
        router.reload({ only: ["stages", "sampleRequirement", "pageHead"] })
        return true
    } catch (error: any) {
        overrideError.value = error?.response?.data?.message || ctrans("Something went wrong")
        return false
    } finally {
        savingSample.value = false
    }
}

function openOverride() {
    overrideReason.value = ""
    overrideError.value = null
    overrideDialog.value = true
}

async function saveOverride() {
    if (await updateSample({ sample_override_reason: overrideReason.value.trim() })) {
        overrideDialog.value = false
    }
}

const uploading = ref<string | null>(null)
const uploadError = ref<{ scope: string, message: string } | null>(null)

async function upload(evidence: Evidence, event: Event) {
    const input = event.target as HTMLInputElement
    const files = Array.from(input.files ?? [])
    input.value = ""
    if (!files.length || !props.uploadRoute) {
        return
    }
    uploading.value = evidence.scope
    try {
        await axios.post(route(props.uploadRoute.name, props.uploadRoute.parameters), { attachments: files, scope: evidence.scope }, { headers: { "Content-Type": "multipart/form-data" } })
        router.reload({ only: ["stages"] })
    } catch (error: any) {
        uploadError.value = { scope: evidence.scope, message: error?.response?.data?.message || ctrans("Something went wrong") }
    } finally {
        uploading.value = null
    }
}

const formatDate = (date: string | Date | null) => date ? useFormatTime(date, { formatTime: "d MMM yyyy" }) : null
const locale = useLocaleStore()

const toIso = (date: Date | null) => date ? `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}` : null

const editLabels: Record<string, string> = {
    production_started_at: "Edit production date",
    produced_at: "Edit production done",
}

const markLabel = (mark: Mark) => mark.date && editLabels[mark.field] ? ctrans(editLabels[mark.field]) : mark.label

const markTooltips: Record<string, { record: string, edit: string }> = {
    production_started_at: { record: "Click to record the date production started", edit: "Click to change the date production started" },
    produced_at: { record: "Click to record the date production finished", edit: "Click to change the date production finished" },
}

function markTooltip(mark: Mark) {
    const tooltip = markTooltips[mark.field]
    if (tooltip) {
        return ctrans(mark.date ? tooltip.edit : tooltip.record)
    }

    return mark.date
        ? ctrans("Click to change the date of :step", { step: mark.label })
        : ctrans("Click to record the date of :step", { step: mark.label })
}

const clearLabels: Record<string, { label: string, tooltip: string, description: string }> = {
    production_started_at: {
        label: "Cancel production",
        tooltip: "Click when the supplier is not making this order: the order is no longer counted as in production",
        description: "The production date is removed, so this order is no longer counted as in production. Its lines stay open: cancel those the supplier will not make on their own.",
    },
}

const markDescriptions: Record<string, string> = {
    production_started_at: "Mark production started on the day the supplier began making the products of this order. It is set by itself when the first goods of this order arrive at the warehouse.",
    produced_at: "Mark production done once every product of this order is in the warehouse and nothing is left at the supplier.",
    handed_over_at: "The day the supplier handed the finished goods over to be shipped, to the forwarder or the container.",
}

const fieldPurposes: Record<string, { intro: string, uses: string[], note?: string }> = {
    approved_ready_at: {
        intro: "When the goods should be ready to hand over. Used for:",
        uses: [
            "The agent's Clean Hand Over score: handed over later counts as late",
            "The expected Ready to Roll and hand over dates",
        ],
        note: "Only the buyer can change it.",
    },
}

const markNotes: Record<string, string> = {
    handed_over_at: "Goods taken into an agent's own warehouse are a goods receipt, not a hand over.",
}

const editing = ref<Mark | null>(null)
const isClearing = ref(false)
const date = ref<Date | null>(null)
const reason = ref("")
const saving = ref(false)
const errors = ref<Record<string, string>>({})

function openMark(mark: Mark) {
    editing.value = mark
    isClearing.value = false
    const initial = mark.date ?? mark.suggested
    date.value = initial ? new Date(initial) : new Date()
    reason.value = ""
    errors.value = {}
}

function openClear(mark: Mark) {
    editing.value = mark
    isClearing.value = true
    date.value = null
    reason.value = ""
    errors.value = {}
}

const dialogHeader = computed(() => {
    if (!editing.value) {
        return undefined
    }

    return isClearing.value ? ctrans(clearLabels[editing.value.field].label) : markLabel(editing.value)
})

const needsReason = computed(() => {
    if (!editing.value) {
        return false
    }
    if (!date.value) {
        return !!editing.value.date
    }
    const yesterday = new Date()
    yesterday.setDate(yesterday.getDate() - 1)
    const isPast = !editing.value.planned && (toIso(date.value) as string) < (toIso(yesterday) as string)
    return isPast || editing.value.skipped.length > 0
})

const skipping = ref<{ skip: Skip, skipped: boolean } | null>(null)
const skipReason = ref("")
const savingSkip = ref(false)
const skipErrors = ref<Record<string, string>>({})

function openSkip(skip: Skip, skipped: boolean) {
    skipping.value = { skip, skipped }
    skipReason.value = ""
    skipErrors.value = {}
}

function saveSkip() {
    if (!skipping.value || !props.skipRoute) {
        return
    }
    router.patch(route(props.skipRoute.name, props.skipRoute.parameters), {
        key: skipping.value.skip.key,
        skipped: skipping.value.skipped,
        reason: skipReason.value.trim(),
    }, {
        preserveScroll: true,
        onStart: () => savingSkip.value = true,
        onFinish: () => savingSkip.value = false,
        onError: (error) => skipErrors.value = error,
        onSuccess: () => skipping.value = null,
    })
}

const rejectingDepositRequest = ref(false)
const depositRejectReason = ref("")
const savingDepositReject = ref(false)
const depositRejectErrors = ref<Record<string, string>>({})

function openDepositReject() {
    depositRejectReason.value = ""
    depositRejectErrors.value = {}
    rejectingDepositRequest.value = true
}

function saveDepositReject() {
    if (!props.depositRequestRejectRoute) {
        return
    }
    router.patch(route(props.depositRequestRejectRoute.name, props.depositRequestRejectRoute.parameters), {
        reason: depositRejectReason.value.trim(),
    }, {
        preserveScroll: true,
        onStart: () => savingDepositReject.value = true,
        onFinish: () => savingDepositReject.value = false,
        onError: (error) => depositRejectErrors.value = error,
        onSuccess: () => rejectingDepositRequest.value = false,
    })
}

const closeOldDialog = ref(false)
const closeOldUndoDialog = ref(false)
const closeOldForm = ref<{ stock_delivery_id: number | null, reason: string }>({ stock_delivery_id: null, reason: "" })
const closeOldUndoReason = ref("")
const savingCloseOld = ref(false)
const closeOldErrors = ref<Record<string, string>>({})

const stockDeliveryOptions = computed(() => (props.closeOld?.stock_deliveries ?? []).map((stockDelivery) => ({
    value: stockDelivery.id,
    label: [
        stockDelivery.reference,
        stockDelivery.state,
        stockDelivery.dispatched_at ? formatDate(stockDelivery.dispatched_at) : null,
        ctrans(":count matching items", { count: stockDelivery.matching }),
    ].filter(Boolean).join(" · "),
})))

function openCloseOld() {
    closeOldForm.value = { stock_delivery_id: null, reason: "" }
    closeOldErrors.value = {}
    closeOldDialog.value = true
}

function openCloseOldUndo() {
    closeOldUndoReason.value = ""
    closeOldErrors.value = {}
    closeOldUndoDialog.value = true
}

function saveCloseOld() {
    if (!props.closeOld?.route) {
        return
    }
    router.patch(route(props.closeOld.route.name, props.closeOld.route.parameters), {
        stock_delivery_id: closeOldForm.value.stock_delivery_id,
        reason: closeOldForm.value.reason.trim(),
    }, {
        preserveScroll: true,
        onStart: () => savingCloseOld.value = true,
        onFinish: () => savingCloseOld.value = false,
        onError: (error) => closeOldErrors.value = error,
        onSuccess: () => closeOldDialog.value = false,
    })
}

function undoCloseOld() {
    if (!props.closeOld?.undo_route) {
        return
    }
    router.patch(route(props.closeOld.undo_route.name, props.closeOld.undo_route.parameters), {
        reason: closeOldUndoReason.value.trim(),
    }, {
        preserveScroll: true,
        onStart: () => savingCloseOld.value = true,
        onFinish: () => savingCloseOld.value = false,
        onError: (error) => closeOldErrors.value = error,
        onSuccess: () => closeOldUndoDialog.value = false,
    })
}

function save() {
    if (!editing.value) {
        return
    }
    router.patch(route(props.route.name, props.route.parameters), {
        field: editing.value.field,
        date: toIso(date.value),
        reason: reason.value.trim() || null,
    }, {
        preserveScroll: true,
        onStart: () => saving.value = true,
        onFinish: () => saving.value = false,
        onError: (error) => errors.value = error,
        onSuccess: () => editing.value = null,
    })
}
</script>

<template>
    <div>
    <div class="flex flex-col xl:flex-row" :class="isFull ? 'border-b border-gray-300' : ''">
    <section
        v-for="(group, groupIndex) in stageGroups"
        :key="group.phase"
        class="flex min-w-0 flex-col"
        :class="groupIndex > 0 ? 'border-t border-gray-400 xl:border-t-0 xl:border-l' : ''"
        :style="{ flex: group.stages.length }"
    >
    <div class="flex items-center justify-between gap-2 bg-gray-50 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-gray-500">
        {{ ctrans(phaseLabels[group.phase] ?? group.phase) }}
        <span v-if="canSwitchView && groupIndex === stageGroups.length - 1" class="-my-1 flex items-center self-stretch border-l border-gray-300 pl-2 font-normal normal-case tracking-normal">
            <SegmentedToggle :modelValue="view" :options="viewOptions" soft class="stage-view-toggle" :aria-label="ctrans('All stages')" @update:modelValue="changeView" />
        </span>
    </div>
    <div class="hidden h-1 items-start bg-white xl:flex" aria-hidden="true">
        <div v-for="stage in group.stages" :key="stage.key" class="flex-1" :class="isComplete(stage) ? 'h-1 bg-green-500' : 'h-px bg-gray-200'" />
    </div>
    <div class="grid flex-1 auto-rows-[auto_1fr] gap-px bg-gray-200" :class="groupGridClass(group.stages.length)">
        <div
            v-for="stage in group.stages"
            :key="stage.key"
            class="row-span-2 grid min-w-0 grid-cols-1 grid-rows-subgrid gap-0 text-sm"
            :class="[isFull ? 'p-3' : 'border-b px-3 py-2', !isFull && isOpen(stage) ? 'border-transparent bg-gray-50' : 'border-gray-300', !isFull && isOpen(stage) ? '' : stage.unpaid ? 'bg-amber-50' : 'bg-white', isComplete(stage) ? 'shadow-[inset_0_4px_0_0_rgb(34_197_94)]' : 'shadow-[inset_0_1px_0_0_rgb(229_231_235)]', 'xl:shadow-none']"
        >
            <div class="min-h-9">
                <component
                    :is="stage.key === 'handed_over' ? 'button' : 'div'"
                    :type="stage.key === 'handed_over' ? 'button' : undefined"
                    class="flex items-center gap-2 text-left font-medium"
                    :class="[
                        isComplete(stage) || isPartial(stage) ? 'text-gray-800' : 'text-gray-400',
                        stage.key === 'handed_over' ? 'cursor-pointer rounded hover:text-[var(--app-accent)] focus:outline-none focus-visible:ring-1 focus-visible:ring-[var(--app-accent)]' : '',
                    ]"
                    @click="stage.key === 'handed_over' && (choStage = stage)"
                >
                    <span class="w-4 shrink-0 text-center tabular-nums">{{ stage.number }}</span>
                    <span>{{ stage.label }}</span>
                    <FontAwesomeIcon v-if="stage.unpaid" icon="fal fa-exclamation-circle" class="shrink-0 text-amber-600" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-else-if="isComplete(stage)" icon="fas fa-check-circle" class="shrink-0 text-green-600" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-else-if="isPartial(stage)" icon="fal fa-check-circle" class="shrink-0 text-green-600" fixed-width aria-hidden="true" />
                </component>
            </div>

            <div v-if="!isFull" class="min-w-0">
            <button
                type="button"
                class="flex w-full items-start justify-between gap-1 text-left text-xs tabular-nums hover:text-[var(--app-accent)]"
                :aria-expanded="isOpen(stage)"
                @click="toggleStage(stage)"
            >
                <span v-if="doneDate(stage)" class="text-gray-600">{{ formatDate(doneDate(stage)) }}</span>
                <span v-else-if="stage.not_required" class="text-green-700">{{ ctrans("Not required") }}</span>
                <span v-else-if="stage.unpaid" class="text-amber-700">{{ ctrans("Not paid") }}</span>
                <span v-else-if="!stage.reached && stage.days_late" class="text-red-600">{{ ctrans(":days days late", { days: stage.days_late }) }}</span>
                <span v-else-if="!stage.reached && stage.expected" class="text-gray-500">{{ ctrans("Expected :date", { date: formatDate(stage.expected) as string }) }}</span>
                <span v-else class="text-gray-400">-</span>
                <FontAwesomeIcon :icon="isOpen(stage) ? 'fal fa-chevron-up' : 'fal fa-chevron-down'" class="mt-0.5 shrink-0 text-gray-400" fixed-width aria-hidden="true" />
            </button>
            </div>
            <Teleport v-if="isFull || isOpen(stage)" defer :to="`#${openPanelId}`" :disabled="isFull">
            <div :class="isFull ? 'flex flex-col' : 'columns-1 gap-8 md:columns-2 xl:columns-3 [&>*]:break-inside-avoid'">
            <div v-if="!doneDate(stage) || stage.by" class="mt-1 tabular-nums" :class="stage.date ? 'text-gray-700' : 'text-gray-400'">
                <template v-if="stage.not_required"><span class="text-green-700">{{ ctrans("Not required") }}</span></template>
                <template v-else-if="stage.unpaid"><span class="text-amber-700">{{ ctrans("Not paid") }}</span></template>
                <template v-else-if="doneDate(stage)"><span class="text-xs text-gray-500">{{ stage.key === "submitted" ? ctrans("Submitted by :name", { name: stage.by as string }) : ctrans("By :name", { name: stage.by as string }) }}</span></template>
                <template v-else-if="stage.date">{{ formatDate(stage.date) }}</template>
                <template v-else-if="stage.reached">{{ ctrans("Not recorded") }}</template>
                <template v-else>-</template>
                <span v-if="stage.by && stage.key !== 'submitted' && !doneDate(stage)" class="text-xs text-gray-500"> · {{ stage.by }}</span>
            </div>
            <div v-if="stage.by && stage.key === 'submitted' && !doneDate(stage)" class="text-xs text-gray-500">{{ ctrans("Submitted by :name", { name: stage.by }) }}</div>

            <div v-if="!stage.reached && stage.expected" class="mt-0.5 flex w-fit items-center gap-1 text-xs tabular-nums" :class="stage.days_late ? 'text-red-600' : 'text-gray-500'">
                <span class="cursor-help" v-tooltip="stage.expected_note">
                    {{ ctrans("Expected :date", { date: formatDate(stage.expected) as string }) }}
                    <template v-if="stage.days_late"> · {{ ctrans(":days days late", { days: stage.days_late }) }}</template>
                </span>
                <button
                    v-if="stage.key === 'handed_over' && expectedChoMark"
                    type="button"
                    class="rounded px-0.5 text-gray-400 hover:text-[var(--app-accent)] focus:outline-none focus-visible:ring-1 focus-visible:ring-[var(--app-accent)]"
                    v-tooltip="ctrans('Change the expected CHO date')"
                    :aria-label="ctrans('Change the expected CHO date')"
                    @click="openMark(expectedChoMark)"
                >
                    <FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" />
                </button>
            </div>

            <div v-if="stage.deposit_request" class="mt-1 rounded border border-amber-200 bg-amber-50 px-1.5 py-1 text-xs text-amber-800">
                <div class="font-medium tabular-nums">
                    {{ ctrans("Deposit request pending: :amount (:percentage%)", { amount: locale.currencyFormat(stage.deposit_request.currency_code ?? "", stage.deposit_request.amount), percentage: stage.deposit_request.percentage }) }}
                </div>
                <div v-if="stage.deposit_request.requested_at" class="text-amber-700">{{ ctrans("Requested :date", { date: formatDate(stage.deposit_request.requested_at) as string }) }}</div>
                <div v-if="depositRequestRejectRoute || canAcceptDepositRequest" class="mt-1 flex gap-1">
                    <Button v-if="depositRequestRejectRoute" type="negative" size="xs" full :label="ctrans('Reject')" @click="openDepositReject">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="canAcceptDepositRequest" type="positive" size="xs" full :label="ctrans('Accept')" @click="emit('acceptDepositRequest', (stage.deposit_request as NonNullable<Stage['deposit_request']>).amount)">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </div>

            <div v-if="stage.note" class="mt-0.5 text-xs text-gray-500">{{ stage.note }}</div>

            <div v-if="stage.key === 'handed_over' && stage.reached && cho" class="mt-1 cursor-pointer" @click="choStage = stage">
                <span v-if="cho.passed" class="inline-flex items-center gap-1 rounded bg-green-100 px-1.5 py-0.5 text-xs font-medium text-green-700">
                    <FontAwesomeIcon icon="fas fa-check-circle" fixed-width aria-hidden="true" />
                    {{ ctrans("CHO passed") }}
                </span>
                <template v-else>
                    <span class="inline-flex items-center gap-1 rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-700">
                        <FontAwesomeIcon icon="fal fa-exclamation-circle" fixed-width aria-hidden="true" />
                        <template v-if="cho.penalty_percentage > 0">{{ ctrans("CHO failed: agent fee −:penalty%", { penalty: cho.penalty_percentage }) }}</template>
                        <template v-else>{{ ctrans("CHO failed") }}</template>
                    </span>
                    <div class="mt-0.5 text-xs text-red-600">{{ cho.misses.join(", ") }}</div>
                </template>
            </div>

            <div v-if="isPartial(stage) && stage.received_lines" class="mt-1.5 text-xs">
                <div class="h-1.5 overflow-hidden rounded-full bg-gray-200" role="progressbar" :aria-valuenow="receivedPercentage(stage)" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-full rounded-full bg-green-500" :style="{ width: `${receivedPercentage(stage)}%` }" />
                </div>
                <div class="mt-1 tabular-nums text-green-700">
                    {{ ctrans(":received of :ordered received", { received: stage.received_lines.quantity_received, ordered: stage.received_lines.quantity_ordered }) }}
                </div>
                <div class="tabular-nums text-gray-500">
                    {{ ctrans(":received of :total lines complete", { received: stage.received_lines.received, total: stage.received_lines.total }) }}
                </div>
            </div>

            <div v-if="stage.deliveries && stage.deliveries.total" class="mt-1 flex items-center gap-1 text-xs text-gray-500">
                <FontAwesomeIcon icon="fal fa-truck" fixed-width aria-hidden="true" />
                {{ ctrans(":reached of :total deliveries", { reached: stage.deliveries.reached, total: stage.deliveries.total }) }}
            </div>

            <dl v-if="stage.steps.length" class="mt-2 space-y-0.5 text-xs">
                <div v-for="step in stage.steps" :key="step.key" class="flex justify-between gap-2">
                    <dt class="text-gray-500">
                        {{ step.label }}
                        <InformationIcon v-if="step.key === 'approved_ready_at'" :information="ctrans('Expected Clean Hand Over date. Only the buyer\'s procurement team can change it, not the agent.')" />
                    </dt>
                    <dd class="tabular-nums text-right" :class="step.date ? 'text-gray-700' : 'text-gray-400'" v-tooltip="step.note ?? step.expected_note ?? step.by">
                        <template v-if="!step.date && step.expected">{{ ctrans("Expected :date", { date: formatDate(step.expected) as string }) }}</template>
                        <template v-else>{{ formatDate(step.date) ?? "-" }}</template>
                        <div v-if="step.note" class="text-gray-500">{{ step.note }}</div>
                        <div v-if="step.days_to_cho != null" :class="step.days_to_cho < 0 ? 'text-red-600' : step.days_to_cho <= 7 ? 'text-amber-700' : 'text-gray-500'">
                            <template v-if="step.days_to_cho > 1">{{ ctrans(":days days to CHO", { days: step.days_to_cho }) }}</template>
                            <template v-else-if="step.days_to_cho === 1">{{ ctrans("1 day to CHO") }}</template>
                            <template v-else-if="step.days_to_cho === 0">{{ ctrans("CHO today") }}</template>
                            <template v-else-if="step.days_to_cho === -1">{{ ctrans("CHO 1 day late") }}</template>
                            <template v-else>{{ ctrans("CHO :days days late", { days: -step.days_to_cho }) }}</template>
                        </div>
                    </dd>
                </div>
            </dl>

            <div v-if="stage.checks?.length" class="mt-2 flex flex-wrap gap-1">
                <component
                    :is="isCheckClickable(check, stage) ? 'button' : 'span'"
                    v-for="check in stage.checks"
                    :key="check.key"
                    :type="isCheckClickable(check, stage) ? 'button' : undefined"
                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs"
                    :class="[
                        isRequiredSkip(check) ? 'border-amber-200 bg-amber-50 text-amber-700' : check.done ? 'border-green-200 bg-green-50 text-green-700' : 'border-gray-200 bg-gray-50 text-gray-500',
                        isCheckClickable(check, stage) ? 'cursor-pointer hover:border-[var(--app-accent-muted)] hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:ring-1 focus-visible:ring-[var(--app-accent)]' : '',
                    ]"
                    v-tooltip="checkTooltip(check)"
                    @click="clickCheck(stage, check)"
                >
                    <FontAwesomeIcon :icon="blockedReason(check) ? 'fal fa-lock' : check.skipped ? 'fal fa-forward' : check.done ? 'fal fa-check' : 'fal fa-circle'" fixed-width aria-hidden="true" />
                    {{ check.label }}
                </component>
            </div>

            <div v-if="stage.evidence.length" class="mt-2 space-y-0.5 text-xs">
                <div v-for="evidence in stage.evidence" :key="evidence.scope" class="flex items-center justify-between gap-2">
                    <span :class="evidence.count ? 'text-gray-700' : 'text-gray-400'">
                        <FontAwesomeIcon icon="fal fa-paperclip" fixed-width aria-hidden="true" />
                        {{ evidence.label }}<template v-if="evidence.count"> · {{ evidence.count }}</template>
                    </span>
                    <label v-if="uploadRoute" class="cursor-pointer text-gray-500 hover:text-gray-800" v-tooltip="ctrans('Upload :document', { document: evidence.label })">
                        <LoadingIcon v-if="uploading === evidence.scope" />
                        <FontAwesomeIcon v-else icon="fal fa-upload" fixed-width aria-hidden="true" />
                        <input type="file" multiple accept="image/*,.pdf" class="hidden" :disabled="!!uploading" @change="(event) => upload(evidence, event)" />
                    </label>
                </div>
                <p v-if="uploadError && stage.evidence.some((evidence) => evidence.scope === uploadError?.scope)" class="text-red-600">{{ uploadError.message }}</p>
            </div>

            <div v-if="stageMarks(stage).length" class="mt-2 flex flex-col gap-1">
                <template v-for="mark in stageMarks(stage)" :key="mark.field">
                    <span v-if="mark.blocked" class="block" v-tooltip="mark.blocked">
                        <Button type="tertiary" size="xs" full disabled :label="markLabel(mark)">
                            <template #icon>
                                <FontAwesomeIcon icon="fal fa-lock" class="text-gray-400" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </span>
                    <Button
                        v-else
                        type="tertiary"
                        size="xs"
                        full
                        :label="markLabel(mark)"
                        :tooltip="markTooltip(mark)"
                        @click="openMark(mark)"
                    >
                        <template #icon>
                            <FontAwesomeIcon :icon="mark.date ? 'fal fa-pencil' : 'fal fa-check'" class="text-gray-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button
                        v-if="mark.date && clearLabels[mark.field]"
                        type="negative"
                        size="xs"
                        full
                        :label="ctrans(clearLabels[mark.field].label)"
                        :tooltip="ctrans(clearLabels[mark.field].tooltip)"
                        @click="openClear(mark)"
                    >
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-undo" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </template>
            </div>

            <div v-if="stage.skips?.length" class="mt-2 flex flex-col gap-1">
                <template v-for="skip in stage.skips" :key="skip.key">
                    <div v-if="skip.skipped" class="rounded border border-amber-200 bg-amber-50 px-2 py-1 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-medium text-amber-800">{{ skip.label }}</span>
                            <button v-if="skipRoute" type="button" class="text-gray-500 hover:text-gray-800" v-tooltip="ctrans('Undo :skip', { skip: skip.label })" @click="openSkip(skip, false)">
                                <FontAwesomeIcon icon="fal fa-undo" fixed-width aria-hidden="true" />
                            </button>
                        </div>
                        <div class="text-gray-600">
                            {{ ctrans("Skipped") }} {{ formatDate(skip.skipped.at) }}<template v-if="skip.skipped.by"> · {{ skip.skipped.by }}</template>
                        </div>
                        <div class="text-gray-700">{{ skip.skipped.reason }}</div>
                    </div>
                    <template v-else-if="skipRoute">
                        <span v-if="skip.blocked" class="block" v-tooltip="skip.blocked">
                            <Button type="tertiary" size="xs" full disabled :label="skip.label">
                                <template #icon>
                                    <FontAwesomeIcon icon="fal fa-lock" class="text-gray-400" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </span>
                        <Button v-else type="tertiary" size="xs" full :label="skip.label" :tooltip="skip.description" @click="openSkip(skip, true)">
                            <template #icon>
                                <FontAwesomeIcon icon="fal fa-forward" class="text-amber-600" fixed-width aria-hidden="true" />
                            </template>
                        </Button>
                    </template>
                </template>
            </div>

            <PurchaseOrderChoShipping v-if="stage.key === 'handed_over' && shipping" :shipping="shipping" class="mt-2" />

            <div v-if="stage.key === 'deposit_paid' && deposit" class="mt-2">
                <Button
                    type="tertiary"
                    size="xs"
                    full
                    :label="deposit.not_needed && !deposit.agrees ? ctrans('Deposit needed after all') : ctrans('No deposit needed')"
                    :tooltip="deposit.agrees
                        ? ctrans('Click when the supplier agreed the terms and starts without a deposit: the order becomes Agreed and its next stage opens')
                        : deposit.not_needed ? ctrans('Click to ask for a deposit again, if the supplier wants one before production') : ctrans('Click to mark this order as needing no deposit, when the supplier starts production without one')"
                    :loading="savingDeposit"
                    @click="setDepositNotNeeded(deposit.agrees || !deposit.not_needed)"
                >
                    <template #icon>
                        <FontAwesomeIcon :icon="deposit.not_needed && !deposit.agrees ? 'fal fa-undo' : 'fal fa-ban'" :class="deposit.not_needed && !deposit.agrees ? 'text-gray-500' : 'text-amber-600'" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <p v-if="depositError" class="mt-1 text-xs text-red-600">{{ depositError }}</p>
            </div>

            <div v-if="stage.key === 'in_production' && sample?.required" class="mt-2 space-y-1 text-xs">
                <p v-if="sample.approved" class="text-green-700">{{ ctrans("Sample approved: the goods can ship") }}</p>
                <p v-else-if="sample.skipped" class="text-amber-700">{{ ctrans("Sample skipped: the goods can ship") }}</p>
                <p v-else-if="sample.override_reason" class="text-amber-700">
                    {{ ctrans("Ships without an approved sample") }}: <span class="text-gray-700">{{ sample.override_reason }}</span>
                </p>
                <p v-else class="text-amber-700">{{ ctrans("Sample required: the goods can't ship until it is approved") }}</p>
                <template v-if="sample.route && !sample.skipped">
                    <Button
                        v-if="!sample.approved && !sample.override_reason"
                        type="tertiary"
                        size="xs"
                        full
                        :label="ctrans('Ship without approved sample')"
                        :tooltip="ctrans('Record why the goods ship before the sample is approved')"
                        @click="openOverride"
                    >
                        <template #icon><FontAwesomeIcon icon="fal fa-exclamation-circle" class="text-amber-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button
                        v-if="sample.override_reason && !sample.approved"
                        type="tertiary"
                        size="xs"
                        full
                        :label="ctrans('Wait for the sample after all')"
                        :loading="savingSample"
                        @click="updateSample({ sample_override_reason: null })"
                    >
                        <template #icon><FontAwesomeIcon icon="fal fa-undo" class="text-gray-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <p v-if="overrideError && !overrideDialog" class="text-red-600">{{ overrideError }}</p>
                </template>
            </div>

            <div v-if="stage.key === 'received' && closeOld" class="mt-2">
                <div v-if="closeOld.close" class="rounded border border-amber-200 bg-amber-50 px-2 py-1 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-medium text-amber-800">{{ ctrans("Closed as an old PO") }}</span>
                        <button v-if="closeOld.undo_route" type="button" class="text-gray-500 hover:text-gray-800" v-tooltip="ctrans('Reopen this PO')" @click="openCloseOldUndo">
                            <FontAwesomeIcon icon="fal fa-undo" fixed-width aria-hidden="true" />
                        </button>
                    </div>
                    <div v-if="closeOld.close.stock_delivery" class="flex items-center gap-1 whitespace-nowrap text-gray-600">
                        <FontAwesomeIcon icon="fal fa-truck" fixed-width aria-hidden="true" />
                        {{ closeOld.close.stock_delivery }}
                    </div>
                    <div class="text-gray-600">
                        {{ formatDate(closeOld.close.at) }}<template v-if="closeOld.close.by"> · {{ closeOld.close.by }}</template>
                    </div>
                    <div class="text-gray-700">{{ closeOld.close.reason }}</div>
                </div>
                <Button
                    v-else-if="closeOld.route"
                    type="tertiary"
                    size="xs"
                    full
                    :label="ctrans('Close Old PO')"
                    :tooltip="ctrans('The goods of this PO were delivered before it was in aiku: close it so it leaves your open lists and the CHS score')"
                    @click="openCloseOld"
                >
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-archive" class="text-amber-600" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>

            <slot :name="`stage-${stage.key}`" :stage="stage" />
            <div class="mt-auto pt-3">
                <div class="border-t border-gray-200 pt-2 text-xs tabular-nums">
                    <div class="flex min-h-4 flex-wrap items-baseline justify-between gap-x-2 text-gray-400" v-tooltip="showsTarget(stage) ? stage.planned_note : null">
                        <template v-if="showsTarget(stage)">
                            <span>{{ ctrans("Target") }}</span>
                            <span class="whitespace-nowrap">{{ formatDate(stage.planned as string) }} {{ zDay(stage.planned as string) }}</span>
                        </template>
                    </div>
                    <div class="mt-0.5 min-h-5 whitespace-nowrap text-right text-sm font-semibold" :class="doneDateClass(stage)" v-tooltip="doneDate(stage) ? ctrans('Done. Z is the day of stage 1') : null">
                        <template v-if="doneDate(stage)">{{ formatDate(doneDate(stage)) }} {{ zDay(doneDate(stage) as string) }}</template>
                    </div>
                </div>
            </div>
            </div>
            </Teleport>
        </div>
    </div>
    </section>
    </div>
    <div v-show="!isFull && openStage" :id="openPanelId" class="stage-open-panel border-b border-gray-300 bg-gray-50 px-3 py-3 text-sm" />

    <Dialog
        :visible="!!choStage"
        modal
        :header="choStage?.label"
        :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
        :draggable="false"
        @update:visible="(visible: boolean) => !visible && (choStage = null)"
    >
        <div v-if="choStage" class="space-y-3 text-sm">
            <p class="flex items-center gap-1" :class="choStage.reached ? 'text-green-700' : 'text-gray-500'">
                <FontAwesomeIcon :icon="choStage.reached ? 'fal fa-check-circle' : 'fal fa-circle'" fixed-width aria-hidden="true" />
                <template v-if="choStage.reached && choStage.date">{{ ctrans("Handed over :date", { date: formatDate(choStage.date) as string }) }}</template>
                <template v-else-if="choStage.reached">{{ ctrans("Handed over") }}</template>
                <template v-else>{{ ctrans("Not handed over yet") }}</template>
            </p>

            <div v-if="expectedCho" class="rounded px-2 py-1.5 text-xs" :class="choLateness ? 'bg-red-50 text-red-700' : 'bg-gray-50 text-gray-600'">
                <div class="w-fit cursor-help tabular-nums" v-tooltip="expectedCho.note">
                    {{ ctrans("Expected CHO :date", { date: formatDate(expectedCho.date) as string }) }}
                </div>
                <div v-if="choLateness" class="font-medium tabular-nums">
                    <template v-if="choStage.reached">
                        {{ choLateness.days === 1 ? ctrans("Handed over 1 day late") : ctrans("Handed over :days days late", { days: choLateness.days }) }}
                    </template>
                    <template v-else>
                        {{ choLateness.days === 1 ? ctrans("1 day late") : ctrans(":days days late", { days: choLateness.days }) }}
                    </template>
                    · {{ ctrans("late since :date", { date: formatDate(choLateness.since) as string }) }}
                </div>
                <div v-else-if="!choStage.reached" class="tabular-nums">
                    <template v-if="daysBetween(new Date(), expectedCho.date) === 0">{{ ctrans("CHO today") }}</template>
                    <template v-else-if="daysBetween(new Date(), expectedCho.date) === 1">{{ ctrans("1 day to CHO") }}</template>
                    <template v-else>{{ ctrans(":days days to CHO", { days: daysBetween(new Date(), expectedCho.date) }) }}</template>
                </div>
                <div v-else class="tabular-nums text-green-700">
                    <template v-if="choStage.date && daysBetween(choStage.date, expectedCho.date) > 0">{{ ctrans("Handed over on time, :days days early", { days: daysBetween(choStage.date, expectedCho.date) }) }}</template>
                    <template v-else>{{ ctrans("Handed over on time") }}</template>
                </div>
            </div>

            <div v-if="choChecks.length">
                <div class="mb-1 text-xs font-medium text-gray-500">{{ ctrans("Ready to Roll") }}</div>
                <ul class="space-y-1">
                    <li v-for="check in choChecks" :key="check.key" class="flex items-center gap-2" :class="isRequiredSkip(check) ? 'text-amber-700' : check.done ? 'text-green-700' : 'text-gray-500'">
                        <FontAwesomeIcon :icon="check.skipped ? 'fal fa-forward' : check.done ? 'fal fa-check' : 'fal fa-circle'" fixed-width aria-hidden="true" />
                        <span>{{ check.label }}</span>
                        <span v-if="check.required === false" class="text-xs text-gray-400">{{ ctrans("(optional, does not count for CHO)") }}</span>
                        <span v-else-if="check.done && check.date" class="text-xs text-gray-400 tabular-nums">{{ formatDate(check.date) }}</span>
                    </li>
                </ul>
            </div>

            <div v-if="cho && choStage.reached" class="rounded px-2 py-1.5 text-xs" :class="cho.passed ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700'">
                <template v-if="cho.passed">{{ ctrans("CHO passed") }}</template>
                <template v-else>
                    <div class="font-medium">
                        <template v-if="cho.penalty_percentage > 0">{{ ctrans("CHO failed: agent fee −:penalty%", { penalty: cho.penalty_percentage }) }}</template>
                        <template v-else>{{ ctrans("CHO failed") }}</template>
                    </div>
                    <div>{{ cho.misses.join(", ") }}</div>
                </template>
            </div>

            <div v-if="shipping" class="border-t border-gray-100 pt-3">
                <div class="mb-1 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Shipping") }}</div>
                <PurchaseOrderChoShipping :shipping="shipping" size="md" />
            </div>

            <div v-if="choMark" class="flex flex-col gap-1">
                <span v-if="choMark.blocked" class="block" v-tooltip="choMark.blocked">
                    <Button type="tertiary" full disabled :label="markLabel(choMark)">
                        <template #icon>
                            <FontAwesomeIcon icon="fal fa-lock" class="text-gray-400" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </span>
                <Button v-else type="tertiary" full :label="markLabel(choMark)" :tooltip="markTooltip(choMark)" @click="markFromCho(choMark)">
                    <template #icon>
                        <FontAwesomeIcon :icon="choMark.date ? 'fal fa-pencil' : 'fal fa-check'" class="text-green-600" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button v-if="choMark.date && clearLabels[choMark.field]" type="negative" full :label="ctrans(clearLabels[choMark.field].label)" @click="markFromCho(choMark, true)">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-undo" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </div>
    </Dialog>

    <Dialog
        :visible="!!openedCheck"
        modal
        :header="openedCheck?.label"
        :style="{ width: openedCheck?.key === 'compliance' ? '44rem' : '32rem', maxWidth: 'calc(100vw - 2rem)' }"
        :draggable="false"
        @update:visible="(visible: boolean) => !visible && (openedCheck = null)"
    >
        <div v-if="openedCheck" class="space-y-3 text-sm">
            <p class="flex items-center gap-1" :class="isRequiredSkip(openedCheck) ? 'text-amber-700' : openedCheck.done ? 'text-green-700' : 'text-gray-500'">
                <FontAwesomeIcon :icon="openedCheck.skipped ? 'fal fa-forward' : openedCheck.done ? 'fal fa-check-circle' : 'fal fa-circle'" fixed-width aria-hidden="true" />
                <template v-if="isRequiredSkip(openedCheck) && openedCheck.date">{{ ctrans("Skipped :date", { date: formatDate(openedCheck.date) as string }) }}</template>
                <template v-else-if="openedCheck.done && openedCheck.date">{{ ctrans("Done :date", { date: formatDate(openedCheck.date) as string }) }}</template>
                <template v-else-if="openedCheck.done">{{ ctrans("Done") }}</template>
                <template v-else-if="openedCheck.required === false">{{ ctrans("Skipped") }}</template>
                <template v-else>{{ ctrans("Not done yet") }}</template>
            </p>
            <p v-if="openedCheck.required === false" class="text-xs text-gray-500">
                {{ ctrans("Not every item needs it, so it does not count for clean hand over (CHO). Complete it when the order has it.") }}
            </p>
            <Button
                v-if="openedCheckSkip"
                type="tertiary"
                :label="ctrans('Undo :check skip', { check: openedCheck.label })"
                @click="undoSkipFromCheck(openedCheckSkip)"
            >
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-undo" class="text-amber-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button
                v-if="openedCheckMark"
                type="tertiary"
                :label="openedCheckMark.date ? ctrans('Change date') : ctrans('Mark :check complete', { check: openedCheck.label })"
                @click="markFromCheck(openedCheckMark)"
            >
                <template #icon>
                    <FontAwesomeIcon :icon="openedCheckMark.date ? 'fal fa-pencil' : 'fal fa-check'" class="text-green-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <slot :name="`check-${openedCheck.key}`" :check="openedCheck" :close="() => (openedCheck = null)" />
        </div>
    </Dialog>

    <Dialog
        :visible="overrideDialog"
        modal
        :header="ctrans('Ship without approved sample')"
        :style="{ width: '28rem' }"
        @update:visible="(visible: boolean) => !visible && (overrideDialog = false)"
    >
        <div class="space-y-2 text-sm">
            <p class="text-gray-600">{{ ctrans("The goods of this order can then ship before its sample is approved. Say why; it is kept in the order's history.") }}</p>
            <span class="block text-xs text-gray-500">{{ ctrans("Reason (kept in the order's history)") }} <span class="text-red-500">*</span></span>
            <Textarea v-model="overrideReason" rows="3" autoResize class="w-full" />
            <span v-if="overrideError" class="block text-xs text-red-600">{{ overrideError }}</span>
        </div>
        <template #footer>
            <Button type="tertiary" :label="ctrans('Save')" :loading="savingSample" :disabled="!overrideReason.trim()" full @click="saveOverride">
                <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
        </template>
    </Dialog>

    <Dialog
        :visible="!!editing"
        modal
        :header="dialogHeader"
        :style="{ width: '28rem' }"
        @update:visible="(visible: boolean) => !visible && (editing = null)"
    >
        <div class="space-y-4 text-sm">
            <p v-if="editing && isClearing" class="text-gray-600">
                {{ ctrans(clearLabels[editing.field].description) }}
            </p>

            <div v-else-if="editing && fieldPurposes[editing.field]" class="space-y-2 rounded-md border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600">
                <p>{{ ctrans(fieldPurposes[editing.field].intro) }}</p>
                <ul class="list-disc space-y-1 pl-4">
                    <li v-for="use in fieldPurposes[editing.field].uses" :key="use">{{ ctrans(use) }}</li>
                </ul>
                <p v-if="fieldPurposes[editing.field].note" class="italic text-gray-400">{{ ctrans(fieldPurposes[editing.field].note!) }}</p>
            </div>

            <template v-else-if="editing && markDescriptions[editing.field]">
                <p class="text-gray-600">{{ ctrans(markDescriptions[editing.field]) }}</p>
                <p v-if="markNotes[editing.field]" class="-mt-3 text-xs text-gray-400 italic">{{ ctrans(markNotes[editing.field]) }}</p>
            </template>

            <label v-if="!isClearing" class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Date") }}</span>
                <DatePicker v-model="date" dateFormat="yy-mm-dd" :maxDate="editing?.planned ? undefined : new Date()" showIcon showButtonBar class="w-full" />
                <span v-if="!editing?.date && editing?.suggested_note" class="block text-xs text-gray-400">{{ editing.suggested_note }}</span>
                <span v-if="errors.date" class="block text-xs text-red-600">{{ errors.date }}</span>
            </label>

            <p v-if="editing?.skipped.length && !isClearing" class="text-xs text-amber-700">
                {{ ctrans("Not recorded yet: :stages", { stages: editing.skipped.join(", ") }) }}
            </p>

            <label v-if="needsReason" class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Reason (kept in the order's history)") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="reason" rows="3" autoResize class="w-full" />
                <span v-if="errors.reason" class="block text-xs text-red-600">{{ errors.reason }}</span>
            </label>
            <span v-if="errors.date && isClearing" class="block text-xs text-red-600">{{ errors.date }}</span>
            <span v-if="errors.field" class="block text-xs text-red-600">{{ errors.field }}</span>
        </div>

        <template #footer>
            <Button type="tertiary" :label="ctrans('Cancel')" @click="editing = null">
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button v-if="editing && isClearing" type="tertiary" :label="ctrans(clearLabels[editing.field].label)" :loading="saving" :disabled="!reason.trim()" @click="save" full>
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-undo" class="text-amber-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <Button v-else :type="editing && markDescriptions[editing.field] ? 'secondary' : 'tertiary'" :label="ctrans('Save')" :loading="saving" :disabled="needsReason && !reason.trim()" @click="save" full>
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </template>
    </Dialog>

    <Dialog
        :visible="!!skipping"
        modal
        :header="skipping ? (skipping.skipped ? skipping.skip.label : ctrans('Undo :skip', { skip: skipping.skip.label })) : undefined"
        :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
        @update:visible="(visible: boolean) => !visible && (skipping = null)"
    >
        <div v-if="skipping" class="space-y-3 text-sm">
            <p class="text-gray-600">{{ skipping.skipped ? skipping.skip.description : ctrans("The step is asked for again, as if it had never been skipped.") }}</p>
            <label class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Reason (kept in the order's history)") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="skipReason" rows="3" autoResize class="w-full" />
                <span v-if="skipErrors.reason" class="block text-xs text-red-600">{{ skipErrors.reason }}</span>
            </label>
            <span v-if="skipErrors.key" class="block text-xs text-red-600">{{ skipErrors.key }}</span>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="skipping = null">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="skipping?.skipped ? ctrans('Skip') : ctrans('Undo')" :loading="savingSkip" :disabled="!skipReason.trim()" @click="saveSkip">
                    <template #icon><FontAwesomeIcon :icon="skipping?.skipped ? 'fal fa-forward' : 'fal fa-undo'" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
    <Dialog
        :visible="rejectingDepositRequest"
        modal
        :header="ctrans('Reject deposit request')"
        :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }"
        :draggable="false"
        @update:visible="(visible: boolean) => !visible && (rejectingDepositRequest = false)"
    >
        <div class="space-y-3 text-sm">
            <p class="text-gray-600">{{ ctrans("The supplier is emailed and sees on its page: Your deposit request has been rejected because (your reason). Please resubmit to continue.") }}</p>
            <label class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Reason") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="depositRejectReason" rows="3" autoResize class="w-full" />
                <span v-if="depositRejectErrors.reason" class="block text-xs text-red-600">{{ depositRejectErrors.reason }}</span>
            </label>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="rejectingDepositRequest = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="delete" full :label="ctrans('Reject request')" :loading="savingDepositReject" :disabled="!depositRejectReason.trim()" @click="saveDepositReject" />
            </div>
        </template>
    </Dialog>

    <Dialog
        :visible="closeOldDialog"
        modal
        :header="ctrans('Close Old PO')"
        :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }"
        :draggable="false"
        @update:visible="(visible: boolean) => !visible && (closeOldDialog = false)"
    >
        <div class="space-y-3 text-sm">
            <p class="text-gray-600">{{ ctrans("For a PO whose goods were delivered before it was in aiku. It is closed as Counted & Costed, leaves the open PO lists, the stages before it stay not recorded and it is left out of the CHS score.") }}</p>

            <label class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Stock delivery (optional)") }}</span>
                <Select
                    v-model="closeOldForm.stock_delivery_id"
                    :options="stockDeliveryOptions"
                    optionLabel="label"
                    optionValue="value"
                    :placeholder="stockDeliveryOptions.length ? ctrans('No stock delivery') : ctrans('No received stock delivery carries these SKOs')"
                    :disabled="!stockDeliveryOptions.length"
                    showClear
                    filter
                    class="w-full"
                />
                <span class="block text-xs text-gray-400">{{ ctrans("The received delivery that brought these goods, if there is one.") }}</span>
                <span v-if="closeOldErrors.stock_delivery_id" class="block text-xs text-red-600">{{ closeOldErrors.stock_delivery_id }}</span>
            </label>

            <label class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Reason (kept in the order's history)") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="closeOldForm.reason" rows="3" autoResize class="w-full" />
                <span v-if="closeOldErrors.reason" class="block text-xs text-red-600">{{ closeOldErrors.reason }}</span>
            </label>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="closeOldDialog = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Close Old PO')" :loading="savingCloseOld" :disabled="!closeOldForm.reason.trim()" @click="saveCloseOld">
                    <template #icon><FontAwesomeIcon icon="fal fa-archive" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>

    <Dialog
        :visible="closeOldUndoDialog"
        modal
        :header="ctrans('Reopen this PO')"
        :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
        :draggable="false"
        @update:visible="(visible: boolean) => !visible && (closeOldUndoDialog = false)"
    >
        <div class="space-y-3 text-sm">
            <p class="text-gray-600">{{ ctrans("The PO goes back to the state it had before it was closed, the linked stock delivery is unlinked and the CHS score counts it again as before.") }}</p>
            <label class="block space-y-1">
                <span class="block text-xs text-gray-500">{{ ctrans("Reason (kept in the order's history)") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="closeOldUndoReason" rows="3" autoResize class="w-full" />
                <span v-if="closeOldErrors.reason" class="block text-xs text-red-600">{{ closeOldErrors.reason }}</span>
            </label>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="closeOldUndoDialog = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="tertiary" full :label="ctrans('Reopen')" :loading="savingCloseOld" :disabled="!closeOldUndoReason.trim()" @click="undoCloseOld">
                    <template #icon><FontAwesomeIcon icon="fal fa-undo" class="text-amber-600" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </template>
    </Dialog>
    </div>
</template>

<style scoped>
.stage-open-panel :deep(.flex-col.gap-1:has(> button, > span > button, > a)) {
    flex-direction: row;
    flex-wrap: wrap;
}
.stage-open-panel :deep(button.w-full) {
    width: auto;
}
.stage-view-toggle {
    padding: 1px;
}
.stage-view-toggle :deep(.p-togglebutton) {
    font-size: 0.6875rem;
    line-height: 1rem;
}
.stage-view-toggle :deep(.p-togglebutton-content) {
    padding: 0 0.5rem;
}
</style>

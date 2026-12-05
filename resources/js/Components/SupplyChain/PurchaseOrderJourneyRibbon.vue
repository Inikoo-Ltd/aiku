<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { Link } from "@inertiajs/vue3"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Checkbox from "primevue/checkbox"
import { faUserTie, faIndustryAlt, faBuilding, faSparkles, faRedoAlt, faChevronRight, faCheck, faExclamationTriangle, faPeopleArrows, faClipboardList, faUser, faTrashAlt, faTag } from "@fal"

library.add(faUserTie, faIndustryAlt, faBuilding, faSparkles, faRedoAlt, faChevronRight, faCheck, faExclamationTriangle, faPeopleArrows, faClipboardList, faUser, faTrashAlt, faTag)

export interface JourneySegment {
    key: string
    label: string
    description: string
    state: "done" | "skipped" | "untracked" | "on_track" | "at_risk" | "overdue" | "future"
    done_at: string | null
    planned_at: string
    forecast_at: string
    behind_plan: boolean
    days_overdue: number
    mark_column: string | null
    checks?: { key: string; label: string; done: boolean; date: string | null }[]
    no_deposit?: boolean
    set_by?: "supplier" | "buyer" | null
}

export type DeleteBlocker = "state" | "items" | "deposit" | "goods" | "delivery"

export interface JourneyRibbon {
    key: string
    id: number
    slug: string | null
    reference: string
    description?: string | null
    supplier_code: string | null
    supplier_name: string | null
    mark_route: routeType | null
    organisation_code: string
    organisation_name: string
    supplier_company: string | null
    supplier_nickname: string | null
    agent_name: string | null
    agent_slug: string | null
    supplier_route?: routeType | null
    placed_by: string | null
    journey: "agent" | "supplier" | "partner"
    parent_code: string | null
    parent_name: string | null
    buyer_name: string | null
    type: "npo" | "reorder"
    amount: number | null
    currency_code: string
    amount_grp: number | null
    created_at: string
    current_stage: string | null
    current_label: string | null
    status: "on_track" | "at_risk" | "overdue" | "completed"
    days_overdue: number
    eta: string | null
    route: routeType | null
    segments: JourneySegment[]
    state?: string
    skipped_stages?: string[]
    is_deletable?: boolean
    delete_blockers?: DeleteBlocker[]
    lines?: number | null
    cancelled_lines?: number | null
    pending_price_changes?: number
}

const props = defineProps<{
    ribbon: JourneyRibbon
    stages: { key: string; label: string; description: string; markable: boolean }[]
    groupCurrency: string
    canMark: boolean
    expandAll: boolean
    selectable?: boolean
    selected?: boolean
    stageActions?: Record<string, string>
}>()

const emit = defineEmits<{
    mark: [ribbon: JourneyRibbon, segment: JourneySegment, event: MouseEvent]
    toggleSelect: [ribbon: JourneyRibbon, selected: boolean]
    delete: [ribbon: JourneyRibbon]
}>()

const deleteBlockedTooltip = computed(() => {
    if (props.ribbon.is_deletable) {
        return null
    }
    const reasons: Record<DeleteBlocker, string> = {
        state: ctrans("Already received"),
        items: ctrans("Some items still have a value"),
        deposit: ctrans("Has a deposit, deposit request or agent payment"),
        goods: ctrans("Goods already received by the agent"),
        delivery: ctrans("Has a stock delivery")
    }
    const lines = (props.ribbon.delete_blockers ?? []).map((reason) => `• ${reasons[reason]}`)
    return [ctrans("Can not be deleted:"), ...lines].join("\n")
})

const isOpen = ref(props.expandAll)
watch(() => props.expandAll, (value) => (isOpen.value = value))

function toggleFromDetails(event: MouseEvent): void {
    if ((event.target as HTMLElement).closest("a, button, .p-checkbox") || window.getSelection()?.toString()) {
        return
    }
    isOpen.value = !isOpen.value
}

const segmentsByKey = computed(() => Object.fromEntries(props.ribbon.segments.map((segment) => [segment.key, segment])))

const journeyIcon = { agent: "fal fa-user-tie", supplier: "fal fa-industry-alt", partner: "fal fa-building" }

const journeyLabel = { agent: ctrans("Agent"), supplier: ctrans("Direct supplier"), partner: ctrans("Inter-company") }

const isCurrent = (segment: JourneySegment) => ["on_track", "at_risk", "overdue"].includes(segment.state)

const cellClass: Record<JourneySegment["state"], string> = {
    done: "border-emerald-300 bg-emerald-50 text-emerald-900",
    skipped: "border-emerald-200 bg-[#f4fbf8] text-emerald-700",
    untracked: "border-dashed border-gray-200 bg-white text-gray-400",
    on_track: "border-2 border-[var(--app-accent)] bg-white text-gray-900",
    at_risk: "border-2 border-amber-400 bg-amber-50 text-gray-900",
    overdue: "border-2 border-red-400 bg-red-50 text-gray-900",
    future: "border-gray-200 bg-gray-50 text-gray-500"
}

const statusClass: Record<JourneyRibbon["status"], string> = {
    on_track: "text-emerald-600",
    at_risk: "text-amber-600",
    overdue: "text-red-600",
    completed: "text-gray-600"
}

const statusLabel = computed(() => ({
    on_track: ctrans("On track"),
    at_risk: ctrans("At risk"),
    overdue: ctrans("Overdue"),
    completed: ctrans("Completed")
})[props.ribbon.status])

const chainReach = computed(() => {
    const currentIndex = props.stages.findIndex((stage) => segmentsByKey.value[stage.key] && isCurrent(segmentsByKey.value[stage.key]))
    if (currentIndex >= 0) {
        return { current: currentIndex, reached: currentIndex }
    }
    if (props.ribbon.status === "completed") {
        return { current: -1, reached: props.stages.length - 1 }
    }
    const reached = props.stages.reduce((last, stage, index) => ["done", "skipped"].includes(segmentsByKey.value[stage.key]?.state ?? "") ? index : last, -1)
    return { current: -1, reached }
})

const lastShownIndex = computed(() => props.stages.reduce((last, stage, index) => segmentsByKey.value[stage.key] || tracksAbsent(stage) ? index : last, -1))

function linkClass(fromIndex: number): string {
    const { current, reached } = chainReach.value
    if (current >= 0 && fromIndex === Math.max(current - 1, 0)) {
        const state = segmentsByKey.value[props.stages[current].key]?.state
        return `journey-link-active journey-link-${state}`
    }
    return fromIndex + 1 <= reached ? "journey-link-done" : "journey-link-future"
}

const currentSegment = computed(() => props.ribbon.segments.find((segment) => segment.key === props.ribbon.current_stage) ?? null)
const currentNumber = computed(() => props.stages.findIndex((stage) => stage.key === props.ribbon.current_stage) + 1)

const dayZero = computed(() => {
    const submitted = segmentsByKey.value.submitted
    const isSubmitted = submitted?.state === "done" || submitted?.state === "skipped"
    return (isSubmitted ? submitted.done_at ?? props.ribbon.created_at : new Date().toISOString()).slice(0, 10)
})

function dayNumber(date: string | null): number | null {
    if (!date) {
        return null
    }
    return Math.round((Date.parse(date.slice(0, 10)) - Date.parse(dayZero.value)) / 86400000)
}

function zDay(date: string | null): string {
    const day = dayNumber(date)
    return day === null ? "" : `Z${day < 0 ? "" : "+"}${day}`
}

function absentStage(stage: { key: string; label: string; description: string }): JourneySegment {
    return {
        key: stage.key,
        label: stage.label,
        description: stage.description,
        state: "untracked",
        done_at: null,
        planned_at: "",
        forecast_at: "",
        behind_plan: false,
        days_overdue: 0,
        mark_column: stage.key
    }
}

function tracksAbsent(stage: { key: string; markable: boolean }): boolean {
    return props.ribbon.journey === "supplier" && stage.markable
}

function absentTitle(key: string): string {
    if (key === "deposit_paid") {
        return ctrans("No deposit on this order")
    }
    if (key === "products_online") {
        return ctrans("No products for sale on this order")
    }
    return ctrans("Not used for orders between AW companies")
}

function shortDate(date: string | null): string {
    if (!date) {
        return ""
    }
    return useFormatTime(date, { formatTime: "d MMM ''yy" })
}

function amount(value: number | null, currency: string, digits = 0): string {
    if (value === null) {
        return ""
    }
    return new Intl.NumberFormat("en-GB", { style: "currency", currency, maximumFractionDigits: digits }).format(value)
}

function setByLabel(segment: JourneySegment): string | null {
    if (segment.set_by === "supplier") {
        return ctrans("Set by supplier")
    }
    if (segment.set_by === "buyer") {
        return ctrans("Set by buyer")
    }
    return null
}

function cellTitle(segment: JourneySegment): string {
    if (segment.no_deposit) {
        return [ctrans("No deposit needed"), setByLabel(segment), segment.done_at ? useFormatTime(segment.done_at) : null].filter(Boolean).join("\n")
    }
    const parts = [segment.label, segment.description]
    if (segment.done_at) {
        parts.push(`${ctrans("Done")}: ${useFormatTime(segment.done_at)}`)
    } else if (segment.state === "skipped") {
        parts.push(ctrans("Not recorded, a later stage is done"))
    } else if (segment.state === "untracked") {
        parts.push(ctrans("Not recorded on this order. Mark it done when it happens"))
    }
    if (segment.checks?.length) {
        parts.push(segment.checks.map((check) => `${check.done ? "✓" : "○"} ${check.label}`).join("   "))
    }
    if (segment.planned_at) {
        parts.push(`${ctrans("Target")}: ${useFormatTime(segment.planned_at)}`)
    }
    if (segment.behind_plan) {
        parts.push(ctrans("Behind plan, now expected :date", { date: useFormatTime(segment.forecast_at) }))
    }
    if (segment.days_overdue) {
        parts.push(ctrans(":days days overdue", { days: segment.days_overdue }))
    }
    const blocked = blockedReason(segment)
    if (props.canMark && segment.mark_column !== null && blocked) {
        parts.push(blocked)
    } else if (stageAction(segment)) {
        parts.push(stageAction(segment)!)
    } else if (isMarkable(segment)) {
        parts.push(ctrans("Click to mark done"))
    }
    return parts.join("\n")
}

/* Stages go strictly in order (INI-239): a submitted order agrees its terms first, then only the stage after the last one done takes a mark */
function blockedReason(segment: JourneySegment): string | null {
    if (segment.done_at) {
        return null
    }
    if (props.ribbon.state === "submitted") {
        return ctrans("Agree the terms first: pay the deposit or mark No deposit needed")
    }
    const index = props.ribbon.segments.indexOf(segment)
    const isPassed = (candidate: JourneySegment) => ["done", "skipped"].includes(candidate.state)
        || ["submitted", "deposit_paid"].includes(candidate.key)
        || !!props.ribbon.skipped_stages?.includes(candidate.key)
    const lastPassed = props.ribbon.segments.reduce((last, candidate, candidateIndex) => isPassed(candidate) ? candidateIndex : last, -1)
    const open = props.ribbon.segments[lastPassed + 1]
    return open && index > lastPassed + 1 ? ctrans("Finish :stage first", { stage: open.label }) : null
}

function stageAction(segment: JourneySegment): string | null {
    return isCurrent(segment) ? props.stageActions?.[segment.key] ?? null : null
}

function isMarkable(segment: JourneySegment): boolean {
    return (props.canMark && segment.mark_column !== null && !blockedReason(segment)) || stageAction(segment) !== null
}
</script>

<template>
    <tbody class="border-b border-gray-100 last:border-0">
        <tr>
            <td class="min-w-[17rem] max-w-[22rem] cursor-pointer py-2 pl-2 pr-3 align-middle" @click="toggleFromDetails">
                <div class="flex items-start gap-1.5">
                    <span
                        v-if="selectable"
                        v-tooltip="deleteBlockedTooltip"
                        class="shrink-0 self-center">
                        <Checkbox
                            :modelValue="!!selected"
                            binary
                            :disabled="!ribbon.is_deletable"
                            :inputId="`delete-${ribbon.key}`"
                            :aria-label="ctrans('Select :reference', { reference: ribbon.reference })"
                            @update:modelValue="(value) => emit('toggleSelect', ribbon, !!value)" />
                    </span>
                    <button
                        type="button"
                        class="shrink-0 self-center rounded p-0.5 text-gray-400 hover:text-gray-700"
                        :aria-expanded="isOpen"
                        :aria-label="isOpen ? ctrans('Hide details') : ctrans('Show details')"
                        @click="isOpen = !isOpen">
                        <FontAwesomeIcon icon="fal fa-chevron-right" class="transition-transform" :class="{ 'rotate-90': isOpen }" fixed-width aria-hidden="true" />
                    </button>
                    <slot name="details" :ribbon="ribbon">
                    <div class="min-w-0 flex-1 space-y-1 text-xs text-gray-600">
                        <div class="flex items-center gap-1.5 pb-1.5">
                            <FontAwesomeIcon v-tooltip="journeyLabel[ribbon.journey]" :icon="journeyIcon[ribbon.journey]" class="shrink-0 text-gray-600" fixed-width aria-hidden="true" />
                            <div class="flex min-w-0 flex-col">
                                <Link v-if="ribbon.supplier_route" :href="route(ribbon.supplier_route.name, ribbon.supplier_route.parameters)" class="text-sm font-semibold leading-snug text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline" :title="ribbon.parent_code ?? ''">{{ ribbon.supplier_company ?? ribbon.parent_name ?? ribbon.parent_code }}</Link>
                                <span v-else class="text-sm font-semibold leading-snug text-gray-900" :title="ribbon.parent_code ?? ''">{{ ribbon.supplier_company ?? ribbon.parent_name ?? ribbon.parent_code }}</span>
                                <span v-if="ribbon.supplier_nickname" class="text-gray-500">{{ ribbon.supplier_nickname }}</span>
                            </div>
                            <span class="ml-auto flex shrink-0 flex-col items-end gap-0.5">
                                <span class="whitespace-nowrap text-sm font-semibold text-gray-700" :title="ribbon.amount !== null ? amount(ribbon.amount, ribbon.currency_code, 2) : ''">
                                    {{ ribbon.amount_grp !== null ? amount(ribbon.amount_grp, groupCurrency) : amount(ribbon.amount, ribbon.currency_code) }}
                                </span>
                                <span class="whitespace-nowrap rounded border border-gray-200 px-1.5 text-gray-600" :title="ctrans('Calendar days since the order was submitted (Day Zero). Stays at Z+0 until it is submitted')">
                                    {{ ctrans("Age") }} {{ zDay(new Date().toISOString()) }}
                                </span>
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-1">
                            <span class="flex items-center gap-1">
                                <FontAwesomeIcon v-tooltip="ctrans('Placed by')" icon="fal fa-user" class="shrink-0 text-gray-400" fixed-width aria-hidden="true" />
                                {{ ribbon.placed_by ?? ctrans("Unknown") }}
                            </span>
                            <span class="text-gray-400">·</span>
                            <span :title="ribbon.organisation_code">{{ ctrans("for :organisation", { organisation: ribbon.organisation_name }) }}</span>
                        </div>
                        <div v-if="ribbon.agent_name" class="flex items-center gap-1">
                            <FontAwesomeIcon v-tooltip="ctrans('Agent')" icon="fal fa-people-arrows" class="shrink-0 text-gray-400" fixed-width aria-hidden="true" />
                            <Link v-if="ribbon.agent_slug" :href="route('grp.supply-chain.agents.show', { agent: ribbon.agent_slug })" class="text-[var(--app-accent)] hover:text-[var(--app-accent-strong)] hover:underline">{{ ribbon.agent_name }}</Link>
                            <span v-else>{{ ribbon.agent_name }}</span>
                        </div>
                        <div class="flex items-center gap-1">
                            <FontAwesomeIcon v-tooltip="ctrans('Purchase order')" icon="fal fa-clipboard-list" class="shrink-0 text-gray-400" fixed-width aria-hidden="true" />
                            <Link v-if="ribbon.route" :href="route(ribbon.route.name, ribbon.route.parameters)" class="min-w-0 truncate whitespace-nowrap text-gray-600 hover:underline" :title="ribbon.reference">
                                {{ ribbon.reference }}
                            </Link>
                            <span v-else class="min-w-0 truncate whitespace-nowrap" :title="ribbon.reference">{{ ribbon.reference }}</span>
                            <FontAwesomeIcon
                                v-tooltip="ribbon.type === 'npo' ? ctrans('NPO: has products never received before') : ctrans('Reorder')"
                                :icon="ribbon.type === 'npo' ? 'fal fa-sparkles' : 'fal fa-redo-alt'"
                                class="shrink-0"
                                :class="ribbon.type === 'npo' ? 'text-gray-700' : 'text-gray-400'"
                                fixed-width
                                aria-hidden="true" />
                        </div>
                        <div v-if="ribbon.description" class="truncate pl-5 text-gray-500" v-tooltip="ribbon.description">{{ ribbon.description }}</div>
                        <component
                            :is="ribbon.route ? Link : 'span'"
                            v-if="ribbon.pending_price_changes"
                            :href="ribbon.route ? route(ribbon.route.name, ribbon.route.parameters) : undefined"
                            v-tooltip="ctrans('The agent asked to change the price of :count items. Open the order to accept or reject', { count: ribbon.pending_price_changes })"
                            class="inline-flex items-center gap-1 whitespace-nowrap rounded border border-amber-300 bg-amber-50 px-1.5 py-0.5 font-medium text-amber-800 hover:bg-amber-100">
                            <FontAwesomeIcon icon="fal fa-tag" class="shrink-0" fixed-width aria-hidden="true" />
                            {{ ctrans("Price change requested (:count)", { count: ribbon.pending_price_changes }) }}
                        </component>
                    </div>
                    </slot>
                </div>
            </td>
            <td v-for="(stage, stageIndex) in stages" :key="stage.key" class="journey-stage-cell px-1 py-2 align-middle">
                <span v-if="stageIndex < lastShownIndex" class="journey-link" :class="linkClass(stageIndex)" aria-hidden="true" />
                <template v-for="key in [stage.key]" :key="key">
                <button
                    v-if="segmentsByKey[key]"
                    type="button"
                    :title="cellTitle(segmentsByKey[key])"
                    class="relative z-[1] flex mx-auto h-11 w-[6.25rem] flex-col items-center justify-center rounded-md border px-1.5 text-[11px] leading-tight focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-700"
                    :class="[cellClass[segmentsByKey[key].state], isCurrent(segmentsByKey[key]) && `journey-current journey-current-${segmentsByKey[key].state}`, isMarkable(segmentsByKey[key]) ? 'cursor-pointer hover:brightness-95' : 'cursor-default']"
                    @click="isMarkable(segmentsByKey[key]) && emit('mark', ribbon, segmentsByKey[key], $event)">
                    <template v-if="segmentsByKey[key].no_deposit">
                        <span class="font-semibold"><FontAwesomeIcon icon="fal fa-check" aria-hidden="true" /></span>
                        <span class="line-clamp-2">{{ ctrans("No deposit needed") }}</span>
                    </template>
                    <template v-else-if="segmentsByKey[key].state === 'done'">
                        <span class="font-semibold">
                            <FontAwesomeIcon icon="fal fa-check" aria-hidden="true" />
                            {{ segmentsByKey[key].done_at ? zDay(segmentsByKey[key].done_at) : "" }}
                        </span>
                        <span class="truncate">{{ segmentsByKey[key].done_at ? shortDate(segmentsByKey[key].done_at) : ctrans("Done") }}</span>
                    </template>
                    <template v-else-if="segmentsByKey[key].state === 'skipped'">
                        <FontAwesomeIcon icon="fal fa-check" aria-hidden="true" />
                        <span>{{ ctrans("Not recorded") }}</span>
                    </template>
                    <template v-else-if="segmentsByKey[key].state === 'untracked'">—</template>
                    <template v-else-if="segmentsByKey[key].state === 'future'">
                        <span class="font-semibold" :class="{ 'line-through': segmentsByKey[key].behind_plan }">{{ zDay(segmentsByKey[key].planned_at) }}</span>
                        <span>{{ ctrans("Target") }}</span>
                    </template>
                    <template v-else>
                        <span class="line-clamp-2 font-semibold">
                            <FontAwesomeIcon
                                v-if="segmentsByKey[key].state !== 'on_track'"
                                icon="fal fa-exclamation-triangle"
                                :class="segmentsByKey[key].state === 'overdue' ? 'text-red-600' : 'text-amber-600'"
                                aria-hidden="true" />
                            {{ ribbon.current_label ?? segmentsByKey[key].label }}
                        </span>
                        <span v-if="segmentsByKey[key].state === 'overdue'" class="font-semibold text-red-600">{{ ctrans(":days d late", { days: segmentsByKey[key].days_overdue }) }}</span>
                        <span v-else>{{ zDay(segmentsByKey[key].planned_at) }} {{ ctrans("target") }}</span>
                    </template>
                </button>
                <button
                    v-else-if="canMark && tracksAbsent(stage)"
                    type="button"
                    :title="`${stage.label}\n${stage.description}\n${ctrans('Not recorded on this order. Click to mark done')}`"
                    class="relative z-[1] flex mx-auto h-11 w-[6.25rem] cursor-pointer items-center justify-center rounded-md border border-dashed border-gray-200 bg-white text-gray-400 hover:brightness-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-700"
                    @click="emit('mark', ribbon, absentStage(stage), $event)">—</button>
                <div v-else-if="tracksAbsent(stage)" class="relative z-[1] mx-auto flex h-11 w-[6.25rem] items-center justify-center rounded-md border border-dashed border-gray-200 bg-white text-gray-400" :title="ctrans('Not recorded on this order')">—</div>
                <div v-else class="h-11" :title="absentTitle(stage.key)" />
                </template>
            </td>
            <td class="whitespace-nowrap py-2 pl-3 pr-3 align-middle">
                <div class="text-sm font-semibold" :class="statusClass[ribbon.status]">
                    {{ statusLabel }}
                    <span v-if="ribbon.status === 'overdue'" class="font-normal">+{{ ribbon.days_overdue }}d</span>
                </div>
                <div class="text-xs text-gray-500">
                    {{ ribbon.status === "completed" ? (ribbon.eta ? `${ctrans("Finished")} ${shortDate(ribbon.eta)}` : "") : `${ctrans("ETA")} ${shortDate(ribbon.eta)}` }}
                </div>
                <Button
                    v-if="selectable && ribbon.is_deletable"
                    type="tertiary"
                    size="xs"
                    class="mt-1"
                    :label="ctrans('Delete')"
                    @click="emit('delete', ribbon)">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-trash-alt" class="text-amber-600" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </td>
        </tr>
        <tr v-if="isOpen" class="bg-gray-50">
            <td :colspan="stages.length + 2" class="px-3 py-2">
                <div class="sticky left-3 flex max-w-[calc(100vw-4rem)] flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                    <template v-if="currentSegment">
                        <span class="font-semibold text-gray-900">{{ currentNumber }} · {{ currentSegment.label }}</span>
                        <span class="text-gray-700">
                            {{ ctrans("Next action") }}: <span class="font-medium">{{ ribbon.current_label }}</span>
                            · {{ ctrans("Target") }} {{ shortDate(currentSegment.planned_at) }} ({{ zDay(currentSegment.planned_at) }})
                            <span v-if="currentSegment.days_overdue" class="font-semibold text-red-600">· {{ ctrans(":days days overdue", { days: currentSegment.days_overdue }) }}</span>
                        </span>
                        <span v-if="currentSegment.checks?.length" class="flex flex-wrap gap-1">
                            <span
                                v-for="check in currentSegment.checks"
                                :key="check.key"
                                class="inline-flex items-center gap-1 rounded border px-2 py-0.5 text-xs"
                                :class="check.done ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-800'"
                                :title="check.date ? useFormatTime(check.date) : ctrans('Not done yet')">
                                {{ check.label }}
                                <FontAwesomeIcon :icon="check.done ? 'fal fa-check' : 'fal fa-exclamation-triangle'" aria-hidden="true" />
                            </span>
                        </span>
                        <Button
                            v-if="isMarkable(currentSegment)"
                            type="tertiary"
                            size="xs"
                            :label="ctrans('Mark :stage done', { stage: currentSegment.label })"
                            @click="(event: MouseEvent) => emit('mark', ribbon, currentSegment!, event)" />
                    </template>
                    <span v-else class="text-gray-700">
                        {{ ribbon.status === "completed" ? ctrans("Every stage is done") : ctrans("Not started yet") }}
                    </span>
                    <Link v-if="ribbon.route" :href="route(ribbon.route.name, ribbon.route.parameters)" class="text-gray-700 underline hover:text-gray-900">
                        {{ ctrans("Documents & activity") }}
                    </Link>
                </div>
            </td>
        </tr>
    </tbody>
</template>

<style scoped>
.journey-stage-cell {
    position: relative;
}

.journey-link {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 100%;
    height: 3px;
    transform: translateY(-50%);
    pointer-events: none;
}

.journey-link-done {
    background: #34d399;
}

.journey-link-future {
    height: 4px;
    background: radial-gradient(circle, #cbd5e1 1.5px, transparent 2px) 0 50% / 8px 4px repeat-x;
}

.journey-current {
    --journey-link-colour: var(--app-accent);
}

.journey-link-active {
    height: 12px;
}

.journey-link-active::before {
    content: "";
    position: absolute;
    top: 50%;
    left: 0;
    right: 0;
    height: 2px;
    transform: translateY(-50%);
    background: #d1d5db;
}

.journey-link-active::after {
    content: "";
    position: absolute;
    top: 0;
    width: 12px;
    height: 12px;
    background-color: #6b7280;
    mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath d='M4 1.5l4.5 4.5L4 10.5' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    mask-size: 12px 12px;
    animation: journey-link-travel 3s ease-in-out infinite;
}

.journey-current-at_risk {
    --journey-link-colour: #f59e0b;
}

.journey-current-overdue {
    --journey-link-colour: #ef4444;
}

.journey-current {
    animation: journey-current-pulse 3s ease-out infinite;
}

@keyframes journey-link-travel {
    0% {
        left: 3.25rem;
        opacity: 0;
    }
    20%,
    80% {
        opacity: 1;
    }
    100% {
        left: calc(100% - 3.25rem - 12px);
        opacity: 0;
    }
}

@keyframes journey-current-pulse {
    0% {
        box-shadow: 0 0 0 0 color-mix(in srgb, var(--journey-link-colour) 45%, transparent);
    }
    70%,
    100% {
        box-shadow: 0 0 0 7px transparent;
    }
}
</style>

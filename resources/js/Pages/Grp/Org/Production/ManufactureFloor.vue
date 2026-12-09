<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 08 Aug 2026 22:00:00 Central European Summer Time, Mijas, Spain
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { ctrans, ctransChoice } from '@/Composables/useTrans'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import PageHeading from '@/Components/Headings/PageHeading.vue'
import ManufactureWorkingCard from '@/Components/ManufactureWorkingCard.vue'
import TrialRunBrief, { type TrialRunBriefData } from '@/Components/Production/TrialRunBrief.vue'
import TrialRunFormulation from '@/Components/Production/TrialRunFormulation.vue'
import DevelopmentFeedback from '@/Components/Production/DevelopmentFeedback.vue'
import Select from 'primevue/select'
import InputText from 'primevue/inputtext'
import Checkbox from 'primevue/checkbox'
import Dialog from 'primevue/dialog'
import Button from '@/Components/Elements/Buttons/Button.vue'
import SegmentedToggle from '@/Components/Utils/SegmentedToggle.vue'
import TappableArtefactImage from '@/Components/Production/TappableArtefactImage.vue'
import { capitalize } from '@/Composables/capitalize'
import { mixBatchesLabel } from '@/Composables/mixBatches'
import { packCount, pieceWord, progressLabel, unitWord } from '@/Composables/packs'
import { PageHeadingTypes } from '@/types/PageHeading'
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faFlask, faIndustry, faLink, faPrint, faTasks, faTimes, faUsers } from "@fal"
library.add(faIndustry, faLink, faPrint, faTimes, faUsers)

interface NonProductiveActivity {
    value: string
    label: string
    job_orders: { id: number, label: string }[] | null
    needs_reason?: boolean
}

interface FloorStep {
    id: number
    task_name: string
    state: string
    quantity_made: number
    quantity_required: number
    unit: string | null
    mix_batch_kg: number | null
    pack_size: number | null
    unit_name: string | null
    piece_name: string | null
    blocked_by_step: string | null
    worked_by: string[]
    working_on_by: string[]
    seconds: number
}

interface CombinedLine {
    id: number
    artefact_code: string
    artefact_name: string
    job_order_reference: string
    quantity_required: number
    quantity_made: number
}

interface MixPool {
    lines: { artefact_code: string, job_order_reference: string, units: number, quantity: number }[]
    unit: string | null
    needed: number
    in_stock: number | null
    mixes: number | null
    batch_kg: number | null
    left_after_kg: number | null
    keeps_extra_pieces: boolean
}

interface TrialRun {
    id: number
    job_order_id: number
    reference: string
    sku: string
    step: string | null
    step_name: string | null
    status: string
    status_label: string
    is_approved: boolean
    can_amend: boolean
    brief_route: { name: string, parameters: object }
}

interface FloorTask {
    id: number
    state: string
    position: number
    manufacture_task_id: number
    task_code: string
    task_name: string
    step: string
    is_piece_rate: boolean
    artefact_code: string
    artefact_name: string
    artefact_family_id: number | null
    artefact_image: object | null
    artefact_images?: { source: object | null }[]
    job_order_reference: string
    order_reference: string | null
    order_waiting_days?: number | null
    packing_slips_url: string | null
    continued_from: string | null
    continued_in: string | null
    artisan: string | null
    is_mine: boolean
    waiting_for: string[]
    working_on_by: string[]
    split?: null | { others_left: number, step_left: number, step_made: number, artisans: { name: string | null, quantity: number, made: number, is_mine: boolean }[] }
    blocked_by_step: string | null
    can_start: boolean
    steps: FloorStep[]
    pack_size: number | null
    unit: string | null
    unit_name: string | null
    piece_name: string | null
    kg_per_unit: number | null
    mix_batch_kg: number | null
    mix_pool: MixPool | null
    is_shared_mix: boolean
    only_for: string[]
    quantity_required: number
    quantity_made: number
    combined: CombinedLine[] | null
    separate_route: null | { name: string, parameters: object }
    start_route: { name: string, parameters: object }
    is_quantity_only: boolean
    in_development?: { id: number, code: string }[]
    trial_run: null | {
        job_order_id: number
        needs_formulation: boolean
        brief_route: { name: string, parameters: object }
    }
}

const props = defineProps<{
    title: string
    server_time: string
    production_id: number
    pageHead: PageHeadingTypes
    break_options: number[]
    break_route: { name: string, parameters: object }
    open_break: null | {
        id: number
        planned_minutes: number | null
        overrun_tolerance_minutes: number
        started_at: string
        is_clocked_out: boolean
        is_shift_end: boolean
        worked_seconds: number | null
        end_route: { name: string, parameters: object }
    }
    non_productive: {
        route: { name: string, parameters: object }
        activities: NonProductiveActivity[]
        job_orders: { id: number, label: string }[]
    }
    open_session: null | {
        id: number
        started_at: string
        activity?: { type: string, label: string }
        task: FloorTask
        close_route: { name: string, parameters: object }
        band_feedback: null | {
            band0_hourly_rate: number
            bands: { code: string, name: string | null, hourly_rate: number, target_units_per_hour: number }[]
            session: { started_at: string, break_minutes: number, quantity_made: number }
        }
        break_minutes: number
        left_open_after_shift_at?: string | null
        shift_end?: null | {
            paused_at: string
            worked_seconds: number
            answer: string | null
            is_resolved: boolean
            continue_route: { name: string, parameters: object }
        }
    }
    artisan: string | null
    is_hourly: boolean
    materials_check_route: null | { name: string, parameters: string[] }
    can_pick_open_jobs: boolean
    combine_route: null | { name: string, parameters: object }
    tasks: FloorTask[]
    trial_runs: TrialRun[]
    development_feedback: { route: { name: string, parameters: object, method: string }, reasons: { value: string, label: string }[] }
    finished_today: {
        id: number
        ended_at: string
        seconds: number
        is_non_productive: boolean
        task_name: string
        artefact_code: string
        artefact_name: string | null
        job_order_reference: string | null
        quantity_made: number
        quantity_rejected: number
    }[]
    today: {
        sessions: number
        quantity_made: number
        earned: number
    }
}>()

const processing = ref(false)
const page = usePage()
const startError = computed(() => (page.props.errors as Record<string, string> | undefined)?.job_order_item_task_id)
const breakError = computed(() => (page.props.errors as Record<string, string> | undefined)?.break)
const activityError = computed(() => {
    const errors = page.props.errors as Record<string, string> | undefined
    return errors?.activity_type ?? errors?.job_order_id ?? errors?.reason
})

const pendingActivity = ref<NonProductiveActivity | null>(null)
const activityJobOrderId = ref<number | null>(null)
const activityReason = ref('')

function chooseActivity(activity: NonProductiveActivity) {
    pendingActivity.value = activity
    activityReason.value = ''
    activityJobOrderId.value = activity.job_orders?.length === 1 ? activity.job_orders[0].id : null
}

function startActivity() {
    if (!pendingActivity.value) return
    processing.value = true
    router.post(
        route(props.non_productive.route.name, props.non_productive.route.parameters),
        { activity_type: pendingActivity.value.value, job_order_id: activityJobOrderId.value, reason: activityReason.value.trim() || null },
        { preserveScroll: true, onSuccess: () => pendingActivity.value = null, onFinish: () => processing.value = false }
    )
}

const deviceClockOffset = computed(() => Date.parse(props.server_time) - Date.now())
const now = ref(Date.now() + deviceClockOffset.value)
let clock: ReturnType<typeof setInterval>
onMounted(() => clock = setInterval(() => now.value = Date.now() + deviceClockOffset.value, 1000))
onUnmounted(() => clearInterval(clock))

const isKioskBreak = computed(() => props.open_break !== null && props.open_break.planned_minutes === null)
const breakSecondsElapsed = computed(() => props.open_break ? Math.max(0, Math.floor((now.value - new Date(props.open_break.started_at).getTime()) / 1000)) : 0)
const breakOverrunSeconds = computed(() => {
    if (!props.open_break || props.open_break.planned_minutes === null) return 0
    return Math.max(0, breakSecondsElapsed.value - props.open_break.planned_minutes * 60)
})
const isBreakOverrun = computed(() => props.open_break !== null && breakOverrunSeconds.value > props.open_break.overrun_tolerance_minutes * 60)
const breakCountdown = computed(() => {
    if (isKioskBreak.value) {
        const minutes = Math.floor(breakSecondsElapsed.value / 60)
        return `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}`
    }
    const seconds = breakSecondsElapsed.value
    const m = Math.floor(seconds / 60)
    const s = seconds % 60
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`
})

function durationLabel(seconds: number) {
    const minutes = Math.floor(seconds / 60)
    const hours = Math.floor(minutes / 60)
    return hours ? ctrans(':hours h :minutes min', { hours, minutes: minutes % 60 }) : ctrans(':minutes min', { minutes })
}

function pausedAtLabel(iso: string) {
    return new Date(iso).toLocaleString([], { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
}

const pausedTask = computed(() => props.open_session && !props.open_session.activity ? props.open_session.task : null)

const pendingBreak = ref<number | null>(null)
const breakProcessing = ref(false)

function startBreak() {
    if (pendingBreak.value === null) return
    breakProcessing.value = true
    router.post(
        route(props.break_route.name, props.break_route.parameters),
        { planned_minutes: pendingBreak.value },
        { preserveScroll: true, onFinish: () => { breakProcessing.value = false; pendingBreak.value = null } }
    )
}

function endBreak() {
    if (!props.open_break || breakProcessing.value) return
    breakProcessing.value = true
    router.patch(
        route(props.open_break.end_route.name, props.open_break.end_route.parameters),
        {},
        { preserveScroll: true, onFinish: () => breakProcessing.value = false }
    )
}

const UNASSIGNED = '__unassigned__'
const floorFiltersKey = `floor-filters:${props.production_id}:${(page.props.auth as { user: { id: number } }).user.id}`
const savedFloorFilters = JSON.parse(localStorage.getItem(floorFiltersKey) || '{}')
const stepFilter = ref<string | null>(savedFloorFilters.step ?? null)
const artisanFilter = ref<string | null>(savedFloorFilters.artisan ?? null)
watch([stepFilter, artisanFilter], ([step, artisan]) => localStorage.setItem(floorFiltersKey, JSON.stringify({ step, artisan })))

function artisansFor(task: FloorTask): string[] {
    if (task.split) return task.split.artisans.map(artisan => artisan.name ?? '')
    return task.artisan ? [task.artisan] : task.only_for
}

function filterOptions(values: string[], saved: string | null) {
    return [...new Set([...values, ...(saved ? [saved] : [])])].sort().map(value => ({ value, label: value }))
}

const stepOptions = computed(() => filterOptions(props.tasks.map(task => task.step), stepFilter.value))
const artisanOptions = computed(() => [
    { value: UNASSIGNED, label: ctrans('Unassigned') },
    ...filterOptions(props.tasks.flatMap(artisansFor), artisanFilter.value === UNASSIGNED ? null : artisanFilter.value),
])

const isFiltered = computed(() => !!stepFilter.value || !!artisanFilter.value)
const filteredTasks = computed(() => props.tasks.filter(task =>
    (!stepFilter.value || task.step === stepFilter.value)
    && (!artisanFilter.value || (artisanFilter.value === UNASSIGNED ? !artisansFor(task).length : artisansFor(task).includes(artisanFilter.value)))
))

const selectedTaskId = ref<number | null>(props.open_session?.task.id ?? null)
const selectedTask = computed(() => props.tasks.find(task => task.id == selectedTaskId.value) ?? null)
watch(filteredTasks, tasks => {
    if (selectedTaskId.value && selectedTaskId.value == props.open_session?.task.id) return
    if (!tasks.some(task => task.id == selectedTaskId.value)) {
        selectedTaskId.value = tasks.find(task => task.is_mine)?.id ?? tasks[0]?.id ?? null
    }
}, { immediate: true })

function resetFloorFilters() {
    stepFilter.value = null
    artisanFilter.value = null
}

const sections = computed(() => {
    const mine = filteredTasks.value.filter(task => task.is_mine)
    const open = filteredTasks.value.filter(task => !task.is_mine)
    if (!props.can_pick_open_jobs) {
        return [{ key: 'mine', title: ctrans('Your jobs'), tasks: mine, empty: ctrans('No jobs addressed to you yet') }]
    }
    const list = [{ key: 'open', title: ctrans('Open jobs'), tasks: open, empty: ctrans('No open jobs right now') }]
    if (props.artisan) {
        list.unshift({ key: 'mine', title: ctrans('Your jobs'), tasks: mine, empty: ctrans('No jobs addressed to you, pick one from the open jobs') })
    }
    return list
})

const floorChannel = `grp.production.${props.production_id}.floor`
const floorChangedProps = ["server_time", "tasks", "trial_runs", "open_session", "open_break", "non_productive", "finished_today", "today", "materials_check_route"]
let reloadTimer: ReturnType<typeof setTimeout> | null = null
onMounted(() => {
    window.Echo.private(floorChannel).listen('.floor-changed', () => {
        if (reloadTimer) clearTimeout(reloadTimer)
        reloadTimer = setTimeout(() => router.reload({ preserveScroll: true, only: floorChangedProps }), 300)
    })
})
onUnmounted(() => window.Echo.private(floorChannel).stopListening('.floor-changed'))

function formatTime(datetime: string) {
    return new Date(datetime).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
}

function formatDuration(seconds: number) {
    const m = Math.floor(seconds / 60)
    const s = seconds % 60
    return `${m}:${String(s).padStart(2, '0')}`
}

function formatWorked(seconds: number) {
    const h = Math.floor(seconds / 3600)
    const m = Math.round((seconds % 3600) / 60)
    return h ? `${h}h ${m}m` : `${m}m`
}

function stepStatus(step: FloorStep) {
    const units = [progressLabel(step.quantity_made, step.quantity_required, step), step.unit ? mixBatchesLabel(step.quantity_required, step.mix_batch_kg) : null].filter(Boolean).join(' · ')
    if (step.state == 'done') {
        return [ctrans('Done'), units, formatWorked(step.seconds), step.worked_by.join(', ')].filter(Boolean).join(' · ')
    }
    if (step.working_on_by.length) {
        return `${ctrans('In progress')} · ${units} · ${step.working_on_by.join(', ')}`
    }
    if (step.blocked_by_step) {
        return `${ctrans('Waiting for')} ${step.blocked_by_step}`
    }
    return `${ctrans('Ready')} · ${units}`
}

const combineError = computed(() => (page.props.errors as Record<string, string> | undefined)?.job_order_item_task_ids)
const combining = ref(false)
const combineWith = ref<number[]>([])
const combineCandidates = computed(() => {
    const task = selectedTask.value
    if (!task || task.combined || task.split || task.blocked_by_step) return []
    return props.tasks.filter(other => other.id != task.id
        && other.manufacture_task_id == task.manufacture_task_id
        && !other.combined
        && !other.split
        && !other.blocked_by_step
        && !other.working_on_by.length
        && props.open_session?.task.id != other.id)
})

watch(selectedTaskId, () => {
    combining.value = false
    combineWith.value = []
})

function combine() {
    if (!props.combine_route || !selectedTask.value || !combineWith.value.length) return
    processing.value = true
    router.post(
        route(props.combine_route.name, props.combine_route.parameters),
        { job_order_item_task_ids: [selectedTask.value.id, ...combineWith.value] },
        { preserveScroll: true, onSuccess: () => { combining.value = false; combineWith.value = [] }, onFinish: () => processing.value = false }
    )
}

function separate(task: FloorTask) {
    if (!task.separate_route) return
    processing.value = true
    router.patch(
        route(task.separate_route.name, task.separate_route.parameters),
        {},
        { preserveScroll: true, onFinish: () => processing.value = false }
    )
}

function mixBatches(task: FloorTask): string | null {
    return mixBatchesLabel(task.quantity_required - task.quantity_made, task.mix_batch_kg)
}

const confirmStartFor = ref<number | null>(null)

function hasLookAlike(task: FloorTask): boolean {
    return props.tasks.some(other => other.artefact_code != task.artefact_code
        && other.job_order_reference == task.job_order_reference
        && ((task.artefact_family_id && other.artefact_family_id == task.artefact_family_id) || other.task_name == task.task_name))
}

function isPieceRateWarning(task: FloorTask): boolean {
    return props.is_hourly && task.is_piece_rate
}

const listView = ref<'tasks' | 'trial_runs'>('tasks')
const listViews = computed(() => [
    { value: 'tasks' as const, label: ctrans('My tasks'), icon: faTasks },
    { value: 'trial_runs' as const, label: ctrans('Trial runs'), icon: faFlask, count: props.trial_runs.length },
])
const selectedTrialRunId = ref<number | null>(null)
const selectedTrialRun = computed(() => props.trial_runs.find(run => run.id == selectedTrialRunId.value) ?? props.trial_runs[0] ?? null)

function trialRunName(run: TrialRun) {
    return [run.sku, run.step, run.step_name].filter(Boolean).join(' – ')
}

const sampleToBring = ref<TrialRun | null>(null)
watch(() => props.open_session, (current, previous) => {
    const jobOrderId = previous?.task?.trial_run?.job_order_id
    if (!jobOrderId || current?.id === previous?.id) return
    sampleToBring.value = props.trial_runs.find(run => run.job_order_id === jobOrderId) ?? null
})

const trialBrief = ref<TrialRunBriefData | null>(null)
const formulatingFor = ref<number | null>(null)
const briefRefresh = ref(0)

watch(selectedTaskId, () => {
    formulatingFor.value = null
    trialBrief.value = null
})

function formulationSaved(taskId: number) {
    formulatingFor.value = null
    briefRefresh.value++
    const task = props.tasks.find(candidate => candidate.id == taskId)
    if (task && !task.trial_run?.needs_formulation) {
        startTask(task)
    }
}

function startTask(task: FloorTask) {
    if (task.trial_run?.needs_formulation) {
        formulatingFor.value = task.id
        return
    }
    if ((isPieceRateWarning(task) || hasLookAlike(task)) && confirmStartFor.value !== task.id) {
        confirmStartFor.value = task.id
        return
    }
    confirmStartFor.value = null
    processing.value = true
    router.post(
        route(task.start_route.name, task.start_route.parameters),
        {},
        { preserveScroll: true, onFinish: () => processing.value = false }
    )
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <Link v-if="materials_check_route" :href="route(materials_check_route.name, materials_check_route.parameters)" class="mx-4 mb-2 flex items-center gap-2 rounded border border-amber-200 bg-amber-50 px-4 py-2 text-sm font-medium text-amber-800 hover:underline">
        <FontAwesomeIcon icon="fal fa-clipboard-check" fixed-width aria-hidden="true" />
        {{ ctrans("You do today's materials check: tick what the factory has and send what is missing to the warehouse") }}
    </Link>

    <div class="flex h-[calc(100vh-8rem)] min-h-[32rem] border-t border-gray-200">
        <aside class="w-80 shrink-0 border-r border-gray-200 bg-gray-50 overflow-y-auto">
            <div class="grid grid-cols-2 divide-x divide-gray-200 border-b border-gray-200 bg-white text-center">
                <div class="py-2">
                    <div class="text-xl font-semibold tabular-nums">{{ today.quantity_made }}</div>
                    <div class="text-xs text-gray-500">{{ ctrans('Units today') }}</div>
                </div>
                <div class="py-2">
                    <div class="text-xl font-semibold tabular-nums">{{ today.sessions }}</div>
                    <div class="text-xs text-gray-500">{{ ctrans('Tasks finished') }}</div>
                </div>
            </div>

            <div v-if="artisan" class="border-b border-gray-200 bg-white px-3 py-2">
                <SegmentedToggle v-model="listView" :options="listViews" :ariaLabel="ctrans('List')" />
            </div>

            <template v-if="listView === 'trial_runs'">
                <div v-if="!trial_runs.length" class="px-3 py-3 text-sm text-gray-400">{{ ctrans('No finished trial runs. They show here once every step is done, until the product is complete.') }}</div>
                <button v-for="run in trial_runs" :key="run.id" type="button"
                    class="w-full text-left px-3 py-2.5 border-b border-l-4"
                    :class="[
                        run.is_approved ? 'border-l-green-500 border-b-green-100 bg-green-50 hover:bg-green-100' : 'border-l-pink-400 border-b-pink-100 bg-pink-50 hover:bg-pink-100',
                        selectedTrialRun?.id == run.id ? 'ring-1 ring-inset ring-[var(--app-accent-muted)]' : ''
                    ]"
                    @click="selectedTrialRunId = run.id">
                    <div class="font-semibold whitespace-nowrap truncate">{{ trialRunName(run) }}</div>
                    <div class="text-xs mt-0.5 flex justify-between gap-2">
                        <span :class="run.is_approved ? 'text-green-700' : 'text-pink-700'">{{ run.status_label }}<template v-if="run.is_approved"> · {{ ctrans('Locked') }}</template></span>
                        <span class="text-gray-500 whitespace-nowrap">{{ run.reference }}</span>
                    </div>
                </button>
            </template>

            <template v-else>
            <div v-if="tasks.length" class="border-b border-gray-200 bg-white px-3 py-2 space-y-2">
                <div class="grid grid-cols-2 gap-2">
                    <Select v-model="stepFilter" :options="stepOptions" optionLabel="label" optionValue="value" :placeholder="ctrans('All steps')" showClear filter size="small" class="w-full" data-track="filter:floor-step" />
                    <Select v-model="artisanFilter" :options="artisanOptions" optionLabel="label" optionValue="value" :placeholder="ctrans('All artisans')" showClear filter size="small" class="w-full" data-track="filter:floor-artisan" />
                </div>
                <div v-if="isFiltered" class="flex items-center justify-between text-xs text-gray-500">
                    <span class="tabular-nums">{{ ctrans(':shown of :total jobs', { shown: filteredTasks.length, total: tasks.length }) }}</span>
                    <Button type="tertiary" size="xs" icon="fal fa-times" :label="ctrans('Reset filters')" data-track="action:floor-reset-filters" @click="resetFloorFilters" />
                </div>
            </div>
            <div v-for="section in sections" :key="section.key">
                <h2 class="px-3 pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ section.title }}</h2>
                <div v-if="!section.tasks.length" class="px-3 py-3 text-sm text-gray-400">{{ isFiltered && tasks.length ? ctrans('No jobs match the filters') : section.empty }}</div>
                <button v-for="task in section.tasks" :key="task.id" type="button"
                    class="w-full text-left px-3 py-2.5 border-b border-gray-200 hover:bg-white"
                    :class="[
                        selectedTaskId == task.id ? 'bg-[var(--app-accent-soft)] ring-1 ring-inset ring-[var(--app-accent-muted)]' : '',
                        open_session?.task.id == task.id ? 'bg-amber-50 ring-1 ring-inset ring-amber-200' : ''
                    ]"
                    @click="selectedTaskId = task.id">
                    <div class="font-semibold truncate flex items-center gap-2">
                        <FontAwesomeIcon v-if="task.combined" :icon="['fal', 'link']" fixed-width class="text-gray-500 text-xs" :title="ctrans('Combined batch')" aria-hidden="true" />
                        {{ task.artefact_code }}
                        <template v-if="open_session?.task.id == task.id">
                            <FontAwesomeIcon icon="fas fa-play" class="text-green-600 text-xs" fixed-width aria-hidden="true" />
                            <span class="text-xs font-normal text-gray-400 tabular-nums">{{ formatTime(open_session.started_at) }}</span>
                        </template>
                    </div>
                    <div class="flex items-center gap-2">
                        <TappableArtefactImage v-if="task.artefact_image" :src="task.artefact_image" :images="task.artefact_images" class="aspect-square w-10 shrink-0 overflow-hidden rounded" />
                        <div class="text-sm text-gray-700 line-clamp-2">{{ task.artefact_name }}</div>
                    </div>
                    <div class="text-xs text-gray-500 mt-0.5 flex justify-between">
                        <span>{{ task.task_name }} · {{ task.job_order_reference }}<template v-if="task.order_reference"> · {{ ctrans('Order :reference', { reference: task.order_reference }) }}</template></span>
                        <span class="tabular-nums">{{ progressLabel(task.quantity_made, task.quantity_required, task) }}<template v-if="mixBatches(task)"> · {{ mixBatches(task) }}</template></span>
                    </div>
                    <div v-if="task.split" class="text-xs text-gray-500 truncate">
                        <FontAwesomeIcon :icon="['fal', 'users']" fixed-width aria-hidden="true" />
                        {{ task.split.artisans.map((artisan) => `${artisan.name} ${progressLabel(artisan.made, artisan.quantity, task)}`).join(' · ') }}
                    </div>
                    <div v-if="(task.order_waiting_days ?? 0) >= 2" class="mt-1 inline-flex rounded bg-red-100 px-1.5 py-0.5 text-xs font-semibold text-red-700">{{ ctransChoice("Customer order waiting :count day|Customer order waiting :count days", task.order_waiting_days, { count: task.order_waiting_days }) }}</div>
                    <div v-if="task.in_development?.length" class="text-xs font-medium text-violet-700 truncate">{{ ctrans('In development') }}</div>
                    <div v-if="task.continued_from || task.continued_in" class="text-xs text-gray-500 truncate">
                        <span v-if="task.continued_from">{{ ctrans('Continued from :reference', { reference: task.continued_from }) }}</span>
                        <span v-if="task.continued_in">{{ ctrans('Continued in :reference', { reference: task.continued_in }) }}</span>
                    </div>
                    <div v-if="task.blocked_by_step" class="text-xs text-gray-400 font-medium truncate flex items-center gap-1">
                        <FontAwesomeIcon icon="fas fa-lock" fixed-width aria-hidden="true" /> {{ ctrans('Waiting for') }} {{ task.blocked_by_step }}
                    </div>
                    <div v-else-if="task.working_on_by.length || task.waiting_for.length" class="text-xs text-amber-600 font-medium truncate">
                        <span v-if="task.waiting_for.length">{{ ctrans('Waiting for mix') }}: {{ task.waiting_for.join(', ') }}</span>
                        <span v-else>{{ ctrans('Working') }}: {{ task.working_on_by.join(', ') }}</span>
                    </div>
                </button>
            </div>

            <h2 class="px-3 pt-4 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans('Finished today') }}</h2>
            <div v-if="!finished_today.length" class="px-3 py-3 text-sm text-gray-400">{{ ctrans('Nothing finished yet today') }}</div>
            <div v-for="session in finished_today" :key="session.id"
                class="px-3 py-2 border-b border-gray-200 flex justify-between gap-2 text-sm">
                <div class="min-w-0">
                    <div class="font-semibold truncate">{{ session.is_non_productive ? session.task_name : session.artefact_code }}</div>
                    <div class="text-xs text-gray-500 truncate">
                        {{ session.is_non_productive ? session.artefact_code : session.task_name }} · {{ formatDuration(session.seconds) }}
                        <span v-if="session.quantity_rejected" class="text-red-600">· {{ session.quantity_rejected }} {{ ctrans('rejected') }}</span>
                    </div>
                </div>
                <div v-if="!session.is_non_productive" class="font-semibold tabular-nums text-green-700 shrink-0">{{ session.quantity_made }}</div>
            </div>
            </template>
        </aside>

        <main class="flex-1 min-w-0 overflow-y-auto p-6 flex flex-col items-center gap-6">
            <div v-if="breakError" class="w-full max-w-5xl rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-700">{{ breakError }}</div>

            <div v-if="open_break && isKioskBreak" class="w-full max-w-5xl rounded-2xl border-2 border-gray-300 bg-gray-50 p-8">
                <div class="text-xs uppercase tracking-wide text-gray-500">
                    {{ open_break.is_shift_end ? ctrans('Paused at end of shift, :time', { time: pausedAtLabel(open_break.started_at) }) : ctrans('Clocked out, job paused at :time', { time: pausedAtLabel(open_break.started_at) }) }}
                </div>
                <div class="mt-1 flex items-baseline gap-4">
                    <span class="text-7xl font-mono tabular-nums text-gray-500">{{ breakCountdown }}</span>
                    <span class="text-xl text-gray-500">{{ ctrans('paused for :duration', { duration: durationLabel(breakSecondsElapsed) }) }}</span>
                </div>
                <div v-if="open_break.worked_seconds !== null" class="mt-3 text-xl text-gray-700">
                    {{ ctrans('Worked: :duration', { duration: durationLabel(open_break.worked_seconds) }) }}
                    <template v-if="pausedTask"> · {{ ctrans(':progress recorded', { progress: progressLabel(pausedTask.quantity_made, pausedTask.quantity_required, pausedTask) }) }}</template>
                </div>
                <div class="mt-2 text-gray-600">{{ ctrans('Clock back in with your QR code to carry on with your job.') }}</div>
            </div>

            <div v-else-if="open_break" class="w-full max-w-5xl rounded-2xl border-2 p-10 flex flex-col items-center gap-6 text-center"
                :class="isBreakOverrun ? 'border-red-500 bg-red-50' : 'border-amber-400 bg-amber-50'">
                <div class="text-3xl font-semibold" :class="isBreakOverrun ? 'text-red-700' : 'text-amber-800'">{{ ctrans('On break') }}</div>
                <div class="text-8xl font-mono tabular-nums" :class="isBreakOverrun ? 'text-red-700' : 'text-amber-700'">{{ breakCountdown }}</div>
                <div class="text-xl" :class="isBreakOverrun ? 'text-red-700' : 'text-amber-800'">
                    {{ ctrans('Planned: :minutes min', { minutes: open_break.planned_minutes }) }}
                    <template v-if="breakOverrunSeconds >= 60"> · <span class="font-semibold">{{ ctrans(':duration over', { duration: durationLabel(breakOverrunSeconds) }) }}</span></template>
                </div>
                <div v-if="open_break.is_clocked_out" class="text-lg text-gray-700">{{ ctrans('Clocked out. Press Finish break when you are back to clock in again.') }}</div>
                <button type="button"
                    class="rounded-2xl bg-amber-600 text-white text-4xl font-semibold px-16 py-8 disabled:opacity-40"
                    :disabled="breakProcessing" @click="endBreak">
                    {{ ctrans('Finish break') }}
                </button>
            </div>

            <div v-else-if="pendingBreak !== null" class="w-full max-w-5xl rounded-lg border border-amber-300 bg-amber-50 p-4 flex items-center justify-between gap-4">
                <div class="text-2xl">{{ ctrans('Start a :minutes minute break?', { minutes: pendingBreak }) }}</div>
                <div class="flex gap-3">
                    <button type="button" class="rounded-lg bg-amber-600 text-white text-xl font-semibold px-8 py-4 disabled:opacity-40"
                        :disabled="breakProcessing" @click="startBreak">
                        {{ ctrans('Yes, start break') }}
                    </button>
                    <button type="button" class="rounded-lg border border-gray-300 bg-white text-gray-700 text-xl font-semibold px-6 py-4"
                        @click="pendingBreak = null">
                        {{ ctrans('Cancel') }}
                    </button>
                </div>
            </div>

            <div v-else-if="break_options.length" class="w-full max-w-5xl flex items-center gap-3">
                <span class="text-lg text-gray-600">{{ ctrans('Break') }}:</span>
                <button v-for="minutes in break_options" :key="minutes" type="button"
                    class="rounded-lg border-2 border-amber-300 bg-white text-amber-800 text-xl font-semibold px-6 py-3 hover:bg-amber-50"
                    @click="pendingBreak = minutes">
                    {{ minutes }}m
                </button>
            </div>

            <template v-if="!open_break && !open_session">
                <div v-if="activityError" class="w-full max-w-5xl rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-700">{{ activityError }}</div>

                <div v-if="pendingActivity" class="w-full max-w-5xl rounded-lg border border-gray-300 bg-gray-50 p-4">
                    <div class="text-2xl">{{ ctrans('Start :activity', { activity: pendingActivity.label }) }}</div>
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <InputText v-if="pendingActivity.needs_reason" v-model="activityReason" maxlength="255" autofocus :placeholder="ctrans('What is it for?')" :aria-label="ctrans('What is it for?')" class="min-w-[20rem] flex-1 text-xl" />
                        <Select v-else v-model="activityJobOrderId" :options="pendingActivity.job_orders ?? non_productive.job_orders" optionLabel="label" optionValue="id"
                            filter :showClear="!pendingActivity.job_orders" :placeholder="pendingActivity.job_orders ? ctrans('Pick the job order') : ctrans('General, no job order')"
                            class="min-w-[20rem] flex-1 text-xl" />
                        <button type="button" class="rounded-lg bg-[var(--app-accent)] text-[var(--app-accent-text)] text-xl font-semibold px-8 py-4 disabled:opacity-40"
                            :disabled="processing || (!!pendingActivity.job_orders && !activityJobOrderId) || (!!pendingActivity.needs_reason && !activityReason.trim())" @click="startActivity">
                            {{ ctrans('START') }}
                        </button>
                        <button type="button" class="rounded-lg border border-gray-300 bg-white text-gray-700 text-xl font-semibold px-6 py-4"
                            @click="pendingActivity = null">
                            {{ ctrans('Cancel') }}
                        </button>
                    </div>
                    <div class="mt-2 text-sm text-gray-500">{{ pendingActivity.needs_reason ? ctrans('Say what the development work is for, for example the order it belongs to') : pendingActivity.job_orders ? ctrans('Pick the job order whose machine you are cleaning') : ctrans('Pick the job order this is for, or leave it empty for general setup or end-of-day cleaning') }}</div>
                </div>

                <div v-else class="w-full max-w-5xl flex items-center gap-3">
                    <span class="text-lg text-gray-600">{{ ctrans('Other work') }}:</span>
                    <button v-for="activity in non_productive.activities" :key="activity.value" type="button"
                        class="rounded-lg border-2 border-gray-300 bg-white text-gray-800 text-xl font-semibold px-6 py-3 hover:bg-gray-50"
                        @click="chooseActivity(activity)">
                        {{ activity.label }}
                    </button>
                </div>
            </template>

            <div v-if="open_break" class="flex-1 flex items-center text-gray-400 text-lg">{{ isKioskBreak ? ctrans('Clock back in to continue working') : ctrans('Finish your break to continue working') }}</div>

            <div v-else-if="listView === 'trial_runs'" class="w-full max-w-5xl">
                <template v-if="selectedTrialRun">
                    <div class="rounded-xl border-2 p-4" :class="selectedTrialRun.is_approved ? 'border-green-300 bg-green-50' : 'border-pink-300 bg-pink-50'">
                        <div class="text-3xl font-bold whitespace-nowrap">{{ trialRunName(selectedTrialRun) }}</div>
                        <div class="mt-1 text-lg" :class="selectedTrialRun.is_approved ? 'text-green-800' : 'text-pink-800'">
                            {{ selectedTrialRun.status_label }} · {{ ctrans('Job order') }} {{ selectedTrialRun.reference }}
                        </div>
                        <div class="mt-1 text-sm text-gray-600">
                            {{ selectedTrialRun.is_approved
                                ? ctrans('Approved: it is locked and stays here until the product is complete')
                                : selectedTrialRun.can_amend ? ctrans('Not approved yet: you can correct its formulation below') : ctrans('The office sent it back with changes to make: it can no longer change') }}
                        </div>
                    </div>
                    <TrialRunBrief :key="'trial-run-' + selectedTrialRun.id" :briefRoute="selectedTrialRun.brief_route" recordsMissing class="mt-4" />
                </template>
                <div v-else class="mt-10 text-center text-gray-400 text-lg">{{ ctrans('No finished trial runs') }}</div>
            </div>

            <template v-else-if="open_session">
                <ManufactureWorkingCard :key="open_session.id" :session="open_session" :server-time="server_time" class="w-full max-w-5xl" />
                <DevelopmentFeedback v-if="open_session.task?.in_development?.length" :artefacts="open_session.task.in_development" :feedback="development_feedback" class="max-w-5xl" />
                <TrialRunBrief v-if="open_session.task?.trial_run" :key="'working-' + open_session.id" :briefRoute="open_session.task.trial_run.brief_route" collapsible class="w-full max-w-5xl" />
            </template>

            <div v-else-if="selectedTask" class="flex-1 flex flex-col justify-center w-full max-w-2xl text-center">
                <div v-if="startError" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-700">{{ startError }}</div>
                <div class="text-sm text-gray-500">{{ selectedTask.task_name }} · {{ ctrans('Job order') }} {{ selectedTask.job_order_reference }}</div>
                <div v-if="selectedTask.continued_from" class="text-sm font-medium text-gray-700">{{ ctrans('Continued from :reference', { reference: selectedTask.continued_from }) }}</div>
                <div v-if="selectedTask.continued_in" class="text-sm font-medium text-amber-700">{{ ctrans('Closed at :quantity, the rest continued in :reference', { quantity: selectedTask.quantity_required, reference: selectedTask.continued_in }) }}</div>
                <div class="mt-3 flex items-center justify-center gap-5">
                    <TappableArtefactImage v-if="selectedTask.artefact_image" :src="selectedTask.artefact_image" :images="selectedTask.artefact_images" class="aspect-square w-32 shrink-0 overflow-hidden rounded-xl shadow" />
                    <div :class="selectedTask.artefact_image ? 'text-left' : ''">
                        <div class="text-5xl font-bold">{{ selectedTask.artefact_code }}</div>
                        <div class="text-3xl font-semibold text-gray-800 mt-1">{{ selectedTask.artefact_name }}</div>
                    </div>
                </div>
                <a v-if="selectedTask.packing_slips_url" :href="selectedTask.packing_slips_url" target="_blank" class="mx-auto mt-3 inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-6 py-3 text-xl font-semibold text-gray-700">
                    <FontAwesomeIcon icon="fal fa-print" fixed-width aria-hidden="true" />
                    {{ ctrans('Print packing slips') }}
                </a>
                <DevelopmentFeedback v-if="selectedTask.in_development?.length" :key="'feedback-' + selectedTask.id" :artefacts="selectedTask.in_development" :feedback="development_feedback" class="mt-4" />
                <div class="text-5xl font-semibold tabular-nums my-6">
                    {{ packCount(selectedTask.quantity_made, selectedTask.unit ? null : selectedTask.pack_size) }} <span class="text-gray-400 text-3xl">/ {{ packCount(selectedTask.quantity_required, selectedTask.unit ? null : selectedTask.pack_size) }} {{ unitWord(selectedTask) }}</span>
                    <div v-if="mixBatches(selectedTask)" class="mt-1 text-3xl text-[var(--app-accent-strong)]">{{ mixBatches(selectedTask) }}</div>
                    <div v-if="selectedTask.pack_size" class="mt-1 text-2xl text-amber-700">{{ ctrans('Counted in :unit (1 = :size :pieces of :code)', { unit: unitWord(selectedTask), size: selectedTask.pack_size, pieces: pieceWord(selectedTask), code: selectedTask.artefact_code }) }}</div>
                </div>
                <div v-if="selectedTask.mix_pool && selectedTask.mix_pool.lines.length" class="mb-4 rounded-xl border border-gray-200 bg-gray-50 p-4 text-left">
                    <div class="text-lg font-semibold text-gray-800">
                        {{ selectedTask.task_name }}<template v-if="selectedTask.mix_pool.mixes !== null">: {{ ctransChoice(':count mix (:kg kg)|:count mixes (:kg kg)', selectedTask.mix_pool.mixes, { count: selectedTask.mix_pool.mixes, kg: Math.round(selectedTask.mix_pool.mixes * (selectedTask.mix_pool.batch_kg ?? 0) * 1000) / 1000 }) }}</template>
                    </div>
                    <div class="text-sm text-gray-500">{{ selectedTask.mix_pool.unit ? ctrans('One mix covers every line that uses it, in plan order') : ctrans('What you make covers every line that needs it, in plan order, the extra pieces are kept for the next jobs') }}</div>
                    <table class="mt-2 w-full text-sm">
                        <tbody>
                            <tr v-for="line in selectedTask.mix_pool.lines" :key="line.job_order_reference + line.artefact_code" class="border-t border-gray-200">
                                <td class="py-1 pr-3 font-medium whitespace-nowrap">{{ line.artefact_code }}</td>
                                <td class="py-1 pr-3 text-gray-500 whitespace-nowrap">{{ line.job_order_reference }}</td>
                                <td class="py-1 pr-3 text-right tabular-nums whitespace-nowrap">× {{ line.units }}</td>
                                <td class="py-1 text-right tabular-nums whitespace-nowrap">{{ line.quantity }}<template v-if="selectedTask.mix_pool.unit"> {{ selectedTask.mix_pool.unit }}</template></td>
                            </tr>
                        </tbody>
                    </table>
                    <div v-if="selectedTask.mix_pool.in_stock" class="mt-2 text-sm text-gray-700">{{ ctrans('Extra pieces in stock, used first by the next jobs: :count', { count: selectedTask.mix_pool.in_stock }) }}</div>
                    <div v-if="selectedTask.mix_pool.left_after_kg" class="mt-1 text-sm text-gray-700">{{ selectedTask.mix_pool.keeps_extra_pieces ? ctrans(':kg kg more than these lines need: make all of it, the extra pieces are kept for the next jobs', { kg: selectedTask.mix_pool.left_after_kg }) : ctrans(':kg kg more than these lines need: Aiku does not keep the extra for the next jobs', { kg: selectedTask.mix_pool.left_after_kg }) }}</div>
                </div>
                <div v-if="selectedTask.artisan && !selectedTask.is_mine" class="text-gray-500 mb-2">{{ ctrans('For') }} {{ selectedTask.artisan }}</div>
                <div v-else-if="selectedTask.only_for.length && !selectedTask.artisan" class="text-gray-500 mb-2">{{ ctrans('Only for') }} {{ selectedTask.only_for.join(', ') }}</div>
                <div v-if="selectedTask.waiting_for.length" class="text-amber-600 font-medium mb-2">{{ ctrans('Waiting for mix') }}: {{ selectedTask.waiting_for.join(', ') }}</div>
                <div v-if="selectedTask.blocked_by_step" class="text-gray-500 font-medium mb-2 flex items-center justify-center gap-1">
                    <FontAwesomeIcon icon="fas fa-lock" fixed-width aria-hidden="true" /> {{ ctrans('Waiting for') }} {{ selectedTask.blocked_by_step }}
                </div>
                <div v-else-if="selectedTask.working_on_by.length" class="text-amber-600 font-medium mb-2">{{ ctrans('Working') }}: {{ selectedTask.working_on_by.join(', ') }}</div>
                <div v-if="selectedTask.can_start && confirmStartFor === selectedTask.id" class="rounded-xl border-2 border-amber-300 bg-amber-50 p-5">
                    <template v-if="hasLookAlike(selectedTask)">
                        <div class="text-2xl font-semibold text-amber-800">{{ ctrans('You are starting :step of :code – :name. Correct?', { step: selectedTask.task_name, code: selectedTask.artefact_code, name: selectedTask.artefact_name }) }}</div>
                        <div class="mt-1 text-lg text-amber-800">{{ ctrans('Other products on the list look like this one. Check the label on what you are making.') }}</div>
                    </template>
                    <template v-if="isPieceRateWarning(selectedTask)">
                        <div class="text-2xl font-semibold text-amber-800" :class="{ 'mt-4': hasLookAlike(selectedTask) }">{{ ctrans('Are you really doing :step now?', { step: selectedTask.task_name }) }}</div>
                        <div class="mt-1 text-lg text-amber-800">{{ ctrans('You are paid by the hour. Start :step only if you are doing it now. If the work you did is not on this job, ask your manager to add the step.', { step: selectedTask.task_name }) }}</div>
                    </template>
                    <div class="mt-4 flex justify-center gap-3">
                        <button type="button" class="rounded-xl bg-[var(--app-accent)] text-[var(--app-accent-text)] text-xl font-semibold px-8 py-4 disabled:opacity-40"
                            :disabled="processing" @click="startTask(selectedTask)">
                            {{ hasLookAlike(selectedTask) ? ctrans('Yes, start :code', { code: selectedTask.artefact_code }) : ctrans('Yes, start :step', { step: selectedTask.task_name }) }}
                        </button>
                        <button type="button" class="rounded-xl border border-gray-300 bg-white text-gray-700 text-xl font-semibold px-8 py-4"
                            @click="confirmStartFor = null">
                            {{ ctrans('Cancel') }}
                        </button>
                    </div>
                </div>
                <template v-else-if="selectedTask.can_start && formulatingFor === selectedTask.id">
                    <TrialRunFormulation v-if="trialBrief?.form" :form="trialBrief.form" :sku="selectedTask.artefact_code" cancellable
                        @saved="formulationSaved(selectedTask.id)" @cancel="formulatingFor = null" />
                    <div v-else class="rounded-xl border-2 border-amber-300 bg-amber-50 p-5 text-lg text-amber-800">
                        {{ trialBrief ? ctrans('The formulation of this trial run must be recorded before it starts. Ask the production manager to record it or to assign the trial run to you.') : ctrans('Loading the trial run…') }}
                    </div>
                </template>
                <button v-else-if="selectedTask.can_start" type="button"
                    class="rounded-xl bg-[var(--app-accent)] text-[var(--app-accent-text)] text-2xl font-semibold px-16 py-5 disabled:opacity-40"
                    :disabled="processing"
                    @click="startTask(selectedTask)">
                    {{ selectedTask.is_quantity_only ? ctrans('ENTER QUANTITY') : ctrans('START') }}
                </button>
                <div v-if="selectedTask.trial_run?.needs_formulation && formulatingFor !== selectedTask.id" class="mt-2 text-sm text-gray-500">{{ ctrans('Step 1 is the formulation: you record what goes into the sample first') }}</div>

                <TrialRunBrief v-if="selectedTask.trial_run" :key="selectedTask.id" :briefRoute="selectedTask.trial_run.brief_route" :refreshKey="briefRefresh" class="mt-6"
                    @loaded="(brief) => trialBrief = brief" />

                <div v-if="selectedTask.combined && !selectedTask.is_shared_mix" class="mt-8 rounded-xl border border-gray-200 bg-white text-left">
                    <div class="px-4 py-2 border-b border-gray-200 text-sm text-gray-600 flex items-center justify-between gap-3">
                        <span>{{ ctrans('One batch for these lines, the total made is shared between them') }}</span>
                        <button v-if="selectedTask.separate_route" type="button"
                            class="text-sm font-medium text-gray-700 underline disabled:opacity-40"
                            :disabled="processing" @click="separate(selectedTask)">
                            {{ ctrans('Separate') }}
                        </button>
                    </div>
                    <div v-for="line in selectedTask.combined" :key="line.id" class="px-4 py-3 border-b border-gray-100 last:border-0 flex justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ line.artefact_code }} <span class="text-gray-500 font-normal">· {{ line.job_order_reference }}</span></div>
                            <div class="text-xs text-gray-500 truncate">{{ line.artefact_name }}</div>
                        </div>
                        <div class="tabular-nums text-gray-600 shrink-0">{{ line.quantity_made }} / {{ line.quantity_required }}</div>
                    </div>
                </div>

                <div v-else-if="combine_route && combineCandidates.length" class="mt-8 rounded-xl border border-gray-200 bg-white text-left">
                    <button v-if="!combining" type="button" class="w-full px-4 py-3 text-sm text-gray-700 flex items-center gap-2 hover:bg-gray-50"
                        @click="combining = true">
                        <FontAwesomeIcon :icon="['fal', 'link']" fixed-width aria-hidden="true" />
                        {{ ctrans('Combine :step with other lines into one batch', { step: selectedTask.task_name }) }}
                    </button>
                    <template v-else>
                        <div class="px-4 py-2 border-b border-gray-200 text-sm text-gray-600">
                            {{ ctrans('Make :step of these lines in one batch with :code', { step: selectedTask.task_name, code: selectedTask.artefact_code }) }}
                        </div>
                        <label v-for="candidate in combineCandidates" :key="candidate.id"
                            class="px-4 py-3 border-b border-gray-100 flex items-center gap-3 cursor-pointer hover:bg-gray-50">
                            <Checkbox v-model="combineWith" :value="candidate.id" />
                            <div class="min-w-0 flex-1">
                                <div class="font-medium truncate">{{ candidate.artefact_code }} <span class="text-gray-500 font-normal">· {{ candidate.job_order_reference }}</span></div>
                                <div class="text-xs text-gray-500 truncate">{{ candidate.artefact_name }}</div>
                            </div>
                            <div class="tabular-nums text-gray-600 shrink-0">{{ candidate.quantity_made }} / {{ candidate.quantity_required }}</div>
                        </label>
                        <div v-if="combineError" class="px-4 py-2 text-sm text-red-600">{{ combineError }}</div>
                        <div class="px-4 py-3 flex gap-3">
                            <button type="button" class="rounded-lg bg-[var(--app-accent)] text-[var(--app-accent-text)] font-semibold px-6 py-2 disabled:opacity-40"
                                :disabled="processing || !combineWith.length" @click="combine">
                                {{ ctrans('Combine') }}
                            </button>
                            <button type="button" class="rounded-lg border border-gray-300 bg-white text-gray-700 font-semibold px-6 py-2"
                                @click="combining = false">
                                {{ ctrans('Cancel') }}
                            </button>
                        </div>
                    </template>
                </div>

                <div class="mt-8 rounded-xl border border-gray-200 bg-white text-left">
                    <div class="px-4 py-2 border-b border-gray-200 text-sm text-gray-600">
                        {{ ctrans('Steps for this product') }} ·
                        {{ ctrans(':done of :total complete', { done: selectedTask.steps.filter(step => step.state == 'done').length, total: selectedTask.steps.length }) }}
                    </div>
                    <button v-for="step in selectedTask.steps" :key="step.id" type="button"
                        class="w-full flex items-center gap-3 px-4 py-3 border-b border-gray-100 last:border-0 text-left disabled:cursor-default"
                        :class="step.id == selectedTask.id ? 'bg-[var(--app-accent-soft)]' : 'hover:bg-gray-50'"
                        :disabled="!tasks.some(task => task.id == step.id)"
                        @click="selectedTaskId = step.id">
                        <FontAwesomeIcon v-if="step.state == 'done'" icon="fas fa-check-circle" fixed-width class="text-green-600" aria-hidden="true" />
                        <FontAwesomeIcon v-else-if="step.blocked_by_step" icon="fas fa-lock" fixed-width class="text-gray-400" aria-hidden="true" />
                        <FontAwesomeIcon v-else-if="step.working_on_by.length" icon="fas fa-play" fixed-width class="text-amber-500" aria-hidden="true" />
                        <span v-else class="inline-block w-5" />
                        <div class="min-w-0">
                            <div class="font-medium" :class="step.state == 'done' ? 'text-gray-500' : ''">{{ step.task_name }}</div>
                            <div class="text-xs text-gray-500">{{ stepStatus(step) }}</div>
                        </div>
                    </button>
                    <div class="px-4 py-2 text-xs text-gray-400">
                        {{ ctrans('Only the steps in the recipe of :code are shown', { code: selectedTask.artefact_code }) }}
                    </div>
                </div>
            </div>

            <div v-else class="flex-1 flex items-center text-gray-400 text-lg">
                {{ tasks.length ? ctrans('Pick a job from the list') : ctrans('No tasks to do right now') }}
            </div>
        </main>
    </div>

    <Dialog :visible="!!sampleToBring" modal :header="ctrans('Trial run finished')" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false" @update:visible="(visible) => { if (!visible) sampleToBring = null }">
        <div v-if="sampleToBring" class="text-center">
            <div class="text-2xl font-semibold text-pink-700">{{ ctrans('Please bring the sample to the office.') }}</div>
            <div class="mt-2 text-gray-600 whitespace-nowrap">{{ trialRunName(sampleToBring) }}</div>
            <div class="mt-1 text-sm text-gray-500">{{ ctrans('You can find and correct it in Trial runs until it is approved.') }}</div>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="primary" full :label="ctrans('OK')" @click="sampleToBring = null">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>

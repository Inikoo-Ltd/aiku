<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, ref, watch } from "vue"
import draggable from "vuedraggable"
import DatePicker from "primevue/datepicker"
import Dialog from "primevue/dialog"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import ToggleSwitch from "primevue/toggleswitch"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import DayPlanStepCard from "@/Components/Production/DayPlanStepCard.vue"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import type { DayPlanArtisan, DayPlanEarnings, DayPlanExclusion, DayPlanStep } from "@/types/dayPlan"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBalanceScale, faBan, faCalendarCheck, faCheck, faExclamationTriangle, faMagic, faTimes, faUserPlus, faUserSlash } from "@fal"

library.add(faBalanceScale, faBan, faCalendarCheck, faCheck, faExclamationTriangle, faMagic, faTimes, faUserPlus, faUserSlash)

type StepChange = { employee_id?: number | null, position?: number, is_locked?: boolean, minutes?: number | null }

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    date: string
    today: string
    can_manage: boolean
    production_id: number
    plan: null | { id: number, is_approved: boolean, approved_at: string | null, approved_by: string | null, proposed_at: string | null, off_employee_ids: number[] }
    settings: { releases_by_day_plan: boolean, productive_minutes: number }
    exclusions: DayPlanExclusion[]
    currency_code: string
    board: { artisans: DayPlanArtisan[], steps: DayPlanStep[], earnings?: Record<number, DayPlanEarnings> }
}>()

const locale = useLocaleStore()
const processing = ref(false)
const error = ref<string | null>(null)
const stepErrors = ref<Record<number, string>>({})
const isConfirmingApproval = ref(false)
const isConfirmingRelease = ref(false)
const excluding = ref<{ step: DayPlanStep, artisan: DayPlanArtisan } | null>(null)
const productiveHours = ref<number | null>(props.settings.productive_minutes / 60)
const lanes = ref<Record<number, DayPlanStep[]>>({})
const releasesByDayPlan = ref(props.settings.releases_by_day_plan)

const isDraft = computed(() => !!props.plan && !props.plan.is_approved)
const canPropose = computed(() => props.can_manage && props.date >= props.today)
const proposeLabel = computed(() => {
    if (!props.plan) return ctrans("Propose a plan")
    return props.plan.is_approved ? ctrans("Look for new work") : ctrans("Propose again")
})
const canMove = computed(() => props.can_manage && !!props.plan && props.date >= props.today)

const planned = computed(() => props.board.steps.filter((step) => !step.unplaced_reason))
const openToNamed = computed(() => planned.value.filter((step) => !step.employee_id))
const unplaced = computed(() => {
    const groups = new Map<string, { label: string, steps: DayPlanStep[] }>()
    props.board.steps.filter((step) => step.unplaced_reason).forEach((step) => {
        const group = groups.get(step.unplaced_reason as string) ?? { label: step.unplaced_label ?? "", steps: [] }
        group.steps.push(step)
        groups.set(step.unplaced_reason as string, group)
    })
    return [...groups.entries()]
        .map(([reason, group]) => ({ reason, ...group }))
        .sort((a, b) => Number(b.reason === "added") - Number(a.reason === "added"))
})

const here = computed(() => props.board.artisans.filter((artisan) => artisan.capacity > 0 || planned.value.some((step) => step.employee_id === artisan.id)))
const away = computed(() => props.board.artisans.filter((artisan) => !here.value.includes(artisan)))

const toCheck = computed(() => planned.value.filter((step) => step.is_late || step.short_materials.length || step.waits_for.length || step.not_applied || step.is_not_open).length
    + unplaced.value.flatMap((group) => group.steps).filter((step) => step.is_late).length)
const moving = computed(() => planned.value.filter((step) => step.now_with && step.employee_id).length)

watch(() => props.board, resetLanes, { immediate: true })
watch([() => props.settings.releases_by_day_plan, isConfirmingRelease, processing], () => {
    if (!isConfirmingRelease.value && !processing.value) releasesByDayPlan.value = props.settings.releases_by_day_plan
})

const reasonLabels: Record<string, string> = {
    off: ctrans("Marked off"),
    holiday: ctrans("Holiday"),
    leave: ctrans("On leave"),
    half_day: ctrans("Half day leave"),
    no_shift: ctrans("No working hours set"),
    day_off: ctrans("Not a working day"),
}

const hoursLabel = (minutes: number) => ctrans(":hours h", { hours: locale.number(Math.round(minutes / 6) / 10) })

function load(artisan: DayPlanArtisan) {
    const steps = planned.value.filter((step) => step.employee_id === artisan.id)
    const minutes = steps.reduce((total, step) => total + (step.planned_minutes ?? 0), 0)
    return {
        minutes,
        percentage: artisan.capacity ? Math.round(minutes / artisan.capacity * 100) : minutes ? 999 : 0,
        withoutTime: steps.filter((step) => step.source !== "untimed" && step.minutes === null).length,
        untimed: steps.filter((step) => step.source === "untimed").length,
    }
}

const loads = computed(() => Object.fromEntries(here.value.map((artisan) => [artisan.id, load(artisan)])))

const money = (amount: number) => String(locale.currencyFormat(props.currency_code, amount))

function withRange(amount: number, low: number, high: number) {
    return money(low) === money(high)
        ? ctrans("about :amount", { amount: money(amount) })
        : ctrans("about :amount (:low to :high)", { amount: money(amount), low: money(low), high: money(high) })
}

function bonusLabel(earnings: DayPlanEarnings) {
    if (earnings.is_hourly) return ctrans("Hourly, no speed bonus")
    if (earnings.bonus === null || earnings.bonus_low === null || earnings.bonus_high === null) return ctrans("Speed bonus not estimated")
    return ctrans("Speed bonus :amount", { amount: withRange(earnings.bonus, earnings.bonus_low, earnings.bonus_high) })
}

function dayLabel(earnings: DayPlanEarnings) {
    const amount = withRange(earnings.day, earnings.day_low, earnings.day_high)
    return earnings.not_estimated ? ctrans("Day, part estimated: :amount", { amount }) : ctrans("Day :amount", { amount })
}

function earningsNotes(earnings: DayPlanEarnings) {
    return [
        earnings.guru ? ctrans("with :amount Guru bonus", { amount: money(earnings.guru) }) : null,
        !earnings.is_hourly && earnings.not_estimated ? ctrans("bonus on :part of :total planned", { part: hoursLabel(earnings.estimated_minutes), total: hoursLabel(earnings.planned_minutes) }) : null,
        earnings.not_estimated ? ctransChoice(":count step not estimated|:count steps not estimated", earnings.not_estimated) : null,
        earnings.few_sessions ? ctransChoice(":count from under 5 sessions, no range|:count from under 5 sessions, no range", earnings.few_sessions) : null,
        earnings.is_agency ? ctrans("agency worker") : null,
    ].filter((note): note is string => !!note).join(" · ")
}

function loadClass(percentage: number) {
    if (percentage > 100) return "bg-red-500"
    return percentage < 70 ? "bg-amber-400" : "bg-green-500"
}

const toIsoDate = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const planDate = computed<Date | null>({
    get: () => new Date(`${props.date}T00:00:00`),
    set: (value) => {
        if (value) router.get(route(route().current() as string, { ...route().params, date: toIsoDate(value) }), {}, { preserveScroll: true })
    },
})

const visitOptions = (onError?: (message: string) => void) => ({
    preserveScroll: true,
    preserveState: true,
    onStart: () => {
        processing.value = true
        error.value = null
        stepErrors.value = {}
    },
    onSuccess: () => {
        isConfirmingApproval.value = false
        isConfirmingRelease.value = false
        excluding.value = null
    },
    onError: (errors: Record<string, string>) => {
        const message = Object.values(errors)[0] ?? ctrans("It could not be saved")
        onError ? onError(message) : error.value = message
        resetLanes()
    },
    onFinish: () => processing.value = false,
})

function resetLanes() {
    lanes.value = Object.fromEntries(props.board.artisans.map((artisan) => [artisan.id, planned.value.filter((step) => step.employee_id === artisan.id)]))
}

function propose() {
    router.post(route("grp.models.production.day_plan.propose", { production: props.production_id }), { date: props.date }, visitOptions())
}

function approve() {
    if (props.plan) router.patch(route("grp.models.manufacture_day_plan.approve", { manufactureDayPlan: props.plan.id }), {}, visitOptions())
}

function setOff(artisan: DayPlanArtisan, isOff: boolean) {
    if (!props.plan) return
    const ids = props.plan.off_employee_ids.filter((id) => id !== artisan.id)
    router.patch(route("grp.models.manufacture_day_plan.update", { manufactureDayPlan: props.plan.id }), { off_employee_ids: isOff ? [...ids, artisan.id] : ids }, visitOptions())
}

function shareStep(step: DayPlanStep, employeeId: number) {
    router.post(route("grp.models.manufacture_day_plan_step.share", { manufactureDayPlanStep: step.id }), { employee_id: employeeId }, visitOptions((message) => stepErrors.value = { [step.id]: message }))
}

function changeStep(step: DayPlanStep, modelData: StepChange) {
    router.patch(route("grp.models.manufacture_day_plan_step.update", { manufactureDayPlanStep: step.id }), modelData, visitOptions((message) => stepErrors.value = { [step.id]: message }))
}

function onLaneChange(artisan: DayPlanArtisan, event: { added?: { element: DayPlanStep, newIndex: number }, moved?: { element: DayPlanStep, newIndex: number } }) {
    const change = event.added ?? event.moved
    if (change) changeStep(change.element, { employee_id: artisan.id, position: change.newIndex + 1 })
}

function exclude() {
    if (!excluding.value) return
    router.post(route("grp.models.production.artisan_exclusion.store", { production: props.production_id }), {
        employee_id: excluding.value.artisan.id,
        artefact_id: excluding.value.step.artefact_id,
        manufacture_day_plan_id: props.plan?.id ?? null,
    }, visitOptions())
}

function startExcluding(step: DayPlanStep, artisan: DayPlanArtisan) {
    error.value = null
    excluding.value = { step, artisan }
}

function removeExclusion(exclusion: DayPlanExclusion) {
    router.delete(route("grp.models.artisan_exclusion.delete", { artisanExclusion: exclusion.id }), visitOptions())
}

function saveSettings(modelData: { releases_by_day_plan?: boolean, productive_minutes?: number }) {
    router.patch(route("grp.models.production.day_plan_settings.update", { production: props.production_id }), modelData, visitOptions())
}
</script>

<template>
    <div>
        <Head :title="capitalize(title)" />
        <PageHeading :data="pageHead" />

        <div class="mx-4 mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 rounded border border-gray-200 bg-white px-4 py-2 text-sm text-gray-700">
            <DatePicker v-model="planDate" dateFormat="D d M yy" :manualInput="false" showIcon iconDisplay="input" :pt="{ pcInputText: { root: { class: '!w-40 !py-1 !text-xs' } } }" :aria-label="ctrans('Day')" />
            <span v-if="plan?.is_approved" class="text-green-700">
                <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                {{ plan.approved_by ? ctrans("Approved by :name, :time", { name: plan.approved_by, time: useFormatTime(plan.approved_at as string, { formatTime: "hm" }) }) : ctrans("Approved") }}
            </span>
            <span v-else-if="plan">{{ ctrans("Draft: nothing changes for the artisans until you approve it") }}</span>
            <span v-if="plan">{{ ctransChoice(":count piece of work planned|:count pieces of work planned", planned.length) }}</span>
            <span v-if="isDraft && moving">{{ ctransChoice(":count would change artisan|:count would change artisan", moving) }}</span>
            <span v-if="toCheck" class="text-amber-700">
                <FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
                {{ ctransChoice(":count to check|:count to check", toCheck) }}
            </span>
            <div class="ml-auto flex items-center gap-2">
                <Button v-if="canPropose" type="tertiary" size="xs" :label="proposeLabel" :loading="processing" @click="propose">
                    <template #icon><FontAwesomeIcon icon="fal fa-magic" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button v-if="isDraft && canPropose" type="tertiary" size="xs" :label="ctrans('Approve')" :disabled="processing || !planned.length" @click="isConfirmingApproval = true">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
            <div v-if="error" class="basis-full text-xs text-red-600">{{ error }}</div>
        </div>

        <div v-if="can_manage" class="mx-4 mt-2 flex flex-wrap items-center gap-x-6 gap-y-2 px-4 text-xs text-gray-600">
            <label class="flex items-center gap-2">
                {{ ctrans("Hours to fill per artisan") }}
                <InputNumber
                    v-model="productiveHours"
                    :min="1"
                    :max="12"
                    :maxFractionDigits="2"
                    :pt="{ pcInputText: { root: { class: '!w-16 !py-0.5 !text-xs !text-right' } } }"
                    @input="(event: InputNumberInputEvent) => (productiveHours = typeof event.value === 'number' ? event.value : null)" />
            </label>
            <Button v-if="productiveHours && Math.round(productiveHours * 60) !== settings.productive_minutes" type="tertiary" size="xxs" :label="ctrans('Save')" :disabled="processing" @click="saveSettings({ productive_minutes: Math.round(productiveHours * 60) })">
                <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
            <label class="flex items-center gap-2">
                <ToggleSwitch
                    v-model="releasesByDayPlan"
                    :disabled="processing"
                    @update:modelValue="(isOn: boolean) => isOn ? (isConfirmingRelease = true) : saveSettings({ releases_by_day_plan: false })" />
                {{ ctrans("Tablets only show work from approved plans") }}
            </label>
        </div>

        <details v-if="exclusions.length" class="mx-4 mt-2 rounded border border-gray-200 bg-white px-4 py-2 text-xs text-gray-600">
            <summary class="cursor-pointer font-medium text-gray-700">{{ ctrans("Products not suggested for an artisan") }} <span class="tabular-nums text-gray-500">({{ exclusions.length }})</span></summary>
            <ul class="mt-2 flex max-h-64 flex-col gap-1 overflow-y-auto">
                <li v-for="exclusion in exclusions" :key="exclusion.id" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-medium text-gray-700">{{ exclusion.artisan }}</span>
                    <span><span class="whitespace-nowrap">{{ exclusion.artefact_code }}</span> {{ exclusion.artefact_name }}</span>
                    <span class="text-gray-500">{{ exclusion.excluded_by ? ctrans("by :name, :date", { name: exclusion.excluded_by, date: useFormatTime(exclusion.created_at) }) : useFormatTime(exclusion.created_at) }}</span>
                    <Button v-if="can_manage" type="tertiary" size="xxs" :label="ctrans('Suggest again')" :disabled="processing" @click="removeExclusion(exclusion)">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                </li>
            </ul>
        </details>

        <p v-if="board.earnings && Object.keys(board.earnings).length" class="mx-4 mt-2 px-4 text-xs text-gray-500">
            {{ ctrans("Earnings are estimates, not pay: the shift's paid hours at the basic rate, any Guru bonus, and the speed bonus their usual speeds would earn. Overtime, leave pay, payroll changes and the steps not estimated are left out, so days that are part estimated cannot be compared. They are hidden once the day's first shift starts.") }}
        </p>

        <div v-if="!plan" class="mx-4 mt-8 text-center text-sm text-gray-500">
            {{ canPropose ? ctrans("There is no plan for this day yet. Propose one, then check and change it before approving it.") : ctrans("There is no plan for this day.") }}
        </div>

        <div v-else class="mx-4 mb-8 mt-4 flex flex-col gap-4 xl:flex-row xl:items-start">
            <div class="min-w-0 flex-1">
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 2xl:grid-cols-3">
                    <section v-for="artisan in here" :key="artisan.id" class="rounded border border-gray-200 bg-gray-50 p-2">
                        <div class="flex items-center gap-2 text-sm">
                            <h3 class="min-w-0 flex-1 truncate font-medium text-gray-700" v-tooltip="artisan.name">{{ artisan.name }}</h3>
                            <span class="whitespace-nowrap text-xs tabular-nums" :class="loads[artisan.id].percentage > 100 ? 'text-red-600' : 'text-gray-500'">
                                {{ ctrans(":load of :capacity", { load: hoursLabel(loads[artisan.id].minutes), capacity: hoursLabel(artisan.capacity) }) }}
                                <template v-if="artisan.capacity"> · {{ loads[artisan.id].percentage }}%</template>
                            </span>
                            <Button v-if="can_manage && isDraft && date >= today" type="transparent" size="xxs" :disabled="processing" :tooltip="ctrans('Mark off for the day')" :aria-label="ctrans('Mark :name off for the day', { name: artisan.name })" @click="setOff(artisan, true)">
                                <template #icon><FontAwesomeIcon icon="fal fa-user-slash" class="text-gray-400" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded bg-gray-200">
                            <div class="h-full" :class="loadClass(loads[artisan.id].percentage)" :style="{ width: `${Math.min(100, loads[artisan.id].percentage)}%` }" />
                        </div>
                        <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-gray-500">
                            <span v-if="artisan.reason">{{ reasonLabels[artisan.reason] }}</span>
                            <span v-if="loads[artisan.id].untimed">{{ ctransChoice(":count with no timer|:count with no timer", loads[artisan.id].untimed) }}</span>
                            <span v-if="loads[artisan.id].withoutTime" class="text-amber-700">{{ ctransChoice(":count without a time estimate, not in the hours|:count without a time estimate, not in the hours", loads[artisan.id].withoutTime) }}</span>
                        </div>
                        <div v-if="board.earnings?.[artisan.id]" class="mt-1 text-xs tabular-nums text-gray-600">
                            <div>{{ bonusLabel(board.earnings[artisan.id]) }}</div>
                            <div>{{ dayLabel(board.earnings[artisan.id]) }}</div>
                            <div v-if="earningsNotes(board.earnings[artisan.id])" class="text-gray-500">{{ earningsNotes(board.earnings[artisan.id]) }}</div>
                        </div>
                        <draggable
                            v-model="lanes[artisan.id]"
                            itemKey="id"
                            group="day-plan"
                            handle=".day-plan-handle"
                            ghostClass="opacity-40"
                            :forceFallback="true"
                            :animation="150"
                            :disabled="!canMove || processing"
                            class="mt-2 flex min-h-12 flex-col gap-1.5"
                            @change="(event: object) => onLaneChange(artisan, event)">
                            <template #item="{ element }">
                                <div>
                                    <DayPlanStepCard :step="element" :artisans="board.artisans" :canManage="canMove" :processing="processing" :error="stepErrors[element.id]" @change="(modelData) => changeStep(element, modelData)" @exclude="startExcluding(element, artisan)" @share="(employeeId) => shareStep(element, employeeId)" />
                                </div>
                            </template>
                        </draggable>
                    </section>
                </div>

                <div v-if="away.length" class="mt-4 text-xs text-gray-500">
                    <div class="font-medium text-gray-700">{{ ctrans("Not in that day") }}</div>
                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                        <span v-for="artisan in away" :key="artisan.id" class="flex items-center gap-1">
                            {{ artisan.name }}<template v-if="artisan.reason"> · {{ reasonLabels[artisan.reason] }}</template>
                            <Button v-if="artisan.reason === 'off' && can_manage && isDraft && date >= today" type="tertiary" size="xxs" :label="ctrans('Back in')" :disabled="processing" @click="setOff(artisan, false)">
                                <template #icon><FontAwesomeIcon icon="fal fa-user-plus" class="text-green-600" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </span>
                    </div>
                </div>
            </div>

            <aside class="flex w-full shrink-0 flex-col gap-3 xl:w-96">
                <details v-for="group in unplaced" :key="group.reason" class="rounded border border-gray-200 bg-gray-50 p-2" :open="['added', 'no_time', 'removed'].includes(group.reason)">
                    <summary class="cursor-pointer text-sm font-medium text-gray-700">{{ group.label }} <span class="tabular-nums text-gray-500">({{ group.steps.length }})</span></summary>
                    <div class="mt-2 flex max-h-96 flex-col gap-1.5 overflow-y-auto">
                        <DayPlanStepCard v-for="step in group.steps" :key="step.id" :step="step" :artisans="board.artisans" :canManage="canMove" :processing="processing" :error="stepErrors[step.id]" @change="(modelData) => changeStep(step, modelData)" />
                    </div>
                </details>
                <details v-if="openToNamed.length" class="rounded border border-gray-200 bg-gray-50 p-2">
                    <summary class="cursor-pointer text-sm font-medium text-gray-700">{{ ctrans("Open to its named artisans, no timer") }} <span class="tabular-nums text-gray-500">({{ openToNamed.length }})</span></summary>
                    <div class="mt-2 flex max-h-96 flex-col gap-1.5 overflow-y-auto">
                        <DayPlanStepCard v-for="step in openToNamed" :key="step.id" :step="step" :artisans="board.artisans" :canManage="canMove" :processing="processing" :error="stepErrors[step.id]" @change="(modelData) => changeStep(step, modelData)" />
                    </div>
                </details>
            </aside>
        </div>

        <Dialog v-model:visible="isConfirmingApproval" modal :header="ctrans('Approve the plan')" :style="{ width: '28rem' }">
            <p class="text-sm text-gray-700">{{ ctrans("Each step goes to its artisan in the planned order. Work somebody is doing now stays with them, and jobs planned for a later day keep that day.") }}</p>
            <p v-if="date > today" class="mt-2 text-sm text-amber-700">{{ ctrans("Steps change artisan now, not on the day of the plan.") }}</p>
            <p v-if="moving" class="mt-2 text-sm text-gray-700">{{ ctransChoice(":count piece of work changes artisan.|:count pieces of work change artisan.", moving) }}</p>
            <p v-if="toCheck" class="mt-2 text-sm text-amber-700">{{ ctransChoice(":count is still marked to check.|:count are still marked to check.", toCheck) }}</p>
            <p v-if="error" class="mt-2 text-xs text-red-600">{{ error }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isConfirmingApproval = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Approve')" :loading="processing" @click="approve">
                        <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>

        <Dialog :visible="!!excluding" modal :header="ctrans('Don\'t suggest for this product')" :style="{ width: '28rem' }" @update:visible="excluding = null">
            <template v-if="excluding">
                <p class="text-sm text-gray-700">{{ ctrans("Aiku will stop suggesting :name for :code and planning it for them. You can still give them the work yourself.", { name: excluding.artisan.name, code: excluding.step.artefact_code ?? "" }) }}</p>
                <p class="mt-2 text-sm text-gray-700">{{ isDraft && date >= today ? ctrans("This draft is proposed again. Work already started stays with them.") : ctrans("This approved plan does not change: move the work yourself if you need to.") }}</p>
                <p v-if="error" class="mt-2 text-xs text-red-600">{{ error }}</p>
            </template>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="excluding = null">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Don\'t suggest')" :loading="processing" @click="exclude">
                        <template #icon><FontAwesomeIcon icon="fal fa-ban" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>

        <Dialog v-model:visible="isConfirmingRelease" modal :header="ctrans('Tablets only show work from approved plans')" :style="{ width: '28rem' }">
            <p class="text-sm text-gray-700">{{ ctrans("Artisans will no longer see or start work that is not in an approved plan, customer orders to fill included. Work already started and trial runs stay. Production managers and floor supervisors still see everything.") }}</p>
            <p v-if="error" class="mt-2 text-xs text-red-600">{{ error }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isConfirmingRelease = false">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="tertiary" full :label="ctrans('Turn on')" :loading="processing" @click="saveSettings({ releases_by_day_plan: true })">
                        <template #icon><FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Select from "@/Components/Pure/Select.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { packCount, unitWord } from "@/Composables/packs"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import type { DayPlanArtisan, DayPlanStep } from "@/types/dayPlan"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBan, faCheck, faExclamationTriangle, faGripVertical, faInfoCircle, faLock, faLockOpen, faPencil, faSpinner, faTimes } from "@fal"

library.add(faBan, faCheck, faExclamationTriangle, faGripVertical, faInfoCircle, faLock, faLockOpen, faPencil, faSpinner, faTimes)

const props = defineProps<{
    step: DayPlanStep
    artisans: DayPlanArtisan[]
    canManage: boolean
    processing: boolean
    error?: string
}>()

const emit = defineEmits<{
    change: [modelData: { employee_id?: number | null, is_locked?: boolean, minutes?: number | null }]
    exclude: []
    share: [employeeId: number]
}>()

const locale = useLocaleStore()
const isEditing = ref(false)
const typedHours = ref<number | null>(null)

const hoursLabel = (minutes: number) => ctrans(":hours h", { hours: locale.number(Math.round(minutes / 6) / 10) })

const canChange = computed(() => props.canManage && !props.step.is_done && !props.step.is_not_open && !props.step.is_being_worked)

const options = computed(() => props.artisans
    .filter((artisan) => artisan.capacity > 0 && (!props.step.only_for.length || props.step.only_for.includes(artisan.id)))
    .map((artisan) => ({ ...artisan, label: props.step.excluded_ids.includes(artisan.id) ? ctrans(":name (not suggested)", { name: artisan.name }) : artisan.name })))

const profileLabel = computed(() => {
    const profile = props.step.profile
    if (!profile) return null
    const parts = [ctrans(":rate :unit per hour", { rate: locale.number(profile.rate), unit: unitWord(props.step) })]
    if (profile.low && profile.high) parts.push(ctrans("usually :low–:high", { low: locale.number(profile.low), high: locale.number(profile.high) }))
    parts.push(ctransChoice(":count session|:count sessions", profile.sessions))
    return parts.join(" · ")
})

const timeLabel = computed(() => {
    if (props.step.source === "untimed") return ctrans("No timer")
    if (props.step.minutes === null) return ctrans("No time estimate")
    if (props.step.planned_minutes !== null && props.step.planned_minutes < props.step.minutes) {
        return ctrans(":part of :total today", { part: hoursLabel(props.step.planned_minutes), total: hoursLabel(props.step.minutes) })
    }
    return hoursLabel(props.step.minutes)
})

const isLearning = computed(() => !!props.step.employee_id && ["target", "team"].includes(props.step.source ?? ""))

const warnings = computed(() => [
    props.step.not_applied,
    props.step.is_not_open ? ctrans("Its job order is on hold or no longer open") : null,
    props.step.is_excluded ? ctrans("Aiku does not suggest this artisan for this product") : null,
    props.step.is_first_time ? ctrans("First time made in Aiku: switch it to development before it is paid by speed?") : null,
    props.step.is_late ? ctrans("Needed by :date and not finished by this plan", { date: useFormatTime(props.step.needed_by as string) }) : null,
    props.step.short_materials.length ? ctrans("Not enough in stock: :codes", { codes: props.step.short_materials.join(", ") }) : null,
    props.step.waits_for.length ? ctrans("Waits for :steps", { steps: props.step.waits_for.join(", ") }) : null,
].filter((warning): warning is string => !!warning))

const notes = computed(() => [
    props.step.now_with ? ctrans("Now with :name", { name: props.step.now_with }) : null,
    props.step.materials_unchecked ? ctrans("Materials not checked: the recipe lists none") : null,
    props.step.also.length ? ctrans("Together with :jobs", { jobs: props.step.also.join(", ") }) : null,
].filter((note): note is string => !!note))

function startEditing() {
    typedHours.value = props.step.minutes === null ? null : Math.round(props.step.minutes / 6) / 10
    isEditing.value = true
}

function saveHours() {
    emit("change", { minutes: typedHours.value ? Math.max(1, Math.round(typedHours.value * 60)) : null })
    isEditing.value = false
}
</script>

<template>
    <div class="rounded border border-gray-200 bg-white px-2 py-1.5 text-xs text-gray-700" :class="{ 'opacity-60': step.is_done }">
        <div class="flex items-start gap-1.5">
            <FontAwesomeIcon v-if="canChange && step.employee_id" icon="fal fa-grip-vertical" class="day-plan-handle mt-0.5 cursor-grab text-gray-400" fixed-width :aria-label="ctrans('Drag to move')" />
            <FontAwesomeIcon v-else-if="step.is_done" icon="fal fa-check" class="mt-0.5 text-green-600" fixed-width :aria-label="ctrans('Done')" />
            <FontAwesomeIcon v-else-if="step.is_being_worked" icon="fal fa-spinner" class="mt-0.5 text-amber-500" fixed-width :aria-label="ctrans('Being worked on')" />
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <span class="whitespace-nowrap font-medium" v-tooltip="step.artefact_name">{{ step.artefact_code }}</span>
                    <span>{{ step.step }}</span>
                </div>
                <div class="flex flex-wrap items-baseline gap-x-2 text-gray-500">
                    <Link :href="route('grp.org.productions.show.operations.job-orders.show', [route().params['organisation'], route().params['production'], step.job_order_slug])" class="whitespace-nowrap hover:underline">{{ step.reference }}</Link>
                    <span class="whitespace-nowrap tabular-nums">{{ packCount(step.quantity, step.unit ? null : step.pack_size) }} {{ unitWord(step) }}</span>
                </div>
            </div>
            <div class="flex shrink-0 items-center gap-0.5">
                <span class="whitespace-nowrap tabular-nums" v-tooltip="step.source_label">{{ timeLabel }}</span>
                <template v-if="canChange">
                    <Button v-if="step.source !== 'untimed'" type="transparent" size="xxs" :disabled="processing" :tooltip="ctrans('Set the hours')" :aria-label="ctrans('Set the hours')" @click="startEditing">
                        <template #icon><FontAwesomeIcon icon="fal fa-pencil" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="step.employee_id || step.is_locked" type="transparent" size="xxs" :disabled="processing" :tooltip="step.is_locked ? ctrans('Locked: proposing again keeps it here') : ctrans('Lock it here')" :aria-label="step.is_locked ? ctrans('Unlock') : ctrans('Lock it here')" @click="$emit('change', { is_locked: !step.is_locked })">
                        <template #icon><FontAwesomeIcon :icon="step.is_locked ? 'fal fa-lock' : 'fal fa-lock-open'" :class="step.is_locked ? 'text-[var(--app-accent)]' : 'text-gray-400'" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="step.employee_id && step.artefact_id && !step.is_excluded" type="transparent" size="xxs" :disabled="processing" :tooltip="ctrans('Don\'t suggest this artisan for this product')" :aria-label="ctrans('Don\'t suggest this artisan for this product')" @click="$emit('exclude')">
                        <template #icon><FontAwesomeIcon icon="fal fa-ban" class="text-gray-400" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="!step.unplaced_reason" type="transparent" size="xxs" :disabled="processing" :tooltip="ctrans('Take off the plan')" :aria-label="ctrans('Take off the plan')" @click="$emit('change', { employee_id: null })">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </template>
            </div>
        </div>

        <div v-if="isEditing" class="mt-1 flex items-center gap-2">
            <InputNumber
                v-model="typedHours"
                :min="0"
                :max="100"
                :maxFractionDigits="1"
                :suffix="` ${ctrans('h')}`"
                :pt="{ pcInputText: { root: { class: '!w-20 !py-0.5 !text-xs !text-right' } } }"
                :aria-label="ctrans('Hours')"
                @input="(event: InputNumberInputEvent) => (typedHours = typeof event.value === 'number' ? event.value : null)" />
            <Button type="tertiary" size="xxs" :label="ctrans('Save')" :disabled="processing" @click="saveHours">
                <template #icon><FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" /></template>
            </Button>
            <Button type="tertiary" size="xxs" :label="ctrans('Cancel')" @click="isEditing = false">
                <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
            </Button>
        </div>

        <div v-if="profileLabel" class="mt-1 tabular-nums text-gray-500">{{ profileLabel }}</div>
        <div v-if="isLearning" class="mt-1 text-gray-500">{{ ctrans("Learning: no speed of their own yet (:source)", { source: step.source_label ?? "" }) }}</div>
        <div v-for="warning in warnings" :key="warning" class="mt-1 text-amber-700">
            <FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" /> {{ warning }}
        </div>
        <div v-for="note in notes" :key="note" class="mt-1 text-gray-500">{{ note }}</div>
        <div v-if="step.share_with?.length" class="mt-1 text-gray-500">
            <div>{{ ctrans("Too long for one day, it could be shared:") }}</div>
            <div v-for="share in step.share_with" :key="share.employee_id" class="flex items-center justify-between gap-2">
                <span class="tabular-nums">{{ ctrans(":name takes :quantity :unit (:hours)", { name: share.name, quantity: packCount(share.quantity, step.unit ? null : step.pack_size), unit: unitWord(step), hours: hoursLabel(share.minutes) }) }}</span>
                <Button v-if="canChange" type="tertiary" size="xxs" :label="ctrans('Share')" :disabled="processing" :tooltip="ctrans('Splits the job now: they make their part through every step left, it reaches the tablets at once, then the plan is proposed again')" @click="$emit('share', share.employee_id)" />
            </div>
        </div>

        <Select
            v-if="canChange && !step.employee_id"
            :modelValue="null"
            :options="options"
            optionLabel="label"
            optionValue="id"
            filter
            :disabled="processing"
            :placeholder="ctrans('Give to…')"
            class="mt-1 w-full"
            :pt="{ label: { class: '!py-0.5 !text-xs' } }"
            :aria-label="ctrans('Give :step to an artisan', { step: step.step })"
            @update:modelValue="(employeeId: number | null) => employeeId && $emit('change', { employee_id: employeeId })" />
        <div v-if="error" class="mt-1 text-xs text-red-600">{{ error }}</div>
    </div>
</template>

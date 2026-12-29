<!--
  - Author Louis Perez
  - Created on 16-10-2026-00h-30m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPencil, faLock } from "@fal"
import { faSave } from "@fas"
library.add(faPencil, faLock, faSave)
import { ctrans } from "@/Composables/useTrans"
import { useScrollArrows } from "@/Composables/useScrollArrows"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import { useFormatTime } from "@/Composables/useFormatTime"

interface Segment {
    id?: number
    key: string
    phase?: string
    phase_label?: string
    number: string
    label: string
    state: "completed" | "skipped" | "done_early" | "in_progress" | "awaiting_approval" | "not_started" | "locked" | "cancelled" | "stopped"
    is_late: boolean
    due_at: string | null
    progress: { done: number, total: number, missing: number } | null
    components?: {
        components: number
        all_in: boolean
        date: string | null
        set_by: { code: string, name: string | null, supplier: string | null } | null
        undated: string[]
        is_late: boolean
    } | null
}

const props = defineProps<{
    segments: Segment[]
    canEditDates?: boolean
}>()

const localDate = (date: string) => new Date(`${date}T00:00:00`)
const day = (date: string | null) => date ? useFormatTime(localDate(date), { formatTime: "d MMM" }) : ""

const datePopover = ref()
const editing = ref<Segment | null>(null)
const editDate = ref<Date | null>(null)
const savingDate = ref(false)

function openDateEditor(event: Event, segment: Segment) {
    editing.value = segment
    editDate.value = segment.due_at ? localDate(segment.due_at) : null
    datePopover.value.toggle(event)
}

const toIso = (date: Date | null) => date ? `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}` : null

function saveDate() {
    if (!editing.value?.id) {
        return
    }
    router.patch(route("grp.models.product_development.stage.due_date", { productDevelopmentStage: editing.value.id }), { due_at: toIso(editDate.value) }, {
        preserveScroll: true,
        onStart: () => savingDate.value = true,
        onFinish: () => savingDate.value = false,
        onSuccess: () => datePopover.value.hide(),
    })
}

const phases = computed(() => props.segments.reduce<{ key: string, label: string, span: number }[]>((groups, segment) => {
    const last = groups[groups.length - 1]
    if (last && last.key === segment.phase) {
        last.span++
    } else {
        groups.push({ key: segment.phase ?? "", label: segment.phase_label ?? "", span: 1 })
    }

    return groups
}, []))

const gridStyle = computed(() => ({ gridTemplateColumns: `repeat(${props.segments.length}, minmax(0, 1fr))` }))

const scroller = ref<HTMLElement | null>(null)
const { canScrollLeft, canScrollRight, scrollBy } = useScrollArrows(scroller)

const isReady = (segment: Segment) => segment.state === "in_progress" && !!segment.progress?.total && segment.progress.missing === 0

const barClass = (segment: Segment) => {
    if (segment.components?.is_late) {
        return "bg-red-500"
    }
    if (segment.state === "completed" || segment.state === "skipped" || isReady(segment)) {
        return "bg-green-500"
    }
    if (segment.is_late) {
        return "bg-red-500"
    }
    if (segment.state === "in_progress" || segment.state === "awaiting_approval") {
        return "bg-amber-500"
    }
    if (segment.state === "cancelled") {
        return "bg-red-300"
    }
    if (segment.state === "done_early") {
        return "bg-green-300"
    }

    return "bg-gray-200"
}

const componentsLine = (segment: Segment) => {
    const components = segment.components
    if (!components?.components) {
        return ctrans("No components yet")
    }
    if (components.all_in) {
        return ctrans("All components in")
    }
    if (components.undated.length) {
        return ctrans("Date incomplete")
    }
    const date = day(components.date)

    return components.is_late ? ctrans("Late: due :date", { date }) : ctrans("All in :date", { date })
}

const componentsDetail = (segment: Segment) => {
    const components = segment.components
    if (components?.undated.length) {
        return ctrans("No date: :items", { items: components.undated.join(", ") })
    }
    const setBy = components?.set_by
    if (!setBy) {
        return ""
    }
    const item = setBy.name || setBy.code

    return setBy.supplier ? ctrans(":item, from :supplier", { item, supplier: setBy.supplier }) : item
}

const componentsClass = (segment: Segment) => {
    const components = segment.components
    if (components?.all_in) {
        return "text-green-700"
    }
    if (components?.is_late) {
        return "text-red-600"
    }

    return components?.undated.length ? "text-amber-700" : "text-gray-500"
}

const statusLine = (segment: Segment) => {
    if (segment.state === "cancelled") {
        return ctrans("Cancelled")
    }
    if (segment.state === "stopped") {
        return ""
    }
    if (segment.state === "completed") {
        return ctrans("Done")
    }
    if (segment.state === "skipped") {
        return ctrans("Skipped")
    }
    if (segment.state === "awaiting_approval") {
        return ctrans("Awaiting approval")
    }
    if (segment.state === "done_early") {
        return ctrans("Done early")
    }
    if (segment.state === "locked") {
        return ctrans("Locked")
    }
    if (segment.state === "not_started") {
        return ctrans("Not started")
    }

    return isReady(segment) ? "" : ctrans("In progress")
}

const countLine = (segment: Segment) => segment.state === "in_progress" && segment.progress?.total
    ? ctrans(":done of :total", { done: String(segment.progress.done), total: String(segment.progress.total) })
    : ""

const isOpen = (segment: Segment) => !["completed", "skipped", "cancelled", "stopped"].includes(segment.state)

const dateLine = (segment: Segment) => {
    const date = day(segment.due_at)

    return segment.is_late ? ctrans("Overdue :date", { date }) : ctrans("Due :date", { date })
}

const statusClass = (segment: Segment) => {
    if (segment.state === "completed" || isReady(segment) || segment.state === "done_early") {
        return "text-green-700"
    }
    if (segment.state === "in_progress" || segment.state === "awaiting_approval") {
        return "text-amber-700"
    }
    if (segment.state === "cancelled") {
        return "text-red-600"
    }

    return "text-gray-500"
}
</script>

<template>
    <div class="relative isolate overflow-x-clip border-b border-gray-200">
    <div ref="scroller" class="overflow-x-auto px-4 py-3 [scrollbar-width:none] md:px-6 [&::-webkit-scrollbar]:hidden">
        <div v-if="phases.length > 1" class="mb-2 grid min-w-[56rem] gap-2" :style="gridStyle">
            <div v-for="phase in phases" :key="phase.key" class="truncate rounded bg-gray-100 px-2 py-0.5 text-center text-xs font-medium uppercase tracking-wide text-gray-600" :style="{ gridColumn: `span ${phase.span}` }">
                {{ phase.label }}
            </div>
        </div>
        <ol class="grid min-w-[56rem] gap-2" :style="gridStyle">
            <li v-for="segment in segments" :key="segment.key" class="min-w-0">
                <div class="h-1 rounded-full" :class="barClass(segment)" />
                <div class="mt-2 text-xs tabular-nums text-gray-400">{{ segment.number }}</div>
                <div class="truncate text-sm" :class="['not_started', 'done_early', 'locked', 'stopped'].includes(segment.state) ? 'text-gray-500' : 'font-medium text-gray-900'" v-tooltip="segment.label">
                    {{ segment.label }}
                </div>
                <div v-if="statusLine(segment) || countLine(segment)" class="flex flex-wrap items-center gap-x-1 text-xs tabular-nums" :class="statusClass(segment)">
                    <FontAwesomeIcon v-if="segment.state === 'locked'" icon="fal fa-lock" fixed-width aria-hidden="true" />
                    <span v-if="statusLine(segment)">{{ statusLine(segment) }}</span>
                    <span v-if="countLine(segment)" class="whitespace-nowrap">{{ countLine(segment) }}</span>
                </div>
                <template v-if="segment.components">
                    <div class="text-xs tabular-nums" :class="componentsClass(segment)">{{ componentsLine(segment) }}</div>
                    <div v-if="componentsDetail(segment)" class="truncate text-xs text-gray-500" v-tooltip="componentsDetail(segment)">{{ componentsDetail(segment) }}</div>
                </template>
                <button
                    v-if="canEditDates && segment.id && !segment.components && isOpen(segment)"
                    type="button"
                    class="mt-0.5 flex items-baseline gap-0.5 rounded text-left text-xs tabular-nums"
                    :class="segment.is_late ? 'text-red-600 hover:text-red-700' : 'text-[var(--app-accent)] hover:text-[var(--app-accent-strong)]'"
                    @click="openDateEditor($event, segment)"
                >
                    <FontAwesomeIcon icon="fal fa-pencil" class="shrink-0 text-[10px]" aria-hidden="true" />
                    {{ segment.due_at ? dateLine(segment) : ctrans("Set due date") }}
                </button>
                <div v-else-if="segment.due_at && !segment.components && isOpen(segment)" class="mt-0.5 text-xs tabular-nums" :class="segment.is_late ? 'text-red-600' : 'text-gray-500'">
                    {{ dateLine(segment) }}
                </div>
            </li>
        </ol>
    </div>
    <Popover ref="datePopover">
        <div class="w-56 space-y-2 text-sm">
            <div class="text-xs text-gray-500">{{ ctrans("Due date of :stage", { stage: editing?.label ?? "" }) }}</div>
            <DatePicker v-model="editDate" size="small" dateFormat="dd M yy" showIcon iconDisplay="input" showButtonBar class="w-full" panelClass="text-sm" />
            <div class="flex justify-end">
                <Button type="primary" size="xs" icon="fas fa-save" :label="ctrans('Save')" :loading="savingDate" @click="saveDate" />
            </div>
        </div>
    </Popover>
    <ScrollFadeArrow direction="left" :visible="canScrollLeft" @click="scrollBy(-1)" />
    <ScrollFadeArrow direction="right" :visible="canScrollRight" @click="scrollBy(1)" />
    </div>
</template>

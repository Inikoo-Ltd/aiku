<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, router } from "@inertiajs/vue3"
import { computed, ref } from "vue"
import DatePicker from "primevue/datepicker"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { packCount, unitWord, type Countable } from "@/Composables/packs"
import { useLocaleStore } from "@/Stores/locale"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBalanceScale, faCalendarCheck, faChevronDown, faChevronRight, faExclamationTriangle } from "@fal"

library.add(faBalanceScale, faCalendarCheck, faChevronDown, faChevronRight, faExclamationTriangle)

interface Line extends Countable {
    kind: "piece" | "planned_for_others" | "open" | "added" | "unplanned" | "before" | "other"
    step: string | null
    artefact_code: string | null
    reference: string | null
    planned_minutes?: number | null
    planned_quantity?: number
    actual_minutes: number
    expected_minutes?: number | null
    made: number
    early?: number
    others?: string[]
    planned_for?: string | null
    is_unchecked: boolean
    is_running?: boolean
    is_finished?: boolean
    change?: string | null
    not_applied?: string | null
    status?: "done" | "done_by_others" | "early" | "part" | "not_applied" | "not_started"
}

interface Artisan {
    id: number | null
    name: string
    planned_minutes: number
    actual_minutes: number
    pieces: number
    done: number
    lines: Line[]
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    date: string
    today: string
    totals: Record<string, number> | null
    sources: { source: string, pieces: number, expected_minutes: number, actual_minutes: number }[]
    data: { data: Artisan[] }
}>()

const locale = useLocaleStore()
const opened = ref<(number | null)[]>([])

const rows = computed(() => ({
    ...props.data,
    data: props.data.data.flatMap((artisan) => [
        { artisan, line: null },
        ...(opened.value.includes(artisan.id) ? artisan.lines.map((line) => ({ artisan, line })) : []),
    ]),
}))

const hours = (minutes: number) => ctrans(":hours h", { hours: (minutes / 60).toFixed(2) })
const toIsoDate = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

const planDate = computed<Date | null>({
    get: () => new Date(`${props.date}T00:00:00`),
    set: (value) => {
        if (value) router.get(route(route().current() as string, { ...route().params, date: toIsoDate(value) }), {}, { preserveScroll: true })
    },
})

function toggle(id: number | null) {
    opened.value = opened.value.includes(id) ? opened.value.filter((openedId) => openedId !== id) : [...opened.value, id]
}

const statuses: Record<string, { label: string, class: string }> = {
    done: { label: ctrans("Done"), class: "text-green-700" },
    done_by_others: { label: ctrans("Done with others"), class: "text-green-700" },
    early: { label: ctrans("Done before the day"), class: "text-green-700" },
    part: { label: ctrans("Partly done"), class: "text-amber-700" },
    not_applied: { label: ctrans("Not given out"), class: "text-red-600" },
    not_started: { label: ctrans("Not started"), class: "text-red-600" },
}

const kinds: Record<string, string> = {
    open: ctrans("Open to several artisans"),
    added: ctrans("Added after it was approved"),
    unplanned: ctrans("Not on the plan"),
    before: ctrans("Before the plan was approved"),
    other: ctrans("Not on a job"),
}

function kindLabel(line: Line) {
    return line.kind === "planned_for_others" ? ctrans("Planned for :name", { name: line.planned_for ?? "" }) : kinds[line.kind]
}

function notes(line: Line) {
    return [
        line.others?.length ? ctrans("By :names", { names: line.others.join(", ") }) : null,
        line.early && line.status !== "early" ? ctrans(":quantity done before the day", { quantity: locale.number(line.early) }) : null,
        line.change,
        line.status === "not_applied" ? line.not_applied : null,
        line.is_finished && ["part", "not_started", "not_applied"].includes(line.status ?? "") ? ctrans("now finished") : null,
        line.is_running ? ctrans("being worked on") : null,
        line.is_unchecked ? ctrans("time to check on Performance") : null,
    ].filter((note): note is string => !!note).join(" · ")
}

const count = (line: Line, quantity: number) => packCount(quantity, line.unit ? null : line.pack_size)
</script>

<template>
    <div>
        <Head :title="capitalize(title)" />
        <PageHeading :data="pageHead" />

        <div class="mx-4 mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 rounded border border-gray-200 bg-white px-4 py-2 text-sm tabular-nums text-gray-700">
            <DatePicker v-model="planDate" :maxDate="new Date(`${today}T00:00:00`)" dateFormat="D d M yy" :manualInput="false" showIcon iconDisplay="input" :pt="{ pcInputText: { root: { class: '!w-40 !py-1 !text-xs' } } }" :aria-label="ctrans('Day')" />
            <template v-if="totals">
                <span v-if="date === today" class="text-amber-700">{{ ctrans("So far today") }}</span>
                <span class="text-green-700">{{ ctrans(":done of :total done", { done: locale.number(totals.done), total: locale.number(totals.pieces) }) }}</span>
                <span v-if="totals.part">{{ ctransChoice(":count partly done|:count partly done", totals.part) }}</span>
                <span v-if="totals.not_started" class="text-red-600">{{ ctransChoice(":count not started|:count not started", totals.not_started) }}</span>
                <span v-if="totals.changed">{{ ctransChoice(":count changed after it was approved|:count changed after it was approved", totals.changed) }}</span>
                <span v-if="totals.running">{{ ctransChoice(":count job still running|:count jobs still running", totals.running) }}</span>
                <span v-if="totals.unchecked" class="text-amber-700">
                    <FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
                    {{ ctransChoice(":count job with time to check, not in the hours|:count jobs with time to check, not in the hours", totals.unchecked) }}
                </span>
            </template>
        </div>

        <div v-if="totals" class="mx-4 mt-2 flex flex-wrap gap-x-5 gap-y-1 px-4 text-xs tabular-nums text-gray-600">
            <span>{{ ctrans("Planned :hours", { hours: hours(totals.planned_minutes) }) }}</span>
            <span>{{ ctrans("Actual :hours", { hours: hours(totals.actual_minutes) }) }}</span>
            <span>{{ ctrans("on the plan :hours", { hours: hours(totals.on_plan_minutes) }) }}</span>
            <span>{{ ctrans("other jobs :hours", { hours: hours(totals.unplanned_minutes) }) }}</span>
            <span>{{ ctrans("not on a job :hours", { hours: hours(totals.other_minutes) }) }}</span>
        </div>
        <div v-if="sources.length" class="mx-4 mt-1 flex flex-wrap gap-x-5 gap-y-1 px-4 text-xs tabular-nums text-gray-600">
            <span v-tooltip="ctrans('The time planned for the quantity that was made, against the time it took')">{{ ctrans("Planned for what was made, and actual:") }}</span>
            <span v-for="source in sources" :key="source.source">{{ ctransChoice(":source :expected, took :actual (:count piece of work)|:source :expected, took :actual (:count pieces of work)", source.pieces, { source: source.source, expected: hours(source.expected_minutes), actual: hours(source.actual_minutes) }) }}</span>
        </div>

        <Table :resource="rows" class="mt-3">
            <template #cell(name)="{ item }">
                <div v-if="!item.line" class="flex items-center gap-1">
                    <Button type="transparent" size="xxs" :aria-label="ctrans('Show the work of :name', { name: item.artisan.name })" :aria-expanded="opened.includes(item.artisan.id)" @click="toggle(item.artisan.id)">
                        <template #icon><FontAwesomeIcon :icon="opened.includes(item.artisan.id) ? 'fal fa-chevron-down' : 'fal fa-chevron-right'" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <span class="font-medium">{{ item.artisan.name }}</span>
                </div>
                <div v-else class="pl-9 text-xs">
                    <span class="whitespace-nowrap font-medium">{{ item.line.artefact_code }}</span> {{ item.line.step }}
                    <span class="whitespace-nowrap text-gray-500">{{ item.line.reference }}</span>
                </div>
            </template>
            <template #cell(planned)="{ item }">
                <span class="whitespace-nowrap tabular-nums">
                    <template v-if="!item.line">{{ item.artisan.id === null ? "" : hours(item.artisan.planned_minutes) }}</template>
                    <template v-else-if="item.line.planned_minutes">{{ hours(item.line.planned_minutes) }}</template>
                </span>
            </template>
            <template #cell(actual)="{ item }">
                <span class="whitespace-nowrap tabular-nums">
                    <template v-if="!item.line">{{ item.artisan.id === null ? "" : hours(item.artisan.actual_minutes) }}</template>
                    <template v-else-if="item.line.actual_minutes">{{ hours(item.line.actual_minutes) }}</template>
                </span>
            </template>
            <template #cell(expected)="{ item }">
                <span v-if="item.line?.expected_minutes" class="whitespace-nowrap tabular-nums">{{ hours(item.line.expected_minutes) }}</span>
            </template>
            <template #cell(made)="{ item }">
                <span class="whitespace-nowrap tabular-nums">
                    <template v-if="!item.line">{{ item.artisan.pieces ? ctrans(":done of :total done", { done: locale.number(item.artisan.done), total: locale.number(item.artisan.pieces) }) : "" }}</template>
                    <template v-else-if="item.line.kind === 'piece'">{{ count(item.line, item.line.made) }} / {{ count(item.line, item.line.planned_quantity ?? 0) }} {{ unitWord(item.line) }}</template>
                    <template v-else-if="item.line.made">{{ locale.number(item.line.made) }}</template>
                </span>
            </template>
            <template #cell(result)="{ item }">
                <div v-if="item.line" class="text-xs">
                    <span v-if="item.line.status" class="font-medium" :class="statuses[item.line.status].class">{{ statuses[item.line.status].label }}</span>
                    <span v-else class="text-gray-600">{{ kindLabel(item.line) }}</span>
                    <div v-if="notes(item.line)" class="text-gray-500">{{ notes(item.line) }}</div>
                </div>
            </template>
        </Table>
    </div>
</template>

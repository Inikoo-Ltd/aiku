<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, Link, router, useForm } from "@inertiajs/vue3"
import { Dialog, InputText, Textarea, Checkbox, DatePicker } from "primevue"
import Chart from "primevue/chart"
import { ctrans } from "@/Composables/useTrans"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import TicketUserAvatar from "@/Components/Tickets/TicketUserAvatar.vue"
import StaffTaskQuickLook from "@/Components/Tasks/StaffTaskQuickLook.vue"
import TicketQuickLook from "@/Components/Tickets/TicketQuickLook.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faFlagCheckered, faChevronLeft, faChevronRight, faChevronDown, faPencil, faTimes, faCheck, faPlusCircle, faCheckCircle, faRocket, faProjectDiagram } from "@fal"
library.add(faFlagCheckered, faChevronLeft, faChevronRight, faChevronDown, faPencil, faTimes, faCheck, faPlusCircle, faCheckCircle, faRocket, faProjectDiagram)

type Person = { id: number; name: string; avatar: Record<string, string> | null }
type WorkState = "todo" | "in_progress" | "done" | "cancelled"
type WorkItem = {
    key: string
    type: "ticket" | "task"
    id: number
    reference: string
    subject: string
    url: string
    status_label: string
    status_icon: { icon: string; class: string }
    state: WorkState
    priority: "urgent" | "high" | "normal" | "low"
    assignee: Person | null
    updated_at: string
    done_at: string | null
}
type Route = { name: string; parameters?: Record<string, unknown> }

const props = defineProps<{
    title: string
    pageHead: any
    project: { id: number; slug: string; name: string; target_date: string | null }
    milestone: { id: number; name: string; description: string | null; start_date: string | null; due_date: string | null; done_at: string | null }
    previous: { id: number; name: string } | null
    next: { id: number; name: string } | null
    stats: {
        total: number
        done: number
        in_progress: number
        todo: number
        cancelled: number
        percent: number | null
        tickets: { done: number; total: number }
        tasks: { done: number; total: number }
        start_date: string
        days_left: number | null
        time_percent: number | null
        took_days: number | null
        people: number
    }
    work: WorkItem[]
    burn_up: { date: string; scope: number; done: number }[]
    commits: { hash: string; subject: string | null; version: string | null; deployed_at: string | null; reference: string; url: string }[]
    activity: { at: string; icon: string; text: string; url: string | null; by: string | null }[]
    workload: { person: Person | null; todo: number; in_progress: number; done: number }[]
    can_edit: boolean
    routes: { update: Route }
}>()

const toIso = (date: Date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`
const parseDay = (value: string) => new Date(value.slice(0, 10) + "T00:00:00")
const asDate = (value: string | null | undefined) => (value ? parseDay(value) : null)
const fromDate = (value: Date | Date[] | (Date | null)[] | null | undefined) => (value instanceof Date ? toIso(value) : null)
const shortDate = (value: string) => parseDay(value).toLocaleDateString(undefined, { day: "numeric", month: "short" })
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const todayIso = toIso(new Date())

const isLate = computed(() => !props.milestone.done_at && !!props.milestone.due_date && props.milestone.due_date < todayIso)
const isBehind = computed(() => props.stats.percent !== null && props.stats.time_percent !== null && props.stats.percent + 10 < props.stats.time_percent)
const stateBadge = computed(() => {
    if (props.milestone.done_at) return { label: ctrans("Done :date", { date: shortDate(props.milestone.done_at) }), class: "bg-green-100 text-green-800" }
    if (isLate.value) return { label: ctrans("Late"), class: "bg-red-100 text-red-800" }
    if (props.stats.in_progress > 0 || props.stats.done > 0) return { label: ctrans("In progress"), class: "bg-[var(--app-accent-soft)] text-[var(--app-accent-deep)]" }
    return { label: ctrans("Not started"), class: "bg-gray-100 text-gray-700" }
})
const percentOf = (done: number, total: number) => (total ? Math.round((100 * done) / total) : 0)
const workRows = computed(() => [
    { label: ctrans("Tickets"), ...props.stats.tickets },
    { label: ctrans("Tasks"), ...props.stats.tasks },
].filter((row) => row.total > 0))

const groups = computed(() =>
    ([
        { state: "in_progress", label: ctrans("In progress") },
        { state: "todo", label: ctrans("To do") },
        { state: "done", label: ctrans("Done") },
        { state: "cancelled", label: ctrans("Cancelled") },
    ] as { state: WorkState; label: string }[])
        .map((group) => ({ ...group, items: props.work.filter((item) => item.state === group.state) }))
        .filter((group) => group.items.length),
)
const showCancelled = ref(false)
const priorityClasses: Record<string, string> = { urgent: "font-medium text-red-600", high: "text-amber-600" }
const maxWorkload = computed(() => Math.max(1, ...props.workload.map((row) => row.todo + row.in_progress + row.done)))

const quickLookTicket = ref<{ id: number; reference: string; subject: string } | null>(null)
const quickLookTask = ref<{ id: number; reference: string } | null>(null)
const openQuickLook = (item: WorkItem, event: MouseEvent) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return
    event.preventDefault()
    if (item.type === "ticket") {
        quickLookTicket.value = { id: item.id, reference: item.reference, subject: item.subject }
    } else {
        quickLookTask.value = { id: item.id, reference: item.reference }
    }
}
const reload = () => router.reload({ only: ["work", "stats", "workload", "activity", "burn_up"] })

const burnUpChart = computed(() => {
    const dueWeek = props.milestone.due_date && !props.milestone.done_at ? parseDay(props.milestone.due_date) : null
    const dates = props.burn_up.map((week) => week.date)
    const finalScope = props.burn_up.length ? props.burn_up[props.burn_up.length - 1].scope : 0
    let cursor = dates.length ? parseDay(dates[dates.length - 1]) : null
    while (cursor && dueWeek && cursor < dueWeek) {
        cursor = new Date(cursor.getFullYear(), cursor.getMonth(), cursor.getDate() + 7)
        dates.push(toIso(cursor))
    }
    const pad = (values: number[]) => [...values, ...Array(Math.max(0, dates.length - values.length)).fill(null)]
    const datasets: Record<string, unknown>[] = [
        { label: ctrans("Scope"), data: pad(props.burn_up.map((week) => week.scope)), borderColor: "#c0399f", backgroundColor: "#c0399f", tension: 0, borderWidth: 1.5, pointRadius: 2 },
        { label: ctrans("Done"), data: pad(props.burn_up.map((week) => week.done)), borderColor: "#1f845a", backgroundColor: "#1f845a", tension: 0, borderWidth: 1.5, pointRadius: 2 },
    ]
    if (dueWeek && dates.length > 1) {
        datasets.push({ label: ctrans("Ideal"), data: dates.map((_date, index) => Math.round((index / (dates.length - 1)) * finalScope * 10) / 10), borderColor: "#9ca3af", backgroundColor: "#9ca3af", borderDash: [6, 4], tension: 0, borderWidth: 1.5, pointRadius: 0 })
    }
    return { labels: dates.map(shortDate), datasets }
})
const burnUpOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: { legend: { position: "bottom", labels: { boxWidth: 12 } } },
    scales: {
        x: { grid: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 12, maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { precision: 0 } },
    },
}

const isEditing = ref(false)
const editForm = useForm({ name: "", description: "", start_date: null as string | null, due_date: null as string | null, done: false })
const openEditor = () => {
    editForm.defaults({
        name: props.milestone.name,
        description: props.milestone.description ?? "",
        start_date: props.milestone.start_date,
        due_date: props.milestone.due_date,
        done: !!props.milestone.done_at,
    })
    editForm.reset()
    editForm.clearErrors()
    isEditing.value = true
}
const saveMilestone = () =>
    editForm
        .transform((data) => ({ milestone: { id: props.milestone.id, ...data, name: data.name.trim(), description: data.description.trim() } }))
        .patch(route(props.routes.update.name, props.routes.update.parameters), { preserveScroll: true, onSuccess: () => (isEditing.value = false) })
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #otherBefore>
            <div class="flex gap-2">
                <Link v-if="previous" v-tooltip="previous.name" :href="route('grp.projects.milestones.show', [project.slug, previous.id])">
                    <Button icon="fal fa-chevron-left" :label="ctrans('Previous')" type="tertiary" />
                </Link>
                <Link v-if="next" v-tooltip="next.name" :href="route('grp.projects.milestones.show', [project.slug, next.id])">
                    <Button icon="fal fa-chevron-right" :label="ctrans('Next')" type="tertiary" />
                </Link>
                <Button v-if="can_edit" icon="fal fa-pencil" :label="ctrans('Edit')" type="tertiary" @click="openEditor" />
            </div>
        </template>
    </PageHeading>

    <div class="grid gap-x-8 gap-y-4 border-b border-gray-200 px-4 py-4 lg:grid-cols-[minmax(0,1fr)_minmax(20rem,28rem)]">
        <div class="min-w-0 space-y-3">
            <div>
                <p class="mb-1 text-xs uppercase tracking-wide text-gray-400">{{ ctrans("Summary") }}</p>
                <p v-if="milestone.description" class="whitespace-pre-line text-base leading-relaxed text-gray-800">{{ milestone.description }}</p>
                <p v-else class="text-sm text-gray-400">
                    {{ ctrans("No summary yet") }}
                    <button v-if="can_edit" class="ml-1 text-gray-600 underline hover:text-gray-900" @click="openEditor">{{ ctrans("Write one") }}</button>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-gray-600">
                <span class="rounded-full px-2 py-0.5 text-xs" :class="stateBadge.class">{{ stateBadge.label }}</span>
                <span class="tabular-nums">{{ shortDate(stats.start_date) }} → <span :class="isLate && 'font-semibold text-red-600'">{{ milestone.due_date ? shortDate(milestone.due_date) : ctrans("no due date") }}</span></span>
                <Link :href="route('grp.projects.show', project.slug)" class="flex items-center gap-1 hover:underline">
                    <FontAwesomeIcon icon="fal fa-project-diagram" class="text-gray-400" fixed-width aria-hidden="true" />{{ project.name }}
                </Link>
            </div>
        </div>
        <div class="space-y-3">
            <dl class="grid grid-cols-4 divide-x divide-gray-200 rounded-md border border-gray-200 tabular-nums">
                <div class="px-3 py-2">
                    <dt class="whitespace-nowrap text-xs text-gray-500">{{ stats.took_days !== null ? ctrans("Took") : ctrans("Days left") }}</dt>
                    <dd v-if="stats.took_days !== null" class="text-xl font-semibold text-gray-800">{{ stats.took_days }}<span class="text-sm font-normal text-gray-400"> {{ ctrans("days") }}</span></dd>
                    <dd v-else class="text-xl font-semibold" :class="stats.days_left !== null && stats.days_left < 0 ? 'text-red-600' : 'text-gray-800'">{{ stats.days_left ?? "-" }}</dd>
                </div>
                <div class="px-3 py-2">
                    <dt class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Open") }}</dt>
                    <dd class="text-xl font-semibold text-gray-800">{{ stats.todo + stats.in_progress }}</dd>
                </div>
                <div class="px-3 py-2">
                    <dt class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Done") }}</dt>
                    <dd class="text-xl font-semibold text-green-700">{{ stats.done }}</dd>
                </div>
                <div class="px-3 py-2">
                    <dt class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("People") }}</dt>
                    <dd class="text-xl font-semibold text-gray-800">{{ stats.people }}</dd>
                </div>
            </dl>
            <div class="space-y-2 text-xs text-gray-500">
                <div>
                    <div class="mb-0.5 flex justify-between">
                        <span>{{ ctrans("Work done") }}</span>
                        <span class="tabular-nums" :class="isBehind && 'font-semibold text-red-600'">{{ stats.done }} / {{ stats.total }}<template v-if="stats.percent !== null"> · {{ stats.percent }}%</template></span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full" :class="isBehind ? 'bg-red-400' : 'bg-green-500'" :style="{ width: (stats.percent ?? 0) + '%' }" />
                    </div>
                </div>
                <div v-for="row in workRows" :key="row.label">
                    <div class="mb-0.5 flex justify-between">
                        <span>{{ row.label }}</span>
                        <span class="tabular-nums">{{ row.done }} / {{ row.total }} · {{ percentOf(row.done, row.total) }}%</span>
                    </div>
                    <div class="h-1.5 overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-green-400" :style="{ width: percentOf(row.done, row.total) + '%' }" />
                    </div>
                </div>
                <div v-if="stats.time_percent !== null">
                    <div class="mb-0.5 flex justify-between">
                        <span>{{ ctrans("Time used") }}</span>
                        <span class="tabular-nums">{{ stats.time_percent }}%</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-gray-100">
                        <div class="h-full rounded-full bg-gray-400" :style="{ width: stats.time_percent + '%' }" />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid gap-6 p-4 lg:grid-cols-[minmax(0,1fr)_24rem]">
        <div class="min-w-0 space-y-6">
            <section>
                <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Work") }}</h2>
                <p v-if="!work.length" class="text-sm text-gray-500">{{ ctrans("No tickets or tasks in this milestone yet") }}</p>
                <div v-for="group in groups" :key="group.state" class="mb-4">
                    <button
                        v-if="group.state === 'cancelled'"
                        class="mb-1 flex items-center gap-1 text-xs font-medium text-gray-500 hover:text-gray-800"
                        @click="showCancelled = !showCancelled">
                        <FontAwesomeIcon :icon="showCancelled ? 'fal fa-chevron-down' : 'fal fa-chevron-right'" fixed-width />{{ group.label }} · {{ group.items.length }}
                    </button>
                    <h3 v-else class="mb-1 text-xs font-medium text-gray-500">{{ group.label }} · {{ group.items.length }}</h3>
                    <ul v-if="group.state !== 'cancelled' || showCancelled" class="divide-y divide-gray-100 rounded-md border border-gray-200">
                        <li v-for="item in group.items" :key="item.key">
                            <a :href="item.url" class="flex items-center gap-3 px-3 py-2 text-sm hover:bg-gray-50" @click="openQuickLook(item, $event)">
                                <FontAwesomeIcon v-tooltip="item.status_label" :icon="item.status_icon.icon" :class="item.status_icon.class" fixed-width />
                                <span class="w-24 shrink-0 whitespace-nowrap font-mono text-xs text-gray-500">{{ item.reference }}</span>
                                <span class="min-w-0 flex-1 truncate" :class="[priorityClasses[item.priority], (item.state === 'done' || item.state === 'cancelled') && 'text-gray-500']">{{ item.subject }}</span>
                                <TicketUserAvatar v-if="item.assignee" v-tooltip="item.assignee.name" :name="item.assignee.name" :avatar="item.assignee.avatar" size="xs" />
                                <span class="w-16 shrink-0 whitespace-nowrap text-right text-xs tabular-nums text-gray-400">{{ shortDate(item.done_at ?? item.updated_at) }}</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </section>

            <section>
                <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Burn-up") }}</h2>
                <p v-if="!burn_up.length" class="text-sm text-gray-500">{{ ctrans("Not enough data yet") }}</p>
                <div v-else class="h-56 rounded-md border border-gray-200 p-3">
                    <Chart type="line" :data="burnUpChart" :options="burnUpOptions" class="h-full" />
                </div>
            </section>

            <section>
                <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Activity") }}</h2>
                <p v-if="!activity.length" class="text-sm text-gray-500">{{ ctrans("No activity yet") }}</p>
                <ol class="ml-3 border-l border-gray-200">
                    <li v-for="(event, index) in activity" :key="index" class="relative pb-4 pl-6">
                        <span class="absolute -left-3 top-0 flex size-6 items-center justify-center rounded-full bg-white text-gray-500">
                            <FontAwesomeIcon :icon="event.icon" fixed-width />
                        </span>
                        <p class="text-xs text-gray-400">{{ useFormatTime(event.at, { formatTime: "hm" }) }}<template v-if="event.by"> · {{ event.by }}</template></p>
                        <Link v-if="event.url" :href="event.url" class="text-sm hover:underline">{{ event.text }}</Link>
                        <p v-else class="text-sm">{{ event.text }}</p>
                    </li>
                </ol>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="rounded-lg border border-gray-200 p-4">
                <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Workload") }}</h2>
                <p v-if="!workload.length" class="text-sm text-gray-500">{{ ctrans("No work yet") }}</p>
                <ul class="space-y-2 text-sm">
                    <li v-for="(row, index) in workload" :key="row.person?.id ?? 'none-' + index">
                        <div class="mb-0.5 flex items-center gap-2">
                            <TicketUserAvatar v-if="row.person" :name="row.person.name" :avatar="row.person.avatar" size="xs" />
                            <span class="min-w-0 flex-1 truncate">{{ row.person?.name ?? ctrans("Unassigned") }}</span>
                            <span class="text-xs tabular-nums text-gray-500">{{ row.todo }} / {{ row.in_progress }} / {{ row.done }}</span>
                        </div>
                        <div class="flex h-1.5 overflow-hidden rounded-full bg-gray-100" :style="{ width: ((row.todo + row.in_progress + row.done) / maxWorkload) * 100 + '%' }">
                            <div class="bg-gray-400" :style="{ flexGrow: row.todo }" />
                            <div class="bg-[var(--app-accent)]" :style="{ flexGrow: row.in_progress }" />
                            <div class="bg-green-500" :style="{ flexGrow: row.done }" />
                        </div>
                    </li>
                </ul>
                <p v-if="workload.length" class="mt-2 text-xs text-gray-400">{{ ctrans("Todo / in progress / done") }}</p>
            </section>

            <section class="rounded-lg border border-gray-200 p-4">
                <h2 class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-400">{{ ctrans("Deployments") }}</h2>
                <p v-if="!commits.length" class="text-sm text-gray-500">{{ ctrans("No commits recorded yet") }}</p>
                <ul class="space-y-2 text-sm">
                    <li v-for="commit in commits.slice(0, 15)" :key="commit.hash + commit.reference">
                        <p class="flex items-center gap-2 text-xs text-gray-500">
                            <span class="font-mono">{{ commit.hash.slice(0, 7) }}</span>
                            <span v-if="commit.version">{{ commit.version }}</span>
                            <span v-if="commit.deployed_at" class="tabular-nums">{{ shortDate(commit.deployed_at) }}</span>
                            <Link :href="commit.url" class="ml-auto font-mono hover:underline">{{ commit.reference }}</Link>
                        </p>
                        <p class="line-clamp-2 text-gray-700">{{ commit.subject ?? "-" }}</p>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <Dialog v-model:visible="isEditing" modal :header="ctrans('Edit milestone')" class="w-full max-w-lg">
        <form class="space-y-3" @submit.prevent="saveMilestone">
            <div>
                <label class="mb-1 block text-xs text-gray-500">{{ ctrans("Name") }} <span class="text-red-500">*</span></label>
                <InputText v-model="editForm.name" maxlength="255" required class="w-full" />
            </div>
            <div>
                <label class="mb-1 block text-xs text-gray-500">{{ ctrans("Summary") }}</label>
                <Textarea v-model="editForm.description" rows="5" maxlength="5000" auto-resize class="w-full text-sm" :placeholder="ctrans('What this milestone delivers and how we know it is done')" />
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="mb-1 block text-xs text-gray-500">{{ ctrans("Start") }}</label>
                    <DatePicker :model-value="asDate(editForm.start_date)" date-format="d M yy" show-button-bar :class="fieldFocusClass" class="w-full" @update:model-value="editForm.start_date = fromDate($event)" />
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">{{ ctrans("Due") }}</label>
                    <DatePicker :model-value="asDate(editForm.due_date)" date-format="d M yy" show-button-bar :class="fieldFocusClass" class="w-full" @update:model-value="editForm.due_date = fromDate($event)" />
                </div>
            </div>
            <label class="flex items-center gap-2 text-sm text-gray-700">
                <Checkbox v-model="editForm.done" binary input-id="milestone-done" />
                {{ ctrans("Done") }}
            </label>
            <p v-for="(error, key) in editForm.errors" :key="key" class="text-xs text-red-600">{{ error }}</p>
            <div class="flex w-full gap-2 pt-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isEditing = false">
                    <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width /></template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="editForm.processing" @click="saveMilestone">
                    <template #icon><FontAwesomeIcon icon="fal fa-check" fixed-width /></template>
                </Button>
            </div>
        </form>
    </Dialog>

    <TicketQuickLook v-model:ticket="quickLookTicket" @closed="reload" />
    <StaffTaskQuickLook v-model:task="quickLookTask" @closed="reload" />
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import { computed } from "vue"
import Chart from "@/Components/Utils/Chart.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faEnvelopeOpenText } from "@fal"

library.add(faEnvelopeOpenText)

type Step = "sent" | "delivered" | "opened" | "visited" | "saved" | "updated" | "sent_for_check" | "confirmed"
type Totals = Record<Step | "bounced" | "stuck", number>

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    data: object
    onlyProblems: boolean
    toCheck: {
        id: number
        created_at: string
        reference: string
        name: string
        typed: Record<string, string>
        held: Record<string, string>
        reason_label: string | null
        registered: { name: string; dic: string } | null
        customer_route: { name: string; parameters: string[] }
    }[]
    summary: {
        totals: Totals
        waves: (Totals & { label: string })[]
        shops: (Totals & { label: string })[]
        problems: { event: string; label: string; reason: string | null; times: number; customers: number; last_at: string }[]
        daily: { day: string; visited: number; saved: number; problems: number }[]
    }
}>()

const locale = useLocaleStore()

const steps: { key: Step; label: string }[] = [
    { key: "sent", label: ctrans("Sent") },
    { key: "delivered", label: ctrans("Delivered") },
    { key: "opened", label: ctrans("Opened the email") },
    { key: "visited", label: ctrans("Opened the page") },
    { key: "saved", label: ctrans("Saved their details") },
    { key: "updated", label: ctrans("Updated in their account") },
    { key: "sent_for_check", label: ctrans("Sent for us to check") },
    { key: "confirmed", label: ctrans("Confirmed by the register") },
]
const columns = [...steps, { key: "bounced" as const, label: ctrans("Bounced") }, { key: "stuck" as const, label: ctrans("Had a problem, not saved") }]

const share = (amount: number, total: number) => (total ? Math.round((amount / total) * 1000) / 10 : 0)

const breakdowns = computed(() => [
    { key: "waves", title: ctrans("By send date"), heading: ctrans("Sent on"), rows: props.summary.waves.map((row) => ({ ...row, name: useFormatTime(row.label) })) },
    { key: "shops", title: ctrans("By shop"), heading: ctrans("Shop"), rows: props.summary.shops.map((row) => ({ ...row, name: row.label })) },
])

const lineChart = computed(() => ({
    labels: props.summary.daily.map((row) => useFormatTime(row.day)),
    datasets: [
        { key: "visited" as const, label: ctrans("Opened the page"), color: "#9333ea" },
        { key: "saved" as const, label: ctrans("Saved"), color: "#0d9488" },
        { key: "problems" as const, label: ctrans("Had a problem"), color: "#ea580c" },
    ].map((series) => ({
        label: series.label,
        data: props.summary.daily.map((row) => row[series.key]),
        borderColor: series.color,
        backgroundColor: series.color,
        borderWidth: 1.5,
        pointRadius: props.summary.daily.length > 40 ? 0 : 2.5,
        tension: 0,
        fill: false,
    })),
}))
const lineOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: { legend: { position: "bottom", labels: { boxWidth: 12 } } },
    scales: {
        x: { grid: { display: false }, ticks: { autoSkip: true, maxTicksLimit: 12, maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { precision: 0 } },
    },
}

const activityOptions = [
    { label: ctrans("Everything"), value: "all" },
    { label: ctrans("Only problems"), value: "problems" },
]
const activity = computed({
    get: () => (props.onlyProblems ? "problems" : "all"),
    set: (value: string) => {
        const { show, page, ...parameters } = route().params as Record<string, string>
        router.get(route(route().current() as string, { ...parameters, ...(value === "problems" ? { show: "problems" } : {}) }), {}, { preserveScroll: true, preserveState: true })
    },
})

const eventColor = (event: string) => {
    if (["email_failed", "error", "link_rejected"].includes(event)) return "text-red-600"
    if (["save_refused", "email_skipped"].includes(event)) return "text-amber-700"
    if (event === "sent_for_check") return "text-amber-700"
    return event === "saved" ? "text-green-700" : "text-gray-700"
}
const fieldLabels: Record<string, string> = { ico: "IČO", dic: "DIČ", vat_number: "IČ DPH", identity_document_number: "IČO", peppol_dic: "DIČ" }
const fields = (values: Record<string, string>) =>
    Object.entries(values)
        .map(([key, value]) => `${fieldLabels[key] ?? key} ${value}`)
        .join(", ")
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="space-y-6 px-4 py-4 text-sm">
        <div v-if="!summary.totals.sent" class="rounded-lg border border-gray-200 px-6 py-10 text-center text-gray-500">
            {{ ctrans("No customer has been emailed yet.") }}
        </div>

        <template v-else>
            <section>
                <ol class="grid grid-cols-2 gap-3 md:grid-cols-4 2xl:grid-cols-8">
                    <li v-for="step in steps" :key="step.key" class="rounded-lg border border-gray-200 px-4 py-3">
                        <div class="text-xs text-gray-500">{{ step.label }}</div>
                        <div class="mt-1 flex items-baseline justify-between gap-2 tabular-nums">
                            <span class="text-xl font-semibold text-gray-900">{{ locale.number(summary.totals[step.key]) }}</span>
                            <span class="text-xs text-gray-500">{{ share(summary.totals[step.key], summary.totals.sent) }}%</span>
                        </div>
                        <div class="mt-2 h-1.5 rounded-full bg-gray-100">
                            <div class="h-1.5 rounded-full bg-teal-600" :style="{ width: `${share(summary.totals[step.key], summary.totals.sent)}%` }" />
                        </div>
                    </li>
                </ol>
                <p class="mt-2 text-xs text-gray-500">
                    {{ ctrans("Percentages are of the customers emailed. Email programs and scanners can open emails and links by themselves, so both opens are only a guide. Confirmed also counts customers who changed their details in their account, or whom we changed.") }}
                </p>
            </section>

            <section v-if="toCheck.length">
                <h2 class="font-semibold text-gray-700">{{ ctrans("To check") }}</h2>
                <p class="mt-1 text-xs text-gray-500">
                    {{ ctrans("The register could not confirm these details, so nothing was changed. They came from the email link without logging in: confirm them with the customer, using the contact details we already have, before you enter them. A customer leaves this list when their account has these details or the register confirms them.") }}
                </p>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full">
                        <thead class="whitespace-nowrap border-b border-gray-200 text-left text-xs text-gray-600">
                            <tr>
                                <th class="py-1.5 pr-3 font-medium">{{ ctrans("Customer") }}</th>
                                <th class="px-3 py-1.5 font-medium">{{ ctrans("They sent") }}</th>
                                <th class="px-3 py-1.5 font-medium">{{ ctrans("We have") }}</th>
                                <th class="px-3 py-1.5 font-medium">{{ ctrans("Why") }}</th>
                                <th class="py-1.5 pl-3 text-right font-medium">{{ ctrans("When") }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700">
                            <tr v-for="request in toCheck" :key="request.id">
                                <td class="py-1.5 pr-3">
                                    <Link :href="route(request.customer_route.name, request.customer_route.parameters)" class="whitespace-nowrap font-medium hover:underline">{{ request.reference }}</Link>
                                    <div class="text-xs text-gray-500">{{ request.name }}</div>
                                </td>
                                <td class="px-3 py-1.5 tabular-nums">{{ fields(request.typed) }}</td>
                                <td class="px-3 py-1.5 tabular-nums">{{ fields(request.held) }}</td>
                                <td class="px-3 py-1.5">
                                    <span class="text-amber-700">{{ request.reason_label }}</span>
                                    <div v-if="request.registered" class="text-xs text-gray-500">{{ request.registered.name }}, DIČ {{ request.registered.dic }}</div>
                                </td>
                                <td class="whitespace-nowrap py-1.5 pl-3 text-right text-gray-500">{{ useFormatTime(request.created_at, { formatTime: "hm" }) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="min-w-0">
                    <h2 class="font-semibold text-gray-700">{{ ctrans("Customers per day") }}</h2>
                    <div v-if="summary.daily.length" class="mt-2 h-64">
                        <Chart type="line" :data="lineChart" :options="lineOptions" class="h-full" />
                    </div>
                    <p v-else class="mt-2 text-gray-500">{{ ctrans("Nobody has opened the page yet.") }}</p>
                </section>

                <section class="min-w-0">
                    <h2 class="font-semibold text-gray-700">{{ ctrans("What went wrong") }}</h2>
                    <div v-if="summary.problems.length" class="mt-2 overflow-x-auto">
                        <table class="w-full">
                            <thead class="whitespace-nowrap border-b border-gray-200 text-left text-xs text-gray-600">
                                <tr>
                                    <th class="py-1.5 pr-3 font-medium">{{ ctrans("Problem") }}</th>
                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Customers") }}</th>
                                    <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Times") }}</th>
                                    <th class="py-1.5 pl-3 text-right font-medium">{{ ctrans("Last time") }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-gray-700">
                                <tr v-for="problem in summary.problems" :key="`${problem.event}-${problem.reason}`">
                                    <td class="py-1.5 pr-3">
                                        <span :class="eventColor(problem.event)">{{ problem.label }}</span>
                                        <span v-if="problem.reason" class="text-gray-500"> · {{ problem.reason }}</span>
                                    </td>
                                    <td class="px-3 py-1.5 text-right font-medium tabular-nums">{{ locale.number(problem.customers) }}</td>
                                    <td class="px-3 py-1.5 text-right tabular-nums">{{ locale.number(problem.times) }}</td>
                                    <td class="whitespace-nowrap py-1.5 pl-3 text-right text-gray-500">{{ useFormatTime(problem.last_at, { formatTime: "hm" }) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p v-else class="mt-2 text-gray-500">{{ ctrans("No problems so far.") }}</p>
                </section>
            </div>

            <section v-for="breakdown in breakdowns" :key="breakdown.key">
                <h2 class="font-semibold text-gray-700">{{ breakdown.title }}</h2>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full">
                        <thead class="whitespace-nowrap border-b border-gray-200 text-xs text-gray-600">
                            <tr>
                                <th class="py-1.5 pr-3 text-left font-medium">{{ breakdown.heading }}</th>
                                <th v-for="column in columns" :key="column.key" class="px-3 py-1.5 text-right font-medium">{{ column.label }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-700">
                            <tr v-for="row in breakdown.rows" :key="row.label">
                                <td class="whitespace-nowrap py-1.5 pr-3 font-medium">{{ row.name }}</td>
                                <td v-for="column in columns" :key="column.key" class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums">
                                    {{ locale.number(row[column.key]) }}
                                    <span v-if="column.key !== 'sent'" class="text-xs text-gray-500">{{ share(row[column.key], row.sent) }}%</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-2">
        <h2 class="text-sm font-semibold text-gray-700">{{ ctrans("Everything that happened") }}</h2>
        <SegmentedToggle v-model="activity" :options="activityOptions" :aria-label="ctrans('Records shown')" />
    </div>
    <Table :resource="data">
        <template #cell(id)="{ item }">
            <span class="whitespace-nowrap">{{ useFormatTime(item.created_at, { formatTime: "hms" }) }}</span>
        </template>
        <template #cell(reference)="{ item }">
            <Link :href="route(item.customer_route.name, item.customer_route.parameters)" class="whitespace-nowrap font-medium hover:underline">{{ item.reference }}</Link>
            <div class="text-xs text-gray-500">{{ item.name }}</div>
        </template>
        <template #cell(event)="{ item }">
            <span v-tooltip="item.user_agent" :class="eventColor(item.event)">{{ item.event_label }}</span>
            <div v-if="item.reason_label" class="text-xs text-gray-500">{{ item.reason_label }}</div>
        </template>
        <template #cell(details)="{ item }">
            <div class="space-y-0.5 text-xs text-gray-600">
                <div v-if="item.email_state">{{ ctrans("Email: :state", { state: item.email_state }) }}</div>
                <div v-if="Object.keys(item.input).length">{{ ctrans("Typed: :values", { values: fields(item.input) }) }}</div>
                <div v-if="Object.keys(item.changes).length" class="text-green-700">{{ ctrans("Saved: :values", { values: fields(item.changes) }) }}</div>
                <div v-for="message in item.messages" :key="message" class="text-gray-500">{{ ctrans("They saw: :message", { message }) }}</div>
                <div v-if="item.exception" class="font-mono text-red-600">{{ item.exception }}</div>
            </div>
        </template>
    </Table>
</template>

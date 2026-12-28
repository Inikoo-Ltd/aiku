<script setup lang="ts">
import { computed, ref } from "vue"
import { Link, router } from "@inertiajs/vue3"
import Chart from "@/Components/Utils/Chart.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChartLine, faExclamationTriangle, faUsers, faCalendarAlt } from "@fal"
import DashboardWidgetBox from "@/Components/DataDisplay/Dashboard/Widget/DashboardWidgetBox.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faChartLine, faExclamationTriangle, faUsers, faCalendarAlt)

type Amounts = Record<string, number>
type RouteTarget = { name: string; parameters: Record<string, string> | string[] }

const props = defineProps<{
    data?: {
        currency_code: string
        groups: { key: string; label: string }[]
        month: string | null
        months: { month: string; amounts: Amounts; last_year: Amounts }[]
        customers: { id: number; name: string | null; reference: string | null; route: RouteTarget | null; amounts: Amounts; last_year: Amounts }[]
        ungrouped_services: { code: string; name: string; amount: number; route: RouteTarget }[]
    }
}>()

const locale = useLocaleStore()
const loading = ref(false)

const GROUP_COLOURS: Record<string, string> = {
    fulfilment: "#2563eb",
    one_off_job: "#c0399f",
    materials: "#d97706",
    recharge: "#7c3aed",
    not_fulfilment: "#64748b",
    not_set: "#dc2626",
}

const money = (amount: number) => locale.currencyFormat(props.data?.currency_code ?? "GBP", amount)

const monthLabel = (month: string, withYear = true) =>
    new Date(`${month}-01T00:00:00`).toLocaleDateString(dateLocale(), withYear ? { month: "short", year: "numeric" } : { month: "short" })

const visibleGroups = computed(() => {
    const groups = props.data?.groups ?? []
    return groups.filter((group) => !["not_set", "not_fulfilment"].includes(group.key) || (props.data?.months ?? []).some((month) => month.amounts[group.key] || month.last_year[group.key]))
})

const periodTotals = computed(() => {
    const totals: Amounts = {}
    const lastYear: Amounts = {}
    for (const month of props.data?.months ?? []) {
        for (const key of Object.keys(month.amounts)) {
            totals[key] = (totals[key] ?? 0) + month.amounts[key]
            lastYear[key] = (lastYear[key] ?? 0) + month.last_year[key]
        }
    }
    return { amounts: totals, last_year: lastYear }
})

const lastCompleteMonth = computed(() => props.data?.months?.[0] ?? null)

const change = (current: number, previous: number): number | null => (previous ? Math.round(((current - previous) / Math.abs(previous)) * 100) : null)

const changeClass = (value: number | null) => (value === null ? "text-gray-400" : value >= 0 ? "text-green-600" : "text-red-600")

const chartData = computed(() => {
    const months = [...(props.data?.months ?? [])].reverse()
    return {
        labels: months.map((month) => monthLabel(month.month)),
        datasets: visibleGroups.value.map((group) => ({
            label: group.label,
            data: months.map((month) => month.amounts[group.key] ?? 0),
            borderColor: GROUP_COLOURS[group.key],
            backgroundColor: GROUP_COLOURS[group.key],
            tension: 0,
            borderWidth: 1.5,
            pointRadius: 2.5,
            fill: false,
        })),
    }
})

const chartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
        legend: { position: "bottom", labels: { boxWidth: 12 } },
        tooltip: { callbacks: { label: (item: { dataset: { label: string }; raw: number }) => `${item.dataset.label}: ${money(item.raw)}` } },
    },
    scales: {
        x: { grid: { display: false }, ticks: { maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { callback: (value: number) => money(value) } },
    },
}))

const selectMonth = (month: string | null) => {
    if (month === (props.data?.month ?? null)) {
        return
    }
    router.reload({
        only: ["charges"],
        data: { charges_month: month ?? undefined },
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    })
}

const periodLabel = computed(() => (props.data?.month ? monthLabel(props.data.month) : ctrans("Last 12 months")))

</script>

<template>
    <div v-if="!data" class="space-y-4 p-4">
        <div class="skeleton h-24 rounded" />
        <div class="skeleton h-72 rounded" />
    </div>

    <div v-else class="space-y-4 p-4">
        <div v-if="data.ungrouped_services.length" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm">
            <p class="flex items-center gap-2 font-semibold text-amber-800">
                <FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
                {{ ctrans(":count services have no charge group. Their sales show under Not set until you set one.", { count: data.ungrouped_services.length }) }}
            </p>
            <div class="mt-2 flex flex-wrap gap-1.5">
                <Link
                    v-for="service in data.ungrouped_services"
                    :key="service.code"
                    :href="route(service.route.name, service.route.parameters)"
                    class="inline-flex items-center gap-1.5 rounded border border-amber-200 bg-white px-2 py-0.5 text-xs text-gray-700 hover:border-amber-400"
                >
                    <span class="whitespace-nowrap font-mono">{{ service.code }}</span>
                    <span v-if="service.amount" class="tabular-nums text-gray-400">{{ money(service.amount) }}</span>
                </Link>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
            <div v-for="group in visibleGroups" :key="group.key" class="rounded-lg border border-gray-200 bg-white px-3 py-2.5 shadow-sm">
                <p class="flex items-center gap-1.5 text-xs text-gray-500">
                    <span class="inline-block h-2 w-2 rounded-full" :style="{ backgroundColor: GROUP_COLOURS[group.key] }" />
                    {{ group.label }}
                </p>
                <p class="mt-1 text-lg font-semibold tabular-nums text-gray-800">{{ money(periodTotals.amounts[group.key] ?? 0) }}</p>
                <p class="text-xs tabular-nums">
                    <span :class="changeClass(change(periodTotals.amounts[group.key] ?? 0, periodTotals.last_year[group.key] ?? 0))">
                        <template v-if="change(periodTotals.amounts[group.key] ?? 0, periodTotals.last_year[group.key] ?? 0) !== null">
                            {{ change(periodTotals.amounts[group.key] ?? 0, periodTotals.last_year[group.key] ?? 0)! >= 0 ? "+" : "" }}{{ change(periodTotals.amounts[group.key] ?? 0, periodTotals.last_year[group.key] ?? 0) }}%
                        </template>
                        <template v-else>–</template>
                    </span>
                    <span class="text-gray-400"> {{ ctrans("vs year before") }}</span>
                </p>
                <p v-if="lastCompleteMonth" class="mt-1 text-xs tabular-nums text-gray-400">
                    {{ monthLabel(lastCompleteMonth.month, false) }}: {{ money(lastCompleteMonth.amounts[group.key] ?? 0) }}
                </p>
            </div>
        </div>

        <DashboardWidgetBox storageKey="fulfilment_charges_chart_collapsed">
            <template #header>
                <span class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon icon="fal fa-chart-line" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                    {{ ctrans("Charges by month") }}
                </span>
                <span class="text-xs text-gray-400">{{ ctrans("From invoices, by invoice month") }}</span>
            </template>
            <div class="h-72">
                <Chart type="line" :data="chartData" :options="chartOptions" class="h-full" />
            </div>
        </DashboardWidgetBox>

        <DashboardWidgetBox storageKey="fulfilment_charges_months_collapsed">
            <template #header>
                <span class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon icon="fal fa-calendar-alt" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                    {{ ctrans("Months") }}
                </span>
                <span class="text-xs text-gray-400">{{ ctrans("Same month last year below each amount. Click a month to see its customers.") }}</span>
            </template>
            <div class="-mx-1 overflow-x-auto px-1">
            <table class="w-full text-xs">
                <thead class="whitespace-nowrap text-gray-500">
                    <tr class="border-b border-gray-100">
                        <th class="py-1.5 pr-2 text-left font-medium">{{ ctrans("Month") }}</th>
                        <th v-for="group in visibleGroups" :key="group.key" class="px-2 py-1.5 text-right font-medium">{{ group.label }}</th>
                        <th class="px-2 py-1.5 text-right font-medium">{{ ctrans("Total") }}</th>
                        <th class="py-1.5 pl-2 text-right font-medium">{{ ctrans("Change") }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="month in [{ month: null, amounts: periodTotals.amounts, last_year: periodTotals.last_year }, ...data.months]"
                        :key="month.month ?? 'all'"
                        class="cursor-pointer border-b border-gray-50 hover:bg-gray-50"
                        :class="[(data.month ?? null) === month.month ? 'bg-[var(--app-accent-soft)] hover:bg-[var(--app-accent-soft)]' : '', month.month === null ? 'font-semibold' : '']"
                        @click="selectMonth(month.month)"
                    >
                        <td class="whitespace-nowrap py-1.5 pr-2 text-gray-700">
                            {{ month.month ? monthLabel(month.month) : ctrans("Last 12 months") }}
                        </td>
                        <td v-for="group in visibleGroups" :key="group.key" class="px-2 py-1.5 text-right tabular-nums">
                            <div class="text-sm text-gray-800">{{ month.amounts[group.key] ? money(month.amounts[group.key]) : "–" }}</div>
                            <div class="text-gray-400">{{ month.last_year[group.key] ? money(month.last_year[group.key]) : "–" }}</div>
                        </td>
                        <td class="px-2 py-1.5 text-right tabular-nums">
                            <div class="text-sm font-semibold text-gray-800">{{ money(month.amounts.total ?? 0) }}</div>
                            <div class="text-gray-400">{{ money(month.last_year.total ?? 0) }}</div>
                        </td>
                        <td class="py-1.5 pl-2 text-right tabular-nums" :class="changeClass(change(month.amounts.total ?? 0, month.last_year.total ?? 0))">
                            <template v-if="change(month.amounts.total ?? 0, month.last_year.total ?? 0) !== null">
                                {{ change(month.amounts.total ?? 0, month.last_year.total ?? 0)! >= 0 ? "+" : "" }}{{ change(month.amounts.total ?? 0, month.last_year.total ?? 0) }}%
                            </template>
                            <template v-else>–</template>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>
        </DashboardWidgetBox>

        <DashboardWidgetBox storageKey="fulfilment_charges_customers_collapsed">
                <template #header>
                    <span class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                        <FontAwesomeIcon icon="fal fa-users" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                        {{ ctrans("Customers") }} · {{ periodLabel }}
                    </span>
                    <span class="flex items-center gap-2 text-xs text-gray-400">
                        {{ ctrans("Same period last year below each amount") }}
                        <LoadingIcon v-if="loading" />
                    </span>
                </template>
                <p v-if="!data.customers.length" class="py-6 text-center text-sm text-gray-400">{{ ctrans("Nothing invoiced in this period yet") }}</p>
                <div v-else class="-mx-1 overflow-x-auto px-1">
                <table class="w-full text-xs">
                    <thead class="whitespace-nowrap text-gray-500">
                        <tr class="border-b border-gray-100">
                            <th class="py-1.5 pr-2 text-left font-medium">{{ ctrans("Customer") }}</th>
                            <th v-for="group in visibleGroups" :key="group.key" class="px-2 py-1.5 text-right font-medium">{{ group.label }}</th>
                            <th class="px-2 py-1.5 text-right font-medium">{{ ctrans("Total") }}</th>
                            <th class="py-1.5 pl-2 text-right font-medium">{{ ctrans("Change") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="customer in data.customers" :key="customer.id" class="border-b border-gray-50">
                            <td class="py-1.5 pr-2">
                                <Link v-if="customer.route" :href="route(customer.route.name, customer.route.parameters)" class="text-gray-700 hover:underline">{{ customer.name }}</Link>
                                <span v-else class="text-gray-700">{{ customer.name }}</span>
                            </td>
                            <td v-for="group in visibleGroups" :key="group.key" class="whitespace-nowrap px-2 py-1.5 text-right tabular-nums">
                                <div class="text-sm text-gray-800">{{ customer.amounts[group.key] ? money(customer.amounts[group.key]) : "–" }}</div>
                                <div class="text-gray-400">{{ customer.last_year[group.key] ? money(customer.last_year[group.key]) : "–" }}</div>
                            </td>
                            <td class="whitespace-nowrap px-2 py-1.5 text-right tabular-nums">
                                <div class="text-sm font-semibold text-gray-800">{{ money(customer.amounts.total ?? 0) }}</div>
                                <div class="text-gray-400">{{ money(customer.last_year.total ?? 0) }}</div>
                            </td>
                            <td class="whitespace-nowrap py-1.5 pl-2 text-right tabular-nums" :class="changeClass(change(customer.amounts.total ?? 0, customer.last_year.total ?? 0))">
                                <template v-if="change(customer.amounts.total ?? 0, customer.last_year.total ?? 0) !== null">
                                    {{ change(customer.amounts.total ?? 0, customer.last_year.total ?? 0)! >= 0 ? "+" : "" }}{{ change(customer.amounts.total ?? 0, customer.last_year.total ?? 0) }}%
                                </template>
                                <template v-else>–</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
                </div>
        </DashboardWidgetBox>
    </div>
</template>

<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Wed, 02 Dec 2026, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import Chart from "@/Components/Utils/Chart.vue"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import MultiSelect from "@/Components/Pure/MultiSelect.vue"
import Select from "@/Components/Pure/Select.vue"
import Textarea from "primevue/textarea"
import ToggleSwitch from "primevue/toggleswitch"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPallet, faClipboardCheck, faRecycle, faFragile, faTruckPickup, faCog, faTimes, faCheck, faExclamationTriangle, faChartLine, faFileInvoiceDollar, faHistory } from "@fal"
import { dateLocale } from "@/Composables/dateLocale"

library.add(faPallet)

type RouteTarget = { name: string; parameters: (string | number)[] }
type Bucket = "floating" | "in_use" | "broken"
type PalletType = { id: number; code: string; name: string; floating: number; in_use: number; broken: number; total: number; last_counted_at: string | null }
type MonthRow = { month: string; org_stock_id: number; bought: number; used: number; freed: number; dispatched: number; returned: number; broken: number; collected: number; count: number; collected_amount: number }
type Recharge = { asset_id: number; code: string; name: string; month: string; quantity: number; amount: number }
type Movement = {
    id: number
    org_stock_id: number
    date: string
    type: string
    type_label: string
    quantity: number
    code: string | null
    floating: number
    in_use: number
    broken: number
    left: number
    amount: number | string | null
    parent: string | null
    note: string | null
    user: string | null
    is_reversed: boolean
}
type Action = "count" | "freed" | "broken" | "collected"
type Settings = { org_stock_ids: number[]; recharge_asset_ids: number[]; goods_in_required_stock_deliveries: boolean; goods_in_required_fulfilment_deliveries: boolean }
type Option = { id: number; name: string }

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    currency: string
    canEdit: boolean
    configured: boolean
    settings: Settings
    options: { pallets: Option[]; recharges: Option[] }
    routes: { movement: RouteTarget; count: RouteTarget; settings: RouteTarget }
    ledger: {
        types: PalletType[]
        months: MonthRow[]
        recharges: Recharge[]
        movements: Movement[]
    }
}>()

const locale = useLocaleStore()

const BUCKETS: { key: Bucket; label: string; countLabel: string; color: string }[] = [
    { key: "floating", label: ctrans("Empty"), countLabel: ctrans("Empty"), color: "bg-emerald-500" },
    { key: "in_use", label: ctrans("In use"), countLabel: ctrans("Holding goods"), color: "bg-slate-600" },
    { key: "broken", label: ctrans("Broken"), countLabel: ctrans("Broken"), color: "bg-red-500" },
]

const FLOWS = ["bought", "used", "freed", "dispatched", "returned", "broken", "collected", "count", "collected_amount"] as const
type MonthSums = Record<(typeof FLOWS)[number], number>
type MonthSummary = MonthSums & { month: string; left: number }
type SeriesKey = "bought" | "used" | "freed" | "left" | "broken" | "collected" | "count"

const SERIES: Record<SeriesKey, { label: string; short: string; color: string }> = {
    bought: { label: ctrans("Bought"), short: ctrans("Bought"), color: "#008a17" },
    used: { label: ctrans("Used at goods in"), short: ctrans("Used"), color: "#c0399f" },
    freed: { label: ctrans("Freed"), short: ctrans("Freed"), color: "#00b894" },
    left: { label: ctrans("Left with goods"), short: ctrans("Left"), color: "#d28e05" },
    collected: { label: ctrans("Collected for repair"), short: ctrans("Collected"), color: "#7a35d6" },
    broken: { label: ctrans("Broken"), short: ctrans("Broken"), color: "#ec4647" },
    count: { label: ctrans("Unaccounted"), short: ctrans("Unaccounted"), color: "#1f2937" },
}
const CHART_SERIES = Object.keys(SERIES) as SeriesKey[]
const TABLE_SERIES: SeriesKey[] = ["bought", "used", "freed", "left", "broken", "collected", "count"]

const selectedType = ref("all")
const typeOptions = computed(() => [{ label: ctrans("All types"), value: "all" }, ...props.ledger.types.map((type) => ({ label: type.code, value: String(type.id) }))])
const activeType = computed(() => props.ledger.types.find((type) => String(type.id) === selectedType.value) ?? null)
const uncountedTypes = computed(() => props.ledger.types.filter((type) => !type.last_counted_at))

const bucketShare = (type: PalletType, bucket: Bucket) => {
    const positiveTotal = BUCKETS.reduce((sum, { key }) => sum + Math.max(0, type[key]), 0)
    return positiveTotal ? (Math.max(0, type[bucket]) / positiveTotal) * 100 : 0
}

const monthLabel = (month: string) => new Date(`${month}-01T00:00:00`).toLocaleDateString(dateLocale(), { month: "short", year: "2-digit" })
const signed = (value: number) => (value > 0 ? `+${locale.number(value)}` : value < 0 ? `−${locale.number(Math.abs(value))}` : "")
const signClass = (value: number) => (value > 0 ? "text-emerald-600" : value < 0 ? "text-red-600" : "text-gray-300")
const money = (amount: number | string | null) => locale.currencyFormat(props.currency, Number(amount) || 0)

const monthly = computed<MonthSummary[]>(() => {
    const byMonth = new Map<string, MonthSums>()
    for (const row of props.ledger.months) {
        if (activeType.value && row.org_stock_id !== activeType.value.id) {
            continue
        }
        const sums = byMonth.get(row.month) ?? (Object.fromEntries(FLOWS.map((flow) => [flow, 0])) as MonthSums)
        FLOWS.forEach((flow) => (sums[flow] += Number(row[flow]) || 0))
        byMonth.set(row.month, sums)
    }
    return [...byMonth.entries()].sort(([first], [second]) => first.localeCompare(second)).map(([month, sums]) => ({ month, ...sums, left: sums.dispatched + sums.returned }))
})
const monthlyNewestFirst = computed(() => [...monthly.value].reverse())
const monthlyTotals = computed(() => Object.fromEntries(TABLE_SERIES.map((key) => [key, monthly.value.reduce((sum, row) => sum + row[key], 0)])) as Record<SeriesKey, number>)

const rechargedByMonth = computed(() => {
    const sums: Record<string, number> = {}
    for (const recharge of props.ledger.recharges) {
        sums[recharge.month] = (sums[recharge.month] ?? 0) + recharge.quantity
    }
    return sums
})
const showRecharged = computed(() => !activeType.value)
const hasActivity = computed(() => monthly.value.some((row) => TABLE_SERIES.some((key) => row[key] !== 0) || (showRecharged.value && rechargedByMonth.value[row.month])))

const lineChart = computed(() => ({
    labels: monthly.value.map((row) => monthLabel(row.month)),
    datasets: CHART_SERIES.map((key) => ({
        label: SERIES[key].label,
        data: monthly.value.map((row) => row[key]),
        borderColor: SERIES[key].color,
        backgroundColor: SERIES[key].color,
        tension: 0,
        borderWidth: 1.5,
        pointRadius: 2.5,
        borderDash: key === "count" ? [5, 4] : [],
        fill: false,
    })),
}))

const lineOptions = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: "index", intersect: false },
    plugins: {
        legend: {
            position: "bottom",
            labels: { boxWidth: 12 },
            onClick: (_event: unknown, legendItem: { datasetIndex: number }, legend: { chart: any }) => {
                const chart = legend.chart
                const isVisible = chart.isDatasetVisible(legendItem.datasetIndex)
                const visibleCount = chart.data.datasets.filter((_dataset: unknown, index: number) => chart.isDatasetVisible(index)).length
                if (isVisible && visibleCount <= 1) {
                    return
                }
                chart.setDatasetVisibility(legendItem.datasetIndex, !isVisible)
                chart.update()
            },
        },
    },
    scales: {
        x: { grid: { display: false }, ticks: { maxRotation: 0 } },
        y: { beginAtZero: true, suggestedMax: 5, ticks: { precision: 0 } },
    },
}

const rechargeMonths = computed(() => [...new Set(props.ledger.recharges.map((recharge) => recharge.month))].sort())
const rechargeServices = computed(() => {
    const services = new Map<number, { asset_id: number; code: string; name: string; months: Record<string, { quantity: number; amount: number }>; quantity: number; amount: number }>()
    for (const recharge of props.ledger.recharges) {
        const service = services.get(recharge.asset_id) ?? { asset_id: recharge.asset_id, code: recharge.code, name: recharge.name, months: {}, quantity: 0, amount: 0 }
        const cell = (service.months[recharge.month] ??= { quantity: 0, amount: 0 })
        cell.quantity += recharge.quantity
        cell.amount += recharge.amount
        service.quantity += recharge.quantity
        service.amount += recharge.amount
        services.set(recharge.asset_id, service)
    }
    return [...services.values()]
})
const rechargeTotals = computed(() => ({
    quantity: rechargeServices.value.reduce((sum, service) => sum + service.quantity, 0),
    amount: rechargeServices.value.reduce((sum, service) => sum + service.amount, 0),
}))

const movements = computed(() => (activeType.value ? props.ledger.movements.filter((movement) => movement.org_stock_id === activeType.value?.id) : props.ledger.movements))

const ACTIONS: Record<Action, { label: string; icon: object; iconClass: string; help: string; submit: string }> = {
    count: { label: ctrans("Count"), icon: faClipboardCheck, iconClass: "text-gray-500", help: ctrans("Set what you counted; the difference is recorded as found or missing."), submit: ctrans("Save count") },
    freed: { label: ctrans("Pallets freed"), icon: faRecycle, iconClass: "text-green-600", help: ctrans("Pallets that held goods and are empty again, after consolidating or emptying them."), submit: ctrans("Save freed pallets") },
    broken: { label: ctrans("Broken"), icon: faFragile, iconClass: "text-red-500", help: ctrans("Moves pallets to the broken pile, where they wait to be collected."), submit: ctrans("Save broken pallets") },
    collected: { label: ctrans("Collected for repair"), icon: faTruckPickup, iconClass: "text-amber-500", help: ctrans("Broken pallets taken away for repair: they leave the property."), submit: ctrans("Save collection") },
}
const ACTION_KEYS = Object.keys(ACTIONS) as Action[]
const FIELDS_WITH_OWN_ERROR = ["org_stock_id", "floating", "in_use", "broken", "quantity", "from", "amount", "note"]
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"
const fullWidthInput = { pcInputText: { root: { class: "!w-full" } } }

const blankForm = () => ({
    org_stock_id: null as number | null,
    floating: null as number | null,
    in_use: null as number | null,
    broken: null as number | null,
    quantity: null as number | null,
    from: "floating" as "floating" | "in_use",
    amount: null as number | null,
    note: "",
})

const isDialogVisible = ref(false)
const action = ref<Action>("count")
const form = ref(blankForm())
const errors = ref<Record<string, string>>({})
const isSaving = ref(false)

const typeSelectOptions = computed(() => props.ledger.types.map((type) => ({ label: `${type.code} · ${type.name}`, value: type.id })))
const formType = computed(() => props.ledger.types.find((type) => type.id === form.value.org_stock_id) ?? null)
const fromOptions = computed(() => [
    { label: ctrans("Empty"), value: "floating" as const, note: formType.value ? locale.number(formType.value.floating) : undefined },
    { label: ctrans("Holding goods"), value: "in_use" as const, note: formType.value ? locale.number(formType.value.in_use) : undefined },
])
const quantityHint = computed(() => {
    if (!formType.value) {
        return null
    }
    if (action.value === "freed") {
        return ctrans("Holding goods now: :count", { count: locale.number(formType.value.in_use) })
    }
    if (action.value === "collected") {
        return ctrans("On the broken pile now: :count", { count: locale.number(formType.value.broken) })
    }
    return null
})
const otherError = computed(() => Object.entries(errors.value).find(([field]) => !FIELDS_WITH_OWN_ERROR.includes(field))?.[1] ?? null)
const canSubmit = computed(() => {
    if (isSaving.value || form.value.org_stock_id === null) {
        return false
    }
    if (action.value === "count") {
        return BUCKETS.every(({ key }) => form.value[key] !== null)
    }
    return (form.value.quantity ?? 0) >= 1
})

const typedValue = (event: InputNumberInputEvent) => (typeof event.value === "number" ? event.value : null)
const countDifference = (bucket: Bucket) => (formType.value && form.value[bucket] !== null ? (form.value[bucket] as number) - formType.value[bucket] : 0)

function openDialog(next: Action, typeId?: number) {
    action.value = next
    errors.value = {}
    form.value = { ...blankForm(), org_stock_id: typeId ?? activeType.value?.id ?? (props.ledger.types.length === 1 ? props.ledger.types[0].id : null) }
    isDialogVisible.value = true
}

const SETTINGS_TOGGLES: { key: "goods_in_required_stock_deliveries" | "goods_in_required_fulfilment_deliveries"; label: string }[] = [
    { key: "goods_in_required_stock_deliveries", label: ctrans("Ask for pallets used when receiving a stock delivery") },
    { key: "goods_in_required_fulfilment_deliveries", label: ctrans("Ask for pallets used when receiving a fulfilment delivery") },
]
const SETTINGS_FIELDS = ["org_stock_ids", "recharge_asset_ids", ...SETTINGS_TOGGLES.map((toggle) => toggle.key)]

const isSettingsVisible = ref(false)
const settingsForm = ref<Settings>({ ...props.settings })
const settingsErrors = ref<Record<string, string>>({})
const isSavingSettings = ref(false)

const settingsFieldOf = (errorKey: string) => errorKey.split(".")[0]
const settingsError = (field: string) => Object.entries(settingsErrors.value).find(([key]) => settingsFieldOf(key) === field)?.[1] ?? null
const otherSettingsError = computed(() => Object.entries(settingsErrors.value).find(([key]) => !SETTINGS_FIELDS.includes(settingsFieldOf(key)))?.[1] ?? null)

function openSettings() {
    settingsErrors.value = {}
    settingsForm.value = { ...props.settings, org_stock_ids: [...(props.settings.org_stock_ids ?? [])], recharge_asset_ids: [...(props.settings.recharge_asset_ids ?? [])] }
    isSettingsVisible.value = true
}

function saveSettings() {
    router.patch(route(props.routes.settings.name, props.routes.settings.parameters), settingsForm.value, {
        preserveScroll: true,
        onStart: () => {
            isSavingSettings.value = true
            settingsErrors.value = {}
        },
        onFinish: () => (isSavingSettings.value = false),
        onSuccess: () => {
            isSettingsVisible.value = false
            if (!activeType.value) {
                selectedType.value = "all"
            }
        },
        onError: (failed: Record<string, string>) => (settingsErrors.value = Object.keys(failed ?? {}).length ? failed : { general: ctrans("Something went wrong") }),
    })
}

function submit() {
    if (!canSubmit.value) {
        return
    }
    const { org_stock_id, floating, in_use, broken, quantity, from, amount } = form.value
    const note = form.value.note.trim() || null
    const isCount = action.value === "count"
    const target = isCount ? props.routes.count : props.routes.movement
    const payload = isCount
        ? { org_stock_id, floating, in_use, broken, note }
        : { org_stock_id, type: action.value, quantity, note, ...(action.value === "broken" ? { from } : {}), ...(action.value === "collected" ? { amount } : {}) }

    router.post(route(target.name, target.parameters), payload, {
        preserveScroll: true,
        onStart: () => {
            isSaving.value = true
            errors.value = {}
        },
        onFinish: () => (isSaving.value = false),
        onSuccess: () => (isDialogVisible.value = false),
        onError: (failed: Record<string, string>) => (errors.value = Object.keys(failed ?? {}).length ? failed : { general: ctrans("Something went wrong") }),
    })
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template v-if="canEdit" #other>
            <template v-if="configured">
                <Button v-for="key in ACTION_KEYS" :key="key" type="tertiary" :label="ACTIONS[key].label" @click="openDialog(key)">
                    <template #icon>
                        <FontAwesomeIcon :icon="ACTIONS[key].icon" :class="ACTIONS[key].iconClass" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </template>
            <Button type="tertiary" :label="ctrans('Set up')" @click="openSettings">
                <template #icon>
                    <FontAwesomeIcon :icon="faCog" class="text-gray-500" fixed-width aria-hidden="true" />
                </template>
            </Button>
        </template>
    </PageHeading>

    <div v-if="!configured" class="p-4">
        <div class="mx-auto mt-10 flex max-w-md flex-col items-center gap-3 rounded-xl border border-dashed border-gray-300 bg-white px-6 py-10 text-center">
            <FontAwesomeIcon :icon="faPallet" class="text-4xl text-gray-300" aria-hidden="true" />
            <p class="text-sm font-semibold text-gray-700">{{ ctrans("No pallet types yet") }}</p>
            <p class="text-sm text-gray-500">{{ ctrans("Choose which SKOs are your pallets to see where they are, what moved them each month and what a count finds missing.") }}</p>
            <Button v-if="canEdit" type="tertiary" :label="ctrans('Set up pallets')" @click="openSettings">
                <template #icon>
                    <FontAwesomeIcon :icon="faCog" class="text-gray-500" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <p v-else class="text-sm font-medium text-gray-600">{{ ctrans("Ask a stock manager to set up the pallet ledger") }}</p>
        </div>
    </div>

    <div v-else class="space-y-4 p-4">
        <div v-if="uncountedTypes.length" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            <FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
            <span class="min-w-0 flex-1">{{ ctrans("Not counted yet: :types — count each type once to set the opening balance", { types: uncountedTypes.map((type) => type.code).join(", ") }) }}</span>
            <div v-if="canEdit" class="flex flex-wrap gap-2">
                <Button v-for="type in uncountedTypes" :key="type.id" type="tertiary" class="whitespace-nowrap" :label="ctrans('Count :code', { code: type.code })" @click="openDialog('count', type.id)">
                    <template #icon>
                        <FontAwesomeIcon :icon="ACTIONS.count.icon" :class="ACTIONS.count.iconClass" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div
                v-for="type in ledger.types"
                :key="type.id"
                class="rounded-xl border bg-white p-4 shadow-sm transition"
                :class="activeType && activeType.id !== type.id ? 'border-gray-200 opacity-50' : activeType ? 'border-gray-400 ring-1 ring-gray-400' : 'border-gray-200'"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="whitespace-nowrap text-sm font-semibold text-gray-800">{{ type.code }}</p>
                        <p class="truncate text-xs text-gray-500">{{ type.name }}</p>
                    </div>
                    <div class="text-right">
                        <p class="text-3xl font-semibold leading-none tabular-nums text-gray-900">{{ locale.number(type.total) }}</p>
                        <p class="mt-1 whitespace-nowrap text-xs text-gray-500">{{ ctrans("on the property") }}</p>
                    </div>
                </div>
                <div class="mt-4 flex h-2 gap-0.5 overflow-hidden rounded-full bg-gray-100">
                    <template v-for="bucket in BUCKETS" :key="bucket.key">
                        <div v-if="bucketShare(type, bucket.key)" :class="bucket.color" :style="{ width: `${bucketShare(type, bucket.key)}%` }" />
                    </template>
                </div>
                <dl class="mt-3 grid grid-cols-3 gap-2">
                    <div v-for="bucket in BUCKETS" :key="bucket.key">
                        <dt class="flex items-center gap-1.5 text-xs text-gray-500">
                            <span class="h-2 w-2 shrink-0 rounded-full" :class="bucket.color" />
                            {{ bucket.label }}
                        </dt>
                        <dd class="text-lg font-semibold tabular-nums" :class="type[bucket.key] < 0 ? 'text-red-600' : type[bucket.key] ? 'text-gray-800' : 'text-gray-300'">{{ locale.number(type[bucket.key]) }}</dd>
                    </div>
                </dl>
                <p class="mt-3 border-t border-gray-100 pt-2 text-xs" :class="type.last_counted_at ? 'text-gray-500' : 'font-medium text-amber-600'">
                    {{ type.last_counted_at ? ctrans("Counted :date", { date: useFormatTime(type.last_counted_at, { formatTime: "mdy" }) }) : ctrans("Not counted yet") }}
                </p>
            </div>
        </div>

        <SegmentedToggle v-if="ledger.types.length > 1" v-model="selectedType" :options="typeOptions" :ariaLabel="ctrans('Pallet type')" />

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon :icon="faChartLine" class="text-pink-600" fixed-width aria-hidden="true" />
                    {{ ctrans("Pallets by month") }}
                </h2>
                <span class="text-xs text-gray-400">{{ activeType ? activeType.code : ctrans("All types") }} · {{ ctrans("last 12 months") }}</span>
            </div>
            <div v-if="!hasActivity" class="flex flex-col items-center gap-2 rounded-lg bg-gray-50 px-6 py-12 text-center">
                <FontAwesomeIcon :icon="faChartLine" class="text-3xl text-gray-300" aria-hidden="true" />
                <p class="text-sm font-medium text-gray-600">{{ ctrans("No pallet movements yet") }}</p>
                <p class="max-w-md text-xs text-gray-500">{{ ctrans("Pallets bought, used at goods in, dispatched, freed, broken and counted will show here month by month.") }}</p>
            </div>
            <div v-else class="space-y-4">
                <div class="h-72">
                    <Chart type="line" :data="lineChart" :options="lineOptions" class="h-full" />
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-right text-xs tabular-nums">
                        <thead class="whitespace-nowrap border-b border-gray-200 text-gray-500">
                            <tr>
                                <th class="py-1.5 pr-2 text-left font-medium">{{ ctrans("Month") }}</th>
                                <th v-for="key in TABLE_SERIES" :key="key" class="px-2 py-1.5 font-medium">
                                    <span class="mr-1 inline-block h-2 w-2 rounded-full" :style="{ backgroundColor: SERIES[key].color }" />{{ SERIES[key].short }}
                                </th>
                                <th v-if="showRecharged" class="py-1.5 pl-2 font-medium">{{ ctrans("Recharged") }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <tr v-for="row in monthlyNewestFirst" :key="row.month">
                                <td class="whitespace-nowrap py-1.5 pr-2 text-left text-gray-600">{{ monthLabel(row.month) }}</td>
                                <td v-for="key in TABLE_SERIES" :key="key" class="px-2 py-1.5 text-sm">
                                    <span v-if="key === 'count'" :class="signClass(row.count)">{{ signed(row.count) || "–" }}</span>
                                    <span v-else-if="!row[key]" class="text-gray-300">–</span>
                                    <span v-else-if="key === 'left'" v-tooltip="ctrans(':orders with orders, :returns with fulfilment returns', { orders: locale.number(row.dispatched), returns: locale.number(row.returned) })" class="text-gray-800">{{ locale.number(row.left) }}</span>
                                    <span v-else-if="key === 'collected' && row.collected_amount" v-tooltip="ctrans('Credited or paid: :amount', { amount: money(row.collected_amount) })" class="text-gray-800">{{ locale.number(row.collected) }}</span>
                                    <span v-else class="text-gray-800">{{ locale.number(row[key]) }}</span>
                                </td>
                                <td v-if="showRecharged" class="py-1.5 pl-2 text-sm" :class="rechargedByMonth[row.month] ? 'text-gray-800' : 'text-gray-300'">{{ rechargedByMonth[row.month] ? locale.number(rechargedByMonth[row.month]) : "–" }}</td>
                            </tr>
                        </tbody>
                        <tfoot class="border-t border-gray-300 font-semibold text-gray-800">
                            <tr>
                                <td class="whitespace-nowrap py-1.5 pr-2 text-left">{{ ctrans("12 months") }}</td>
                                <td v-for="key in TABLE_SERIES" :key="key" class="px-2 py-1.5 text-sm">
                                    <span v-if="key === 'count'" :class="signClass(monthlyTotals.count)">{{ signed(monthlyTotals.count) || "–" }}</span>
                                    <span v-else>{{ monthlyTotals[key] ? locale.number(monthlyTotals[key]) : "–" }}</span>
                                </td>
                                <td v-if="showRecharged" class="py-1.5 pl-2 text-sm">{{ rechargeTotals.quantity ? locale.number(rechargeTotals.quantity) : "–" }}</td>
                            </tr>
                        </tfoot>
                    </table>
                    <p class="mt-2 text-left text-xs text-gray-400">
                        {{ ctrans("Unaccounted is what counts found (+) or could not find (−).") }}
                        <template v-if="!showRecharged">{{ ctrans("Recharges are not split by pallet type: see All types.") }}</template>
                    </p>
                </div>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon :icon="faFileInvoiceDollar" class="text-emerald-600" fixed-width aria-hidden="true" />
                    {{ ctrans("Recharged to fulfilment customers") }}
                </h2>
                <span class="text-xs text-gray-400">{{ ctrans("Report only: recharges do not move pallets") }} · {{ ctrans("all pallet types") }}</span>
            </div>
            <p v-if="!rechargeServices.length" class="rounded-lg bg-gray-50 px-6 py-6 text-center text-sm text-gray-500">{{ ctrans("No pallets recharged to fulfilment customers in the last 12 months") }}</p>
            <div v-else class="overflow-x-auto">
                <table class="w-full text-right text-xs tabular-nums">
                    <thead class="whitespace-nowrap border-b border-gray-200 text-gray-500">
                        <tr>
                            <th class="py-1.5 pr-3 text-left font-medium">{{ ctrans("Service") }}</th>
                            <th v-for="month in rechargeMonths" :key="month" class="px-3 py-1.5 font-medium">{{ monthLabel(month) }}</th>
                            <th class="py-1.5 pl-3 font-medium">{{ ctrans("12 months") }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="service in rechargeServices" :key="service.asset_id">
                            <td class="py-1.5 pr-3 text-left">
                                <span class="whitespace-nowrap font-medium text-gray-800">{{ service.code }}</span>
                                <span class="ml-2 text-gray-500">{{ service.name }}</span>
                            </td>
                            <td v-for="month in rechargeMonths" :key="month" class="whitespace-nowrap px-3 py-1.5">
                                <template v-if="service.months[month]">
                                    <span class="block text-sm text-gray-800">{{ locale.number(service.months[month].quantity) }}</span>
                                    <span class="block text-gray-500">{{ money(service.months[month].amount) }}</span>
                                </template>
                                <span v-else class="text-gray-300">–</span>
                            </td>
                            <td class="whitespace-nowrap py-1.5 pl-3 font-semibold">
                                <span class="block text-sm text-gray-800">{{ locale.number(service.quantity) }}</span>
                                <span class="block text-gray-600">{{ money(service.amount) }}</span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="rechargeServices.length > 1" class="border-t border-gray-300 font-semibold text-gray-800">
                        <tr>
                            <td class="py-1.5 pr-3 text-left">{{ ctrans("Total") }}</td>
                            <td :colspan="rechargeMonths.length" />
                            <td class="whitespace-nowrap py-1.5 pl-3">
                                <span class="block text-sm">{{ locale.number(rechargeTotals.quantity) }}</span>
                                <span class="block text-gray-600">{{ money(rechargeTotals.amount) }}</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>

        <section class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-600">
                    <FontAwesomeIcon :icon="faHistory" class="text-gray-500" fixed-width aria-hidden="true" />
                    {{ ctrans("Recent movements") }}
                </h2>
                <span class="text-xs text-gray-400">{{ activeType ? activeType.code : ctrans("All types") }} · {{ ctrans("last 100") }}</span>
            </div>
            <p v-if="!movements.length" class="rounded-lg bg-gray-50 px-6 py-6 text-center text-sm text-gray-500">{{ ctrans("No movements yet") }}</p>
            <div v-else class="max-h-[32rem] overflow-auto">
                <table class="w-full text-left text-xs">
                    <thead class="sticky top-0 whitespace-nowrap border-b border-gray-200 bg-white text-gray-500">
                        <tr>
                            <th class="py-1.5 pr-3 font-medium">{{ ctrans("Date") }}</th>
                            <th class="px-3 py-1.5 font-medium">{{ ctrans("Type") }}</th>
                            <th class="px-3 py-1.5 font-medium">{{ ctrans("Pallet") }}</th>
                            <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Quantity") }}</th>
                            <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Empty") }}</th>
                            <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("In use") }}</th>
                            <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Broken") }}</th>
                            <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Left") }}</th>
                            <th class="px-3 py-1.5 font-medium">{{ ctrans("Document") }}</th>
                            <th class="px-3 py-1.5 font-medium">{{ ctrans("User") }}</th>
                            <th class="py-1.5 pl-3 font-medium">{{ ctrans("Note") }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <tr v-for="movement in movements" :key="movement.id" :class="movement.is_reversed ? 'text-gray-400 line-through' : 'text-gray-700'" :title="movement.is_reversed ? ctrans('Undone') : undefined">
                            <td class="whitespace-nowrap py-1.5 pr-3 tabular-nums">{{ useFormatTime(movement.date, { formatTime: "short-datetime" }) }}</td>
                            <td class="px-3 py-1.5">
                                {{ movement.type_label }}
                                <span v-if="Number(movement.amount)" class="ml-1 whitespace-nowrap text-gray-500">{{ money(movement.amount) }}</span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-1.5 font-medium">{{ movement.code }}</td>
                            <td class="px-3 py-1.5 text-right text-sm tabular-nums">{{ locale.number(movement.quantity) }}</td>
                            <td v-for="(delta, index) in [movement.floating, movement.in_use, movement.broken, movement.left]" :key="index" class="px-3 py-1.5 text-right text-sm tabular-nums" :class="movement.is_reversed ? '' : signClass(delta)">{{ signed(delta) || "–" }}</td>
                            <td class="whitespace-nowrap px-3 py-1.5">{{ movement.parent }}</td>
                            <td class="whitespace-nowrap px-3 py-1.5">{{ movement.user }}</td>
                            <td class="min-w-[10rem] py-1.5 pl-3">{{ movement.note }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <Dialog v-model:visible="isDialogVisible" modal :header="action === 'count' ? ctrans('Count pallets') : ACTIONS[action].label" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <p class="text-xs text-gray-500">{{ ACTIONS[action].help }}</p>

            <div>
                <label for="pallet-ledger-type" class="text-xs font-medium text-gray-600">{{ ctrans("Pallet type") }} <span class="text-red-500">*</span></label>
                <Select v-model="form.org_stock_id" inputId="pallet-ledger-type" :options="typeSelectOptions" optionLabel="label" optionValue="value" :placeholder="ctrans('Choose a pallet type')" :invalid="!!errors.org_stock_id" class="mt-1 w-full" :class="fieldFocusClass" />
                <p v-if="errors.org_stock_id" class="mt-1 text-xs text-red-500">{{ errors.org_stock_id }}</p>
            </div>

            <div v-if="action === 'count'" class="grid grid-cols-3 gap-3">
                <div v-for="bucket in BUCKETS" :key="bucket.key">
                    <label :for="`pallet-ledger-${bucket.key}`" class="text-xs font-medium text-gray-600">{{ bucket.countLabel }} <span class="text-red-500">*</span></label>
                    <InputNumber
                        v-model="form[bucket.key]"
                        :inputId="`pallet-ledger-${bucket.key}`"
                        :min="0"
                        :max="100000"
                        :invalid="!!errors[bucket.key]"
                        class="mt-1 w-full"
                        :class="fieldFocusClass"
                        :pt="fullWidthInput"
                        @input="(event: InputNumberInputEvent) => (form[bucket.key] = typedValue(event))"
                    />
                    <p v-if="formType" class="mt-1 text-xs text-gray-500">
                        {{ ctrans("Ledger: :count", { count: locale.number(formType[bucket.key]) }) }}
                        <span v-if="countDifference(bucket.key)" class="block font-medium" :class="signClass(countDifference(bucket.key))">
                            {{ ctrans(countDifference(bucket.key) > 0 ? ":count found" : ":count missing", { count: signed(countDifference(bucket.key)) }) }}
                        </span>
                    </p>
                    <p v-if="errors[bucket.key]" class="mt-1 text-xs text-red-500">{{ errors[bucket.key] }}</p>
                </div>
            </div>

            <template v-else>
                <div v-if="action === 'broken'">
                    <span class="block text-xs font-medium text-gray-600">{{ ctrans("Was it empty or holding goods?") }} <span class="text-red-500">*</span></span>
                    <SegmentedToggle v-model="form.from" :options="fromOptions" :ariaLabel="ctrans('Was it empty or holding goods?')" class="mt-1" />
                    <p v-if="errors.from" class="mt-1 text-xs text-red-500">{{ errors.from }}</p>
                </div>

                <div>
                    <label for="pallet-ledger-quantity" class="text-xs font-medium text-gray-600">{{ ctrans("Pallets") }} <span class="text-red-500">*</span></label>
                    <InputNumber
                        v-model="form.quantity"
                        inputId="pallet-ledger-quantity"
                        :min="1"
                        :max="10000"
                        :invalid="!!errors.quantity"
                        class="mt-1 w-full"
                        :class="fieldFocusClass"
                        :pt="fullWidthInput"
                        @input="(event: InputNumberInputEvent) => (form.quantity = typedValue(event))"
                    />
                    <p v-if="quantityHint" class="mt-1 text-xs text-gray-500">{{ quantityHint }}</p>
                    <p v-if="errors.quantity" class="mt-1 text-xs text-red-500">{{ errors.quantity }}</p>
                </div>

                <div v-if="action === 'collected'">
                    <label for="pallet-ledger-amount" class="text-xs font-medium text-gray-600">{{ ctrans("Credited or paid") }} <span class="font-normal text-gray-400">{{ ctrans("(optional)") }}</span></label>
                    <InputNumber
                        v-model="form.amount"
                        v-bind="locale.currencyInputOptions(currency)"
                        inputId="pallet-ledger-amount"
                        :min="0"
                        :invalid="!!errors.amount"
                        class="mt-1 w-full"
                        :class="fieldFocusClass"
                        :pt="fullWidthInput"
                        @input="(event: InputNumberInputEvent) => (form.amount = typedValue(event))"
                    />
                    <p v-if="errors.amount" class="mt-1 text-xs text-red-500">{{ errors.amount }}</p>
                </div>
            </template>

            <div>
                <label for="pallet-ledger-note" class="text-xs font-medium text-gray-600">{{ ctrans("Note") }} <span class="font-normal text-gray-400">{{ ctrans("(optional)") }}</span></label>
                <Textarea v-model="form.note" id="pallet-ledger-note" rows="2" maxlength="1000" autoResize :invalid="!!errors.note" class="mt-1 w-full focus:!border-[var(--app-accent)]" />
                <p v-if="errors.note" class="mt-1 text-xs text-red-500">{{ errors.note }}</p>
            </div>

            <p v-if="otherError" class="text-xs text-red-500">{{ otherError }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isDialogVisible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ACTIONS[action].submit" :loading="isSaving" :disabled="!canSubmit" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>

    <Dialog v-model:visible="isSettingsVisible" modal :header="ctrans('Set up pallets')" :style="{ width: '32rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <div>
                <label for="pallet-ledger-pallets" class="text-xs font-medium text-gray-600">{{ ctrans("Pallet types") }}</label>
                <MultiSelect v-model="settingsForm.org_stock_ids" inputId="pallet-ledger-pallets" :options="options.pallets" optionLabel="name" optionValue="id" filter display="chip" :placeholder="ctrans('Choose the SKOs that are pallets')" :invalid="!!settingsError('org_stock_ids')" class="mt-1 w-full" :class="fieldFocusClass" />
                <p v-if="settingsError('org_stock_ids')" class="mt-1 text-xs text-red-500">{{ settingsError("org_stock_ids") }}</p>
            </div>

            <div>
                <label for="pallet-ledger-recharges" class="text-xs font-medium text-gray-600">{{ ctrans("Pallet recharges") }} <span class="font-normal text-gray-400">{{ ctrans("(optional)") }}</span></label>
                <MultiSelect v-model="settingsForm.recharge_asset_ids" inputId="pallet-ledger-recharges" :options="options.recharges" optionLabel="name" optionValue="id" filter display="chip" :placeholder="ctrans('Choose services')" :invalid="!!settingsError('recharge_asset_ids')" class="mt-1 w-full" :class="fieldFocusClass" />
                <p class="mt-1 text-xs text-gray-500">{{ ctrans("Services that charge a pallet to a fulfilment customer; counted in the report only") }}</p>
                <p v-if="settingsError('recharge_asset_ids')" class="mt-1 text-xs text-red-500">{{ settingsError("recharge_asset_ids") }}</p>
            </div>

            <div class="space-y-2 border-t border-gray-100 pt-3">
                <div v-for="toggle in SETTINGS_TOGGLES" :key="toggle.key">
                    <div class="flex items-center justify-between gap-3">
                        <label :for="`pallet-ledger-${toggle.key}`" class="text-gray-700">{{ toggle.label }}</label>
                        <ToggleSwitch v-model="settingsForm[toggle.key]" :inputId="`pallet-ledger-${toggle.key}`" class="shrink-0" />
                    </div>
                    <p v-if="settingsError(toggle.key)" class="mt-1 text-xs text-red-500">{{ settingsError(toggle.key) }}</p>
                </div>
                <p class="text-xs text-gray-500">{{ ctrans("Goods in must enter the pallets used before Receive; 0 is allowed.") }}</p>
            </div>

            <p v-if="otherSettingsError" class="text-xs text-red-500">{{ otherSettingsError }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isSettingsVisible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Save')" :loading="isSavingSettings" @click="saveSettings">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>

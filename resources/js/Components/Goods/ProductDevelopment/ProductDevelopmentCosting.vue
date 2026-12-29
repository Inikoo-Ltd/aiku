<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 22 Dec 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import Button from "@/Components/Elements/Buttons/Button.vue"
import Modal from "@/Components/Utils/Modal.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureInputNumber from "@/Components/Pure/PureInputNumber.vue"
import PureCheckbox from "@/Components/Pure/PureCheckbox.vue"
import ProductDevelopmentActivity from "@/Components/Goods/ProductDevelopment/ProductDevelopmentActivity.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCalculator, faCheck, faCheckCircle, faChevronDown, faClock, faExclamationTriangle, faHistory, faPencil, faTimes, faUndo } from "@fal"

type CostStatus = "confirmed" | "estimated" | "temporary" | "missing"
type Group = "ingredient" | "primary" | "printed"

interface CostLine {
    key: string
    group: Group
    code: string | null
    name: string | null
    section: string | null
    origin: "formulation" | "recipe" | "packaging" | "design"
    unit: string
    quantity: number
    percent: number | null
    unit_cost: number | null
    source: { amount: number, currency: string } | null
    cost: number | null
    estimate: number | null
    pending: string | null
    status: CostStatus
}

interface Labour {
    amount: number | null
    minutes: number | null
    hourly_rate: number | null
    note: string | null
    is_estimate: boolean
    cost: number | null
    status: CostStatus
}

interface Sku {
    id: number
    code: string
    name: string
    size: { volume: number | null, weight: number | null }
    lines: CostLine[]
    costs: Record<Group, { cost: number | null, status: CostStatus | null }>
    labour: Labour
    total: { cost: number, status: CostStatus }
    margin: number | null
    wholesale: number | null
    rrp: { amount: number | null, calculated: number | null, is_manual: boolean, note: string | null }
    approved_total: number | null
}

const props = defineProps<{
    data: {
        currency: string
        second_currency: { code: string, rate: number | null }
        rrp_multiplier: number
        skus: Sku[]
        can_manage: boolean
        is_cancelled: boolean
        can_enter: boolean
        responsible: string
        blockers: string[]
        approval: { is_out_of_date: boolean, name: string, at: string, out_of_date_at: string | null, changes: { label: string, old: string | null, new: string | null }[] } | null
        history: InstanceType<typeof ProductDevelopmentActivity>["$props"]["data"]
        routes: Record<"update" | "approval", routeType>
    }
}>()

const locale = useLocaleStore()
const currencySign = computed(() => locale.currencySymbol(props.data.currency))

const cost = (amount: number) => locale.currencyFormatUnitCost(props.data.currency, amount, 3)
const unitCost = (amount: number, currency = props.data.currency) => locale.currencyFormatUnitCost(currency, amount)
const price = (amount: number) => locale.currencyFormat(props.data.currency, amount)
const secondPrice = (amount: number) => props.data.second_currency.rate ? locale.currencyFormat(props.data.second_currency.code, amount * props.data.second_currency.rate) : null
const formatDate = (date: string) => useFormatTime(date, { formatTime: "d MMM yyyy, HH:mm" })

const groups = computed<{ key: Group, label: string }[]>(() => [
    { key: "ingredient", label: ctrans("Ingredients") },
    { key: "primary", label: ctrans("Primary packaging") },
    { key: "printed", label: ctrans("Printed packaging") },
])

const statuses = computed<Record<CostStatus, { label: string, text: string, pill: string }>>(() => ({
    confirmed: { label: ctrans("Confirmed"), text: "text-green-700", pill: "border-green-300 bg-green-50 text-green-800" },
    estimated: { label: ctrans("Estimated"), text: "text-amber-700", pill: "border-amber-300 bg-amber-50 text-amber-800" },
    temporary: { label: ctrans("Temporary estimate"), text: "text-amber-700", pill: "border-amber-300 bg-amber-50 text-amber-800" },
    missing: { label: ctrans("Missing"), text: "text-red-600", pill: "border-red-300 bg-red-50 text-red-700" },
}))

const origins = computed<Record<CostLine["origin"], string>>(() => ({
    formulation: ctrans("Formulation"),
    recipe: ctrans("Recipe in Production"),
    packaging: ctrans("Packaging & Components"),
    design: ctrans("Design"),
}))

const pendingReasons = computed<Record<string, string>>(() => ({
    no_ingredients: ctrans("No ingredients in the formulation yet"),
    formulation_not_approved: ctrans("Formulation not approved yet"),
    recipe_changed: ctrans("Recipe changed after its trial run was approved"),
    component_not_approved: ctrans("Not approved in Packaging & Components yet"),
    artwork_not_approved: ctrans("Artwork not approved yet"),
    sample_not_approved: ctrans("Sample not approved yet"),
}))

const smallUnits: Record<string, string> = { kilogram: "g", liter: "ml" }
const unitLabels = computed<Record<string, string>>(() => ({ kilogram: "kg", liter: "L", unit: ctrans("unit"), pack: ctrans("pack"), carton: ctrans("carton") }))
const trimmed = (value: number, digits: number) => Number(value.toFixed(digits)).toLocaleString(undefined, { maximumFractionDigits: digits })
const quantityLabel = (line: CostLine) => smallUnits[line.unit] && line.quantity < 1
    ? `${trimmed(line.quantity * 1000, 3)} ${smallUnits[line.unit]}`
    : `${trimmed(line.quantity, 6)} ${unitLabels.value[line.unit] ?? line.unit}`
const sizes = (sku: Sku) => [sku.size.volume ? `${sku.size.volume} ml` : null, sku.size.weight ? `${sku.size.weight} g` : null].filter(Boolean)
const lineName = (line: CostLine) => line.key === "ingredients" ? ctrans("Ingredients") : line.code ?? line.section ?? ""
const labourLabel = (labour: Labour) => labour.minutes && labour.hourly_rate
    ? ctrans(":minutes min at :rate an hour", { minutes: trimmed(labour.minutes, 2), rate: price(labour.hourly_rate) })
    : ctrans("Per unit")

const state = computed(() => {
    if (props.data.approval && !props.data.approval.is_out_of_date) {
        return { label: ctrans("Approved"), pill: statuses.value.confirmed.pill, icon: faCheckCircle }
    }
    if (props.data.approval) {
        return { label: ctrans("Out of date"), pill: statuses.value.missing.pill, icon: faExclamationTriangle }
    }

    return props.data.blockers.length
        ? { label: ctrans("Estimated"), pill: statuses.value.estimated.pill, icon: faClock }
        : { label: ctrans("Ready to approve"), pill: statuses.value.confirmed.pill, icon: faCheckCircle }
})

const expanded = ref<number[]>([])
const toggle = (id: number) => expanded.value = expanded.value.includes(id) ? expanded.value.filter((open) => open !== id) : [...expanded.value, id]

type Dialog =
    | { type: "labour", sku: Sku, mode: "amount" | "minutes", amount: number | null, minutes: number | null, hourly_rate: number | null, note: string, is_estimate: boolean, all: boolean }
    | { type: "margin", sku: Sku, margin: number | null, all: boolean }
    | { type: "rrp", sku: Sku, amount: number | null, note: string, all: boolean }
    | { type: "estimate", sku: Sku, line: CostLine, unit_cost: number | null, all: boolean }

const dialog = ref<Dialog | null>(null)
const saving = ref(false)
const errors = ref<Record<string, string>>({})
const firstError = computed(() => Object.values(errors.value)[0] ?? null)
const approvalError = ref<string | null>(null)
const approving = ref(false)

function open(next: Dialog) {
    errors.value = {}
    dialog.value = next
}

const openLabour = (sku: Sku) => open({
    type: "labour",
    sku,
    mode: sku.labour.minutes ? "minutes" : "amount",
    amount: sku.labour.amount,
    minutes: sku.labour.minutes,
    hourly_rate: sku.labour.hourly_rate,
    note: sku.labour.note ?? "",
    is_estimate: sku.labour.is_estimate,
    all: props.data.skus.length > 1 && props.data.skus.every((other) => other.labour.cost === null),
})
const openMargin = (sku: Sku) => open({ type: "margin", sku, margin: sku.margin, all: props.data.skus.length > 1 && props.data.skus.every((other) => other.margin === null) })
const openRrp = (sku: Sku) => open({ type: "rrp", sku, amount: sku.rrp.amount, note: sku.rrp.note ?? "", all: false })
const openEstimate = (sku: Sku, line: CostLine) => open({ type: "estimate", sku, line, unit_cost: line.estimate, all: skusWithLine(line).length > 1 })

const skusWithLine = (line: CostLine) => props.data.skus.filter((sku) => sku.lines.some((other) => other.key === line.key))
const reach = computed(() => dialog.value?.type === "estimate" ? skusWithLine(dialog.value.line) : props.data.skus)

const isFilled = (value: number | null) => typeof value === "number" && !Number.isNaN(value)
const canSave = computed(() => {
    const current = dialog.value
    switch (current?.type) {
        case "labour":
            return current.mode === "amount" ? isFilled(current.amount) : isFilled(current.minutes) && isFilled(current.hourly_rate)
        case "margin":
            return isFilled(current.margin)
        case "rrp":
            return isFilled(current.amount) && !!current.note.trim()
        case "estimate":
            return isFilled(current.unit_cost)
        default:
            return false
    }
})

const labourPreview = computed(() => dialog.value?.type === "labour" && dialog.value.mode === "minutes" && isFilled(dialog.value.minutes) && isFilled(dialog.value.hourly_rate)
    ? dialog.value.minutes! / 60 * dialog.value.hourly_rate!
    : null)
const marginPreview = computed(() => {
    const current = dialog.value
    if (current?.type !== "margin" || !isFilled(current.margin) || current.margin! < 0 || current.margin! >= 100 || !current.sku.total.cost) {
        return null
    }
    const wholesale = Math.round(current.sku.total.cost / (1 - current.margin! / 100) * 100) / 100

    return { wholesale: price(wholesale), rrp: price(wholesale * props.data.rrp_multiplier) }
})

function payload(current: Dialog, clear: boolean) {
    switch (current.type) {
        case "labour":
            return {
                labour: clear ? null : {
                    ...current.mode === "amount" ? { amount: current.amount } : { minutes: current.minutes, hourly_rate: current.hourly_rate },
                    note: current.note.trim() || null,
                    is_estimate: current.is_estimate,
                },
            }
        case "margin":
            return { margin: clear ? null : current.margin }
        case "rrp":
            return { rrp: clear ? null : { amount: current.amount, note: current.note.trim() } }
        case "estimate":
            return { estimate: { key: current.line.key, unit_cost: clear ? null : current.unit_cost } }
    }
}

function save(clear = false) {
    const current = dialog.value
    if (!current || saving.value || (!clear && !canSave.value)) {
        return
    }
    const skus = current.all ? reach.value : [current.sku]
    router.patch(route(props.data.routes.update.name, props.data.routes.update.parameters), { item_ids: skus.map((sku) => sku.id), ...payload(current, clear) }, {
        preserveScroll: true,
        only: ["costing", "recentActivity"],
        onStart: () => { saving.value = true; errors.value = {} },
        onFinish: () => saving.value = false,
        onSuccess: () => dialog.value = null,
        onError: (validationErrors) => errors.value = validationErrors,
    })
}

const canClear = computed(() => {
    const current = dialog.value

    return current?.type === "labour" ? current.sku.labour.cost !== null
        : current?.type === "margin" ? current.sku.margin !== null
        : current?.type === "rrp" ? current.sku.rrp.is_manual
        : current?.type === "estimate" ? current.line.estimate !== null
        : false
})

function setApproval(approved: boolean) {
    router.patch(route(props.data.routes.approval.name, props.data.routes.approval.parameters), { approved }, {
        preserveScroll: true,
        only: ["costing", "recentActivity"],
        onStart: () => { approving.value = true; approvalError.value = null },
        onFinish: () => approving.value = false,
        onError: (validationErrors) => approvalError.value = Object.values(validationErrors)[0] ?? null,
    })
}
</script>

<template>
    <div v-if="data" id="pd-costing" class="space-y-4">
        <section class="overflow-hidden rounded-lg border border-gray-200 bg-white">
            <header class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-gray-100 px-4 py-3">
                <FontAwesomeIcon :icon="faCalculator" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Costing") }}</h3>
                <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2 py-0.5 text-xs" :class="state.pill">
                    <FontAwesomeIcon :icon="state.icon" fixed-width aria-hidden="true" />{{ state.label }}
                </span>
                <span v-if="data.approval && !data.approval.is_out_of_date" class="text-xs text-gray-500">{{ ctrans("by :name on :date", { name: data.approval.name, date: formatDate(data.approval.at) }) }}</span>
                <div v-if="data.can_manage && data.skus.length" class="ml-auto">
                    <Button v-if="data.can_enter" type="tertiary" size="xs" :label="ctrans('Approve costing')" :loading="approving" :disabled="data.blockers.length > 0" data-track="action:costing-approve" @click="setApproval(true)">
                        <template #icon><FontAwesomeIcon :icon="faCheck" class="text-green-600" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-else type="tertiary" size="xs" :label="ctrans('Reopen costing')" :loading="approving" data-track="action:costing-reopen" @click="setApproval(false)">
                        <template #icon><FontAwesomeIcon :icon="faUndo" class="text-orange-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </header>

            <p class="bg-gray-50 px-4 py-2 text-xs text-gray-600">
                {{ ctrans("Costs of one finished unit. RRP is the wholesale price × :multiplier, without VAT.", { multiplier: String(data.rrp_multiplier) }) }}
                <template v-if="data.responsible">{{ ctrans("Costing by :name.", { name: data.responsible }) }}</template>
            </p>
            <p v-if="approvalError" class="px-4 py-2 text-xs text-red-600">{{ approvalError }}</p>

            <div v-if="data.approval?.is_out_of_date" class="border-t border-red-200 bg-red-50 px-4 py-3 text-xs text-red-800">
                <p class="font-medium">{{ ctrans("Approved by :name on :date, but it has to be approved again: something changed on :changed.", { name: data.approval.name, date: formatDate(data.approval.at), changed: data.approval.out_of_date_at ? formatDate(data.approval.out_of_date_at) : "—" }) }}</p>
                <ul class="mt-1 space-y-0.5">
                    <li v-for="(change, index) in data.approval.changes" :key="index">
                        {{ change.label }}: <template v-if="change.old">{{ change.old }} → </template>{{ change.new ?? "—" }}
                    </li>
                </ul>
            </div>

            <div v-if="!data.is_cancelled && data.skus.length && data.blockers.length" class="border-t border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                <p class="font-medium">{{ ctrans("Before the costing can be approved") }}</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-4">
                    <li v-for="blocker in data.blockers" :key="blocker">{{ blocker }}</li>
                </ul>
            </div>

            <div v-if="data.skus.length" class="overflow-x-auto border-t border-gray-100">
                <table class="w-full text-sm">
                    <thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-medium text-gray-500">
                        <tr>
                            <th class="py-2 pl-3 pr-1.5 font-medium">{{ ctrans("SKU") }}</th>
                            <th class="px-1.5 py-2 font-medium">{{ ctrans("Size") }}</th>
                            <th v-for="group in groups" :key="group.key" class="px-1.5 py-2 text-right font-medium">{{ group.label }}</th>
                            <th class="px-1.5 py-2 text-right font-medium">{{ ctrans("Labour") }}</th>
                            <th class="px-1.5 py-2 text-right font-medium">{{ ctrans("Total cost") }}</th>
                            <th class="px-1.5 py-2 text-right font-medium">{{ ctrans("Margin %") }}</th>
                            <th class="px-1.5 py-2 text-right font-medium">{{ ctrans("Wholesale price") }}</th>
                            <th class="sticky right-0 shadow-[inset_1px_0_0_#e5e7eb] night:shadow-[inset_1px_0_0_var(--tone-line)] bg-gray-50 px-1.5 py-2 text-right font-medium">{{ ctrans("RRP") }}</th>
                        </tr>
                    </thead>
                    <tbody v-for="sku in data.skus" :key="sku.id" class="border-t border-gray-100 align-top">
                        <tr>
                            <td class="min-w-[9.5rem] py-2 pl-3 pr-1.5">
                                <button type="button" class="flex items-start gap-2 text-left" :aria-expanded="expanded.includes(sku.id)" data-track="action:costing-expand" @click="toggle(sku.id)">
                                    <FontAwesomeIcon :icon="faChevronDown" class="mt-1 text-xs text-gray-400 transition-transform" :class="expanded.includes(sku.id) ? '' : '-rotate-90'" fixed-width aria-hidden="true" />
                                    <span>
                                        <span class="block whitespace-nowrap font-medium text-gray-900">{{ sku.code }}</span>
                                        <span class="block text-xs text-gray-600">{{ sku.name }}</span>
                                    </span>
                                </button>
                            </td>
                            <td class="whitespace-nowrap px-1.5 py-2 text-gray-700">
                                <template v-if="sizes(sku).length"><span v-for="size in sizes(sku)" :key="size" class="block">{{ size }}</span></template>
                                <span v-else class="block text-xs leading-5 text-red-600">{{ ctrans("Missing") }}</span>
                            </td>
                            <td v-for="group in groups" :key="group.key" class="whitespace-nowrap px-1.5 py-2 text-right tabular-nums">
                                <template v-if="sku.costs[group.key].status">
                                    <span v-if="sku.costs[group.key].cost !== null" class="block text-gray-900">{{ cost(sku.costs[group.key].cost!) }}</span>
                                    <span class="block whitespace-normal text-xs" :class="[statuses[sku.costs[group.key].status!].text, sku.costs[group.key].cost === null ? 'leading-5' : '']">{{ sku.costs[group.key].status === 'missing' && sku.costs[group.key].cost !== null ? ctrans("Part missing") : statuses[sku.costs[group.key].status!].label }}</span>
                                </template>
                                <span v-else class="text-gray-400">—</span>
                            </td>
                            <td class="whitespace-nowrap px-1.5 py-2 text-right tabular-nums">
                                <div class="inline-flex items-start justify-end gap-1">
                                    <div>
                                        <span v-if="sku.labour.cost !== null" class="block text-gray-900">{{ cost(sku.labour.cost) }}</span>
                                        <span class="block text-xs" :class="[statuses[sku.labour.status].text, sku.labour.cost === null ? 'leading-5' : '']">{{ statuses[sku.labour.status].label }}</span>
                                    </div>
                                    <button v-if="data.can_enter" type="button" class="flex h-5 w-5 items-center justify-center rounded text-gray-400 hover:bg-gray-100 hover:text-gray-700" :aria-label="ctrans('Enter the labour of :sku', { sku: sku.code })" data-track="action:costing-labour" @click="openLabour(sku)">
                                        <FontAwesomeIcon :icon="faPencil" class="text-xs" fixed-width aria-hidden="true" />
                                    </button>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-1.5 py-2 text-right tabular-nums">
                                <template v-if="sku.total.cost">
                                    <span class="block font-semibold text-gray-900">{{ cost(sku.total.cost) }}</span>
                                    <span class="block text-xs" :class="statuses[sku.total.status].text">{{ statuses[sku.total.status].label }}</span>
                                </template>
                                <span v-else class="block text-xs leading-5" :class="statuses.missing.text">{{ statuses.missing.label }}</span>
                                <span v-if="sku.approved_total !== null && cost(sku.approved_total) !== cost(sku.total.cost)" class="block whitespace-normal text-xs text-gray-500">{{ ctrans("approved at :cost", { cost: cost(sku.approved_total) }) }}</span>
                            </td>
                            <td class="whitespace-nowrap px-1.5 py-2 text-right tabular-nums">
                                <div class="inline-flex items-start justify-end gap-1">
                                    <span v-if="sku.margin !== null" class="text-gray-900">{{ trimmed(sku.margin, 2) }}%</span>
                                    <span v-else class="text-xs leading-5 text-red-600">{{ ctrans("Missing") }}</span>
                                    <button v-if="data.can_enter" type="button" class="flex h-5 w-5 items-center justify-center rounded text-gray-400 hover:bg-gray-100 hover:text-gray-700" :aria-label="ctrans('Enter the margin of :sku', { sku: sku.code })" data-track="action:costing-margin" @click="openMargin(sku)">
                                        <FontAwesomeIcon :icon="faPencil" class="text-xs" fixed-width aria-hidden="true" />
                                    </button>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-1.5 py-2 text-right tabular-nums">
                                <template v-if="sku.wholesale !== null">
                                    <span class="block text-gray-900">{{ price(sku.wholesale) }}</span>
                                    <span class="block text-xs" :class="statuses[sku.total.status].text">{{ statuses[sku.total.status].label }}</span>
                                    <span v-if="secondPrice(sku.wholesale)" class="block text-xs text-gray-500">{{ secondPrice(sku.wholesale) }}</span>
                                </template>
                                <span v-else class="text-gray-400">—</span>
                            </td>
                            <td class="sticky right-0 shadow-[inset_1px_0_0_#e5e7eb] night:shadow-[inset_1px_0_0_var(--tone-line)] bg-white whitespace-nowrap px-1.5 py-2 text-right tabular-nums">
                                <div class="inline-flex items-start justify-end gap-1">
                                    <div>
                                        <template v-if="sku.rrp.amount !== null">
                                            <span class="block text-gray-900">{{ price(sku.rrp.amount) }}</span>
                                            <span class="block text-xs" :class="statuses[sku.total.status].text">{{ statuses[sku.total.status].label }}</span>
                                            <span v-if="secondPrice(sku.rrp.amount)" class="block text-xs text-gray-500">{{ secondPrice(sku.rrp.amount) }}</span>
                                        </template>
                                        <span v-else class="text-gray-400">—</span>
                                    </div>
                                    <button v-if="data.can_enter" type="button" class="flex h-5 w-5 items-center justify-center rounded text-gray-400 hover:bg-gray-100 hover:text-gray-700" :aria-label="ctrans('Set the RRP of :sku by hand', { sku: sku.code })" data-track="action:costing-rrp" @click="openRrp(sku)">
                                        <FontAwesomeIcon :icon="faPencil" class="text-xs" fixed-width aria-hidden="true" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="sku.rrp.is_manual">
                            <td colspan="10" class="px-3 pb-2 text-right text-xs text-gray-500"><span class="sticky right-3 inline-block max-w-[20rem]">{{ ctrans("RRP") }} · {{ ctrans("Set by hand: :note", { note: sku.rrp.note ?? "" }) }}</span></td>
                        </tr>
                        <tr v-if="expanded.includes(sku.id)">
                            <td colspan="10" class="bg-gray-50 px-3 pb-4 pt-1">
                                <div class="overflow-x-auto [contain:inline-size] rounded-md border border-gray-200 bg-white">
                                    <table class="w-full text-sm">
                                        <thead class="whitespace-nowrap text-left text-xs text-gray-500">
                                            <tr>
                                                <th class="px-3 py-1.5 font-medium">{{ ctrans("Material") }}</th>
                                                <th class="px-3 py-1.5 font-medium">{{ ctrans("Comes from") }}</th>
                                                <th class="px-3 py-1.5 text-right font-medium">%</th>
                                                <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Quantity per unit") }}</th>
                                                <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Unit cost") }}</th>
                                                <th class="px-3 py-1.5 text-right font-medium">{{ ctrans("Cost per unit") }}</th>
                                                <th class="px-3 py-1.5 font-medium">{{ ctrans("Status") }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template v-for="group in groups" :key="group.key">
                                                <tr v-if="sku.costs[group.key].status" class="border-t border-gray-200 bg-gray-100 text-xs font-semibold text-gray-700">
                                                    <td colspan="5" class="px-3 py-1">{{ group.label }}</td>
                                                    <td class="px-3 py-1 text-right tabular-nums">{{ sku.costs[group.key].cost !== null ? unitCost(sku.costs[group.key].cost!) : "—" }}</td>
                                                    <td />
                                                </tr>
                                                <tr v-for="line in sku.lines.filter((candidate) => candidate.group === group.key)" :key="line.key" class="border-t border-gray-100 align-top">
                                                    <td class="px-3 py-1.5">
                                                        <span class="whitespace-nowrap font-medium text-gray-900">{{ lineName(line) }}</span>
                                                        <span v-if="line.section && line.section !== line.code" class="ml-1.5 whitespace-nowrap rounded bg-gray-100 px-1 text-xs text-gray-600">{{ line.section }}</span>
                                                        <span v-if="line.name" class="ml-1.5 text-gray-600">{{ line.name }}</span>
                                                    </td>
                                                    <td class="whitespace-nowrap px-3 py-1.5 text-gray-600">{{ origins[line.origin] }}</td>
                                                    <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums text-gray-700">{{ line.percent !== null ? `${line.percent}%` : "—" }}</td>
                                                    <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums text-gray-800">{{ line.key === "ingredients" ? "—" : quantityLabel(line) }}</td>
                                                    <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums text-gray-800">
                                                        <template v-if="line.unit_cost !== null">
                                                            {{ unitCost(line.unit_cost) }} / {{ unitLabels[line.unit] ?? line.unit }}
                                                            <span v-if="line.source && line.source.currency !== data.currency" class="block text-xs text-gray-500">{{ unitCost(line.source.amount, line.source.currency) }}</span>
                                                        </template>
                                                        <span v-else>—</span>
                                                    </td>
                                                    <td class="whitespace-nowrap px-3 py-1.5 text-right tabular-nums text-gray-900">{{ line.cost !== null ? unitCost(line.cost) : "—" }}</td>
                                                    <td class="px-3 py-1.5">
                                                        <div class="flex flex-wrap items-center gap-1.5">
                                                            <span class="whitespace-nowrap rounded-full border px-2 py-0.5 text-xs" :class="statuses[line.status].pill">{{ statuses[line.status].label }}</span>
                                                            <Button v-if="data.can_enter && (line.status === 'missing' || line.status === 'temporary')" type="tertiary" size="xxs" :label="line.status === 'missing' ? ctrans('Enter estimate') : ctrans('Change')" data-track="action:costing-estimate" @click="openEstimate(sku, line)">
                                                                <template #icon><FontAwesomeIcon :icon="faPencil" class="text-gray-500" fixed-width aria-hidden="true" /></template>
                                                            </Button>
                                                        </div>
                                                        <div v-if="line.pending" class="mt-0.5 text-xs text-gray-500">{{ pendingReasons[line.pending] }}</div>
                                                    </td>
                                                </tr>
                                            </template>
                                            <tr class="border-t border-gray-200 bg-gray-100 text-xs font-semibold text-gray-700">
                                                <td colspan="5" class="px-3 py-1">{{ ctrans("Labour") }}</td>
                                                <td class="px-3 py-1 text-right tabular-nums">{{ sku.labour.cost !== null ? unitCost(sku.labour.cost) : "—" }}</td>
                                                <td />
                                            </tr>
                                            <tr class="border-t border-gray-100 align-top">
                                                <td colspan="6" class="px-3 py-1.5 text-gray-700">
                                                    <template v-if="sku.labour.cost !== null">{{ labourLabel(sku.labour) }}</template>
                                                    <template v-else>{{ ctrans("Not entered yet") }}</template>
                                                    <span v-if="sku.labour.note" class="ml-1.5 text-gray-500">{{ sku.labour.note }}</span>
                                                </td>
                                                <td class="px-3 py-1.5"><span class="whitespace-nowrap rounded-full border px-2 py-0.5 text-xs" :class="statuses[sku.labour.status].pill">{{ statuses[sku.labour.status].label }}</span></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-else class="px-4 py-10 text-center text-sm text-gray-400">{{ ctrans("No SKUs yet. Each SKU of this development gets a row here.") }}</p>
        </section>

        <section class="overflow-hidden rounded-lg border border-gray-200 bg-white">
            <header class="flex items-center gap-3 border-b border-gray-100 px-4 py-3">
                <FontAwesomeIcon :icon="faHistory" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Cost history") }}</h3>
            </header>
            <ProductDevelopmentActivity v-if="data.history.length" :data="data.history" />
            <p v-else class="px-4 py-6 text-center text-sm text-gray-400">{{ ctrans("Nothing has moved the cost yet") }}</p>
        </section>

        <Modal :isOpen="!!dialog" width="w-full max-w-md" @onClose="dialog = null">
            <form v-if="dialog" class="space-y-4 text-sm" @submit.prevent="save()">
                <h3 class="text-sm font-semibold text-gray-600">
                    <template v-if="dialog.type === 'labour'">{{ ctrans("Labour of :sku", { sku: dialog.sku.code }) }}</template>
                    <template v-else-if="dialog.type === 'margin'">{{ ctrans("Margin of :sku", { sku: dialog.sku.code }) }}</template>
                    <template v-else-if="dialog.type === 'rrp'">{{ ctrans("RRP of :sku", { sku: dialog.sku.code }) }}</template>
                    <template v-else>{{ ctrans("Estimate for :material", { material: lineName(dialog.line) }) }}</template>
                </h3>
                <p class="!mt-1 text-xs text-gray-500">{{ dialog.sku.name }}<template v-if="dialog.type === 'estimate' && dialog.line.name"> · {{ dialog.line.name }}</template></p>

                <template v-if="dialog.type === 'labour'">
                    <SegmentedToggle v-model="dialog.mode" :options="[{ label: ctrans('Cost per unit'), value: 'amount' }, { label: ctrans('Minutes and hourly rate'), value: 'minutes' }]" :ariaLabel="ctrans('How the labour is entered')" soft />
                    <label v-if="dialog.mode === 'amount'" class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Labour per unit") }} <span class="text-red-500">*</span></span>
                        <PureInputNumber v-model="dialog.amount" :prefix="currencySign" :minValue="0" placeholder="0.00" autofocus />
                    </label>
                    <div v-else class="grid grid-cols-2 gap-3">
                        <label class="block">
                            <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Minutes per unit") }} <span class="text-red-500">*</span></span>
                            <PureInputNumber v-model="dialog.minutes" :minValue="0" autofocus />
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Hourly rate") }} <span class="text-red-500">*</span></span>
                            <PureInputNumber v-model="dialog.hourly_rate" :prefix="currencySign" :minValue="0" placeholder="0.00" />
                        </label>
                        <p v-if="labourPreview !== null" class="col-span-2 text-xs text-gray-600">{{ ctrans(":cost per unit", { cost: unitCost(labourPreview) }) }}</p>
                    </div>
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Note (optional)") }}</span>
                        <PureInput v-model="dialog.note" :maxLength="255" />
                    </label>
                    <label class="flex cursor-pointer items-center gap-2">
                        <PureCheckbox v-model="dialog.is_estimate" />
                        <span>{{ ctrans("This is still an estimate") }}</span>
                    </label>
                </template>

                <template v-else-if="dialog.type === 'margin'">
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Margin %") }} <span class="text-red-500">*</span></span>
                        <PureInputNumber v-model="dialog.margin" suffix="%" :minValue="0" :maxValue="99" autofocus />
                    </label>
                    <p v-if="marginPreview" class="text-xs text-gray-600">{{ ctrans("Wholesale :wholesale, RRP :rrp at the cost now", marginPreview) }}</p>
                </template>

                <template v-else-if="dialog.type === 'rrp'">
                    <p v-if="dialog.sku.rrp.calculated !== null" class="text-xs text-gray-600">{{ ctrans("Calculated RRP: :price", { price: price(dialog.sku.rrp.calculated) }) }}</p>
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("RRP without VAT") }} <span class="text-red-500">*</span></span>
                        <PureInputNumber v-model="dialog.amount" :prefix="currencySign" :minValue="0" placeholder="0.00" autofocus />
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ ctrans("Why it is set by hand") }} <span class="text-red-500">*</span></span>
                        <PureInput v-model="dialog.note" :maxLength="255" />
                    </label>
                </template>

                <template v-else>
                    <p class="text-xs text-gray-600">{{ ctrans("Used until Aiku has the real cost, which then replaces it by itself.") }}</p>
                    <label class="block">
                        <span class="mb-1 block text-xs text-gray-500">{{ dialog.line.key === "ingredients" ? ctrans("Ingredients of one finished unit") : ctrans("Cost of one :unit", { unit: unitLabels[dialog.line.unit] ?? dialog.line.unit }) }} <span class="text-red-500">*</span></span>
                        <PureInputNumber v-model="dialog.unit_cost" :prefix="currencySign" :minValue="0" placeholder="0.00" autofocus />
                    </label>
                </template>

                <label v-if="dialog.type !== 'rrp' && reach.length > 1" class="flex cursor-pointer items-center gap-2">
                    <PureCheckbox v-model="dialog.all" />
                    <span>{{ dialog.type === "estimate" ? ctrans("Use it on all :count SKUs with this material", { count: String(reach.length) }) : ctrans("Use it on all :count SKUs", { count: String(reach.length) }) }}</span>
                </label>

                <p v-if="firstError" class="text-xs text-red-600">{{ firstError }}</p>

                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="dialog = null">
                        <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button v-if="canClear" type="tertiary" class="shrink-0" :label="dialog.type === 'rrp' ? ctrans('Use calculated') : ctrans('Clear')" :disabled="saving" @click="save(true)">
                        <template #icon><FontAwesomeIcon :icon="faUndo" class="text-orange-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full :label="ctrans('Save')" :loading="saving" :disabled="!canSave" nativeType="submit">
                        <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </form>
        </Modal>
    </div>
</template>

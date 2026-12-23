<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->


<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown, faChevronRight, faExclamationTriangle } from "@fal"
import { useLocaleStore } from "@/Stores/locale"

// HELP-5221: where the Cost price comes from, shown in the pricing list's pop-up and on the master product page.
// Values are stored per outer in group currency and shown in the given currency.

export interface CostFixTask {
    subject: string
    description: string
    department: string | null
    assignee: any
    orgStockId: number
}

interface OrganisationLine {
    org_stock_id?: number
    organisation: string | null
    org_stock: string | null
    source: "fifo" | "lpp" | "supplier" | "production" | null
    packed_in: number
    available: number
    fifo: number | null
    lpp: number | null
    supplier: number | null
    sales?: number
    cost: number | null
    share: number
    excluded: "above_price" | "not_selling" | "no_cost" | null
}

interface TradeUnitLine {
    code: string
    quantity: number
    weight?: "product" | "master_shop" | "equal" | null
    disagree: boolean
    cost: number | null
    organisations: OrganisationLine[]
}

const props = defineProps<{
    breakdown: { flagged: boolean, above_price?: boolean, trade_units: TradeUnitLine[] } | null
    rate: number | null
    currencyCode: string
    price: number | string | null
    productCode?: string
}>()

const emit = defineEmits<{
    askToFix: [task: CostFixTask]
}>()

const locale = useLocaleStore()

const money = (value: number | null) => value === null || !props.rate ? "-" : locale.currencyFormat(props.currencyCode, value * props.rate)

const priceValue = computed(() => Number(props.price ?? 0) || null)

const margin = (cost: number | null) => {
    if (cost === null || !props.rate || !priceValue.value) {
        return null
    }
    return Math.round((priceValue.value - cost * props.rate) / priceValue.value * 100)
}

const sourceLabel = (line: OrganisationLine) => ({
    fifo: ctrans("FIFO"),
    lpp: ctrans("Last purchase"),
    supplier: ctrans("Supplier now"),
    production: ctrans("Production cost"),
}[line.source ?? ""] ?? "-")

const excludedLabel = (line: OrganisationLine) => ({
    above_price: ctrans("Left out"),
    not_selling: ctrans("Does not sell here"),
    no_cost: ctrans("No cost"),
}[line.excluded ?? ""] ?? "")

const total = computed(() => {
    const units = props.breakdown?.trade_units ?? []
    return units.some(unit => unit.cost !== null) ? units.reduce((sum, unit) => sum + (unit.cost ?? 0), 0) : null
})

// The same organisations and shares, priced on one kind of value only; an organisation without that value is left out and the shares re-spread
const alternative = (key: "fifo" | "lpp" | "supplier") => {
    let sum = 0
    for (const unit of props.breakdown?.trade_units ?? []) {
        const counted = unit.organisations.filter(line => line.excluded === null && line[key] !== null)
        const shares = counted.reduce((acc, line) => acc + line.share, 0)
        if (!counted.length || !shares) {
            return null
        }
        sum += counted.reduce((acc, line) => acc + (line[key] as number) * line.share, 0) / shares
    }
    return sum
}

const alternatives = computed(() => ([
    { key: "fifo", label: ctrans("FIFO (stock on hand)") },
    { key: "lpp", label: ctrans("Last purchase") },
    { key: "supplier", label: ctrans("Supplier now (no freight or duty)") },
] as const).map(item => ({ ...item, cost: alternative(item.key) })))

const canAskToFix = (unit: TradeUnitLine, line: OrganisationLine) => Boolean(line.org_stock_id) && (line.excluded === "above_price" || (unit.disagree && line.excluded === null))

const askingFor = ref<number | null>(null)

// HELP-5221: a task to whoever is most likely to fix this organisation's SKO, with the figures that show what is wrong
const askToFix = async (unit: TradeUnitLine, line: OrganisationLine) => {
    askingFor.value = line.org_stock_id ?? null
    try {
        const { data } = await axios.get(route("grp.json.org_stock.packing_fixer", { orgStock: line.org_stock_id }))
        const others = unit.organisations
            .filter(other => other !== line && other.excluded === null)
            .map(other => `${other.organisation} ${money(other.cost)}`)
            .join(", ")
        const sko = line.org_stock ?? unit.code
        const product = props.productCode ?? unit.code
        const cost = money(line.cost ?? line.fifo ?? line.lpp ?? line.supplier)
        const price = priceValue.value ? String(locale.currencyFormat(props.currencyCode, priceValue.value)) : "-"
        const description = [
            ctrans("In :organisation, SKO :sko costs :cost for one outer of :product (:quantity units), but the outer sells for :price.", {
                organisation: line.organisation ?? "", sko, cost, product, quantity: String(unit.quantity), price,
            }),
            others ? ctrans("Other organisations: :others.", { others }) : "",
            ctrans("Per outer: FIFO :fifo, last purchase :lpp, supplier now :supplier. Units per SKO: :packed.", {
                fifo: money(line.fifo), lpp: money(line.lpp), supplier: money(line.supplier), packed: String(line.packed_in),
            }),
            ctrans("Please check the units per SKO and the stock value of this SKO."),
            data.org_stock_url ?? "",
            data.reason ? ctrans("Suggested for you: :reason.", { reason: data.reason }) : "",
        ].filter(Boolean).join("\n\n")

        emit("askToFix", {
            subject: ctrans("Fix :sko packing in :organisation: costs :cost an outer, sells for :price", { sko, organisation: line.organisation ?? "", cost, price }),
            description,
            department: data.assignee ? null : data.department,
            assignee: data.assignee,
            orgStockId: line.org_stock_id as number,
        })
    } finally {
        askingFor.value = null
    }
}

const linkClass = "underline decoration-dotted decoration-gray-400 underline-offset-2 hover:decoration-solid"
const costSourceUrl = (line: OrganisationLine, target: "sko" | "fifo" | "last_purchase" | "supplier") => route("grp.json.org_stock.cost_source", { orgStock: line.org_stock_id, target })

const shareNote = computed(() => ({
    product: ctrans("Share = sales of this product to outside customers, last 12 months"),
    master_shop: ctrans("Few sales of this product: share = all sales to outside customers, last 12 months"),
    equal: ctrans("No sales to outside customers: plain average"),
}[props.breakdown?.trade_units.find(unit => unit.weight)?.weight ?? ""] ?? ""))

const isBundle = computed(() => (props.breakdown?.trade_units.length ?? 0) > 1)
const unitHasIssue = (unit: TradeUnitLine) => unit.disagree || unit.organisations.some(line => line.excluded === "above_price")
const hasLeftOut = computed(() => (props.breakdown?.trade_units ?? []).some(unit => unit.organisations.some(line => line.excluded === "above_price")))
const hasDisagree = computed(() => (props.breakdown?.trade_units ?? []).some(unit => unit.disagree))

// Bundles list one line per part; only the parts with something wrong open their organisations
const expandedUnits = ref(new Set<string>((props.breakdown?.trade_units ?? []).filter(unitHasIssue).map(unit => unit.code)))
const toggleUnit = (code: string) => {
    const next = new Set(expandedUnits.value)
    next.has(code) ? next.delete(code) : next.add(code)
    expandedUnits.value = next
}
</script>

<template>
    <div v-if="breakdown">
        <div class="select-text text-sm text-gray-700">
            <div class="flex items-baseline gap-x-6 whitespace-nowrap">
                <span>{{ ctrans("Cost price") }} <span class="font-semibold tabular-nums">{{ money(total) }}</span></span>
                <span v-if="priceValue">{{ ctrans("Price") }} <span class="font-semibold tabular-nums">{{ locale.currencyFormat(currencyCode, priceValue) }}</span></span>
                <span v-if="margin(total) !== null">{{ ctrans("Margin") }} <span class="font-semibold tabular-nums">{{ margin(total) }}%</span></span>
            </div>

            <div v-if="breakdown.above_price" class="mt-1 text-xs text-amber-600">{{ ctrans("Every organisation costs it at or above the price: check the packing") }}</div>

            <div class="mt-3 max-h-[70vh] overflow-y-auto">
                <div v-for="unit in breakdown.trade_units" :key="unit.code" :class="isBundle ? 'border-t border-gray-100 py-1' : ''">
                    <button
                        v-if="isBundle"
                        type="button"
                        class="flex w-[58rem] items-center gap-x-3 whitespace-nowrap py-0.5 text-left tabular-nums hover:bg-gray-50"
                        @click="toggleUnit(unit.code)"
                    >
                        <FontAwesomeIcon :icon="expandedUnits.has(unit.code) ? faChevronDown : faChevronRight" class="w-3 text-gray-400" fixed-width aria-hidden="true" />
                        <span class="w-48 font-medium">{{ unit.code }} <span class="font-normal text-gray-400">×{{ locale.number(unit.quantity) }}</span></span>
                        <span class="w-24 text-right">{{ money(unit.cost) }}</span>
                        <span class="w-16 text-right text-gray-400">{{ unit.cost !== null && total ? Math.round(unit.cost / total * 100) + "%" : "-" }}</span>
                        <FontAwesomeIcon v-if="unitHasIssue(unit)" :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
                    </button>
                    <div v-else-if="unit.quantity !== 1" class="mb-1 whitespace-nowrap text-xs font-semibold text-gray-500">{{ unit.code }} ×{{ locale.number(unit.quantity) }}</div>
                    <div v-if="!isBundle || expandedUnits.has(unit.code)" :class="isBundle ? 'mb-2 ml-6' : ''">
                    <table class="w-[58rem] table-fixed">
                        <thead>
                            <tr class="whitespace-nowrap text-xs text-gray-400">
                                <th class="w-52 py-1 pr-4 text-left font-normal">{{ ctrans("Organisation") }}</th>
                                <th class="w-20 py-1 pr-4 text-right font-normal">{{ ctrans("Stock") }}</th>
                                <th class="w-28 py-1 pr-4 text-right font-normal">{{ ctrans("Outside sales") }}</th>
                                <th class="w-16 py-1 pr-4 text-right font-normal">{{ ctrans("Share") }}</th>
                                <th class="w-36 py-1 pr-4 text-left font-normal">{{ ctrans("Used") }}</th>
                                <th class="w-24 py-1 pr-4 text-right font-normal">{{ ctrans("FIFO") }}</th>
                                <th class="w-28 py-1 pr-4 text-right font-normal">{{ ctrans("Last purchase") }}</th>
                                <th class="w-28 py-1 text-right font-normal">{{ ctrans("Supplier now") }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="line in unit.organisations"
                                :key="`${line.organisation}-${line.org_stock}`"
                                class="whitespace-nowrap border-t border-gray-100 tabular-nums"
                                :class="line.excluded ? 'text-gray-400' : ''"
                            >
                                <td class="py-1 pr-4">
                                    <span class="font-medium">{{ line.organisation }}</span>
                                    <span v-if="line.org_stock !== unit.code" class="ml-1 text-xs text-amber-600">{{ line.org_stock }}</span>
                                    <button
                                        v-if="canAskToFix(unit, line)"
                                        type="button"
                                        class="ml-2 rounded border border-gray-300 px-1.5 text-xs text-gray-600 hover:bg-gray-100"
                                        :disabled="askingFor !== null"
                                        @click="askToFix(unit, line)"
                                    >
                                        {{ askingFor === line.org_stock_id ? "…" : ctrans("Ask to fix") }}
                                    </button>
                                </td>
                                <td class="py-1 pr-4 text-right">
                                    <a v-if="line.org_stock_id" :href="costSourceUrl(line, 'sko')" target="_blank" :class="linkClass">{{ locale.number(line.available) }}</a>
                                    <span v-else>{{ locale.number(line.available) }}</span>
                                </td>
                                <td class="py-1 pr-4 text-right">{{ money(line.sales ?? null) }}</td>
                                <td class="py-1 pr-4 text-right">{{ line.excluded ? "-" : Math.round(line.share * 100) + "%" }}</td>
                                <td class="py-1 pr-4">
                                    <span v-if="!line.excluded">{{ sourceLabel(line) }} <span class="font-semibold">{{ money(line.cost) }}</span></span>
                                    <span v-else :class="line.excluded === 'above_price' ? 'text-amber-600' : ''">{{ excludedLabel(line) }}</span>
                                </td>
                                <td class="py-1 pr-4 text-right" :class="!line.excluded && line.source === 'fifo' ? 'font-semibold' : ''">
                                    <a v-if="line.org_stock_id && line.fifo !== null" :href="costSourceUrl(line, 'fifo')" target="_blank" :class="linkClass">{{ money(line.fifo) }}</a>
                                    <span v-else>{{ money(line.fifo) }}</span>
                                </td>
                                <td class="py-1 pr-4 text-right" :class="!line.excluded && line.source === 'lpp' ? 'font-semibold' : ''">
                                    <a v-if="line.org_stock_id && line.lpp !== null" :href="costSourceUrl(line, 'last_purchase')" target="_blank" :class="linkClass">{{ money(line.lpp) }}</a>
                                    <span v-else>{{ money(line.lpp) }}</span>
                                </td>
                                <td class="py-1 text-right" :class="!line.excluded && line.source === 'supplier' ? 'font-semibold' : ''">
                                    <a v-if="line.org_stock_id && line.supplier !== null" :href="costSourceUrl(line, 'supplier')" target="_blank" :class="linkClass">{{ money(line.supplier) }}</a>
                                    <span v-else>{{ money(line.supplier) }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                </div>
            </div>

            <div v-if="hasLeftOut" class="mt-2 text-xs text-amber-600">
                {{ ctrans("Left out: above the price and over 3x the cheapest organisation, so its packing is likely set up wrong") }}
            </div>
            <div v-if="hasDisagree" class="mt-1 text-xs text-amber-600">
                {{ ctrans("Organisations over 3x apart: one of them likely has the packing wrong") }}
            </div>
            <div class="mt-1 text-xs text-gray-400">
                {{ shareNote }}
            </div>

            <div class="mt-3 border-t border-gray-200 pt-2">
                <div class="mb-1 text-xs font-semibold text-gray-500">{{ ctrans("If every organisation were costed on:") }}</div>
                <div v-for="item in alternatives" :key="item.key" class="flex justify-between gap-x-6 whitespace-nowrap tabular-nums">
                    <span class="text-gray-500">{{ item.label }}</span>
                    <span>
                        {{ money(item.cost) }}
                        <span v-if="margin(item.cost) !== null" class="ml-2 text-gray-400">{{ margin(item.cost) }}%</span>
                    </span>
                </div>
                <div class="mt-1 text-xs text-gray-400">{{ ctrans("FIFO: what the stock on hand cost, with freight and duty. Supplier now: today's price, without them.") }}</div>
            </div>
        </div>
    </div>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Link } from "@inertiajs/vue3"
import HoverPopover from "@/Components/Utils/HoverPopover.vue"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faFrown, faMeh, faSmile } from "@fal"

// HELP-5221: what others sell the same item for, per unit in group currency. Wholesalers compare with our price and
// shops selling to consumers with our RRP, so the two are never mixed in one range.
interface CompetitorPrice {
    competitor: string
    competitor_slug: string
    retail: boolean
    price: number | null
    difference: number | null
    url: string | null
}

const props = defineProps<{
    prices: CompetitorPrice[]
    currencyCode: string
    competitorsUrl: string
    ourPrice?: number | null
    ourRrp?: number | null
}>()

const formatPerUnit = (value: number) =>
    new Intl.NumberFormat(undefined, { style: "currency", currency: props.currencyCode, minimumFractionDigits: 4, maximumFractionDigits: 4 }).format(value)

// How far our price (or RRP) is from each competitor's, from our side: + means we are dearer. Each competitor is compared
// in its own currency against our list price there, as the competitors tab does, so no exchange rate moves it.
const ourVersus = (price: CompetitorPrice): number | null =>
    price.difference === null ? null : Math.round((1 / (1 + price.difference / 100) - 1) * 100)

const ranges = computed(() => ([
    { key: "wholesale", label: ctrans("Wholesale price"), shortLabel: ctrans("wholesale"), ourLabel: ctrans("ours"), ours: props.ourPrice ?? null, retail: false },
    { key: "retail", label: ctrans("Retail price"), shortLabel: ctrans("retail"), ourLabel: ctrans("our RRP"), ours: props.ourRrp ?? null, retail: true },
] as const).map(range => {
    const rows = props.prices.filter(price => price.retail === range.retail && price.price !== null)
    const prices = rows.map(price => price.price as number)
    const versus = rows.map(ourVersus).filter((value): value is number => value !== null)
    const versusAverage = versus.length ? Math.round(versus.reduce((sum, value) => sum + value, 0) / versus.length) : null
    const position = !versus.length ? null
        : versus.every(value => value > 0) ? ctrans("dearest") : versus.every(value => value < 0) ? ctrans("cheapest") : null
    return { ...range, count: prices.length, min: prices.length ? Math.min(...prices) : null, max: prices.length ? Math.max(...prices) : null, versusAverage, position }
}).filter(range => range.count > 0))
</script>

<template>
    <HoverPopover v-if="ranges.length" class="ml-auto block w-fit">
        <div class="space-y-0.5 text-right text-xs tabular-nums text-gray-500">
            <div v-for="(range, index) in ranges" :key="range.key" class="whitespace-nowrap">
                <div><span v-if="index === 0" class="font-semibold">{{ ctrans("Competition") }} · </span><span class="text-gray-400">{{ range.shortLabel }} {{ range.count }}</span></div>
                <div>
                    <span class="font-mono text-[11px] underline decoration-dotted decoration-gray-400 underline-offset-2">{{ formatPerUnit(range.min!) }}<template v-if="range.max !== range.min">–{{ formatPerUnit(range.max!) }}</template></span><span class="text-gray-400">/{{ ctrans('u') }}</span>
                    <span v-if="range.versusAverage !== null" class="ml-1.5" :class="range.versusAverage > 0 ? 'text-red-500' : range.versusAverage < 0 ? 'text-green-600' : 'text-gray-400'">
                        <FontAwesomeIcon :icon="range.versusAverage > 0 ? faFrown : range.versusAverage < 0 ? faSmile : faMeh" class="mr-0.5" fixed-width aria-hidden="true" />{{ range.versusAverage > 0 ? '+' : '' }}{{ range.versusAverage }}%
                    </span>
                </div>
            </div>
        </div>

        <template #content>
            <div class="select-text text-sm text-gray-700">
                <div class="mb-2 text-xs font-semibold text-gray-500">{{ ctrans("What others sell the same item for, per unit") }}</div>
                <div v-for="range in ranges" :key="range.key" class="mb-2 text-xs text-gray-500">
                    {{ range.label }}: {{ formatPerUnit(range.min!) }}<template v-if="range.max !== range.min">–{{ formatPerUnit(range.max!) }}</template>/{{ ctrans('u') }}
                    <template v-if="range.ours"> · {{ range.ourLabel }} {{ formatPerUnit(range.ours) }}/{{ ctrans('u') }}</template>
                    <span v-if="range.versusAverage !== null" class="ml-1" :class="range.versusAverage > 0 ? 'text-red-500' : range.versusAverage < 0 ? 'text-green-600' : ''"><FontAwesomeIcon :icon="range.versusAverage > 0 ? faFrown : range.versusAverage < 0 ? faSmile : faMeh" class="mr-0.5" fixed-width aria-hidden="true" />{{ range.versusAverage > 0 ? '+' : '' }}{{ range.versusAverage }}% {{ ctrans('vs avg') }}<template v-if="range.position"> · {{ range.position }}</template></span>
                </div>
                <table class="w-full">
                    <thead>
                        <tr class="whitespace-nowrap text-xs text-gray-400">
                            <th class="py-1 pr-4 text-left font-normal">{{ ctrans("Competitor") }}</th>
                            <th class="py-1 pr-4 text-left font-normal">{{ ctrans("Sells") }}</th>
                            <th class="py-1 pr-4 text-right font-normal">{{ ctrans("Per unit") }}</th>
                            <th class="py-1 text-right font-normal">{{ ctrans("Ours vs them") }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(price, index) in prices" :key="index" class="whitespace-nowrap border-t border-gray-100 tabular-nums">
                            <td class="py-1 pr-4">
                                <a v-if="price.url" :href="price.url" target="_blank" rel="noopener" class="underline decoration-dotted decoration-gray-400 underline-offset-2 hover:decoration-solid">{{ price.competitor }}</a>
                                <span v-else>{{ price.competitor }}</span>
                            </td>
                            <td class="py-1 pr-4 text-xs text-gray-500">{{ price.retail ? ctrans("Retail") : ctrans("Wholesale") }}</td>
                            <td class="py-1 pr-4 text-right font-mono text-[13px]">{{ price.price === null ? "-" : formatPerUnit(price.price) }}</td>
                            <td class="py-1 text-right text-xs" :class="(ourVersus(price) ?? 0) > 0 ? 'text-red-500' : (ourVersus(price) ?? 0) < 0 ? 'text-green-600' : 'text-gray-400'">
                                <template v-if="ourVersus(price) !== null">{{ ourVersus(price)! > 0 ? "+" : "" }}{{ ourVersus(price) }}%</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="mt-2 flex justify-between gap-6 text-xs text-gray-400">
                    <span>{{ ctrans("+ means we are dearer. Wholesale against our price, retail against our RRP") }}</span>
                    <Link :href="competitorsUrl" class="whitespace-nowrap underline decoration-dotted underline-offset-2 hover:text-gray-600">{{ ctrans("All competitors") }}</Link>
                </div>
            </div>
        </template>
    </HoverPopover>
</template>

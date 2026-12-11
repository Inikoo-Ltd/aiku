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
}>()

const formatPerUnit = (value: number) =>
    new Intl.NumberFormat(undefined, { style: "currency", currency: props.currencyCode, minimumFractionDigits: 4, maximumFractionDigits: 4 }).format(value)

const ranges = computed(() => ([
    { key: "wholesale", label: ctrans("Wholesale"), retail: false },
    { key: "retail", label: ctrans("Retail"), retail: true },
] as const).map(range => {
    const prices = props.prices.filter(price => price.retail === range.retail && price.price !== null).map(price => price.price as number)
    return { ...range, count: prices.length, min: prices.length ? Math.min(...prices) : null, max: prices.length ? Math.max(...prices) : null }
}).filter(range => range.count > 0))
</script>

<template>
    <HoverPopover v-if="ranges.length" class="ml-auto block w-fit">
        <div class="space-y-0.5 text-right text-xs tabular-nums text-gray-500">
            <div v-for="range in ranges" :key="range.key" class="whitespace-nowrap">
                <div class="text-gray-400">{{ range.label }} · {{ range.count }}</div>
                <div class="font-mono text-[11px] underline decoration-dotted decoration-gray-400 underline-offset-2">
                    {{ formatPerUnit(range.min!) }}<template v-if="range.max !== range.min">–{{ formatPerUnit(range.max!) }}</template>
                </div>
            </div>
        </div>

        <template #content>
            <div class="select-text text-sm text-gray-700">
                <div class="mb-2 text-xs font-semibold text-gray-500">{{ ctrans("What others sell the same item for, per unit") }}</div>
                <table class="w-full">
                    <thead>
                        <tr class="whitespace-nowrap text-xs text-gray-400">
                            <th class="py-1 pr-4 text-left font-normal">{{ ctrans("Competitor") }}</th>
                            <th class="py-1 pr-4 text-left font-normal">{{ ctrans("Sells") }}</th>
                            <th class="py-1 pr-4 text-right font-normal">{{ ctrans("Per unit") }}</th>
                            <th class="py-1 text-right font-normal">{{ ctrans("vs ours") }}</th>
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
                            <td class="py-1 text-right text-xs" :class="(price.difference ?? 0) < 0 ? 'text-red-500' : 'text-green-600'">
                                <template v-if="price.difference !== null">{{ price.difference > 0 ? "+" : "" }}{{ price.difference }}%</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div class="mt-2 flex justify-between gap-6 text-xs text-gray-400">
                    <span>{{ ctrans("vs ours: wholesale against our price, retail against our RRP") }}</span>
                    <Link :href="competitorsUrl" class="whitespace-nowrap underline decoration-dotted underline-offset-2 hover:text-gray-600">{{ ctrans("All competitors") }}</Link>
                </div>
            </div>
        </template>
    </HoverPopover>
</template>

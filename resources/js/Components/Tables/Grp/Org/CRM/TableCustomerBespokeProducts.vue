<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 08 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref } from "vue"
import { Link } from "@inertiajs/vue3"
import Popover from "@/Components/Utils/AnchoredPopover.vue"
import Table from "@/Components/Table/Table.vue"
import { RouteParams } from "@/types/route-params"
import { useLocaleStore } from "@/Stores/locale"
import { ctrans } from "@/Composables/useTrans"

interface BespokeProduct {
    slug: string
    code: string
    name: string
    currency_code: string
    price: number
    quantity_sold: number | null
    average_price: number | null
    is_made: boolean | null
    cost: number | null
    cost_gaps: string[]
    cost_breakdown: { materials: number, labour: number, steps: { name: string, cost: number | null }[], paid_days: number } | null
    margin: number | null
}

defineProps<{
    data: object
    tab?: string
}>()

const locale = useLocaleStore()
const money = (product: BespokeProduct, amount: number | null) => amount === null ? "-" : locale.currencyFormatUnitCost(product.currency_code, amount)
const percentage = (margin: number) => `${(margin * 100).toFixed(1)}%`

const costPopover = ref<InstanceType<typeof Popover> | null>(null)
const costProduct = ref<BespokeProduct | null>(null)
const showCost = (event: Event, product: BespokeProduct) => {
    costProduct.value = product
    costPopover.value?.show(event)
}
const hideCost = () => costPopover.value?.hide()

function productRoute(product: { slug: string }) {
    return route("grp.org.shops.show.catalogue.products.all_products.show", [
        (route().params as RouteParams).organisation,
        (route().params as RouteParams).shop,
        product.slug,
    ])
}
</script>

<template>
    <div>
        <Table :resource="data" :name="tab" class="mt-5">
            <template #cell(code)="{ item: product }">
                <Link :href="productRoute(product)" class="primaryLink whitespace-nowrap">
                    {{ product.code }}
                </Link>
            </template>
            <template #cell(quantity_sold)="{ item: product }">
                <span class="tabular-nums">{{ product.quantity_sold === null ? "-" : locale.number(product.quantity_sold) }}</span>
            </template>
            <template #cell(price)="{ item: product }">
                <span class="whitespace-nowrap tabular-nums">{{ money(product, product.price) }}</span>
            </template>
            <template #cell(average_price)="{ item: product }">
                <span class="whitespace-nowrap tabular-nums">{{ money(product, product.average_price) }}</span>
            </template>
            <template #cell(cost)="{ item: product }">
                <span
                    v-if="product.cost_breakdown"
                    class="cursor-default whitespace-nowrap tabular-nums"
                    :class="product.cost === null ? 'text-sm font-medium text-amber-700' : ''"
                    @mouseenter="showCost($event, product)"
                    @mouseleave="hideCost">
                    {{ product.cost === null ? ctrans("Recipe incomplete") : money(product, product.cost) }}
                </span>
                <span v-else class="whitespace-nowrap text-xs text-gray-400">{{ product.is_made ? "-" : ctrans("No recipe linked") }}</span>
            </template>
            <template #cell(margin)="{ item: product }">
                <span v-if="product.margin !== null" class="tabular-nums" :class="product.margin < 0 ? 'text-red-600' : ''">{{ percentage(product.margin) }}</span>
                <span v-else class="text-gray-400">-</span>
            </template>
        </Table>

        <Popover ref="costPopover">
            <div v-if="costProduct?.cost_breakdown" class="w-80 text-sm text-gray-700">
                <div class="mb-2 font-semibold text-gray-900">{{ costProduct.code }} · {{ ctrans("Cost to make") }}</div>
                <dl class="space-y-1">
                    <div class="flex justify-between gap-4">
                        <dt>{{ ctrans("Materials") }}</dt>
                        <dd class="tabular-nums">{{ money(costProduct, costProduct.cost_breakdown.materials) }}</dd>
                    </div>
                    <div v-for="step in costProduct.cost_breakdown.steps" :key="step.name" class="flex justify-between gap-4 pl-3 text-gray-500">
                        <dt>{{ step.name }}</dt>
                        <dd class="tabular-nums">{{ money(costProduct, step.cost) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt>{{ ctrans("Labour, as paid") }}</dt>
                        <dd class="tabular-nums">{{ money(costProduct, costProduct.cost_breakdown.labour) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 border-t border-gray-200 pt-1 font-semibold text-gray-900">
                        <dt>{{ ctrans("Cost to make") }}</dt>
                        <dd class="tabular-nums">{{ money(costProduct, costProduct.cost) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4 pt-2">
                        <dt>{{ costProduct.average_price === null ? ctrans("Price") : ctrans("Invoiced price") }}</dt>
                        <dd class="tabular-nums">{{ money(costProduct, costProduct.average_price ?? costProduct.price) }}</dd>
                    </div>
                    <div class="flex justify-between gap-4">
                        <dt>{{ ctrans("Profit margin") }}</dt>
                        <dd class="tabular-nums">{{ costProduct.margin === null ? "-" : percentage(costProduct.margin) }}</dd>
                    </div>
                </dl>
                <ul v-if="costProduct.cost_gaps.length" class="mt-2 rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs text-amber-800">
                    <li class="font-medium">{{ ctrans("No total until the recipe is complete") }}</li>
                    <li v-for="gap in costProduct.cost_gaps" :key="gap">{{ gap }}</li>
                </ul>
                <p class="mt-2 text-xs text-gray-500">{{ ctrans("Labour is real data: what the tablets recorded as paid on this product in the last :days days. Materials are the recipe at today's cost. Before overheads.", { days: costProduct.cost_breakdown.paid_days }) }}</p>
            </div>
        </Popover>
    </div>
</template>

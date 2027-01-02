<script setup lang='ts'>
import Button from '@/Components/Elements/Buttons/Button.vue'
import IndicativePrice from '@/Components/Utils/IndicativePrice.vue'
import NumberWithButtonSave from '@/Components/NumberWithButtonSave.vue'
import Table from '@/Components/Table/Table.vue'
import Tag from '@/Components/Tag.vue'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { routeType } from '@/types/route'
import { Table as TableTS } from '@/types/Table'
import { Link } from '@inertiajs/vue3'
import { ctrans } from '@/Composables/useTrans'
import { useBasketLines } from '@/Composables/useBasketLines'
import { inject } from 'vue'

defineProps<{
    data: any[] | TableTS
    tab: string
    updateRoute: routeType
    state?: string
    readonly?: boolean
}>()


const locale = inject('locale', retinaLayoutStructure)


function productRoute(product) {
    if (product.product_slug) {
        return route(
            'retina.catalogue.products.show',
            [product.product_slug])
    }else{
        return ''
    }
}



const { changeQuantity, removeLine, errorOf, isSaving, isRemoving, quantityFieldKey } = useBasketLines<any>(['transactions', 'box_stats', 'total_to_pay', 'balance', 'stock_issues'])
</script>

<template>
    <div class="overflow-x-auto">
        <Table :resource="data" :name="tab">
            <!-- Column: Code -->
            <template #cell(asset_code)="{ item }">
                <Link :href="productRoute(item)" class="primaryLink">
                {{ item.asset_code }}
                </Link>
            </template>

            <!-- Column: Net -->
            <template #cell(asset_name)="{ item }">
                <div>
                    <div>{{ item.asset_name }}</div>
                    <div v-if="typeof item.available_quantity !== 'undefined' && item.available_quantity < 1">
                        <Tag :label="ctrans('Out of stock')" no-hover-color :theme="7" size="xxs" />
                    </div>
                    <div v-else class="text-gray-500 italic text-xs">
                        {{ ctrans("Stock: :count available", { count: locale.number(item.available_quantity || 0) }) }}
                    </div>

                </div>
            </template>

            <template #cell(price)="{ item }">
                <IndicativePrice charged :currency="item.currency_code" :amount="item.price" />
            </template>

            <template #cell(net_amount)="{ item }">
                <IndicativePrice charged :currency="item.currency_code" :amount="item.net_amount" />
            </template>

            <template #footerRows-cell(price)="{ item }">
                <IndicativePrice charged :currency="item.currency_code" :amount="item.price ?? item.gross_amount" />
            </template>

            <template #footerRows-cell(net_amount)="{ item }">
                <IndicativePrice charged :currency="item.currency_code" :amount="item.net_amount" />
            </template>

            <!-- Column: Quantity -->
            <template #cell(quantity_ordered)="{ item }">
                <div class="flex items-center justify-end">
                    <div v-if="state === 'creating' || state === 'xsubmitted'" class="w-fit">
                        <NumberWithButtonSave
                            :key="quantityFieldKey(item)"
                            :modelValue="item.quantity_ordered"
                            @update:modelValue="(value: number) => changeQuantity(item, value)"
                            :routeSubmit="item.updateRoute"
                            :bindToTarget="{ min: 0 }"
                            isWithRefreshModel
                            keySubmit="quantity_ordered"
                            :isLoading="isSaving(item)" :readonly="readonly"
                            noUndoButton
                            noSaveButton
                            :max="item.available_quantity"
                        />
                        <p v-if="errorOf(item)" role="alert" class="mt-1 w-0 min-w-full whitespace-normal text-right text-xs text-red-500">{{ errorOf(item) }}</p>
                    </div>

                    <div v-else>
                        {{
                            Number.isInteger(Number(item.quantity_ordered)) &&
                                String(item.quantity_ordered).match(/^\d+(\.0+)?$/)
                                ? parseInt(item.quantity_ordered)
                                : parseFloat(item.quantity_ordered)
                        }}
                    </div>


                </div>

            </template>

            <!-- Column: Action -->
            <template #cell(actions)="{ item }">
                <div class="flex gap-2">
                    <Button v-if="!readonly && (state === 'creating' || state === 'xsubmitted')" :tooltip="ctrans('Unselect this product')" icon="fal fa-times" type="negative" size="xs"
                        :loading="isRemoving(item)" @click="removeLine(item)" />
                </div>
            </template>
        </Table>
    </div>
</template>
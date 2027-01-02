<script setup lang='ts'>
import Button from '@/Components/Elements/Buttons/Button.vue'
import IndicativePrice from '@/Components/Utils/IndicativePrice.vue'
import NumberWithButtonSave from '@/Components/NumberWithButtonSave.vue'
import Table from '@/Components/Table/Table.vue'
import Tag from '@/Components/Tag.vue'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { routeType } from '@/types/route'
import { Table as TableTS } from '@/types/Table'
import { Link, router } from '@inertiajs/vue3'
import { notify } from '@kyvg/vue3-notification'
import { ctrans } from '@/Composables/useTrans'
import { debounce, memoize } from 'lodash-es'
import { inject, reactive, ref } from 'vue'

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



// Section: Quantity
const isLoading = ref<string | boolean>(false)
const basketProps = ['transactions', 'box_stats', 'total_to_pay', 'balance', 'stock_issues']
const unsavedQuantityCount = reactive<Record<number, number>>({})
const isConnectionLost = reactive<Record<number, boolean>>({})

const onConnectionLost = (idTransaction: number): boolean => {
    unsavedQuantityCount[idTransaction] = (unsavedQuantityCount[idTransaction] ?? 0) + 1
    isConnectionLost[idTransaction] = true
    router.reload({ only: basketProps, onNetworkError: () => false })

    return false
}

const onUpdateQuantity = (routeUpdate: routeType, idTransaction: number, value: number) => {
    router.patch(
        route(routeUpdate.name, routeUpdate.parameters),
        {
            quantity_ordered: Number(value)
        },
        {
            onError: (e: any) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: e.message,
                    type: "error",
                })
            },
            onNetworkError: () => onConnectionLost(idTransaction),
            onStart: () => {
                isLoading.value = 'quantity' + idTransaction
                isConnectionLost[idTransaction] = false
            },
            onFinish: () => isLoading.value = false,
            only: basketProps,
            preserveScroll: true,
        }
    )
}


const quantityUpdaterOfLine = memoize((_lineId: number) => debounce(
    (item: any, value: number) => {
        onUpdateQuantity(item.updateRoute, item.id, value)
    },
    500
))

const debounceUpdateQuantity = (item: any, value: number) => quantityUpdaterOfLine(item.id)(item, value)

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
                            :key="`${item.id}-${unsavedQuantityCount[item.id] ?? 0}`"
                            :modelValue="item.quantity_ordered"
                            @update:modelValue="(value: number) => debounceUpdateQuantity(item, value)"
                            :routeSubmit="item.updateRoute"
                            :bindToTarget="{ min: 0 }"
                            isWithRefreshModel
                            keySubmit="quantity_ordered"
                            :isLoading="isLoading === 'quantity' + item.id" :readonly="readonly"
                            noUndoButton
                            noSaveButton
                            :max="item.available_quantity"
                        />
                        <p v-if="isConnectionLost[item.id]" role="alert" class="mt-1 w-0 min-w-full whitespace-normal text-right text-xs text-red-500">
                            {{ ctrans("Failed to update product quantity in basket") }}
                        </p>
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
                    <Link v-if="state === 'creating' || state === 'xsubmitted'"
                        :href="route(item.deleteRoute.name, item.deleteRoute.parameters)" as="button"
                        :method="item.deleteRoute.method" @start="() => { isLoading = 'unselect' + item.id; isConnectionLost[item.id] = false }"
                        @finish="() => isLoading = false" :onNetworkError="() => onConnectionLost(item.id)" v-tooltip="ctrans('Unselect this product')" :preserveScroll="true">
                    <Button v-if="!readonly" icon="fal fa-times" type="negative" size="xs"
                        :loading="isLoading === 'unselect' + item.id" />
                    </Link>
                </div>
            </template>
        </Table>
    </div>
</template>
<script setup lang='ts'>

import Table from '@/Components/Table/Table.vue'
import { inject, provide } from 'vue'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import Button from '@/Components/Elements/Buttons/Button.vue'
import { routeType } from '@/types/route'
import { ref, toRaw } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import { ctrans } from '@/Composables/useTrans'
import PureInput from '@/Components/Pure/PureInput.vue'
import InputNumber from "@/Components/Pure/InputNumber.vue"
import { get, set } from 'lodash-es'

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faSave as falSave, faExclamationCircle, faMinus, faPlus, faArrowCircleLeft, faTrash, faTrashAlt, faEmptySet, faStarChristmas } from '@fal'
import { faSave } from '@fad'
import { faArrowAltCircleLeft } from '@fas'
import { library } from '@fortawesome/fontawesome-svg-core'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import ButtonWithLink from '@/Components/Elements/Buttons/ButtonWithLink.vue'
import Tag from '@/Components/Tag.vue'
import { notify } from '@kyvg/vue3-notification'
import ActionCell from '@/Components/Segmented/InvoiceRefund/ActionCell.vue'
import { useForm } from "@inertiajs/vue3"; // Import useForm
library.add(faArrowAltCircleLeft, faSave, falSave, faExclamationCircle, faMinus, faPlus, faArrowCircleLeft)

const props = defineProps<{
    data: {}
    tab: string
    is_tax_only?: boolean
    canEdit: boolean
}>()

const locale = inject('locale', aikuLocaleStructure)
const _formCell = ref({})

// Section: update refund amount
const isLoadingQuantity = ref<number[]>([])
const onClickQuantity = (routeRefund: routeType, slugRefund: number, amount: FormData) => {
    let tempValue = toRaw(amount.refund_amount)

    const refundParam = props.is_tax_only ? {
        tax_amount: amount.refund_amount,
        amount_total: amount.refund_amount,
        is_tax_only: true as const,
    } : {
        net_amount: amount.refund_amount,
    };

    router[routeRefund.method || 'post'](
        route(
            routeRefund.name,
            routeRefund.parameters
        ),
        refundParam,
        {
            preserveScroll: true,
            onStart : () =>{
                amount.processing = true
            },
            onSuccess: () => {
                amount.defaults()
                amount.reset();
            },
            onFinish: () => {
                amount.processing = false
                const index = isLoadingQuantity.value.indexOf(slugRefund)
                if (index > -1) {
                    isLoadingQuantity.value.splice(index, 1)
                }
            },
            onError: (e) => {
                notify({
                    title: ctrans("Something went wrong"),
                    text: e.net_amount || e.message,
                    type: "error",
                })
            }
        }
    )
}

const setAllRefund = (index, value) => {
    if (_formCell.value[index])
        _formCell.value[index].form.refund_amount = value
}

const addBundleItemRefund = (item, amount: number) => {
    const formCell = _formCell.value[item.rowIndex]
    if (formCell) {
        formCell.form.refund_amount = Math.min(
            Number(item.max_refundable_amount),
            Math.round((Number(formCell.form.refund_amount || 0) + Number(amount)) * 100) / 100
        )
    }
}

const DeleteRefund = (route, index) => {
    if (_formCell.value[index]) {
        _formCell.value[index].form.refund_amount = 0
        onClickQuantity(route, route, _formCell.value[index].form)
    }
}

const itemsInProcessRef = ref(null);

const reloadForm = () => {
    if (_formCell.value) {
        for (const item in _formCell.value) {
            if (_formCell.value[item].form) {
                _formCell.value[item].form.refund_amount = props.data.data[item].max_refundable_amount
                _formCell.value[item].form.defaults();
                _formCell.value[item].form.reset();
            }
        }
    }
};



defineExpose({
    reloadForm
})

const productRoute = (item) => {
    return item.asset_id ? route('grp.majordomo.redirect_asset', [item.asset_id]) : '';
}
</script>

<template>
    <div class="h-min">
        <Table :resource="data" :name="tab">
            <template #cell(net_amount)="{ item}">
                <div class="flex flex-col items-end">
                    <!-- Net Amount (yang tersisa setelah refund) -->
                    <div v-if="!item.is_tax_only">
                        {{ locale.currencyFormat(item.currency_code, item.net_amount) }}
                    </div>
					<div v-else>
						{{ locale.currencyFormat(item.currency_code, item.tax_amount) }}
					</div>

                    <!-- Previous Refund -->
                    <small v-if="item.total_last_refund" class="text-gray-500 text-xs">
                        {{ ctrans("Previous refund") }}: {{ locale.currencyFormat(item.currency_code, item.total_last_refund) }}
                    </small>

                    <!-- Refundable Amount -->
                    <button
                        v-if="canEdit && item.total_last_refund != item.net_amount && item.net_amount - item.refund_net_amount - item.total_last_refund > 0"
                        @click="()=>setAllRefund(item.rowIndex, item.max_refundable_amount)"
                        :disabled="item.net_amount - item.refund_net_amount - item.total_last_refund <= 0"
                        class="px-2 py-1 text-xs bg-gray-300 rounded disabled:bg-gray-300 disabled:cursor-not-allowed hover:text-blue-500 disabled:hover:bg-gray-300 transition">
                        {{ ctrans("Refundable") }}: {{ locale.currencyFormat(item.currency_code, item.max_refundable_amount)}}
                    </button>
                </div>
            </template>

            <template #cell(code)="{ item }">
                <Link v-if="productRoute(item)" :href="productRoute(item)" class="whitespace-normal primaryLink">
                    {{ item.code }}
                </Link>
                <div v-else class="whitespace-normal">
                    {{ item.code }}
                </div>
            </template>

            <template #cell(name)="{ item }">
                <div class="whitespace-normal">
                    <span>{{item.name}}</span>
                    <span v-if="item.packed_in_message" class="italic opacity-80 pl-1">{{item.packed_in_message}}</span>
                    <ul v-if="item.bundle_items?.length" class="mt-1 space-y-0.5 text-xs text-gray-500">
                        <li v-for="bundleItem in item.bundle_items" :key="bundleItem.code" class="flex items-center gap-x-2">
                            <Button
                                v-if="canEdit && _formCell[item.rowIndex]"
                                @click="() => addBundleItemRefund(item, bundleItem.net_amount)"
                                v-tooltip="ctrans('Add one :code to the refund', { code: bundleItem.code })"
                                icon="fal fa-plus"
                                size="xxs"
                                type="tertiary"
                            />
                            <span class="whitespace-nowrap">{{ bundleItem.code }}</span>
                            <span>{{ bundleItem.name }}</span>
                            <span class="whitespace-nowrap">× {{ bundleItem.quantity }}</span>
                            <span class="whitespace-nowrap">{{ locale.currencyFormat(item.currency_code, bundleItem.net_amount) }}</span>
                        </li>
                    </ul>
                </div>
            </template>

            <template #cell(action)="{ item, proxyItem }">

                        <div v-if="canEdit" class="flex items-center gap-3 w-fit">
                            <ActionCell
                                v-if="Number(item.total_last_refund) < Number(item.net_amount)"
                                :ref="(e) => _formCell[item.rowIndex] = e"
                                :modelValue="get(proxyItem, ['new_refund_amount'], get(proxyItem, ['refund_net_amount'], 0))"
                                :max="item.max_refundable_amount"
                                @input="(e) => set(proxyItem, ['new_refund_amount'], e.value)"
                                @update:model-value="(e) => set(proxyItem, ['new_refund_amount'], e)"
                                :min="0"
                                placeholder="0"
                                mode="currency"
                                :currency="item.currency_code"
                                :step="item.original_item_net_price"
                                @refund="(form) => onClickQuantity(item.refund_route, item.rowIndex, form)"
                            >
                                <template #decrementicon v-if="is_tax_only">
                                    <FontAwesomeIcon :icon="faEmptySet" v-tooltip="ctrans('Set value to 0')" fixed-width/>
                                </template>
                                <template #incrementicon v-if="is_tax_only">
                                    <FontAwesomeIcon :icon="faStarChristmas" v-tooltip="ctrans('Set value to max amount')" fixed-width/>
                                </template>
                            </ActionCell>

                            <FontAwesomeIcon
                                v-if="_formCell[item.rowIndex]?.form?.refund_amount > 0"
                                @click="DeleteRefund(item.refund_route, item.rowIndex)"
                                :icon="faTrashAlt"
                                class="h-7 w-7 cursor-pointer text-red-500"
                                fixed-width aria-hidden="true"
                            />
                        </div>
            </template>
        </Table>
    </div>
</template>

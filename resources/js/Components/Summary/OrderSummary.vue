<script setup lang='ts'>
import { inject } from 'vue'
import { FieldOrderSummary } from '@/types/Pallet'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import IndicativePrice from '@/Components/Utils/IndicativePrice.vue'
import { ctrans } from '@/Composables/useTrans'

import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faQuestionCircle, faInfoCircle } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
library.add(faQuestionCircle, faInfoCircle)

const props = defineProps<{
    currency_code: string
    order_summary: FieldOrderSummary[][] | {
        [key: string]: FieldOrderSummary[]
    } | undefined
    size?: 'sm'
    indicative?: boolean
}>()

const locale = inject('locale', aikuLocaleStructure)

</script>

<template>
    <dl class="flex flex-col text-gray-500 rounded-lg" :class="size === 'sm' ? 'text-xs' : 'space-y-2'">
        <template v-for="(summaryGroup, summaryRowIndex) in order_summary" :key="'fieldSummary' + summaryRowIndex">
            <div v-if="summaryGroup.length" class="first:pt-0 pr-2 flex flex-col first:border-t-0 border-t border-gray-300 " :class="size === 'sm' ? 'gap-y-1 pt-1 pb-1.5' : 'gap-y-2 pt-2'">
                <div v-for="fieldSummary in summaryGroup" class="grid grid-cols-7 gap-x-4 items-center justify-between"
                    :style="fieldSummary.styleField"
                >
                    <slot :name="'cell_' + fieldSummary?.slot_name + '_1'" :fieldSummary="fieldSummary">
                        <dt class="col-span-3 flex flex-col">
                            <div class="flex items-center leading-none" :class="fieldSummary.label_class">
                                <span>{{ fieldSummary.label }}</span>
                                <FontAwesomeIcon v-if="fieldSummary.information_icon" :icon="fieldSummary.information_icon_button ?  fieldSummary.information_icon_button : 'fal fa-question-circle'" v-tooltip="fieldSummary.information_icon" class='ml-1 cursor-pointer text-gray-400 hover:text-gray-500' fixed-width aria-hidden='true' />
                            </div>
                            <span v-if="fieldSummary.information" v-tooltip="fieldSummary.information" class="text-xs text-gray-400 truncate">{{ fieldSummary.information }}</span>
                        </dt>
                    </slot>

                    <Transition name="spin-to-down">
                        <dd :key="fieldSummary.quantity" class="justify-self-end">{{ typeof fieldSummary.quantity === 'number' ? locale.number(fieldSummary.quantity) : null}}</dd>
                    </Transition>

                    <slot :name="'cell_' + fieldSummary?.slot_name + '_3'" :fieldSummary="fieldSummary">
                        <div class="relative col-span-3 justify-self-end flex items-center gap-x-2 font-medium overflow-hidden">
                            <span v-if="typeof fieldSummary.price_total_old === 'number'" translate="no" class="text-gray-400 line-through">
                                <IndicativePrice v-if="indicative" charged :currency="currency_code" :amount="fieldSummary.price_total_old" />
                                <template v-else>{{ locale.currencyFormat(currency_code, fieldSummary.price_total_old) }}</template>
                            </span>
                            <dd v-if="fieldSummary.is_tbc" class="italic text-gray-500">{{ ctrans('To be confirmed') }}</dd>
                            <Transition v-else name="spin-to-right">
                                <dd :key="fieldSummary.price_total" translate="no" :class="[fieldSummary.price_total_class, fieldSummary.price_total === 'free' || typeof fieldSummary.price_total_old === 'number' ? 'text-green-600' : '', fieldSummary.price_total === 'free' ? 'animate-pulse' : '']">
                                    <IndicativePrice v-if="indicative" charged :currency="currency_code" :amount="fieldSummary.price_total || 0" />
                                    <template v-else>{{ locale.currencyFormat(currency_code, fieldSummary.price_total || 0) }}</template>
                                </dd>
                            </Transition>
                        </div>
                    </slot>
                </div>
            </div>
        </template>

    </dl>
</template>

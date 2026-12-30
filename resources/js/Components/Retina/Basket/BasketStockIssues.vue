<script setup lang="ts">
import { ctransChoice, ctrans } from '@/Composables/useTrans'
import { Link, router } from '@inertiajs/vue3'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faExclamationTriangle } from '@fas'
import { faBell, faCheck, faTimes } from '@fal'
import { library } from '@fortawesome/fontawesome-svg-core'
import { inject, ref } from 'vue'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'

library.add(faExclamationTriangle, faBell, faCheck, faTimes)

export interface StockIssueLine {
    transaction_id: number
    product_id: number
    code: string
    name: string
    quantity_ordered: number
    held_quantity: number
    available_quantity: number
    has_reminder: boolean
}

export interface StockIssues {
    low_stock: StockIssueLine[]
    out_of_stock: StockIssueLine[]
}

defineProps<{
    stock_issues?: StockIssues
}>()

const emit = defineEmits<{
    backInStock: []
}>()

const locale = inject('locale', aikuLocaleStructure)

const savingReminderProductId = ref<number | null>(null)
const backInStockCode = ref<string | null>(null)

const saveReminder = (line: StockIssueLine) => {
    router.post(route('retina.models.remind_back_in_stock.store', { product: line.product_id }), {}, {
        only: ['stock_issues'],
        preserveScroll: true,
        preserveState: true,
        onStart: () => {
            savingReminderProductId.value = line.product_id
            backInStockCode.value = null
        },
        onError: () => {
            backInStockCode.value = line.code
            emit('backInStock')
        },
        onFinish: () => {
            savingReminderProductId.value = null
        },
    })
}
</script>

<template>
    <div v-if="backInStockCode" role="status" class="rounded border border-green-300 bg-green-50 text-green-800 px-4 py-3 text-sm font-semibold">
        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /> {{ ctrans('Back in stock: :codes', { codes: backInStockCode }) }}
    </div>

    <div v-if="stock_issues?.out_of_stock?.length" class="rounded border border-red-300 bg-red-50 text-red-700 px-4 py-3 text-sm space-y-1">
        <div class="font-semibold flex items-center gap-x-2">
            <FontAwesomeIcon icon="fas fa-exclamation-triangle" fixed-width aria-hidden="true" />
            {{ ctransChoice(':count product is out of stock|:count products are out of stock', stock_issues.out_of_stock.length) }}
        </div>
        <ul class="list-disc pl-5">
            <li v-for="line in stock_issues.out_of_stock" :key="line.transaction_id" class="flex flex-wrap items-center gap-x-2">
                <span><span class="font-mono text-xs">{{ line.code }}</span> {{ line.name }}, {{ ctrans(':count kept', { count: locale.number(line.held_quantity || line.quantity_ordered) }) }}</span>
                <span v-if="line.has_reminder" role="status" class="py-1 text-xs font-medium text-green-700">
                    <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" /> {{ ctrans('We will email you when it is back in stock') }}
                </span>
                <button v-else type="button" :disabled="savingReminderProductId !== null" class="py-1 underline text-xs disabled:opacity-50" @click="saveReminder(line)">
                    <LoadingIcon v-if="savingReminderProductId === line.product_id" />
                    <FontAwesomeIcon v-else icon="fal fa-bell" fixed-width aria-hidden="true" /> {{ ctrans('Notify me when back') }}
                </button>
                <Link :href="route('retina.models.transaction.delete', { transaction: line.transaction_id })" method="delete" as="button" preserve-scroll class="py-1 underline text-xs">
                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" /> {{ ctrans('Remove from basket') }}
                </Link>
            </li>
        </ul>
        <div>{{ ctrans('These items went out of stock, so their quantity is set to 0 and they are not charged. You can still place the order. If they are back in stock before you do, your quantity is put back automatically.') }}</div>
    </div>

    <div v-if="stock_issues?.low_stock?.length" class="rounded border border-amber-300 bg-amber-50 text-amber-800 px-4 py-3 text-sm space-y-1">
        <div class="font-semibold flex items-center gap-x-2">
            <FontAwesomeIcon icon="fas fa-exclamation-triangle" fixed-width aria-hidden="true" />
            {{ ctransChoice('Low stock on :count product|Low stock on :count products', stock_issues.low_stock.length) }}
        </div>
        <ul class="list-disc pl-5">
            <li v-for="line in stock_issues.low_stock" :key="line.transaction_id">
                <span class="font-mono text-xs">{{ line.code }}</span> {{ line.name }},
                {{ ctrans(':ordered ordered, :available in stock', { ordered: locale.number(line.quantity_ordered), available: locale.number(line.available_quantity) }) }}
            </li>
        </ul>
        <div>{{ ctrans('We will do our best to send everything. If we cannot, we will try to contact you to offer a replacement. Anything still missing is credited to your balance.') }}</div>
    </div>
</template>

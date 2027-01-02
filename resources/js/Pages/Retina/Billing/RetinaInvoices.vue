<script setup lang="ts">
import { Head, Link, router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import { capitalize } from "@/Composables/capitalize"
import { computed, ref, watch } from 'vue'

import { PageHeadingTypes } from '@/types/PageHeading'
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { useLocaleStore } from "@/Stores/locale"
import { RecurringBill } from "@/types/recurring_bill"
import { useFormatTime } from "@/Composables/useFormatTime"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faReceipt } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { Invoice } from "@/types/invoice"
import { ctrans } from '@/Composables/useTrans'

library.add(faReceipt)


const props = defineProps<{
    title: string,
    pageHead: PageHeadingTypes
    data: { meta?: { total: number } }
    exportMax?: number
}>()

const locale = useLocaleStore();
const startDate = ref('');
const endDate = ref('');
const numberInvoices = computed(() => props.data.meta?.total ?? 0)
const hasTooManyToExport = computed(() => !!startDate.value && !!endDate.value && !!props.exportMax && numberInvoices.value > props.exportMax)

function invoiceRoute(invoice: Invoice) {


    switch (route().current()) {
        case "retina.dropshipping.invoices.index":
            return route(
                "retina.dropshipping.invoices.show",
                [
                    invoice.slug
                ])
        case "retina.ecom.invoices.index":
            return route(
                "retina.ecom.invoices.show",
                [
                    invoice.slug
                ])
        case "retina.fulfilment.billing.invoices.index":
            return route(
                "retina.fulfilment.billing.invoices.show",
                [
                    invoice.slug
                ])
        default:
            return null
    }
}

function channelRoute(invoice: {}) {
    switch (route().current()) {
        case "retina.dropshipping.invoices.index":
            return route(
                "retina.dropshipping.customer_sales_channels.show",
                [
                    invoice.customer_sales_channel_slug
                ])
        default:
            return route(
                "retina.dropshipping.customer_sales_channels.show",
                [
                    invoice.customer_sales_channel_slug
                ])
    }
}

function invoicesRoute(name: "index" | "export") {
    switch (route().current()) {
        case "retina.ecom.invoices.index":
            return `retina.ecom.invoices.${name}`
        case "retina.fulfilment.billing.invoices.index":
            return `retina.fulfilment.billing.invoices.${name}`
        default:
            return `retina.dropshipping.invoices.${name}`
    }
}

watch([startDate, endDate], ([newStartDate, newEndDate]) => {
    router.get(route(invoicesRoute('index')), {
        startDate: newStartDate,
        endDate: newEndDate
    }, {
        preserveState: true,
        replace: true,
    })
})

const onExportPdf = () => {
    if (!startDate.value) return
    window.open(route(invoicesRoute('export'), { startDate: startDate.value, endDate: endDate.value }), '_blank')
}

</script>


<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="flex items-center gap-3 px-4 py-3">
        <input type="date" 
            v-model="startDate" 
            class="border border-gray-300 rounded px-3 py-1.5 text-sm">
        <input type="date" 
            v-model="endDate" 
            class="border border-gray-300 rounded px-3 py-1.5 text-sm">
        <Button
            :disabled="!startDate || !endDate || hasTooManyToExport"
            @click="onExportPdf"
            :label="ctrans('Export Pdf')"
            type="tertiary"
            icon="fal fa-file-pdf"
        />
        <span v-if="hasTooManyToExport" class="text-sm text-amber-600">
            {{ ctrans("Too many invoices to export (:count). Please narrow the date range (max :max).", { count: numberInvoices, max: exportMax }) }}
        </span>
    </div>
    <Table :resource="data" class="mt-5">
        <template #cell(reference)="{ item: invoice }">
            <Link :href="invoiceRoute(invoice)" class="primaryLink py-0.5">
                {{ invoice.reference }}
            </Link>
        </template>

        <template #cell(customer_sales_channel_name)="{ item: invoice }">
            <div v-if="invoice.customer_sales_channel_slug" class="flex items-center gap-2 w-7">
                <img v-tooltip="invoice.platform_name" :src="invoice.platform_image" :alt="invoice.platform_name"
                     class="w-6 h-6" />

                <Link :href="channelRoute(invoice)" class="primaryLink py-0.5">
                    {{ invoice.customer_sales_channel_name }}
                </Link>
            </div>
            <div v-else class="text-gray-500 text-sm">
                N/A
            </div>
        </template>

        <!-- Column: Date -->
        <template #cell(type)="{ item }">
            <div class="text-center">
                <FontAwesomeIcon :icon="item.type?.icon?.icon" v-tooltip="item.type?.icon?.tooltip" :class="item.type?.icon?.class" fixed-width aria-hidden="true" />
            </div>
        </template>

        <!-- Column: Date -->
        <template #cell(date)="{ item }">
            <div class="text-gray-500 text-right">
                {{ useFormatTime(item.date, { localeCode: locale.language.code, formatTime: "aiku" }) }}
            </div>
        </template>

        <!-- Column: Net -->
        <template #cell(net_amount)="{ item: invoice }">
            <div class="text-gray-500">
                {{ useLocaleStore().currencyFormat(invoice.currency_code, invoice.net_amount) }}
            </div>
        </template>

        <!-- Column: Total -->
        <template #cell(total_amount)="{ item: invoice }">
            <div :class="invoice.total_amount >= 0 ? 'text-gray-500' : 'text-red-400'">
                {{ useLocaleStore().currencyFormat(invoice.currency_code, invoice.total_amount) }}
            </div>
        </template>
    </Table>
</template>
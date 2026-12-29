<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 18 Dec 2024 01:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { Head } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Modal from "@/Components/Utils/Modal.vue"
import axios from "axios"
import { ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faFileImport, faFileExcel, faFileExport, faExclamationTriangle, faTimes } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { capitalize } from "@/Composables/capitalize"
import Button from "@/Components/Elements/Buttons/Button.vue"

library.add(faFileImport, faFileExcel, faFileExport, faExclamationTriangle, faTimes)

const exportExcel = () => {
    const params = route().params
    const queryString = new URLSearchParams(window.location.search)

    const exportParams: Record<string, string> = { ...params, type: 'xlsx' }

    if (queryString.has('between[from]')) {
        exportParams['between[from]'] = queryString.get('between[from]') as string
    }

    window.location.href = route('grp.org.reports.intrastat.imports.export-excel', exportParams)
}

const aeatErrors = ref<string[]>([])
const aeatRows = ref(0)
const aeatSummary = ref<Record<string, number>>({})
const isAeatModalOpen = ref(false)
const isAeatChecking = ref(false)

const aeatUrl = (extra: Record<string, string> = {}) => route("grp.org.reports.intrastat.imports.export-aeat", { ...route().params, ...extra })

const downloadAeat = () => {
    isAeatModalOpen.value = false
    window.location.href = aeatUrl()
}

const exportAeat = async () => {
    isAeatChecking.value = true
    try {
        const { data } = await axios.get(aeatUrl({ check: "1" }))
        aeatErrors.value = data.errors
        aeatRows.value = data.rows
        aeatSummary.value = data.summary
        if (data.errors.length) {
            isAeatModalOpen.value = true
        } else {
            downloadAeat()
        }
    } finally {
        isAeatChecking.value = false
    }
}

defineProps<{
    data: object
    title: string
    pageHead: object
    filters: {
        countries: Array<{
            id: number
            name: string
            code: string
        }>
    }
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #button>
            <div class="flex gap-2">
                <Button
                    @click="exportAeat"
                    :loading="isAeatChecking"
                    :style="'secondary'"
                    icon="fal fa-file-export"
                    :label="ctrans('Export Spain AEAT')"
                />
                <Button
                    @click="exportExcel"
                    :style="'secondary'"
                    icon="fal fa-file-excel"
                    :label="ctrans('Export Excel')"
                />
            </div>
        </template>
    </PageHeading>

    <Modal :isOpen="isAeatModalOpen" @onClose="isAeatModalOpen = false" width="w-full max-w-4xl" :isClosableInBackground="false">
        <div class="flex items-start gap-4">
            <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-red-600 text-2xl shrink-0" fixed-width aria-hidden="true" />
            <div class="min-w-0 flex-1">
                <h2 class="text-lg font-semibold text-red-700">{{ ctrans('AEAT file is not valid') }}</h2>
                <table class="mt-3 w-full text-sm">
                    <tr v-for="(count, reason) in aeatSummary" :key="reason" class="border-b border-gray-100">
                        <td v-if="aeatRows" class="w-12 py-1 pr-4 text-right font-semibold tabular-nums text-red-700">{{ count }}</td>
                        <td class="py-1 text-gray-800">{{ reason }}</td>
                    </tr>
                </table>
                <pre v-if="aeatRows" class="mt-4 max-h-64 overflow-auto rounded bg-gray-50 p-3 text-xs text-gray-800">{{ aeatErrors.join('\n') }}</pre>
                <div v-if="aeatRows" class="mt-6 flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" @click="isAeatModalOpen = false" :label="ctrans('Fix the data first')">
                        <template #icon><FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button type="primary" full @click="downloadAeat" icon="fal fa-file-export" :label="ctrans('Download without these lines')" />
                </div>
            </div>
        </div>
    </Modal>

    <!-- Table -->
    <Table :resource="data" class="mt-5">
        <template #cell(date)="{ item }">
            <span class="text-sm text-gray-900">
                {{ item.date }}
            </span>
        </template>

        <template #cell(tariff_code)="{ item }">
            <span class="font-mono text-sm text-gray-900">
                {{ item.tariff_code }}
            </span>
        </template>

        <template #cell(country)="{ item }">
            <div class="flex items-center gap-2">
                <span class="text-sm font-medium text-gray-900">
                    {{ item.country.code }}
                </span>
                <span class="text-xs text-gray-500">
                    {{ item.country.name }}
                </span>
            </div>
        </template>

        <template #cell(invoices_count)="{ item }">
            <span class="text-sm tabular-nums" :class="item.invoices_count ? 'text-gray-900' : 'text-gray-400'">
                {{ item.invoices_count }}
            </span>
        </template>

        <template #cell(deliveries)="{ item }">
            <div class="flex flex-col items-end">
                <span class="text-sm text-gray-900">
                    {{ item.supplier_deliveries_count }}
                </span>
                <div v-if="item.supplier_tax_numbers && item.supplier_tax_numbers.length > 0" class="flex gap-1 text-xs">
                    <span class="text-green-600">✓ {{ item.valid_tax_numbers_count }}</span>
                    <span v-if="item.invalid_tax_numbers_count > 0" class="text-red-600">
                        ✗ {{ item.invalid_tax_numbers_count }}
                    </span>
                </div>
            </div>
        </template>

        <template #cell(quantity)="{ item }">
            <span class="text-sm text-right text-gray-900">
                {{ item.quantity }}
            </span>
        </template>

        <template #cell(value_org_currency)="{ item }">
            <span class="text-sm text-right font-medium text-gray-900">
                {{ item.value_org_currency }} {{ item.currency_code }}
            </span>
        </template>

        <template #cell(weight)="{ item }">
            <span class="text-sm text-right text-gray-700">
                {{ item.weight }} kg
            </span>
        </template>
    </Table>
</template>

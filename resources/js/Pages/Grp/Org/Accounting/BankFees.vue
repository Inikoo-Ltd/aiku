<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import DatePicker from "@/Components/Pure/PureDatePicker.vue"
import { dateToIso, isoToDate } from "@/Composables/datePickerValue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPercent } from "@fal"
library.add(faPercent)

const props = defineProps<{
    data: object
    title: string
    pageHead: PageHeadingTypes
    range: { from: string; to: string }
}>()

const locale = useLocaleStore()

const range = ref({ ...props.range })

const dateModel = (key: "from" | "to") =>
    computed<Date | null>({
        get: () => isoToDate(range.value[key]),
        set: (value) => {
            const iso = dateToIso(value)
            if (!iso) return
            range.value = { ...range.value, [key]: iso }
            router.get(route(route().current() as string, route().params), { ...(route().queryParams ?? {}), ...range.value }, { preserveState: true, preserveScroll: true, replace: true })
        },
    })
const rangeFrom = dateModel("from")
const rangeTo = dateModel("to")

const datePickerInputClass = "!w-32 !py-1 !text-xs"
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="flex flex-wrap items-center gap-2 px-4 py-2 text-xs text-gray-500">
        <span>{{ ctrans("From") }}</span>
        <DatePicker v-model="rangeFrom" :maxDate="rangeTo ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :inputClass="datePickerInputClass" :aria-label="ctrans('From')" />
        <span>{{ ctrans("To") }}</span>
        <DatePicker v-model="rangeTo" :minDate="rangeFrom ?? undefined" dateFormat="d M yy" :manualInput="false" showIcon iconDisplay="input" :inputClass="datePickerInputClass" :aria-label="ctrans('To')" />
    </div>
    <Table :resource="data">
        <template #cell(bank_fees)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ locale.currencyFormat(item.currency_code, item.bank_fees) }}</span>
        </template>
        <template #cell(bank_base)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ locale.currencyFormat(item.currency_code, item.bank_base) }}</span>
        </template>
        <template #cell(bank_fee_percentage)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ item.bank_fee_percentage === null ? "-" : item.bank_fee_percentage.toFixed(2) + "%" }}</span>
        </template>
        <template #cell(absorbed_fees)="{ item }">
            <span class="whitespace-nowrap tabular-nums">{{ locale.currencyFormat(item.currency_code, item.absorbed_fees) }}</span>
        </template>
    </Table>
</template>

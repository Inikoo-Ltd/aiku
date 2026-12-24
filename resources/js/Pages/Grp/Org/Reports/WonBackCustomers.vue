<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 24 Dec 2026 08:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faLock, faUserCheck } from "@fal"

library.add(faLock, faUserCheck)

interface Month {
    month: string
    won_back: number
    new: number
    locks_on: string
    is_locked: boolean
}

const props = defineProps<{
    data: {} | null
    title: string
    pageHead: PageHeadingTypes
    months: Month[]
    selectedMonth: string
    show: "won_back" | "new"
    rules: { min_net_amount: number, min_days: number }
    currencyCode: string
    timezone: string
}>()

const locale = useLocaleStore()

const pageRoute = (month: string, show: string) => route("grp.org.shops.show.dashboard.customers_won_back", {
    organisation: route().params.organisation,
    shop: route().params.shop,
    month,
    show,
})

const showModel = computed({
    get: () => props.show,
    set: (show) => router.get(pageRoute(props.selectedMonth, show), {}, { preserveScroll: true }),
})

const selected = computed(() => props.months.find((month) => month.month === props.selectedMonth))

const showOptions = computed(() => [
    { label: ctrans("Won back"), value: "won_back" as const, count: selected.value?.won_back ?? 0 },
    { label: ctrans("New customers"), value: "new" as const, count: selected.value?.new ?? 0 },
])

const monthLabel = (month: string, formatTime = "MMM yy") => useFormatTime(`${month}-01`, { formatTime })

const rows = [
    { key: "won_back" as const, label: ctrans("Won back") },
    { key: "new" as const, label: ctrans("New customers") },
]

const orderDate = (date: string) => useFormatTime(date, { formatTime: "d MMM yyyy", timeZone: props.timezone })
const previousOrder = (item: { previous_shop_code: string | null, previous_order_reference: string }) =>
    !item.previous_shop_code || item.previous_order_reference.toLowerCase().startsWith(item.previous_shop_code.toLowerCase())
        ? item.previous_order_reference
        : `${item.previous_shop_code} ${item.previous_order_reference}`

const customerRoute = (slug: string) => route("grp.org.shops.show.crm.customers.show", [route().params.organisation, route().params.shop, slug])
const orderRoute = (slug: string) => route("grp.org.shops.show.ordering.orders.show", [route().params.organisation, route().params.shop, slug])
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="space-y-3 px-4 pt-4">
        <p class="text-sm text-gray-500">
            {{ ctrans("Won back: an order of :amount or more without VAT from a customer who had not ordered in any of our shops for :days days. New: the same, but it is their first order ever.", { amount: locale.currencyFormat(currencyCode, rules.min_net_amount), days: String(rules.min_days) }) }}
        </p>

        <p v-if="!months.length" class="text-sm text-gray-500">{{ ctrans("Nothing counted yet. The count is updated every hour.") }}</p>

        <div v-else class="overflow-x-auto">
            <table class="text-sm tabular-nums">
                <thead class="whitespace-nowrap">
                    <tr class="border-b border-gray-200 text-gray-500">
                        <th class="py-1.5 pr-6" />
                        <th v-for="month in months" :key="month.month" class="px-1 py-1.5 text-right font-normal">
                            <Link
                                :href="pageRoute(month.month, show)"
                                preserve-scroll
                                class="inline-flex items-center gap-1 rounded px-2 py-0.5 hover:bg-gray-100"
                                :class="month.month === selectedMonth ? 'bg-[var(--app-accent-soft)] font-medium text-gray-900' : ''"
                                :aria-current="month.month === selectedMonth ? 'true' : undefined"
                            >
                                <FontAwesomeIcon v-if="month.is_locked" :icon="faLock" class="text-xs text-gray-400" :title="ctrans('Locked')" />
                                {{ monthLabel(month.month) }}
                            </Link>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.key" class="border-b border-gray-100">
                        <th class="whitespace-nowrap py-1.5 pr-6 text-left font-normal text-gray-500">{{ row.label }}</th>
                        <td v-for="month in months" :key="month.month" class="px-3 py-1.5 text-right" :class="row.key === 'won_back' ? 'font-medium text-gray-900' : 'text-gray-600'">
                            {{ locale.number(month[row.key]) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p v-if="selected" class="text-sm text-gray-700">
            {{ selected.is_locked
                ? ctrans(":month is locked, its figures no longer change.", { month: monthLabel(selected.month, "LLLL yyyy") })
                : ctrans(":month is still counting, updated every hour. It is locked on :date.", { month: monthLabel(selected.month, "LLLL yyyy"), date: useFormatTime(selected.locks_on, { formatTime: "d MMM yyyy" }) }) }}
        </p>
    </div>

    <template v-if="data">
        <div class="px-4 pt-4">
            <SegmentedToggle v-model="showModel" :options="showOptions" :aria-label="ctrans('Show')" />
        </div>

        <Table :resource="data" class="mt-3">
            <template #cell(customer_name)="{ item }">
                <Link v-if="item.customer_slug" :href="customerRoute(item.customer_slug)" class="primaryLink">{{ item.customer_name || item.customer_reference }}</Link>
                <span v-if="item.customer_name" class="ml-2 whitespace-nowrap text-gray-500">{{ item.customer_reference }}</span>
            </template>
            <template #cell(order_reference)="{ item }">
                <Link v-if="item.order_slug" :href="orderRoute(item.order_slug)" class="secondaryLink whitespace-nowrap">{{ item.order_reference }}</Link>
                <span v-else class="whitespace-nowrap">{{ item.order_reference }}</span>
            </template>
            <template #cell(ordered_at)="{ item }">
                <span class="whitespace-nowrap">{{ orderDate(item.ordered_at) }}</span>
            </template>
            <template #cell(net_amount)="{ item }">
                <span class="tabular-nums">{{ locale.currencyFormat(currencyCode, item.net_amount) }}</span>
            </template>
            <template #cell(previous_ordered_at)="{ item }">
                <span class="whitespace-nowrap">{{ orderDate(item.previous_ordered_at) }}</span>
                <span class="ml-2 whitespace-nowrap text-gray-500">{{ previousOrder(item) }}</span>
            </template>
            <template #cell(days_since_previous)="{ item }">
                <span class="tabular-nums">{{ locale.number(item.days_since_previous) }}</span>
            </template>
        </Table>
    </template>
</template>

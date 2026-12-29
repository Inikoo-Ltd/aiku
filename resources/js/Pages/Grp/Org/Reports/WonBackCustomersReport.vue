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
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faUserCheck } from "@fal"

library.add(faUserCheck)

const props = defineProps<{
    data: {}
    title: string
    pageHead: PageHeadingTypes
    year: number
    years: number[]
    show: "won_back" | "new"
    rules: { min_net_amount: number, min_days: number, lock_day: number }
    currencyCode: string
}>()

const locale = useLocaleStore()

const visit = (changes: { year?: number, show?: string }) => router.get(
    route("grp.org.reports.customers-won-back", {
        organisation: route().params.organisation,
        year: props.year,
        show: props.show,
        ...changes,
    }),
    {},
    { preserveScroll: true }
)

const showModel = computed({ get: () => props.show, set: (show) => visit({ show }) })
const yearModel = computed({ get: () => String(props.year), set: (year) => visit({ year: Number(year) }) })

const showOptions = [
    { label: ctrans("Won back"), value: "won_back" as const },
    { label: ctrans("New customers"), value: "new" as const },
]
const yearOptions = props.years.map((year) => ({ label: String(year), value: String(year) }))

const explanation = computed(() => props.show === "new"
    ? ctrans("First order ever, in any of our shops, of :amount or more without VAT.", { amount: locale.currencyFormat(props.currencyCode, props.rules.min_net_amount) })
    : ctrans("Orders of :amount or more without VAT from customers who had not ordered in any of our shops for :days days.", { amount: locale.currencyFormat(props.currencyCode, props.rules.min_net_amount), days: String(props.rules.min_days) }))

const months = Array.from({ length: 12 }, (_, index) => index + 1)

const shopRoute = (shop: { slug: string }, month?: number) => route("grp.org.shops.show.dashboard.customers_won_back", {
    organisation: route().params.organisation,
    shop: shop.slug,
    show: props.show,
    ...(month ? { month: `${props.year}-${String(month).padStart(2, "0")}` } : {}),
})
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="flex flex-wrap items-center gap-3 px-4 pt-4">
        <SegmentedToggle v-model="showModel" :options="showOptions" :aria-label="ctrans('Show')" />
        <SegmentedToggle v-if="years.length > 1" v-model="yearModel" :options="yearOptions" :aria-label="ctrans('Year')" />
        <p class="text-sm text-gray-500">
            {{ explanation }}
            {{ ctrans("Each month is locked on day :day of the next one.", { day: String(rules.lock_day) }) }}
        </p>
    </div>

    <Table :resource="data" class="mt-4">
        <template #cell(code)="{ item }">
            <Link :href="shopRoute(item)" class="primaryLink whitespace-nowrap">{{ item.code }}</Link>
            <span class="ml-2 text-gray-500">{{ item.name }}</span>
        </template>
        <template v-for="month in months" :key="month" #[`cell(month_${month})`]="{ item }">
            <Link v-if="item[`month_${month}`] !== null" :href="shopRoute(item, month)" class="secondaryLink tabular-nums">
                {{ locale.number(Number(item[`month_${month}`])) }}
            </Link>
        </template>
        <template #cell(total)="{ item }">
            <span class="font-medium tabular-nums">{{ locale.number(item.total) }}</span>
        </template>
    </Table>
</template>

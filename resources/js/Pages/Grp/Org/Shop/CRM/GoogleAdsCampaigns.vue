<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 08 Sep 2026
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { computed } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faGoogle } from "@fortawesome/free-brands-svg-icons"
import TableGoogleAdsCampaigns from "@/Components/Tables/Grp/Org/CRM/TableGoogleAdsCampaigns.vue"
import type { GoogleAdsProfitSummary } from "@/Components/Tables/Grp/Org/CRM/TableGoogleAdsCampaigns.vue"
import DateIntervalTabs from "@/Components/Navigation/DateIntervalTabs.vue"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { useFormatTime } from "@/Composables/useFormatTime"
import { ctrans } from "@/Composables/useTrans"

library.add(faGoogle)

const props = defineProps<{
    pageHead: PageHeadingTypes
    title: string
    data: {}
    unreachable_reason: string | null
    last_fetched_at: string | null
    shop_currency: string
    settings_route: { name: string; parameters: object }
    periods: Record<string, string>
    period: string
    period_label: string
    custom_range: { from: string; to: string } | null
    compare: boolean
    comparison_label: string | null
    can_see_profit: boolean
    summary: GoogleAdsProfitSummary | null
}>()

/**
 * Figures a fortnight old look exactly like this morning's unless the page says otherwise, and a
 * nightly job is the kind of thing that stops without anyone noticing. Two days is the threshold:
 * it clears an ordinary run plus one missed night before it starts complaining.
 */
const lastFetched = computed(() => {
    if (!props.last_fetched_at) return null

    const hours = (Date.now() - new Date(props.last_fetched_at).getTime()) / 36e5

    return {
        label: useFormatTime(props.last_fetched_at, { formatTime: "short-datetime" }),
        isStale: hours > 48,
    }
})
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <!-- Names the one thing that is wrong and the one place to fix it, rather than a generic
         "not connected" that sends people to reconnect an account that was never the problem. -->
    <div
        v-if="unreachable_reason"
        class="mx-4 mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
        {{ unreachable_reason }}
        <Link :href="route(settings_route.name, settings_route.parameters)" class="primaryLink ml-1">
            {{ ctrans("Open shop settings") }}
        </Link>
    </div>

    <div class="mx-4 mt-4 flex flex-wrap items-center justify-between gap-3">
        <DateIntervalTabs
            :options="periods"
            :selected="period"
            :label="ctrans('Period')"
            :custom-range="custom_range"
            :compare="compare"
            :comparison-label="comparison_label" />

        <div v-if="lastFetched" class="text-xs" :class="lastFetched.isStale ? 'text-[#a15c00] night:text-amber-700' : 'text-gray-500'">
            {{ ctrans("Read from Google") }}: {{ lastFetched.label }}
            <span v-if="lastFetched.isStale">· {{ ctrans("the nightly fetch may have stopped") }}</span>
        </div>
    </div>

    <div class="mx-4 mt-2 text-xs text-gray-500">
        {{ ctrans("Impressions, clicks, conversions, conversion value and ROAS are Google's own figures for the period. Spend is shown in") }}
        {{ shop_currency }}; {{ ctrans("budgets, cost per click, cost per conversion and conversion value are in the ad account's currency.") }}
        <template v-if="can_see_profit">
            {{ ctrans("Orders and profit are Aiku's own, in :currency; open a campaign to see its orders.", { currency: shop_currency }) }}
        </template>
    </div>

    <TableGoogleAdsCampaigns :data="data" :currency="shop_currency" :summary="summary" />
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { usd } from "@/Composables/formatUsd"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import AiModelSpend from "@/Components/Ai/AiModelSpend.vue"
import AiLiveBadge from "@/Components/Ai/AiLiveBadge.vue"
import { useLiveAiUsage } from "@/Composables/useLiveAiUsage"
import { PageHeadingTypes } from "@/types/PageHeading"
import { computed } from "vue"
import { faCoins } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faCoins)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    totals: { today: number, week: number, month: number, year: number, calls_month: number, tokens_month: number }
    features: {}
    models: { model: string, label: string, cost: number, calls: number, tokens: number }[]
}>()

const moneyColumns = ["today", "week", "month", "year"] as const

const figures = computed(() => [
    { label: ctrans("Spent today"), value: usd(props.totals.today) },
    { label: ctrans("Spent this week"), value: usd(props.totals.week) },
    { label: ctrans("Spent this month"), value: usd(props.totals.month), isMain: true },
    { label: ctrans("Spent this year"), value: usd(props.totals.year) },
    { label: ctrans("Calls this month"), value: props.totals.calls_month.toLocaleString() },
    { label: ctrans("Tokens this month"), value: props.totals.tokens_month.toLocaleString() },
])

const { lastUpdate, isLive } = useLiveAiUsage(["totals", "features", "queryBuilderProps", "models"])
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="space-y-6 p-4 text-sm text-gray-700">
        <AiLiveBadge :is-live="isLive" :last-update="lastUpdate" />

        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-6">
            <div v-for="figure in figures" :key="figure.label" class="relative overflow-hidden rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                <div v-if="figure.isMain" class="absolute inset-y-0 left-0 w-1 bg-[var(--app-accent)]" />
                <div class="text-xs text-gray-500">{{ figure.label }}</div>
                <div class="mt-1 text-xl font-semibold tabular-nums text-gray-900">{{ figure.value }}</div>
            </div>
        </div>

        <AiModelSpend :models="models" class="max-w-4xl" />
        <p class="text-xs text-gray-500">{{ ctrans("Spend includes what Anthropic and OpenAI charge on our own keys (BYOK).") }}</p>

        <Table :resource="features">
            <template #cell(label)="{ item }">
                <Link :href="route('grp.ai.features.show', { feature: item.feature })" class="primaryLink">{{ item.label }}</Link>
            </template>
            <template v-for="column in moneyColumns" :key="column" #[`cell(${column})`]="{ item }">
                {{ usd(item[column]) }}
            </template>
            <template v-for="column in moneyColumns" :key="column" #[`footerRows-cell(${column})`]="{ item }">
                {{ usd(item[column]) }}
            </template>
            <template #cell(calls_month)="{ item }">{{ item.calls_month.toLocaleString() }}</template>
            <template #cell(tokens_month)="{ item }">{{ item.tokens_month.toLocaleString() }}</template>
            <template #footerRows-cell(calls_month)="{ item }">{{ item.calls_month.toLocaleString() }}</template>
            <template #footerRows-cell(tokens_month)="{ item }">{{ item.tokens_month.toLocaleString() }}</template>
        </Table>
    </div>
</template>

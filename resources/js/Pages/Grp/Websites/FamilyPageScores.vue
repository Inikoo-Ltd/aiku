<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { ref } from "vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import type { PageHeadingTypes } from "@/types/PageHeading"
import type { routeType } from "@/types/route"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTachometerAlt, faList } from "@fal"

library.add(faTachometerAlt, faList)

interface ReachedPage {
    id: number
    code: string
    name: string | null
    reached_at: string
    webmaster_score: number
}

interface MonthFigures {
    month: string
    pages: number
    pages_at_100: number
    percentage: number | null
    pages_reached_100: number
    reached_pages: ReachedPage[]
}

interface PageScoreRow {
    code: string
    name: string | null
    sales_1y: number
    webmaster_score: number
    score: number
    failed_checks: string[]
    other_failed: number
    family_route: routeType
}

defineProps<{
    pageHead: PageHeadingTypes
    title: string
    data: {}
    currency: string
    current: MonthFigures
    months: MonthFigures[]
}>()

const locale = useLocaleStore()
const monthShown = ref<MonthFigures | null>(null)

const monthName = (month: string) => useFormatTime(month, { formatTime: "LLLL yyyy" })

const scoreClass = (score: number) => {
    if (score === 100) {
        return { bar: "bg-green-500", text: "text-green-700" }
    }
    if (score >= 60) {
        return { bar: "bg-amber-400", text: "text-amber-700" }
    }

    return { bar: "bg-red-400", text: "text-red-700" }
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="mt-5 px-4">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <div class="text-sm font-medium text-gray-500">{{ ctrans("Family pages at webmaster score 100") }}</div>
                <div class="mt-1 flex items-baseline gap-2">
                    <span class="text-3xl font-semibold tabular-nums text-gray-800">{{ locale.number(current.pages_at_100) }}</span>
                    <span class="text-sm text-gray-500">{{ ctrans("of :pages", { pages: locale.number(current.pages) }) }}</span>
                    <span v-if="current.percentage !== null" class="ml-auto text-sm font-semibold tabular-nums text-gray-700">{{ current.percentage }}%</span>
                </div>
                <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full bg-green-500" :style="{ width: `${current.percentage ?? 0}%` }" />
                </div>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <div class="text-sm font-medium text-gray-500">{{ ctrans("Brought to 100 in :month", { month: monthName(current.month) }) }}</div>
                <div class="mt-1 flex items-center gap-3">
                    <span class="text-3xl font-semibold tabular-nums text-gray-800">{{ locale.number(current.pages_reached_100) }}</span>
                    <Button v-if="current.pages_reached_100" class="ml-auto" type="tertiary" size="xs" icon="fal fa-list" :label="ctrans('Show pages')" data-track="action:page-scores-show-reached" @click="monthShown = current" />
                </div>
                <p class="mt-3 text-xs text-gray-500">{{ ctrans("Pages whose webmaster score reached 100 for the first time this month. A page counts once, ever.") }}</p>
            </div>

            <div class="rounded-lg border border-gray-200 bg-white p-4 md:col-span-2 xl:col-span-1">
                <div class="text-sm font-medium text-gray-500">{{ ctrans("Webmaster score") }}</div>
                <p class="mt-1 text-sm text-gray-700">{{ ctrans("Counts only what a webmaster fixes without anybody else: meta title, meta description, top description, extra description, FAQ, H1, breadcrumb label and alt images.") }}</p>
                <p class="mt-2 text-xs text-gray-500">{{ ctrans("Saved every night and after each site audit. H1 and alt images are read from the site audit or from Crawl page.") }}</p>
            </div>
        </div>

        <div v-if="months.length" class="mt-4">
            <h3 class="text-sm font-semibold text-gray-700">{{ ctrans("Month ends") }}</h3>
            <div class="mt-2 flex gap-3 overflow-x-auto pb-1">
                <div v-for="month in months" :key="month.month" class="w-64 shrink-0 rounded-lg border border-gray-200 bg-white p-3">
                    <div class="text-sm font-medium text-gray-700">{{ monthName(month.month) }}</div>
                    <div class="mt-1 flex items-baseline gap-2">
                        <span class="text-xl font-semibold tabular-nums text-gray-800">{{ locale.number(month.pages_at_100) }}</span>
                        <span class="text-xs text-gray-500">{{ ctrans("of :pages", { pages: locale.number(month.pages) }) }}</span>
                        <span v-if="month.percentage !== null" class="ml-auto text-xs font-semibold tabular-nums text-gray-700">{{ month.percentage }}%</span>
                    </div>
                    <div class="mt-2 flex items-center gap-2 text-xs text-gray-600">
                        <span>{{ ctrans(":count brought to 100", { count: locale.number(month.pages_reached_100) }) }}</span>
                        <Button v-if="month.pages_reached_100" class="ml-auto" type="tertiary" size="xs" icon="fal fa-list" :label="ctrans('Show pages')" data-track="action:page-scores-show-reached" @click="monthShown = month" />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <Table :resource="data" class="mt-5">
        <template #cell(code)="{ item: row }: { item: PageScoreRow }">
            <Link :href="route(row.family_route.name, row.family_route.parameters)" class="primaryLink whitespace-nowrap">
                {{ row.code }}
            </Link>
        </template>

        <template #cell(sales_1y)="{ item: row }: { item: PageScoreRow }">
            <span class="whitespace-nowrap tabular-nums">{{ locale.currencyFormat(currency, row.sales_1y) }}</span>
        </template>

        <template #cell(webmaster_score)="{ item: row }: { item: PageScoreRow }">
            <div class="flex items-center gap-3">
                <div class="h-1.5 w-24 overflow-hidden rounded-full bg-gray-100">
                    <div class="h-full rounded-full" :class="scoreClass(row.webmaster_score).bar" :style="{ width: `${row.webmaster_score}%` }" />
                </div>
                <span class="text-sm font-semibold tabular-nums" :class="scoreClass(row.webmaster_score).text">{{ row.webmaster_score }}</span>
            </div>
        </template>

        <template #cell(score)="{ item: row }: { item: PageScoreRow }">
            <span class="tabular-nums text-gray-600">{{ row.score }}</span>
        </template>

        <template #cell(failed_checks)="{ item: row }: { item: PageScoreRow }">
            <div class="flex flex-wrap items-center gap-1">
                <span v-for="check in row.failed_checks" :key="check" class="inline-flex whitespace-nowrap rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">
                    {{ check }}
                </span>
                <span v-if="!row.failed_checks.length" class="inline-flex whitespace-nowrap rounded border border-green-200 bg-green-50 px-1.5 py-0.5 text-xs text-green-700">
                    {{ ctrans("Nothing left for the webmaster") }}
                </span>
                <span v-if="row.other_failed" class="whitespace-nowrap text-xs text-gray-400">
                    {{ ctrans("+:count other checks", { count: row.other_failed }) }}
                </span>
            </div>
        </template>
    </Table>

    <Modal :isOpen="monthShown !== null" width="w-full max-w-lg" closeButton @onClose="monthShown = null">
        <div v-if="monthShown" class="text-left">
            <h3 class="text-sm font-semibold text-gray-600">{{ ctrans("Brought to 100 in :month", { month: monthName(monthShown.month) }) }}</h3>
            <ul class="mt-3 max-h-96 divide-y divide-gray-100 overflow-y-auto">
                <li v-for="page in monthShown.reached_pages" :key="page.id" class="flex items-baseline gap-3 py-1.5 text-sm">
                    <span class="whitespace-nowrap font-medium text-gray-800">{{ page.code }}</span>
                    <span class="min-w-0 flex-1 truncate text-gray-600">{{ page.name }}</span>
                    <span v-if="page.webmaster_score < 100" class="whitespace-nowrap rounded border border-amber-200 bg-amber-50 px-1.5 py-0.5 text-xs text-amber-700">{{ ctrans("now :score", { score: page.webmaster_score }) }}</span>
                    <span class="whitespace-nowrap text-xs text-gray-400">{{ useFormatTime(page.reached_at) }}</span>
                </li>
            </ul>
        </div>
    </Modal>
</template>

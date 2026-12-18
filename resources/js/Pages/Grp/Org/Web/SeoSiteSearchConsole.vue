<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, provide, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import { useCurrentTab } from "@/Composables/tab-change"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { viewOptions } from "@/Components/Seo/Ui/seoUi"
import DashboardSettings from "@/Components/DataDisplay/Dashboard/DashboardSettings.vue"
import ComparePeriod from "@/Components/DataDisplay/Dashboard/ComparePeriod.vue"
import { type CompareProp, keepCompareQuery } from "@/Components/DataDisplay/Dashboard/comparePeriod"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoSearchConsoleCard from "@/Components/Seo/SeoSearchConsoleCard.vue"
import SeoSitemapsCard from "@/Components/Seo/SeoSitemapsCard.vue"
import type { SearchPerformance } from "@/Components/Seo/seoCharts"
import TableSearchConsoleQueries from "@/Components/Tables/Grp/Org/Web/TableSearchConsoleQueries.vue"
import TableWebpagesPerformance from "@/Components/Tables/Grp/Org/Web/TableWebpagesPerformance.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Intervals, Settings } from "@/types/Components/Dashboard"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBrowser, faSearch, faMousePointer } from "@fal"

library.add(faBrowser, faSearch, faMousePointer)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    intervals: Intervals
    settings: Settings
    compare: CompareProp
    domain: string
    connection?: { connect: routeType, disconnect: routeType } | null
    tabs: { current: string, navigation: Navigation }
    search: SearchPerformance | null
    sitemaps: InstanceType<typeof SeoSitemapsCard>["$props"]["sitemaps"]
    search_queries?: object | null
    search_opportunities?: object | null
    webpages?: object | null
}>()

const currentTab = useCurrentTab(props.tabs.current)

const handleTabUpdate = (tabSlug: string) => {
    if (tabSlug === currentTab.value) {
        return
    }

    const query = keepCompareQuery(new URLSearchParams({ tab: tabSlug }))

    router.get(`${window.location.pathname}?${query.toString()}`, {}, {
        only: [tabSlug, "queryBuilderProps"],
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => currentTab.value = tabSlug,
    })
}

const tabComponent = computed(() => ({
    search_queries: TableSearchConsoleQueries,
    search_opportunities: TableSearchConsoleQueries,
    webpages: TableWebpagesPerformance,
} as Record<string, unknown>)[currentTab.value])

const reloadOnly = computed(() => ["intervals", "compare", "search", currentTab.value])

const compareReloadOnly = computed(() => ["compare", "search", currentTab.value])

const isLoadingOnTable = ref(false)
provide("isLoadingOnTable", isLoadingOnTable)
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="workspace" />

    <div class="pt-3">
        <DashboardSettings :intervals="intervals" :settings="settings" currentTab="seo" :reloadOnly="reloadOnly">
            <template #actions>
                <ComparePeriod
                    :compare="compare"
                    :reloadOnly="compareReloadOnly"
                    :note="ctrans('Google Search figures are compared over the days Google has sent.')" />
            </template>
        </DashboardSettings>
    </div>

    <div class="mt-4">
        <SeoSearchConsoleCard v-if="search" :search="search" :domain="domain" :connection="connection" />
        <SeoSitemapsCard v-if="sitemaps.length" :sitemaps="sitemaps" />
    </div>

    <section
        :aria-label="ctrans('Search queries and webpages')"
        :aria-busy="isLoadingOnTable"
        class="relative mx-4 mb-4 rounded-xl bg-white pb-3 pt-2 shadow-sm ring-1 ring-gray-200">
        <div v-if="isLoadingOnTable" class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/60">
            <LoadingIcon class="text-3xl text-[var(--app-accent-strong)]" />
        </div>

        <div class="px-4 pt-2">
            <SegmentedToggle :modelValue="currentTab" :options="viewOptions(tabs.navigation)" :aria-label="ctrans('View')" @update:modelValue="(view) => handleTabUpdate(view as string)" />
        </div>

        <div class="pt-3">
            <component :is="tabComponent" v-if="props[currentTab as keyof typeof props]" :key="currentTab" :data="props[currentTab as keyof typeof props]" :tab="currentTab" />
        </div>
    </section>
</template>

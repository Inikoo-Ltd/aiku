<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Head } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { viewOptions } from "@/Components/Seo/Ui/seoUi"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoKeywordResearch from "@/Components/Seo/SeoKeywordResearch.vue"
import TableSeoTrackedKeywords from "@/Components/Tables/Grp/Org/Web/TableSeoTrackedKeywords.vue"
import SeoRankings from "@/Components/Seo/SeoRankings.vue"
import SeoCannibalisation from "@/Components/Seo/SeoCannibalisation.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { useCurrentTab, useTabChange } from "@/Composables/tab-change"
import { PageHeadingTypes } from "@/types/PageHeading"
import { Navigation } from "@/types/Tabs"
import { routeType } from "@/types/route"
import type { SeoKeywordFilterOptions, SeoKeywordOptions, SeoKeywordRoutes, SeoResearchQuery } from "@/Components/Seo/types"

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    tabs: { current: string, navigation: Navigation }
    canEdit: boolean
    routes: SeoKeywordRoutes
    options: SeoKeywordOptions
    query: SeoResearchQuery
    keywordFilters: SeoKeywordFilterOptions
    research?: object | null
    tracked_keywords?: object
    rankings?: { paid_only?: boolean } | null
    cannibalisation?: object | null
}>()

const currentTab = useCurrentTab(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const tabComponent = computed(() => ({
    research: SeoKeywordResearch,
    tracked_keywords: TableSeoTrackedKeywords,
    rankings: SeoRankings,
    cannibalisation: SeoCannibalisation,
})[currentTab.value])
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="workspace" />
    <div class="px-4 pt-4">
        <SegmentedToggle :modelValue="currentTab" :options="viewOptions(tabs.navigation)" :aria-label="ctrans('View')" @update:modelValue="(view) => handleTabUpdate(view as string)" />
    </div>

    <p v-if="currentTab === 'rankings' && rankings?.paid_only" class="mx-4 mt-4 rounded-xl bg-white px-5 py-4 text-sm text-gray-600 shadow-sm ring-1 ring-gray-200">
        {{ ctrans("Rank tracking is included in the Paid plan.") }}
    </p>

    <component
        v-else
        :is="tabComponent"
        :key="currentTab"
        :data="props[currentTab]"
        :tab="currentTab"
        :canEdit="canEdit"
        :routes="routes"
        :options="options"
        :query="query"
        :filterOptions="keywordFilters" />
</template>

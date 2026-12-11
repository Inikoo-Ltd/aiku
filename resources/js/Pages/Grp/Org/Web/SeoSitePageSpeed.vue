<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoPageSpeedCard from "@/Components/Seo/SeoPageSpeedCard.vue"
import type { PageSpeedSummary } from "@/Components/Seo/seoCharts"
import TableWebpagesPageSpeed from "@/Components/Tables/Grp/Org/Web/TableWebpagesPageSpeed.vue"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

/* The Page speed tab of our own SEO site's workspace (INI-715) */
defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    summary: PageSpeedSummary
    historyRoute: routeType | null
    data: object
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="workspace" />

    <div class="mt-4">
        <SeoPageSpeedCard :summary="summary" :historyRoute="historyRoute" />
    </div>

    <section :aria-label="ctrans('Page speed per webpage')" class="mx-4 mb-4 rounded-xl bg-white pb-3 pt-2 shadow-sm ring-1 ring-gray-200">
        <TableWebpagesPageSpeed :data="data" tab="page_speed" />
    </section>
</template>

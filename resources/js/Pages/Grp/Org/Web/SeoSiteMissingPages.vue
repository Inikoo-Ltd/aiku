<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoDashboardMissingPages from "@/Components/Seo/SeoDashboardMissingPages.vue"
import { capitalize } from "@/Composables/capitalize"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

/* The Missing pages tab of our own SEO site's workspace (INI-715) */
defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    missing_pages: { table: object, website: { id: number, domain: string, url: string, shop?: string }, retention_days: number, can_edit: boolean }
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="workspace" />

    <SeoDashboardMissingPages :data="missing_pages" tab="missing_pages" />
</template>

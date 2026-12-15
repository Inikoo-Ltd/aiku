<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { viewOptions } from "@/Components/Seo/Ui/seoUi"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoBacklinksOverview from "@/Components/Seo/SeoBacklinksOverview.vue"
import SeoBacklinkGap from "@/Components/Seo/SeoBacklinkGap.vue"
import TableSeoReferringDomains from "@/Components/Tables/Grp/Org/Web/TableSeoReferringDomains.vue"
import TableSeoBacklinks from "@/Components/Tables/Grp/Org/Web/TableSeoBacklinks.vue"
import { capitalize } from "@/Composables/capitalize"
import { useCurrentTab, useTabChange } from "@/Composables/tab-change"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    tabs: { current: string, navigation: Navigation }
    domain: string
    isConfigured: boolean
    fetchRoute: routeType | null
    overview?: object | null
    referring_domains?: object | null
    backlinks?: { paid_only?: boolean } | null
    gap?: { paid_only?: boolean } | null
}>()

const currentTab = useCurrentTab(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const isPaidOnly = computed(() => Boolean((props[currentTab.value as keyof typeof props] as { paid_only?: boolean } | null | undefined)?.paid_only))

const tabComponent = computed(() => ({
    overview: SeoBacklinksOverview,
    referring_domains: TableSeoReferringDomains,
    backlinks: TableSeoBacklinks,
    gap: SeoBacklinkGap,
})[currentTab.value])

const isFetching = ref(false)
const fetchError = ref<string | null>(null)

const fetchNow = () => {
    if (!props.fetchRoute) {
        return
    }

    router.post(route(props.fetchRoute.name, props.fetchRoute.parameters), {}, {
        preserveScroll: true,
        only: [currentTab.value, "flash"],
        onStart: () => {
            isFetching.value = true
            fetchError.value = null
        },
        onError: (errors) => fetchError.value = Object.values(errors)[0] ?? null,
        onFinish: () => isFetching.value = false,
    })
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template #other>
            <Button
                v-if="fetchRoute"
                type="tertiary"
                :label="ctrans('Fetch data')"
                icon="fal fa-sync-alt"
                :loading="isFetching"
                v-tooltip="ctrans('Fetches the backlinks of this site and of its competitors now instead of waiting for the weekly run. A domain already fetched today is skipped. Costs a few cents of DataForSEO credit.')"
                @click="fetchNow" />
        </template>
    </PageHeading>
    <SeoSiteWorkspace :site="site" :tabs="workspace" />
    <div class="px-4 pt-4">
        <SegmentedToggle :modelValue="currentTab" :options="viewOptions(tabs.navigation)" :aria-label="ctrans('View')" @update:modelValue="(view) => handleTabUpdate(view as string)" />
    </div>

    <p v-if="fetchError" role="alert" class="mx-4 mt-4 rounded-xl bg-white px-5 py-4 text-sm text-red-700 shadow-sm ring-1 ring-gray-200">
        {{ fetchError }}
    </p>

    <p v-if="!isConfigured" role="alert" class="mx-4 mt-4 rounded-xl bg-white px-5 py-4 text-sm text-gray-700 shadow-sm ring-1 ring-gray-200">
        {{ ctrans("DataForSEO is not set up, so no backlink is fetched. Add DATAFORSEO_LOGIN and DATAFORSEO_PASSWORD to the environment.") }}
    </p>

    <p v-if="isPaidOnly" class="mx-4 mt-4 rounded-xl bg-white px-5 py-4 text-sm text-gray-600 shadow-sm ring-1 ring-gray-200">
        {{ currentTab === "gap" ? ctrans("The backlink gap is included in the Paid plan.") : ctrans("The list of every backlink is included in the Paid plan.") }}
    </p>

    <component
        v-else
        :is="tabComponent"
        :key="currentTab"
        :data="props[currentTab as keyof typeof props]"
        :tab="currentTab"
        :domain="domain" />
</template>

<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { Head, router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faChartLine, faComments, faLink, faSyncAlt } from "@fal"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import { viewOptions } from "@/Components/Seo/Ui/seoUi"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import SeoAiVisibilityOverview from "@/Components/Seo/SeoAiVisibilityOverview.vue"
import SeoAiPrompts from "@/Components/Seo/SeoAiPrompts.vue"
import SeoAiCitedPages from "@/Components/Seo/SeoAiCitedPages.vue"
import { capitalize } from "@/Composables/capitalize"
import { useCurrentTab, useTabChange } from "@/Composables/tab-change"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

library.add(faChartLine, faComments, faLink, faSyncAlt)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    tabs: { current: string, navigation: Navigation }
    canEdit: boolean
    isConfigured: boolean
    runRoute: routeType | null
    overview?: object | null
    prompts?: object | null
    cited_pages?: object | null
}>()

const currentTab = useCurrentTab(props.tabs.current)
const handleTabUpdate = (tabSlug: string) => useTabChange(tabSlug, currentTab)

const tabComponent = computed(() => ({
    overview: SeoAiVisibilityOverview,
    prompts: SeoAiPrompts,
    cited_pages: SeoAiCitedPages,
})[currentTab.value])

const isRunning = ref(false)
const runError = ref<string | null>(null)

const run = () => {
    if (!props.runRoute) {
        return
    }

    router.post(route(props.runRoute.name, props.runRoute.parameters), {}, {
        preserveScroll: true,
        only: [currentTab.value, "flash"],
        onStart: () => {
            isRunning.value = true
            runError.value = null
        },
        onError: (errors) => runError.value = Object.values(errors)[0] ?? null,
        onFinish: () => isRunning.value = false,
    })
}
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead">
        <template v-if="runRoute" #other>
            <Button
                type="tertiary"
                :label="ctrans('Fetch data')"
                icon="fal fa-sync-alt"
                :loading="isRunning"
                v-tooltip="ctrans('Asks ChatGPT the prompts that are due and fetches how often AI answers mention this site and its competitors, now instead of waiting for the schedule. Done once a day at most. Costs about 10 cents of DataForSEO credit and 0.4 cent per prompt.')"
                @click="run" />
        </template>
    </PageHeading>
    <SeoSiteWorkspace :site="site" :tabs="workspace" />
    <div class="px-4 pt-4">
        <SegmentedToggle :modelValue="currentTab" :options="viewOptions(tabs.navigation)" :aria-label="ctrans('View')" @update:modelValue="(view) => handleTabUpdate(view as string)" />
    </div>

    <p v-if="runError" role="alert" class="mx-4 mt-4 rounded-xl bg-white px-5 py-4 text-sm text-red-700 shadow-sm ring-1 ring-gray-200">
        {{ runError }}
    </p>

    <p v-if="!isConfigured" role="alert" class="mx-4 mt-4 rounded-xl bg-white px-5 py-4 text-sm text-gray-700 shadow-sm ring-1 ring-gray-200">
        {{ ctrans("DataForSEO is not set up, so no prompt is sent to ChatGPT. Add DATAFORSEO_LOGIN and DATAFORSEO_PASSWORD to the environment.") }}
    </p>

    <component
        :is="tabComponent"
        :key="currentTab"
        :data="props[currentTab as keyof typeof props]"
        :tab="currentTab"
        :canEdit="canEdit" />
</template>

<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTachometerAltFast, faKey, faLink, faUsers, faRobot, faSpider, faTachometerAlt, faUnlink, faPenFancy } from "@fal"
import { faGoogle } from "@fortawesome/free-brands-svg-icons"
import Tabs from "@/Components/Navigation/Tabs.vue"
import SeoReportToggle from "@/Components/Seo/SeoReportToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

library.add(faTachometerAltFast, faKey, faLink, faUsers, faRobot, faSpider, faTachometerAlt, faUnlink, faPenFancy, faGoogle)

/* The header of every page of an SEO site's workspace (INI-709): its labels and the tabs, one page each. */
const props = defineProps<{
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[], report_subscription?: { is_subscribed: boolean, route: routeType } | null }
    tabs: { current: string, navigation: Navigation, routes: Record<string, routeType> }
}>()

const open = (tab: string) => {
    if (tab !== props.tabs.current && props.tabs.routes[tab]) {
        router.visit(route(props.tabs.routes[tab].name, props.tabs.routes[tab].parameters))
    }
}
</script>

<template>
    <div>
        <div class="flex flex-wrap items-center justify-between gap-2 px-4 pt-2">
            <p class="flex flex-wrap gap-x-1 text-sm text-gray-500" :aria-label="ctrans('SEO site')">
                <span class="capitalize">{{ ctrans(site.ownership) }}</span>
                <span class="capitalize">· {{ ctrans(site.status) }}</span>
                <span v-if="site.plan" class="capitalize">· {{ ctrans(site.plan) }}</span>
                <span v-if="site.country_code">· {{ site.country_code }}</span>
                <span>· {{ ctrans(":count competitors", { count: site.competitors.length }) }}</span>
            </p>
            <SeoReportToggle v-if="site.report_subscription" :subscription="site.report_subscription" />
        </div>
        <Tabs :current="tabs.current" :navigation="tabs.navigation" @update:tab="open" />
    </div>
</template>

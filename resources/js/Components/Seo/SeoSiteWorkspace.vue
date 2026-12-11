<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTachometerAltFast, faKey, faLink, faUsers, faRobot, faSpider, faTachometerAlt, faUnlink, faPenFancy, faGlobe, faExternalLink } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faGoogle } from "@fortawesome/free-brands-svg-icons"
import Tabs from "@/Components/Navigation/Tabs.vue"
import SeoReportToggle from "@/Components/Seo/SeoReportToggle.vue"
import { ctrans } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

library.add(faTachometerAltFast, faKey, faLink, faUsers, faRobot, faSpider, faTachometerAlt, faUnlink, faPenFancy, faGoogle, faGlobe, faExternalLink)

/* The header of every page of an SEO site's workspace (INI-709): its labels and the tabs, one page each. */
const props = defineProps<{
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[], report_subscription?: { is_subscribed: boolean, route: routeType } | null }
    tabs: { current: string, navigation: Navigation, routes: Record<string, routeType> }
}>()

// The site's own favicon, the globe when it has none (INI-731)
const faviconFailed = ref(false)
const favicon = computed(() => `https://${props.site.domain}/favicon.ico`)

const labels = computed(() => [
    { key: "ownership", text: ctrans(props.site.ownership), class: props.site.ownership === "internal" ? "bg-[--app-accent-soft] text-[--app-accent-deep] ring-[--app-accent-muted]" : "bg-gray-50 text-gray-700 ring-gray-500/20" },
    { key: "status", text: ctrans(props.site.status), class: props.site.status === "active" ? "bg-green-50 text-green-800 ring-green-600/20" : "bg-gray-50 text-gray-700 ring-gray-500/20" },
    ...(props.site.plan ? [{ key: "plan", text: ctrans(props.site.plan), class: props.site.plan === "paid" ? "bg-amber-50 text-amber-800 ring-amber-600/20" : "bg-gray-50 text-gray-700 ring-gray-500/20" }] : []),
    ...(props.site.country_code ? [{ key: "country", text: props.site.country_code, class: "bg-gray-50 text-gray-700 ring-gray-500/20" }] : []),
])

const open = (tab: string) => {
    if (tab !== props.tabs.current && props.tabs.routes[tab]) {
        router.visit(route(props.tabs.routes[tab].name, props.tabs.routes[tab].parameters))
    }
}
</script>

<template>
    <div class="border-b border-gray-200 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 pb-1 pt-3">
            <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2" :aria-label="ctrans('SEO site')">
                <a :href="`https://${site.domain}`" target="_blank" rel="noopener" class="group flex min-w-0 items-center gap-2 rounded focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[--app-accent]">
                    <img v-if="!faviconFailed" :src="favicon" alt="" width="20" height="20" class="size-5 shrink-0 rounded" loading="lazy" @error="faviconFailed = true">
                    <FontAwesomeIcon v-else icon="fal fa-globe" class="size-5 shrink-0 text-gray-400" aria-hidden="true" />
                    <span class="truncate text-base font-semibold text-gray-900 group-hover:underline">{{ site.domain }}</span>
                    <FontAwesomeIcon icon="fal fa-external-link" class="shrink-0 text-xs text-gray-400" aria-hidden="true" />
                    <span class="sr-only">{{ ctrans("Opens the website in a new tab") }}</span>
                </a>
                <ul class="flex flex-wrap items-center gap-1.5">
                    <li v-for="label in labels" :key="label.key" class="rounded-md px-2 py-0.5 text-xs font-medium capitalize ring-1 ring-inset" :class="label.class">{{ label.text }}</li>
                    <li class="text-xs text-gray-500">{{ ctrans(":count competitors", { count: site.competitors.length }) }}</li>
                </ul>
            </div>
            <SeoReportToggle v-if="site.report_subscription" :subscription="site.report_subscription" />
        </div>
        <Tabs :current="tabs.current" :navigation="tabs.navigation" @update:tab="open" />
    </div>
</template>

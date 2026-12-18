<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 18 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"

type Sitemap = {
    path: string
    is_sitemaps_index: boolean
    is_pending: boolean
    last_submitted_at: string | null
    last_downloaded_at: string | null
    submitted_pages: number
    errors: number
    warnings: number
    updated_at: string
}

defineProps<{
    sitemaps: Sitemap[]
}>()

const locale = useLocaleStore()

const STALE_DAYS = 30

const isStale = (sitemap: Sitemap) => !sitemap.last_downloaded_at || Date.now() - new Date(sitemap.last_downloaded_at).getTime() > STALE_DAYS * 86400000

const counted = (count: number, one: string, many: string) => ctrans(count === 1 ? one : many, { count: locale.number(count) })

const pathOf = (url: string) => {
    try {
        const { host, pathname } = new URL(url)

        return `${host}${pathname}`
    } catch {
        return url
    }
}
</script>

<template>
    <section :aria-label="ctrans('Sitemaps')" class="mx-4 mb-4 rounded-xl bg-white px-4 py-3 shadow-sm ring-1 ring-gray-200">
        <div class="flex flex-wrap items-baseline gap-x-3">
            <h3 class="text-sm font-semibold text-gray-900">{{ ctrans("Sitemaps") }}</h3>
            <p class="text-xs text-gray-500">
                {{ ctrans("As Google Search Console reports them, checked :date", { date: useFormatTime(sitemaps[0].updated_at) }) }}
            </p>
        </div>

        <ul class="mt-2 divide-y divide-gray-100 text-sm">
            <li v-for="sitemap in sitemaps" :key="sitemap.path" class="flex flex-wrap items-baseline gap-x-4 gap-y-0.5 py-1.5">
                <a :href="sitemap.path" target="_blank" rel="noopener noreferrer" class="primaryLink min-w-0 truncate whitespace-nowrap" :class="sitemap.is_sitemaps_index ? 'font-medium' : ''">
                    {{ pathOf(sitemap.path) }}
                </a>
                <span class="tabular-nums text-gray-600">{{ counted(sitemap.submitted_pages, ":count page", ":count pages") }}</span>
                <span :class="isStale(sitemap) ? 'text-amber-700' : 'text-gray-600'">
                    <template v-if="sitemap.is_pending">{{ ctrans("Waiting for Google to read it") }}</template>
                    <template v-else-if="sitemap.last_downloaded_at">{{ ctrans("Read by Google :date", { date: useFormatTime(sitemap.last_downloaded_at) }) }}</template>
                    <template v-else>{{ ctrans("Never read by Google") }}</template>
                </span>
                <span v-if="sitemap.errors" class="text-red-700">{{ counted(sitemap.errors, ":count error", ":count errors") }}</span>
                <span v-if="sitemap.warnings" class="text-amber-700">{{ counted(sitemap.warnings, ":count warning", ":count warnings") }}</span>
            </li>
        </ul>
    </section>
</template>

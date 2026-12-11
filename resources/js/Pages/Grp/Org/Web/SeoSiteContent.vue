<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { reactive, ref, watch } from "vue"
import { Head, Link, router } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import Textarea from "primevue/textarea"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SeoSiteWorkspace from "@/Components/Seo/SeoSiteWorkspace.vue"
import SeoContentBriefs from "@/Components/Seo/SeoContentBriefs.vue"
import { contentSuggestionFieldLabels, contentSuggestionReasonLabels } from "@/Components/Seo/contentSuggestionLabels"
import type { ContentSuggestion, SeoKeywordOptions, SeoResearchQuery } from "@/Components/Seo/types"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { Navigation } from "@/types/Tabs"

type SiteSuggestion = ContentSuggestion & { webpage: { code: string, url: string | null, route: routeType } }

/* The Content tab of our own SEO site's workspace: suggestions waiting on its webpages and content briefs (INI-715) */
const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    site: { id: number, domain: string, ownership: string, status: string, plan: string | null, country_code: string | null, competitors: string[] }
    workspace: { current: string, navigation: Navigation, routes: Record<string, routeType> }
    canEdit: boolean
    suggestions: SiteSuggestion[]
    content_briefs: object
    options: SeoKeywordOptions
    query: SeoResearchQuery
}>()

const fieldLabels = contentSuggestionFieldLabels()
const reasonLabels = contentSuggestionReasonLabels()

const drafts = reactive<Record<number, string>>({})

watch(() => props.suggestions, (items) => items.forEach((item) => drafts[item.id] ??= item.suggestion), { immediate: true })

const busy = ref<string | null>(null)
const error = ref<string | null>(null)

const visit = (key: string, url: string, data: Record<string, unknown>) => {
    router.patch(url, data, {
        preserveScroll: true,
        only: ["suggestions"],
        onStart: () => {
            busy.value = key
            error.value = null
        },
        onError: (errors) => error.value = Object.values(errors)[0] ?? null,
        onFinish: () => busy.value = null,
    })
}

const accept = (item: SiteSuggestion) => visit(`accept-${item.id}`, route(item.accept_route.name, item.accept_route.parameters), { value: drafts[item.id] })

const dismiss = (item: SiteSuggestion) => visit(`dismiss-${item.id}`, route(item.dismiss_route.name, item.dismiss_route.parameters), {})
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <SeoSiteWorkspace :site="site" :tabs="workspace" />

    <section :aria-label="ctrans('Suggestions waiting')" class="mx-4 mt-4 rounded-xl bg-white shadow-sm ring-1 ring-gray-200">
        <div class="border-b border-gray-100 px-5 py-3">
            <h2 class="flex items-center gap-2 text-sm font-semibold text-gray-900">
                {{ ctrans("Suggestions waiting") }}
                <span v-if="suggestions.length" class="rounded-full bg-[var(--app-accent-soft)] px-2 py-px text-xs font-semibold tabular-nums text-[var(--app-accent-deep)]">{{ suggestions.length }}</span>
            </h2>
            <p class="text-xs text-gray-500">{{ ctrans("Titles and meta descriptions written by AI for the webpages the audit flags or that get many Google impressions and few clicks. Nothing is published until someone uses it.") }}</p>
        </div>

        <p v-if="error" role="alert" class="px-5 pt-3 text-sm text-red-700">{{ error }}</p>

        <p v-if="!suggestions.length" class="px-5 py-4 text-sm text-gray-600">{{ ctrans("No suggestion waiting.") }}</p>

        <ul v-else class="divide-y divide-gray-100">
            <li v-for="item in suggestions" :key="item.id" class="px-5 py-3 text-sm">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <Link :href="route(item.webpage.route.name, item.webpage.route.parameters)" class="font-semibold text-gray-900 underline-offset-2 hover:underline">{{ item.webpage.code }}</Link>
                        <span class="rounded bg-gray-100 px-1.5 py-0.5 text-xs font-medium text-gray-700">{{ fieldLabels[item.field] }}</span>
                    </span>
                    <span class="rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-800 ring-1 ring-inset ring-amber-600/20">{{ reasonLabels[item.reason] ?? item.reason }}</span>
                </div>
                <p class="mt-2 text-xs text-gray-500">
                    <span class="font-medium uppercase tracking-wide">{{ ctrans("Now") }}</span>
                    <span class="ml-2" :class="item.current_value ? 'text-gray-700' : 'italic text-gray-400'">{{ item.current_value || ctrans("Not set") }}</span>
                </p>
                <Textarea v-model="drafts[item.id]" class="mt-2 w-full text-sm" autoResize :rows="item.field === 'title' ? 1 : 3" :disabled="!canEdit" :aria-label="ctrans('Suggested :field', { field: fieldLabels[item.field] })" />
                <div class="mt-1 flex items-center justify-between gap-2">
                    <span class="text-xs tabular-nums text-gray-500">{{ ctrans(":count characters", { count: (drafts[item.id] ?? "").length }) }}</span>
                    <div v-if="canEdit" class="flex gap-2">
                    <Button type="tertiary" size="xs" :label="ctrans('Dismiss')" :loading="busy === `dismiss-${item.id}`" @click="dismiss(item)" />
                    <Button type="primary" size="xs" :label="ctrans('Use this')" :loading="busy === `accept-${item.id}`" :disabled="!(drafts[item.id] ?? '').trim()" @click="accept(item)" />
                    </div>
                </div>
            </li>
        </ul>
    </section>

    <SeoContentBriefs :data="content_briefs" tab="content_briefs" :options="options" :query="query" />
</template>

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

    <section :aria-label="ctrans('Suggestions waiting')" class="mx-4 mt-4 rounded-xl bg-white ring-1 ring-gray-200">
        <div class="border-b border-gray-100 px-5 py-3">
            <h2 class="text-sm font-medium text-gray-900">{{ ctrans("Suggestions waiting") }}</h2>
            <p class="text-xs text-gray-500">{{ ctrans("Titles and meta descriptions written by AI for the webpages the audit flags or that get many Google impressions and few clicks. Nothing is published until someone uses it.") }}</p>
        </div>

        <p v-if="error" role="alert" class="px-5 pt-3 text-sm text-red-700">{{ error }}</p>

        <p v-if="!suggestions.length" class="px-5 py-4 text-sm text-gray-600">{{ ctrans("No suggestion waiting.") }}</p>

        <ul v-else class="divide-y divide-gray-100">
            <li v-for="item in suggestions" :key="item.id" class="px-5 py-3 text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                    <span>
                        <Link :href="route(item.webpage.route.name, item.webpage.route.parameters)" class="font-medium text-gray-900 underline-offset-2 hover:underline">{{ item.webpage.code }}</Link>
                        <span class="ml-2 text-gray-600">{{ fieldLabels[item.field] }}</span>
                    </span>
                    <span class="text-xs text-gray-500">{{ reasonLabels[item.reason] ?? item.reason }}</span>
                </div>
                <p class="mt-1 text-xs text-gray-500">
                    {{ ctrans("Now") }}: <span class="text-gray-700">{{ item.current_value || ctrans("Not set") }}</span>
                </p>
                <Textarea v-model="drafts[item.id]" class="mt-2 w-full text-sm" autoResize :rows="item.field === 'title' ? 1 : 3" :disabled="!canEdit" :aria-label="ctrans('Suggested :field', { field: fieldLabels[item.field] })" />
                <div v-if="canEdit" class="mt-1 flex justify-end gap-2">
                    <Button type="tertiary" size="xs" :label="ctrans('Dismiss')" :loading="busy === `dismiss-${item.id}`" @click="dismiss(item)" />
                    <Button type="primary" size="xs" :label="ctrans('Use this')" :loading="busy === `accept-${item.id}`" :disabled="!(drafts[item.id] ?? '').trim()" @click="accept(item)" />
                </div>
            </li>
        </ul>
    </section>

    <SeoContentBriefs :data="content_briefs" tab="content_briefs" :options="options" :query="query" />
</template>

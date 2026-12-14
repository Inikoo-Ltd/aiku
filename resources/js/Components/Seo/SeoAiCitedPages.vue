<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import Table from "@/Components/Table/Table.vue"
import { staticTable } from "@/Components/Seo/Ui/seoUi"
import { Link } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

type CitedPagesData = {
    days: number
    pages: {
        url: string
        webpage_code: string | null
        webpage_route: routeType | null
        prompts: number
        citations: number
        best_position: number
        last_cited: string
    }[]
    domains: {
        domain: string
        prompts: number
        citations: number
        competitor: string | null
        is_ours: boolean
    }[]
}

defineOptions({ inheritAttrs: false })

defineProps<{
    data?: CitedPagesData | null
}>()

const locale = useLocaleStore()
</script>

<template>
    <div v-if="data" class="space-y-4 px-4 py-4">
        <section class="rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Our cited pages')">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">{{ ctrans("Our pages ChatGPT cites") }}</h2>
                <p class="text-xs text-gray-500">{{ ctrans("Pages of this website given as a source in the answers of the last :days days, by the number of prompts citing them.", { days: data.days }) }}</p>
            </div>

            <p v-if="!data.pages.length" class="px-5 py-4 text-sm text-gray-600">
                {{ ctrans("No page of ours was cited in the last :days days.", { days: data.days }) }}
            </p>

            <Table v-else :resource="staticTable(data.pages)" name="ai_cited_pages">
                <template #pagination><span /></template>
                <template #cell(page)="{ item: page }">
                    <Link v-if="page.webpage_route" :href="route(page.webpage_route.name, page.webpage_route.parameters)" class="primaryLink">{{ page.webpage_code }}</Link>
                    <a :href="page.url" target="_blank" rel="noopener noreferrer" class="block truncate text-xs text-gray-500 underline-offset-2 hover:underline focus-visible:underline">{{ page.url }}</a>
                </template>
                <template #cell(prompts)="{ item: page }">{{ locale.number(page.prompts) }}</template>
                <template #cell(citations)="{ item: page }">{{ locale.number(page.citations) }}</template>
                <template #cell(best_position)="{ item: page }">{{ locale.number(page.best_position) }}</template>
                <template #cell(last_cited)="{ item: page }">{{ useFormatTime(page.last_cited) }}</template>
            </Table>
        </section>

        <section class="rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="ctrans('Most cited websites')">
            <div class="border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">{{ ctrans("Websites ChatGPT cites most") }}</h2>
                <p class="text-xs text-gray-500">{{ ctrans("The sources ChatGPT trusts for our prompts. Those that are not competitors are places worth being listed or linked from.") }}</p>
            </div>

            <p v-if="!data.domains.length" class="px-5 py-4 text-sm text-gray-600">{{ ctrans("No answer with sources yet.") }}</p>

            <Table v-else :resource="staticTable(data.domains)" name="ai_cited_domains">
                <template #pagination><span /></template>
                <template #cell(domain)="{ item: domain }">
                    {{ domain.domain }}
                    <span v-if="domain.is_ours" class="ml-1 text-xs text-gray-500">{{ ctrans("ours") }}</span>
                    <span v-else-if="domain.competitor" class="ml-1 text-xs text-gray-500">{{ ctrans("competitor :name", { name: domain.competitor }) }}</span>
                </template>
                <template #cell(prompts)="{ item: domain }">{{ locale.number(domain.prompts) }}</template>
                <template #cell(citations)="{ item: domain }">{{ locale.number(domain.citations) }}</template>
            </Table>
        </section>
    </div>
</template>

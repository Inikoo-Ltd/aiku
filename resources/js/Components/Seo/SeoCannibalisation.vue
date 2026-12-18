<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import Table from "@/Components/Table/Table.vue"
import SeoCard from "@/Components/Seo/Ui/SeoCard.vue"
import SeoExportButton from "@/Components/Seo/SeoExportButton.vue"
import { positionClass, staticTable } from "@/Components/Seo/Ui/seoUi"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

type CannibalisedKeyword = {
    keyword: string
    search_volume: number | null
    position: number
    url: string | null
    sibling_domain: string
    sibling_position: number
    sibling_url: string | null
    traffic: number | null
}

defineProps<{
    data: { rows: CannibalisedKeyword[], keywords: number | null, traffic: number | null, siblings: string[] } | null
}>()

const locale = useLocaleStore()

const number = (value: number | null) => value === null ? "-" : locale.number(Math.round(value))
</script>

<template>
    <div v-if="data" class="p-4">
        <SeoCard
            :title="ctrans('Cannibalisation')"
            :source="ctrans('Ranked keywords of our domains in the same language, DataForSEO Labs')"
            :padded="false">
            <template #actions>
                <SeoExportButton v-if="data.rows.length" table="cannibalisation" />
            </template>
            <p class="px-5 pb-3 text-sm text-gray-600">
                <template v-if="data.siblings.length">
                    {{ ctrans("Keywords both this site and another of our domains rank for in this market, where the other domain ranks above it. Its own brand keywords are left out. Compared with: :domains.", { domains: data.siblings.join(", ") }) }}
                </template>
                <template v-else>
                    {{ ctrans("None of our other domains uses this site's language, so nothing to compare.") }}
                </template>
            </p>
            <Table v-if="data.siblings.length" :resource="staticTable(data.rows)" name="cannibalisation">
                <template #cell(keyword)="{ item: row }">
                    <span class="font-medium text-gray-900">{{ row.keyword }}</span>
                    <a v-if="row.url" :href="row.url" target="_blank" rel="noopener" class="block max-w-[16rem] truncate text-xs text-gray-500 hover:underline" :title="row.url">{{ row.url }}</a>
                </template>
                <template #cell(search_volume)="{ item: row }">
                    <span class="tabular-nums">{{ number(row.search_volume) }}</span>
                </template>
                <template #cell(position)="{ item: row }">
                    <span class="tabular-nums" :class="positionClass(row.position)">{{ row.position }}</span>
                </template>
                <template #cell(sibling_domain)="{ item: row }">
                    <span class="text-gray-900">{{ row.sibling_domain }}</span>
                    <a v-if="row.sibling_url" :href="row.sibling_url" target="_blank" rel="noopener" class="block max-w-[16rem] truncate text-xs text-gray-500 hover:underline" :title="row.sibling_url">{{ row.sibling_url }}</a>
                </template>
                <template #cell(sibling_position)="{ item: row }">
                    <span class="tabular-nums" :class="positionClass(row.sibling_position)">{{ row.sibling_position }}</span>
                </template>
                <template #cell(traffic)="{ item: row }">
                    <span class="tabular-nums">{{ number(row.traffic) }}</span>
                </template>
                <template #pagination><span /></template>
            </Table>
        </SeoCard>
    </div>
</template>

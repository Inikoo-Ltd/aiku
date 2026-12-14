<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Created: Fri, 06 Nov 2026, Bali, Indonesia
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import Table from "@/Components/Table/Table.vue"
import { staticTable } from "@/Components/Seo/Ui/seoUi"
import { computed, ref } from "vue"
import { Head, Link } from "@inertiajs/vue3"
import { route } from "ziggy-js"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import SiteCrawlerLinkGraph from "@/Components/Seo/SiteCrawlerLinkGraph.vue"
import { capitalize } from "@/Composables/capitalize"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { PageHeadingTypes } from "@/types/PageHeading"
import { routeType } from "@/types/route"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown, faChevronRight, faSpider } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faSpider)

type Folder = {
    path: string | null
    name: string
    pages: number
    indexable: number
    errors: number
    children: Folder[]
}

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    structure: {
        pages: number
        depths: Array<{ label: string, depth: number | null, pages: number }>
        tree: Folder[]
    }
    isFullAudit: boolean
    routes: { crawl: routeType, linkGraph: routeType }
}>()

const locale = useLocaleStore()

const maxDepthPages = computed(() => Math.max(1, ...props.structure.depths.map((row) => row.pages)))

const share = (pages: number) => props.structure.pages ? Math.round(pages / props.structure.pages * 1000) / 10 : 0

const expanded = ref<Set<string>>(new Set())

const toggle = (path: string) => {
    const next = new Set(expanded.value)

    if (next.has(path)) {
        next.delete(path)
    } else {
        next.add(path)
    }

    expanded.value = next
}

const visibleRows = computed(() => {
    const rows: Array<Folder & { level: number }> = []

    const walk = (folders: Folder[], level: number) => {
        for (const folder of folders) {
            rows.push({ ...folder, level })

            if (folder.path && expanded.value.has(folder.path)) {
                walk(folder.children, level + 1)
            }
        }
    }

    walk(props.structure.tree, 0)

    return rows
})

const folderHref = (path: string) => route(props.routes.crawl.name, { ...(props.routes.crawl.parameters as object), tab: "internal", search: path })
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="px-4 pt-3">
        <SiteCrawlerLinkGraph :graphRoute="routes.linkGraph" :crawlRoute="routes.crawl" />
    </div>

    <div class="grid grid-cols-1 gap-6 px-4 pb-6 pt-6 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
        <section class="space-y-3" aria-labelledby="depth-title">
            <div>
                <h2 id="depth-title" class="text-base font-semibold text-gray-900">{{ ctrans("Pages by clicks from the home page") }}</h2>
                <p class="text-xs text-gray-600">{{ ctrans(":count pages that answered 200. Pages more than three clicks deep are harder for visitors and search engines to reach.", { count: locale.number(structure.pages) }) }}</p>
            </div>

            <p v-if="!structure.depths.length" class="rounded-md border border-gray-200 p-4 text-sm text-gray-600">{{ ctrans("This crawl has no page that answered 200.") }}</p>

            <Table v-else :resource="staticTable(structure.depths)" name="crawl_depths">
                <template #pagination><span /></template>
                <template #cell(label)="{ item: row }"><span :class="row.depth === null || (row.depth ?? 0) > 3 ? 'text-amber-800' : 'text-gray-800'">{{ row.label }}</span></template>
                <template #cell(bar)="{ item: row }">
                    <div class="h-3 rounded-r bg-[var(--app-accent)]" :style="{ width: row.pages ? `max(2px, ${row.pages / maxDepthPages * 100}%)` : '0' }" aria-hidden="true" />
                </template>
                <template #cell(pages)="{ item: row }">{{ locale.number(row.pages) }}</template>
                <template #cell(share)="{ item: row }">{{ locale.number(share(row.pages)) }}</template>
            </Table>

            <p v-if="!isFullAudit" class="text-xs text-gray-600">{{ ctrans("This crawl was limited, so pages it did not reach are not counted.") }}</p>
        </section>

        <section class="min-w-0 space-y-3" aria-labelledby="tree-title">
            <div>
                <h2 id="tree-title" class="text-base font-semibold text-gray-900">{{ ctrans("Folders") }}</h2>
                <p class="text-xs text-gray-600">{{ ctrans("The first three levels of the URL paths, largest first. Open a folder to see the pages in it.") }}</p>
            </div>

            <p v-if="!structure.tree.length" class="rounded-md border border-gray-200 p-4 text-sm text-gray-600">{{ ctrans("Every crawled page sits at the root of the website.") }}</p>

            <div v-else class="overflow-x-auto rounded-md border border-gray-200 bg-white">
                <Table :resource="staticTable(visibleRows)" name="crawl_folders">
                    <template #pagination><span /></template>
                    <template #cell(folder)="{ item: row }">
                        <div class="flex items-center gap-1" :style="{ paddingLeft: `${row.level * 1.25}rem` }">
                            <Button
                                v-if="row.path && row.children.length"
                                type="transparent"
                                size="xs"
                                class="shrink-0"
                                :aria-expanded="expanded.has(row.path)"
                                :tooltip="expanded.has(row.path) ? ctrans('Close :folder', { folder: row.name }) : ctrans('Open :folder', { folder: row.name })"
                                @click="toggle(row.path)"
                            >
                                <template #icon><FontAwesomeIcon :icon="expanded.has(row.path) ? faChevronDown : faChevronRight" fixed-width aria-hidden="true" /></template>
                            </Button>
                            <span v-else class="w-6 shrink-0" aria-hidden="true" />
                            <Link v-if="row.path" :href="folderHref(row.path)" class="truncate text-gray-900 hover:text-[var(--app-accent)] hover:underline focus-visible:underline focus-visible:outline-none" :title="row.path">{{ row.path }}</Link>
                            <span v-else class="text-gray-600">{{ row.name }}</span>
                        </div>
                    </template>
                    <template #cell(pages)="{ item: row }">{{ locale.number(row.pages) }}</template>
                    <template #cell(indexable)="{ item: row }">{{ locale.number(row.indexable) }}</template>
                    <template #cell(errors)="{ item: row }">{{ locale.number(row.errors) }}</template>
                </Table>
            </div>
        </section>
    </div>
</template>

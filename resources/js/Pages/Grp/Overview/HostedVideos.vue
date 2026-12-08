<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { ref } from "vue"
import Dialog from "primevue/dialog"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import Table from "@/Components/Table/Table.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faVideo, faImage, faPlay } from "@fal"

library.add(faVideo, faImage, faPlay)

interface HostedVideo {
    id: number
    url: string
    poster: string
    title: string | null
    vimeo_id: string | null
    size: number | null
    created_at: string
}

defineProps<{
    pageHead: object
    title: string
    data: object
}>()

const SPEED_TEST_BYTES = 2 * 1024 * 1024

const playing = ref<HostedVideo | null>(null)
const openedAt = ref(0)
const secondsToStart = ref<number | null>(null)
const downloadSpeed = ref<string | null>(null)

const formatSize = (bytes: number | null) => (bytes ? (bytes / 1024 / 1024).toFixed(1) + " MB" : "")

const play = (video: HostedVideo) => {
    playing.value = video
    openedAt.value = performance.now()
    secondsToStart.value = null
    downloadSpeed.value = null
    measureDownloadSpeed(video.url)
}

const onPlaying = () => {
    if (secondsToStart.value === null) {
        secondsToStart.value = (performance.now() - openedAt.value) / 1000
    }
}

const measureDownloadSpeed = async (url: string) => {
    try {
        const startedAt = performance.now()
        const response = await fetch(url, { headers: { Range: `bytes=0-${SPEED_TEST_BYTES - 1}` }, cache: "no-store" })
        const bytes = (await response.arrayBuffer()).byteLength
        const seconds = (performance.now() - startedAt) / 1000
        downloadSpeed.value = (bytes / 1024 / 1024 / seconds).toFixed(1) + " MB/s"
    } catch {
        downloadSpeed.value = ctrans("not measured")
    }
}
</script>

<template>
    <Head :title="title" />
    <PageHeading :data="pageHead" />

    <Table :resource="data" class="mt-5">
        <template #cell(poster)="{ item }">
            <img :src="item.poster" loading="lazy" alt="" class="h-11 aspect-video object-contain bg-gray-100 rounded" />
        </template>

        <template #cell(title)="{ item }">
            {{ item.title || "-" }}
        </template>

        <template #cell(vimeo_id)="{ item }">
            <a v-if="item.vimeo_id" :href="`https://vimeo.com/${item.vimeo_id}`" target="_blank" class="secondaryLink">{{ item.vimeo_id }}</a>
        </template>

        <template #cell(size)="{ item }">
            {{ formatSize(item.size) }}
        </template>

        <template #cell(created_at)="{ item }">
            {{ useFormatTime(item.created_at) }}
        </template>

        <template #cell(play)="{ item }">
            <Button type="tertiary" size="xs" icon="fal fa-play" :label="ctrans('Play')" @click="play(item)" />
        </template>
    </Table>

    <Dialog :visible="!!playing" modal dismissableMask :header="playing?.title || playing?.vimeo_id || ctrans('Video')"
        :style="{ width: 'min(960px, 95vw)' }" @update:visible="(isVisible: boolean) => !isVisible && (playing = null)">
        <template v-if="playing">
            <video :key="playing.url" :src="playing.url" :poster="playing.poster" controls autoplay playsinline
                class="w-full max-h-[70vh] bg-black rounded" @playing="onPlaying" />
            <div class="mt-3 flex gap-6 text-sm text-gray-600 tabular-nums">
                <span>{{ ctrans("Started in") }}: {{ secondsToStart === null ? "…" : secondsToStart.toFixed(2) + " s" }}</span>
                <span>{{ ctrans("Download speed") }}: {{ downloadSpeed ?? "…" }}</span>
                <span>{{ formatSize(playing.size) }}</span>
                <a :href="playing.url" target="_blank" class="secondaryLink ml-auto">{{ ctrans("Open file") }}</a>
            </div>
        </template>
    </Dialog>
</template>

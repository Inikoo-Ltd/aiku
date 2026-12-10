<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 21 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script lang="ts">
export interface SlackMessageFile {
    id: string | null
    name: string
    type: string | null
    size: number | null
    state: "ready" | "pending" | "skipped" | "not_available" | "external"
    note: string | null
    is_image: boolean
    is_video?: boolean
    opens_in_tab: boolean
    audio_type?: string | null
    url: string | null
    thumbnail_url: string | null
    external_url: string | null
}
</script>

<script setup lang="ts">
import { computed, ref } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCaretDown, faCaretRight, faCloudDownload, faDownload, faExternalLink, faFile } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { formatBytes } from "@/Composables/useUploadLimits"
import TicketAttachmentPreview, { attachmentIconFor, isPdfAttachment, isSpreadsheetAttachment, isVideoAttachment, isWordAttachment } from "@/Components/Tickets/TicketAttachmentPreview.vue"
import VoiceMessage from "@/Components/Messaging/VoiceMessage.vue"

library.add(faCaretDown, faCaretRight, faCloudDownload, faDownload, faExternalLink, faFile)

const props = defineProps<{ files: SlackMessageFile[]; voiceListened?: boolean }>()

const emit = defineEmits<{ (e: "voicePlay"): void }>()

const brokenThumbnails = ref<string[]>([])
const unplayableVideos = ref<string[]>([])

const isPlayedInline = (file: SlackMessageFile) => file.state === "ready" && !!file.url && !file.audio_type && (file.is_video ?? isVideoAttachment({ name: file.name, url: file.url })) && !unplayableVideos.value.includes(file.url)
const previewIndex = ref<number | null>(null)

const isShownAsImage = (file: SlackMessageFile) => file.is_image && !!file.url && !!file.thumbnail_url && !brokenThumbnails.value.includes(file.url)

const images = computed(() => props.files.filter(isShownAsImage))
const others = computed(() => props.files.filter((file) => !isShownAsImage(file)))
const isPreviewable = (file: SlackMessageFile) => {
    if (file.state !== "ready" || !file.url || file.audio_type) return false
    const asAttachment = { name: file.name, url: file.url }
    if (isPdfAttachment(asAttachment)) return file.opens_in_tab
    return isWordAttachment(asAttachment) || isSpreadsheetAttachment(asAttachment) || isVideoAttachment(asAttachment)
}
const previewableOthers = computed(() => others.value.filter(isPreviewable))
const previewFiles = computed(() => [
    ...images.value.map((file) => ({ name: file.name, url: file.url as string, mime: "image/*" })),
    ...previewableOthers.value.map((file) => ({ name: file.name, url: file.url as string, mime: null, size: file.size ?? undefined })),
])
const openPreview = (file: SlackMessageFile) => (previewIndex.value = images.value.length + previewableOthers.value.indexOf(file))
const isCollapsed = ref(false)
const downloadable = computed(() => props.files.filter((file) => file.state === "ready" && !!file.url && !file.audio_type))
const isDownloadingAll = ref(false)
const downloadAll = async () => {
    isDownloadingAll.value = true
    for (const file of downloadable.value) {
        const link = document.createElement("a")
        link.href = downloadUrl(file)
        link.download = file.name
        link.rel = "noopener"
        document.body.appendChild(link)
        link.click()
        link.remove()
        await new Promise((resolve) => setTimeout(resolve, 400))
    }
    isDownloadingAll.value = false
}

const downloadUrl = (file: SlackMessageFile) => {
    if ((file.url as string).startsWith("blob:")) return file.url as string
    const url = new URL(file.url as string, window.location.origin)
    url.searchParams.set("download", "1")
    return url.toString()
}

const sizeOf = (bytes: number) => (bytes >= 1024 ** 3 ? `${(bytes / 1024 ** 3).toFixed(1)}GB` : formatBytes(bytes))
const details = (file: SlackMessageFile) => [file.type, file.size ? sizeOf(file.size) : null].filter(Boolean).join(" · ")
const iconOf = (file: SlackMessageFile) => attachmentIconFor({ name: file.name, url: "" })
</script>

<template>
    <div class="mt-1">
    <div v-if="downloadable.length" class="mb-1 flex items-center gap-x-2 text-xs text-current opacity-80">
        <button type="button" class="flex items-center gap-x-1 rounded px-1 py-0.5 hover:bg-black/10 hover:opacity-100" :aria-expanded="!isCollapsed" @click="isCollapsed = !isCollapsed">
            {{ downloadable.length === 1 ? ctrans("1 attachment") : ctrans(":count attachments", { count: String(downloadable.length) }) }}
            <FontAwesomeIcon :icon="isCollapsed ? 'fal fa-caret-right' : 'fal fa-caret-down'" fixed-width aria-hidden="true" />
        </button>
        <span class="h-3 w-px bg-current opacity-40" aria-hidden="true" />
        <button type="button" class="flex items-center gap-x-1 rounded px-1 py-0.5 hover:bg-black/10 disabled:opacity-50" :disabled="isDownloadingAll" @click="downloadAll">
            <FontAwesomeIcon icon="fal fa-cloud-download" fixed-width aria-hidden="true" />{{ downloadable.length === 1 ? ctrans("Download") : ctrans("Download all") }}
        </button>
    </div>
    <div v-show="!isCollapsed" class="flex flex-wrap gap-1.5">
        <button
            v-for="(file, index) in images"
            :key="file.url ?? index"
            type="button"
            v-tooltip="file.name"
            :aria-label="ctrans('Open :name', { name: file.name })"
            class="block h-28 w-28 shrink-0 cursor-zoom-in overflow-hidden rounded border border-gray-200 bg-gray-100 hover:border-[var(--app-accent-muted)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]"
            @click="previewIndex = index">
            <img :src="file.thumbnail_url ?? ''" :alt="file.name" loading="lazy" decoding="async" class="h-full w-full object-cover" @error="brokenThumbnails.push(file.url as string)" />
        </button>

        <template v-for="(file, index) in others" :key="(file.id ?? file.name) + index">
            <VoiceMessage v-if="file.state === 'ready' && file.url && file.audio_type" :url="file.url" :type="file.audio_type" :listened="voiceListened" class="basis-full text-gray-700" @play="emit('voicePlay')" />
            <video
                v-else-if="isPlayedInline(file)"
                :src="file.url ?? ''"
                controls
                playsinline
                preload="metadata"
                :aria-label="file.name"
                class="verba-keep-colours max-h-80 w-full max-w-sm rounded bg-black"
                @error="unplayableVideos.push(file.url as string)" />
            <div v-else-if="file.state === 'ready' && file.url" class="verba-keep-colours group/file relative h-28 w-28 shrink-0 overflow-hidden rounded border border-gray-200 bg-white hover:border-[var(--app-accent-muted)]">
                <button
                    v-if="isPreviewable(file)"
                    type="button"
                    class="flex h-full w-full flex-col items-center justify-center gap-1.5 px-2 text-center hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--app-accent)]"
                    v-tooltip="file.name"
                    :aria-label="ctrans('Preview :name', { name: file.name })"
                    @click="openPreview(file)">
                    <FontAwesomeIcon :icon="iconOf(file).icon" class="text-3xl" :class="iconOf(file).class" fixed-width aria-hidden="true" />
                    <span class="line-clamp-2 w-full break-all text-xxs font-medium leading-tight text-gray-800">{{ file.name }}</span>
                    <span v-if="details(file)" class="whitespace-nowrap text-[10px] text-gray-500">{{ details(file) }}</span>
                </button>
                <a
                    v-else
                    :href="file.url"
                    :download="file.opens_in_tab ? undefined : file.name"
                    :target="file.opens_in_tab ? '_blank' : undefined"
                    :rel="file.opens_in_tab ? 'noopener' : undefined"
                    v-tooltip="file.name"
                    class="flex h-full w-full flex-col items-center justify-center gap-1.5 px-2 text-center hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--app-accent)]">
                    <FontAwesomeIcon :icon="iconOf(file).icon" class="text-3xl" :class="iconOf(file).class" fixed-width aria-hidden="true" />
                    <span class="line-clamp-2 w-full break-all text-xxs font-medium leading-tight text-gray-800">{{ file.name }}</span>
                    <span v-if="details(file)" class="whitespace-nowrap text-[10px] text-gray-500">{{ details(file) }}</span>
                </a>
                <a
                    :href="downloadUrl(file)"
                    :download="file.name"
                    class="absolute right-1 top-1 flex h-6 w-6 items-center justify-center rounded bg-white/90 text-gray-500 opacity-0 shadow-sm hover:text-[var(--app-accent-strong)] focus:opacity-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)] group-hover/file:opacity-100 max-md:opacity-100"
                    v-tooltip="ctrans('Download')"
                    :aria-label="ctrans('Download :name', { name: file.name })">
                    <FontAwesomeIcon icon="fal fa-download" fixed-width aria-hidden="true" />
                </a>
            </div>

            <a
                v-else-if="file.state === 'external' && file.external_url"
                :href="file.external_url"
                target="_blank"
                rel="noopener noreferrer"
                class="verba-keep-colours inline-flex max-w-full items-center gap-2 rounded border border-gray-200 bg-white px-2 py-1 text-xs text-gray-700 hover:border-[var(--app-accent-muted)] hover:bg-[var(--app-accent-soft)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]">
                <FontAwesomeIcon icon="fal fa-external-link" class="shrink-0 text-gray-400" fixed-width aria-hidden="true" />
                <span class="min-w-0">
                    <span class="block truncate font-medium text-gray-800">{{ file.name }}</span>
                    <span class="block whitespace-nowrap text-xxs text-gray-500">{{ ctrans("Link, opens in a new tab") }}</span>
                </span>
            </a>

            <span v-else class="verba-keep-colours inline-flex max-w-full items-center gap-2 rounded border border-dashed border-gray-300 bg-gray-50 px-2 py-1 text-xs text-gray-500">
                <FontAwesomeIcon icon="fal fa-file" class="shrink-0 text-gray-400" fixed-width aria-hidden="true" />
                <span class="min-w-0">
                    <span class="block truncate font-medium text-gray-600">{{ file.name }}</span>
                    <span class="block whitespace-nowrap text-xxs text-gray-500">{{ [file.note ?? ctrans("Not available"), details(file)].filter(Boolean).join(" · ") }}</span>
                </span>
            </span>
        </template>

    </div>
        <TicketAttachmentPreview v-model:index="previewIndex" :files="previewFiles" />
    </div>
</template>

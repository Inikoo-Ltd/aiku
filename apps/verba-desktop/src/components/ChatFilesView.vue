<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, ref, watch } from "vue"
import { downloadFile } from "../state/downloads"
import type { FilesLinksItem } from "../api/types"
import { chatPathOf, firstProblemOf, loadFilesAndLinks, type ChatPlace } from "../api/verba"
import { t, phrase } from "../i18n"
import { faDownload, faFile, faFileExcel, faFilePdf, faFileWord, faFileArchive, faFileVideo, faLink, faSearch, faTimes } from "../icons"
import { openPreview, previewItemsOf, previewKindOf, type PreviewItem } from "../state/preview"
import { dayOf } from "../state/messageText"
import { jumpToMessage, jumpToSlackMessage } from "../state/verba"
import Icon from "./Icon.vue"
import SelectMenu from "./SelectMenu.vue"
import SignedMedia from "./SignedMedia.vue"
import VideoThumb from "./VideoThumb.vue"
import { openFloatingVideo } from "../desktop/videoWindow"

const props = defineProps<{ place: ChatPlace }>()
const emit = defineEmits<{ openMessages: [] }>()

const KINDS = [
    { id: "all", label: phrase("All") },
    { id: "media", label: phrase("Media") },
    { id: "files", label: phrase("Files") },
    { id: "links", label: phrase("Links") },
]

const kind = ref("all")
const sort = ref("newest")
const SORTS = computed(() => [{ value: "newest", label: t("Newest first") }, { value: "oldest", label: t("Oldest first") }])
const query = ref("")
const items = ref<FilesLinksItem[]>([])
const nextCursor = ref<number | null>(null)
const isLoading = ref(false)
const problem = ref<string | null>(null)

const media = computed(() => items.value.filter((item) => item.kind === "media"))
const files = computed(() => items.value.filter((item) => item.kind === "file"))
const links = computed(() => items.value.filter((item) => item.kind === "link"))

type ImageRef = string | { original?: string | null, original_2x?: string | null } | null | undefined

const addressOf = (image: ImageRef) => (typeof image === "string" ? image : image?.original_2x || image?.original || null)
const isVideo = (item: FilesLinksItem) => !!item.file?.is_video
const mediaUrlOf = (item: FilesLinksItem) => (isVideo(item) ? null : addressOf(item.media?.image as ImageRef) || item.media?.gif_url || addressOf(item.media?.thumbnail as ImageRef) || item.file?.url || null)
const tileUrlOf = (item: FilesLinksItem) => (isVideo(item) ? null : addressOf(item.media?.thumbnail as ImageRef) || addressOf(item.media?.image as ImageRef) || item.media?.gif_url || item.file?.thumbnail_url || item.file?.url || null)
const mediaNameOf = (item: FilesLinksItem) => item.media?.name || item.file?.name || t("Image")
const mediaPreviews = computed<PreviewItem[]>(() => media.value.flatMap((item) => {
    const url = mediaUrlOf(item)
    return url ? [{ url, name: mediaNameOf(item), kind: "image" as const }] : []
}))
const filePreviews = computed(() => previewItemsOf(files.value.flatMap((item) => (item.file ? [item.file] : []))))

function openMedia(item: FilesLinksItem) {
    if (isVideo(item) && item.file?.url) {
        void openFloatingVideo({ url: item.file.url, name: mediaNameOf(item), at: 0 })
        return
    }
    const url = mediaUrlOf(item)
    if (url) {
        openPreview(mediaPreviews.value, url)
    } else {
        showInChat(item)
    }
}

function openFile(item: FilesLinksItem) {
    if (!item.file) {
        return
    }
    if (previewKindOf(item.file)) {
        openPreview(filePreviews.value, item.file.url)
    } else {
        void downloadFile(item.file.url, item.file.name)
    }
}

async function load(more = false) {
    isLoading.value = true
    problem.value = null
    try {
        const page = await loadFilesAndLinks(props.place, kind.value, sort.value, query.value.trim(), more ? nextCursor.value : null)
        items.value = more ? [...items.value, ...page.items] : page.items
        nextCursor.value = page.next_cursor
    } catch (error) {
        problem.value = firstProblemOf(error)
    } finally {
        isLoading.value = false
    }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(query, () => {
    clearTimeout(searchTimer)
    searchTimer = setTimeout(() => void load(), 300)
})
watch(() => [chatPathOf(props.place), kind.value, sort.value], () => void load(), { immediate: true })

function fileIcon(name: string) {
    const extension = name.split(".").pop()?.toLowerCase() ?? ""
    if (["xls", "xlsx", "csv", "ods"].includes(extension)) return faFileExcel
    if (extension === "pdf") return faFilePdf
    if (["doc", "docx", "odt", "rtf"].includes(extension)) return faFileWord
    if (["zip", "rar", "7z"].includes(extension)) return faFileArchive
    if (["mp4", "mov", "webm", "mkv", "avi", "m4v"].includes(extension)) return faFileVideo
    return faFile
}

const fileSize = (bytes?: number | null) => (bytes ? (bytes > 1048576 ? t(":size MB", { size: (bytes / 1048576).toFixed(1) }) : t(":size KB", { size: Math.max(1, Math.round(bytes / 1024)) })) : "")
const domainOf = (url: string) => {
    try {
        return new URL(url).hostname.replace(/^www\./, "")
    } catch {
        return url
    }
}

async function showInChat(item: FilesLinksItem) {
    emit("openMessages")
    if (props.place.kind === "slack") {
        if (item.ts) {
            await jumpToSlackMessage(props.place.id, item.ts)
        }
        return
    }
    await jumpToMessage(item.message_id)
}
</script>

<template>
    <section class="files-view">
        <div class="toolbar">
            <div class="segments" role="tablist">
                <button v-for="option in KINDS" :key="option.id" type="button" role="tab" :aria-selected="kind === option.id" :class="{ active: kind === option.id }" @click="kind = option.id">{{ t(option.label) }}</button>
            </div>
            <label class="search"><Icon :icon="faSearch" /><input v-model="query" :placeholder="t('Search files and links')" :aria-label="t('Search files and links')"><button v-if="query" type="button" class="search-clear" :aria-label="t('Clear search')" @click.prevent="query = ''"><Icon :icon="faTimes" /></button></label>
            <SelectMenu v-model="sort" :label="t('Sort')" :options="SORTS" />
        </div>

        <p v-if="problem" class="problem">{{ problem }}</p>

        <div class="results">
            <template v-if="media.length">
                <h3 v-if="kind === 'all'">{{ t("Media") }}</h3>
                <div class="media-grid">
                    <div v-for="item in media" :key="item.key" class="media-cell">
                        <button type="button" class="media-tile" :title="`${item.shared_by} · ${dayOf(item.sent_at)}`" @click="openMedia(item)">
                            <VideoThumb v-if="isVideo(item) && item.file?.url" :url="item.file.url" :name="mediaNameOf(item)" :size="item.file.size" />
                            <SignedMedia v-else-if="tileUrlOf(item)" :url="tileUrlOf(item)!" kind="image" :alt="mediaNameOf(item)" />
                            <span v-else class="media-name"><Icon :icon="isVideo(item) ? faFileVideo : faFile" /> {{ mediaNameOf(item) }}</span>
                        </button>
                        <button type="button" class="media-jump" @click="showInChat(item)">{{ t("Show in chat") }}</button>
                    </div>
                </div>
            </template>

            <template v-if="files.length">
                <h3 v-if="kind === 'all'">{{ t("Files") }}</h3>
                <div class="list">
                    <div v-for="item in files" :key="item.key" class="row">
                        <span class="file-icon"><Icon :icon="fileIcon(item.file?.name ?? '')" /></span>
                        <button type="button" class="row-main" :title="item.file && previewKindOf(item.file) ? t('Preview') : t('Download')" @click="openFile(item)">
                            <strong>{{ item.file?.name }}</strong>
                            <span class="meta">{{ item.shared_by }} · {{ dayOf(item.sent_at) }}{{ item.file?.size ? ` · ${fileSize(item.file.size)}` : "" }}</span>
                        </button>
                        <button type="button" class="link-button" @click="showInChat(item)">{{ t("Show in chat") }}</button>
                        <button v-if="item.file" type="button" class="row-download" :title="t('Download :name', { name: item.file.name })" :aria-label="t('Download :name', { name: item.file.name })" @click="downloadFile(item.file.url, item.file.name)"><Icon :icon="faDownload" /></button>
                    </div>
                </div>
            </template>

            <template v-if="links.length">
                <h3 v-if="kind === 'all'">{{ t("Links") }}</h3>
                <div class="list">
                    <div v-for="item in links" :key="item.key" class="row">
                        <span class="file-icon link"><Icon :icon="faLink" /></span>
                        <button type="button" class="row-main" @click="item.link && openUrl(item.link.url)">
                            <strong>{{ item.link?.text || item.link?.url }}</strong>
                            <span class="meta">{{ domainOf(item.link?.url ?? "") }} · {{ item.shared_by }} · {{ dayOf(item.sent_at) }}</span>
                        </button>
                        <button type="button" class="link-button" @click="showInChat(item)">{{ t("Show in chat") }}</button>
                    </div>
                </div>
            </template>

            <p v-if="!isLoading && !items.length" class="empty">{{ query ? t("Nothing matches.") : t("Nothing has been shared in this chat yet.") }}</p>
            <button v-if="nextCursor" type="button" class="button more" :disabled="isLoading" @click="load(true)">{{ t("Show more") }}</button>
        </div>
    </section>
</template>

<style scoped>
.files-view {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
}

.toolbar {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: center;
    padding: 12px 24px;
    border-bottom: 1px solid var(--chat-line);
}

.segments {
    display: inline-flex;
    height: 34px;
    padding: 3px;
    gap: 2px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 9px;
    background: var(--surface-soft);
}

.segments button {
    border: 0;
    border-radius: 6px;
    background: transparent;
    color: var(--chat-muted);
    padding: 0 16px;
    min-width: 56px;
    font-size: 13px;
    font-weight: 700;
}

.segments button {
    transition: background-color 0.14s var(--ease-out), color 0.14s var(--ease-out), box-shadow 0.14s var(--ease-out);
}

.segments button:hover:not(.active) {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.segments button:focus-visible {
    outline: 2px solid color-mix(in srgb, var(--desk-accent) 60%, transparent);
    outline-offset: 1px;
}

.segments button.active {
    background: var(--desk-accent);
    color: var(--desk-accent-text);
    font-weight: 700;
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.18);
}

.segments button.active:hover {
    background: color-mix(in srgb, var(--desk-accent) 88%, #ffffff);
}

.search {
    flex: 1 1 220px;
    display: flex;
    align-items: center;
    gap: 8px;
    height: 34px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 9px;
    padding: 0 6px 0 12px;
    background: var(--surface);
    color: var(--chat-muted);
    transition: border-color 0.12s, box-shadow 0.12s;
}

.search:focus-within {
    border-color: var(--desk-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--desk-accent) 18%, transparent);
}

.search input {
    flex: 1;
    min-width: 0;
    height: 100%;
    border: 0;
    outline: none;
    background: transparent;
    padding: 0;
    font-size: 14px;
    color: var(--chat-text);
}

.search input::placeholder {
    color: var(--chat-faint);
}

.search-clear {
    width: 24px;
    height: 24px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: transparent;
    color: var(--chat-muted);
    font-size: 11px;
}

.search-clear:hover {
    background: var(--surface-hover);
    color: var(--chat-text);
}

.toolbar :deep(.select-button) {
    height: 34px;
    border-radius: 9px;
}

.results {
    flex: 1;
    overflow: auto;
    padding: 8px 24px 24px;
}

h3 {
    margin: 16px 0 8px;
    font-size: 13px;
    font-weight: 900;
    color: var(--chat-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.media-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
    gap: 8px;
}

.media-cell {
    position: relative;
}

.media-tile {
    width: 100%;
    aspect-ratio: 1;
    border: 0;
    padding: 0;
    border-radius: 8px;
    overflow: hidden;
    background: var(--surface-soft);
    display: grid;
    place-items: center;
    cursor: zoom-in;
}

.media-jump {
    position: absolute;
    left: 6px;
    bottom: 6px;
    padding: 4px 8px;
    border: none;
    border-radius: 6px;
    background: rgba(20, 20, 24, 0.78);
    color: #fff;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    opacity: 0;
    transition: opacity 0.15s var(--ease-out);
}

.media-cell:hover .media-jump,
.media-jump:focus-visible {
    opacity: 1;
}

.row-download {
    width: 32px;
    height: 32px;
    flex: none;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    background: var(--surface-soft);
    color: var(--chat-text);
    font-size: 14px;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: background-color 0.15s var(--ease-out), color 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
}

.row-download:hover {
    background: var(--desk-accent);
    border-color: var(--desk-accent);
    color: var(--desk-accent-text);
}

.media-tile :deep(img),
.media-tile :deep(.loading) {
    width: 100%;
    height: 100%;
    max-width: none;
    max-height: none;
    margin: 0;
    object-fit: cover;
    border-radius: 0;
}

.media-name {
    font-size: 12px;
    padding: 8px;
}

.list {
    display: flex;
    flex-direction: column;
    border: 1px solid var(--chat-line);
    border-radius: 10px;
    overflow: hidden;
}

.row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 14px;
    background: var(--surface);
}

.row + .row {
    border-top: 1px solid var(--chat-line);
}

.row:hover {
    background: var(--surface-soft);
}

.file-icon {
    width: 36px;
    height: 36px;
    flex: none;
    border-radius: 8px;
    background: #eef1f6;
    color: #4a5a78;
    display: grid;
    place-items: center;
    font-size: 18px;
}

.file-icon.link {
    background: #eaf3fb;
    color: var(--link);
}

.row-main {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
    border: 0;
    background: transparent;
    padding: 0;
    text-align: left;
}

.row-main strong {
    font-size: 14px;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.meta {
    font-size: 12px;
    color: var(--chat-muted);
}

.link-button {
    border: 0;
    background: transparent;
    color: var(--link);
    font-size: 13px;
    white-space: nowrap;
    opacity: 0;
}

.row:hover .link-button,
.link-button:focus-visible {
    opacity: 1;
}

.empty {
    margin: 40px 0;
    text-align: center;
    color: var(--chat-muted);
}

.more {
    margin-top: 12px;
}
</style>

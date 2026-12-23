<script setup lang="ts">
import { openUrl } from "@tauri-apps/plugin-opener"
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue"
import { fileBytes, viewableUrl } from "../api/media"
import { copyImage } from "../state/copyImage"
import { downloadFile } from "../state/downloads"
import { faChevronLeft, faChevronRight, faCopy, faDownload, faMinus, faPlus, faTimes } from "../icons"
import { localeTag, t } from "../i18n"
import { closePreview, extensionOf, preview, stepPreview, type PreviewItem } from "../state/preview"
import FloatingLayer from "./FloatingLayer.vue"
import Icon from "./Icon.vue"
import VideoPlayer from "./VideoPlayer.vue"

const PREVIEW_LAYER = 200
const MAX_SCALE = 8
const SHEET_ROWS = 2000
const SHEET_COLUMNS = 100

const item = computed<PreviewItem | null>(() => preview.items[preview.index] ?? null)
const isLoading = ref(false)
const problem = ref<string | null>(null)

const imageSource = ref<string | null>(null)
const pdfSource = ref<string | null>(null)
const documentHost = ref<HTMLElement | null>(null)
const sheetNames = ref<string[]>([])
const activeSheet = ref("")
const sheetHtml = ref("")
const isSheetCut = ref(false)
const workbook = shallowRef<unknown>(null)

const stage = ref<HTMLElement | null>(null)
const image = ref<HTMLImageElement | null>(null)
const scale = ref(1)
const offset = ref({ x: 0, y: 0 })
const fitRatio = ref(1)
const drag = ref<{ x: number, y: number, startX: number, startY: number } | null>(null)

const zoomPercent = computed(() => Math.round(scale.value * fitRatio.value * 100))
const imageStyle = computed(() => ({ transform: `translate(${offset.value.x}px, ${offset.value.y}px) scale(${scale.value})` }))
const kindLabel = computed(() => (item.value ? { image: t("Image"), pdf: t("PDF"), docx: t("Word document"), sheet: t("Spreadsheet"), video: t("Video") }[item.value.kind] : ""))

function fileSize(size?: number | null) {
    if (!size) {
        return ""
    }
    return size < 1_000_000 ? t(":size KB", { size: Math.max(1, Math.round(size / 1000)) }) : t(":size MB", { size: (size / 1_000_000).toFixed(1) })
}

function resetZoom() {
    scale.value = 1
    offset.value = { x: 0, y: 0 }
}

function forgetPdf() {
    if (pdfSource.value) {
        URL.revokeObjectURL(pdfSource.value)
    }
    pdfSource.value = null
}

function measureFit() {
    const element = image.value
    fitRatio.value = element && element.naturalWidth ? element.clientWidth / element.naturalWidth : 1
}

function zoomAt(nextScale: number, clientX?: number, clientY?: number) {
    const area = stage.value?.getBoundingClientRect()
    const target = Math.min(MAX_SCALE, Math.max(1, nextScale))
    if (!area || target === 1) {
        resetZoom()
        return
    }
    const pointX = clientX === undefined ? 0 : clientX - (area.left + area.width / 2)
    const pointY = clientY === undefined ? 0 : clientY - (area.top + area.height / 2)
    const ratio = target / scale.value
    offset.value = { x: pointX - (pointX - offset.value.x) * ratio, y: pointY - (pointY - offset.value.y) * ratio }
    scale.value = target
}

function onWheel(event: WheelEvent) {
    event.preventDefault()
    zoomAt(scale.value * Math.exp(-event.deltaY * 0.0015), event.clientX, event.clientY)
}

function onDoubleClick(event: MouseEvent) {
    if (scale.value > 1) {
        resetZoom()
    } else {
        zoomAt(Math.max(2, 1 / fitRatio.value), event.clientX, event.clientY)
    }
}

function startDrag(event: PointerEvent) {
    if (scale.value === 1) {
        return
    }
    drag.value = { x: offset.value.x, y: offset.value.y, startX: event.clientX, startY: event.clientY }
    ;(event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
}

function moveDrag(event: PointerEvent) {
    if (drag.value) {
        offset.value = { x: drag.value.x + event.clientX - drag.value.startX, y: drag.value.y + event.clientY - drag.value.startY }
    }
}

function endDrag() {
    drag.value = null
}

async function showSheet(name: string) {
    const XLSX = await import("xlsx")
    const book = workbook.value as ReturnType<typeof XLSX.read>
    const sheet = book.Sheets[name]
    activeSheet.value = name
    isSheetCut.value = false
    if (!sheet || !sheet["!ref"]) {
        sheetHtml.value = ""
        return
    }
    const range = XLSX.utils.decode_range(sheet["!ref"])
    const lastRow = Math.min(range.e.r, range.s.r + SHEET_ROWS - 1)
    const lastColumn = Math.min(range.e.c, range.s.c + SHEET_COLUMNS - 1)
    isSheetCut.value = lastRow < range.e.r || lastColumn < range.e.c
    const shown = { ...sheet, "!ref": XLSX.utils.encode_range({ s: range.s, e: { r: lastRow, c: lastColumn } }) }
    sheetHtml.value = XLSX.utils.sheet_to_html(shown, { header: "", footer: "" })
}

async function load(current: PreviewItem | null) {
    resetZoom()
    forgetPdf()
    imageSource.value = null
    sheetHtml.value = ""
    sheetNames.value = []
    workbook.value = null
    problem.value = null
    if (!current) {
        return
    }
    isLoading.value = true
    try {
        if (current.kind === "image") {
            imageSource.value = await viewableUrl(current.url)
        } else if (current.kind === "pdf") {
            const bytes = await fileBytes(current.url)
            pdfSource.value = URL.createObjectURL(new Blob([bytes], { type: "application/pdf" }))
        } else if (current.kind === "docx") {
            const [bytes, { renderAsync }] = await Promise.all([fileBytes(current.url), import("docx-preview")])
            isLoading.value = false
            await nextTick()
            if (documentHost.value && item.value === current) {
                documentHost.value.innerHTML = ""
                await renderAsync(bytes, documentHost.value, undefined, { className: "docx", inWrapper: true, breakPages: true, renderHeaders: true, renderFooters: true })
            }
        } else {
            const [bytes, XLSX] = await Promise.all([fileBytes(current.url), import("xlsx")])
            const book = XLSX.read(bytes, { type: "array", dense: false })
            if (item.value !== current) {
                return
            }
            workbook.value = book
            sheetNames.value = book.SheetNames
            await showSheet(book.SheetNames[0] ?? "")
        }
    } catch {
        if (item.value === current) {
            problem.value = t("This :type could not be shown here. Download it to open it.", { type: extensionOf(current.name).toUpperCase() || t("file") })
        }
    } finally {
        if (item.value === current) {
            isLoading.value = false
        }
    }
}

const menuPoint = ref<{ x: number, y: number } | null>(null)

function choose(action: () => void) {
    menuPoint.value = null
    action()
}

function copyPicture() {
    if (item.value?.kind === "image") {
        void copyImage(item.value.url)
    }
}

function download() {
    if (item.value) {
        void downloadFile(item.value.url, item.value.name)
    }
}

function keepLinksInside(event: MouseEvent) {
    const link = (event.target as HTMLElement).closest("a")
    if (!link) {
        return
    }
    event.preventDefault()
    const href = link.getAttribute("href") ?? ""
    if (/^(https?:|mailto:)/i.test(href)) {
        void openUrl(href).catch(() => undefined)
    }
}

function onKey(event: KeyboardEvent) {
    if (!item.value || menuPoint.value) {
        return
    }
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "c" && item.value.kind === "image" && !window.getSelection()?.toString()) {
        event.preventDefault()
        event.stopPropagation()
        copyPicture()
        return
    }
    const handled = ["Escape", "ArrowLeft", "ArrowRight", "+", "=", "-", "0"]
    if (!handled.includes(event.key) || (event.target as HTMLElement).closest("input, textarea, [contenteditable='true']")) {
        return
    }
    event.preventDefault()
    event.stopPropagation()
    if (event.key === "Escape") {
        closePreview()
    } else if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
        stepPreview(event.key === "ArrowRight" ? 1 : -1)
    } else if (item.value.kind === "image") {
        if (event.key === "0") {
            resetZoom()
        } else {
            zoomAt(scale.value * (event.key === "-" ? 1 / 1.25 : 1.25))
        }
    }
}

watch(item, (current) => {
    menuPoint.value = null
    void load(current)
})

onMounted(() => window.addEventListener("keydown", onKey, true))
onBeforeUnmount(() => {
    window.removeEventListener("keydown", onKey, true)
    forgetPdf()
})
</script>

<template>
    <Teleport to="body">
        <Transition name="preview">
            <div v-if="item" class="preview" role="dialog" aria-modal="true" :aria-label="item.name" @click.self="closePreview">
                <header class="bar">
                    <div class="title">
                        <strong>{{ item.name }}</strong>
                        <span>{{ kindLabel }}<template v-if="item.size"> · {{ fileSize(item.size) }}</template><template v-if="preview.items.length > 1"> · {{ t(":current of :total", { current: preview.index + 1, total: preview.items.length }) }}</template></span>
                    </div>
                    <div v-if="item.kind === 'image' && imageSource" class="zoom">
                        <button type="button" class="tool" :title="t('Zoom out')" :aria-label="t('Zoom out')" :disabled="scale <= 1" @click="zoomAt(scale / 1.25)"><Icon :icon="faMinus" /></button>
                        <button type="button" class="percent" :title="t('Fit to screen')" @click="resetZoom">{{ zoomPercent }}%</button>
                        <button type="button" class="tool" :title="t('Zoom in')" :aria-label="t('Zoom in')" :disabled="scale >= 8" @click="zoomAt(scale * 1.25)"><Icon :icon="faPlus" /></button>
                    </div>
                    <button v-if="item.kind === 'image' && imageSource" type="button" class="tool" :title="t('Copy image')" :aria-label="t('Copy image')" @click="copyPicture"><Icon :icon="faCopy" /></button>
                    <button type="button" class="download" @click="download"><Icon :icon="faDownload" /> {{ t("Download") }}</button>
                    <button type="button" class="tool" :title="t('Close')" :aria-label="t('Close')" @click="closePreview"><Icon :icon="faTimes" /></button>
                </header>

                <div class="body" @click.self="closePreview">
                    <div v-if="isLoading" class="state"><span class="spinner" /> {{ t("Opening :name…", { name: item.name }) }}</div>
                    <div v-else-if="problem" class="state problem">
                        <p>{{ problem }}</p>
                        <button type="button" class="download" @click="download"><Icon :icon="faDownload" /> {{ t("Download") }}</button>
                    </div>

                    <div
                        v-else-if="item.kind === 'image' && imageSource"
                        ref="stage"
                        class="stage"
                        :class="{ zoomed: scale > 1, dragging: drag }"
                        @wheel="onWheel"
                        @click.self="scale === 1 && closePreview()"
                    >
                        <img
                            ref="image"
                            :src="imageSource"
                            :alt="item.name"
                            :style="imageStyle"
                            draggable="false"
                            @load="measureFit"
                            @contextmenu.prevent="menuPoint = { x: $event.clientX, y: $event.clientY }"
                            @dblclick="onDoubleClick"
                            @pointerdown="startDrag"
                            @pointermove="moveDrag"
                            @pointerup="endDrag"
                            @pointercancel="endDrag"
                        >
                    </div>

                    <div v-else-if="item.kind === 'video'" class="video-stage"><VideoPlayer :key="item.url" :src="item.url" autoplay fill /></div>

                    <iframe v-else-if="item.kind === 'pdf' && pdfSource" :src="pdfSource" class="pdf" :title="item.name" />

                    <div v-else-if="item.kind === 'docx'" ref="documentHost" class="document" @click="keepLinksInside" />

                    <div v-else-if="item.kind === 'sheet'" class="sheet">
                        <div v-if="sheetNames.length > 1" class="tabs" role="tablist">
                            <button v-for="name in sheetNames" :key="name" type="button" role="tab" :aria-selected="name === activeSheet" :class="{ active: name === activeSheet }" @click="showSheet(name)">{{ name }}</button>
                        </div>
                        <div class="grid" @click="keepLinksInside" v-html="sheetHtml" />
                        <p v-if="isSheetCut" class="cut">{{ t("Showing the first :rows rows and :columns columns. Download the file to see all of it.", { rows: SHEET_ROWS.toLocaleString(localeTag()), columns: SHEET_COLUMNS }) }}</p>
                    </div>
                </div>

                <FloatingLayer v-if="menuPoint" :point="menuPoint" :above="PREVIEW_LAYER" @close="menuPoint = null">
                    <div class="menu" role="menu">
                        <button type="button" @click="choose(copyPicture)"><Icon :icon="faCopy" /> {{ t("Copy image") }}</button>
                        <button type="button" @click="choose(download)"><Icon :icon="faDownload" /> {{ t("Download") }}</button>
                    </div>
                </FloatingLayer>

                <template v-if="preview.items.length > 1">
                    <button type="button" class="step previous" :aria-label="t('Previous file')" :title="t('Previous')" @click="stepPreview(-1)"><Icon :icon="faChevronLeft" /></button>
                    <button type="button" class="step next" :aria-label="t('Next file')" :title="t('Next')" @click="stepPreview(1)"><Icon :icon="faChevronRight" /></button>
                </template>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.preview {
    position: fixed;
    inset: 0;
    z-index: 200;
    display: flex;
    flex-direction: column;
    background: rgba(12, 12, 16, 0.92);
    backdrop-filter: blur(6px);
    color: #fff;
}

.preview-enter-active,
.preview-leave-active {
    transition: opacity 0.18s var(--ease-out);
}

.preview-enter-from,
.preview-leave-to {
    opacity: 0;
}

.bar {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 14px 10px var(--window-buttons-room, 14px);
    flex: none;
}

.title {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.title strong {
    font-size: 14px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.title span {
    font-size: 12px;
    color: rgba(255, 255, 255, 0.6);
}

.zoom {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 2px;
    margin-right: 6px;
    border-radius: 9px;
    background: rgba(255, 255, 255, 0.08);
}

.tool,
.percent,
.download,
.step {
    border: none;
    color: #fff;
    font: inherit;
    cursor: pointer;
    transition: background-color 0.15s var(--ease-out), opacity 0.15s var(--ease-out);
}

.tool {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: transparent;
    font-size: 15px;
    display: grid;
    place-items: center;
}

.tool:hover:not(:disabled),
.percent:hover {
    background: rgba(255, 255, 255, 0.14);
}

.tool:disabled {
    opacity: 0.35;
    cursor: default;
}

.percent {
    min-width: 52px;
    height: 32px;
    border-radius: 8px;
    background: transparent;
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.download {
    height: 34px;
    padding: 0 14px;
    border-radius: 8px;
    background: var(--desk-accent);
    color: var(--desk-accent-text, #fff);
    font-size: 13px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 7px;
}

.download:hover {
    filter: brightness(1.08);
}

.body {
    position: relative;
    flex: 1;
    min-height: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 64px 24px;
}

.state {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 14px;
    font-size: 14px;
    color: rgba(255, 255, 255, 0.75);
}

.state:not(.problem) {
    flex-direction: row;
}

.problem p {
    margin: 0;
    max-width: 360px;
    text-align: center;
}

.spinner {
    width: 18px;
    height: 18px;
    border: 2px solid rgba(255, 255, 255, 0.25);
    border-top-color: #fff;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

.stage {
    position: absolute;
    inset: 0 64px 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
}

.stage img {
    max-width: 100%;
    max-height: 100%;
    border-radius: 4px;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.5);
    transform-origin: center;
    transition: transform 0.12s var(--ease-out);
    cursor: zoom-in;
    user-select: none;
}

.stage.zoomed img {
    cursor: grab;
}

.stage.dragging img {
    cursor: grabbing;
    transition: none;
}

.pdf {
    width: min(1000px, 100%);
    height: 100%;
    border: none;
    border-radius: 8px;
    background: #fff;
}

.document {
    width: min(960px, 100%);
    height: 100%;
    overflow: auto;
    border-radius: 8px;
    background: #e9e9ee;
}

.document :deep(.docx-wrapper) {
    background: transparent;
    padding: 24px 0;
}

.document :deep(.docx-wrapper > section.docx) {
    box-shadow: 0 2px 12px rgba(0, 0, 0, 0.18);
    margin-bottom: 20px;
}

.sheet {
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
    border-radius: 8px;
    overflow: hidden;
    background: #fff;
    color: #1d1c1d;
}

.tabs {
    display: flex;
    gap: 2px;
    padding: 6px 6px 0;
    background: #f1f0f4;
    border-bottom: 1px solid #dcdbe2;
    overflow-x: auto;
    flex: none;
}

.tabs button {
    padding: 7px 14px;
    border: none;
    border-radius: 7px 7px 0 0;
    background: transparent;
    color: #55545c;
    font: inherit;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
}

.tabs button:hover {
    background: #e6e5eb;
}

.tabs button.active {
    background: #fff;
    color: #1d1c1d;
    box-shadow: inset 0 2px 0 var(--desk-accent);
}

.grid {
    flex: 1;
    overflow: auto;
}

.grid :deep(table) {
    border-collapse: collapse;
    font-size: 12px;
    font-variant-numeric: tabular-nums;
}

.grid :deep(td) {
    min-width: 64px;
    max-width: 320px;
    padding: 5px 8px;
    border: 1px solid #e3e2e8;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.grid :deep(tr:first-child td) {
    position: sticky;
    top: 0;
    background: #f7f6f9;
    font-weight: 700;
}

.grid :deep(tr:hover td) {
    background: #faf9fc;
}

.cut {
    margin: 0;
    padding: 8px 12px;
    border-top: 1px solid #e3e2e8;
    background: #fff8e6;
    color: #6b5200;
    font-size: 12px;
    flex: none;
}

.step {
    position: absolute;
    top: 50%;
    width: 42px;
    height: 42px;
    margin-top: -21px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.1);
    font-size: 16px;
    display: grid;
    place-items: center;
}

.step:hover {
    background: rgba(255, 255, 255, 0.2);
}

.previous {
    left: 12px;
}

.next {
    right: 12px;
}
.video-stage {
    width: min(960px, 92vw);
    height: min(560px, 70vh);
    display: grid;
    place-items: center;
}
</style>

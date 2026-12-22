<!--
  - Author Louis Perez
  - Created on 18-10-2026-04h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script lang="ts">
import { ref as sharedRef } from "vue"

const mountedZoomableViewers: number[] = []
const activeZoomableViewer = sharedRef<number | null>(null)
let viewerSequence = 0

export interface ArtworkPin {
    id: number
    number: number
    x: number
    y: number
    page: number
    resolved: boolean
    active?: boolean
}

export interface ArtworkStroke {
    id: number
    number: number
    page: number
    points: [number, number][]
    resolved: boolean
    active?: boolean
}

export type MarkupTool = "pin" | "draw" | null
</script>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue"
import { useEventListener } from "@vueuse/core"
import pdfWorkerUrl from "pdfjs-dist/legacy/build/pdf.worker.min.mjs?url"
import { ctrans } from "@/Composables/useTrans"
import { markupColour } from "@/Components/Goods/ProductDevelopment/Design/boxNet"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faSearchMinus, faSearchPlus, faExpandArrows } from "@fal"
library.add(faSearchMinus, faSearchPlus, faExpandArrows)

const props = defineProps<{
    upload: { kind: "pdf" | "image", preview_url: string, name?: string }
    pins?: ArtworkPin[]
    strokes?: ArtworkStroke[]
    tool?: MarkupTool
    maxPages?: number
    nextNumber?: number
    zoomable?: boolean
    fill?: boolean
}>()

const emit = defineEmits<{
    pin: [point: { x: number, y: number, page: number }]
    stroke: [stroke: { page: number, points: [number, number][] }]
    focus: [id: number]
}>()

const MIN_STEP = 0.004
const MAX_POINTS = 600
const ZOOM_MIN = 0.2
const ZOOM_MAX = 8
const ZOOM_STEP = 1.25
const PAN_THRESHOLD = 4
const MAX_CANVAS_PIXELS = 16_000_000
const MAX_CANVAS_SIDE = 16_000
const DARK_BACKDROP = 0.45
const SAMPLE_COLUMNS = 24
const SAMPLE_ROWS = 6

const viewerId = ++viewerSequence
const container = ref<HTMLElement | null>(null)
const scroller = ref<HTMLElement | null>(null)
const fitWidth = ref(0)
const zoom = ref(1)
const pages = shallowRef<{ number: number, ratio: number }[]>([])
const canvases = ref<Record<number, HTMLCanvasElement | null>>({})
const pageElements: Record<number, HTMLElement | null> = {}
const loading = ref(false)
const failed = ref(false)
const drawing = ref<{ page: number, points: [number, number][] } | null>(null)
const hovered = ref(false)
const spaceHeld = ref(false)
const panning = ref(false)
const zoomBar = ref<HTMLElement | null>(null)
const backdropIsDark = ref(false)
let resizeObserver: ResizeObserver | null = null
let visibilityObserver: IntersectionObserver | null = null
const visiblePages = new Set<number>()
const renderedWidths: Record<number, number> = {}
let pdfDocument: any = null
let renderToken = 0
const renderTasks: Record<number, any> = {}
let gesture: { pointerId: number, page: number, point: [number, number], startX: number, startY: number, scrollLeft: number, scrollTop: number, moved: boolean } | null = null

const renderWidth = computed(() => fitWidth.value * (props.zoomable ? zoom.value : 1))
const zoomPercent = computed(() => Math.round(zoom.value * 100))

let pdfjs: typeof import("pdfjs-dist/legacy/build/pdf.mjs") | null = null
async function loadPdfjs() {
    if (!pdfjs) {
        pdfjs = await import("pdfjs-dist/legacy/build/pdf.mjs")
        pdfjs.GlobalWorkerOptions.workerSrc = pdfWorkerUrl
    }
    return pdfjs
}

async function loadPdf() {
    loading.value = true
    failed.value = false
    try {
        const { getDocument } = await loadPdfjs()
        pdfDocument = await getDocument({ url: props.upload.preview_url }).promise
        const count = Math.min(pdfDocument.numPages, props.maxPages ?? 50)
        const list = []
        for (let number = 1; number <= count; number++) {
            const page = await pdfDocument.getPage(number)
            const viewport = page.getViewport({ scale: 1 })
            list.push({ number, ratio: viewport.height / viewport.width })
        }
        pages.value = list
    } catch {
        failed.value = true
    } finally {
        loading.value = false
    }
}

function canvasScale(cssWidth: number, cssHeight: number): number {
    return Math.min(
        window.devicePixelRatio || 1,
        2,
        Math.sqrt(MAX_CANVAS_PIXELS / (cssWidth * cssHeight)),
        MAX_CANVAS_SIDE / Math.max(cssWidth, cssHeight),
    )
}

async function renderPages() {
    const target = renderWidth.value
    if (!pdfDocument || !target) {
        return
    }
    const token = ++renderToken
    for (const entry of pages.value) {
        const canvas = canvases.value[entry.number]
        if (!canvas || token !== renderToken || !visiblePages.has(entry.number) || renderedWidths[entry.number] === target) {
            continue
        }
        const running = renderTasks[entry.number]
        if (running) {
            running.cancel()
            await running.promise.catch(() => {})
        }
        if (token !== renderToken) {
            continue
        }
        const page = await pdfDocument.getPage(entry.number)
        if (token !== renderToken || renderTasks[entry.number]) {
            continue
        }
        const base = page.getViewport({ scale: 1 })
        const scale = canvasScale(target, target * entry.ratio)
        const viewport = page.getViewport({ scale: (target / base.width) * scale })
        canvas.width = Math.floor(viewport.width)
        canvas.height = Math.floor(viewport.height)
        const task = page.render({ canvasContext: canvas.getContext("2d")!, viewport })
        renderTasks[entry.number] = task
        try {
            await task.promise
            renderedWidths[entry.number] = target
            scheduleBarTone()
        } catch (error: any) {
            if (error?.name !== "RenderingCancelledException") {
                throw error
            }
        } finally {
            if (renderTasks[entry.number] === task) {
                delete renderTasks[entry.number]
            }
        }
    }
}

let renderTimer: ReturnType<typeof setTimeout> | undefined
function scheduleRender(delay = 150) {
    clearTimeout(renderTimer)
    renderTimer = setTimeout(renderPages, delay)
}

function measureFit() {
    const element = scroller.value
    if (!element) {
        return
    }
    const styles = getComputedStyle(element)
    fitWidth.value = Math.max(element.clientWidth - parseFloat(styles.paddingLeft) - parseFloat(styles.paddingRight), 0)
}

function observePages() {
    visibilityObserver?.disconnect()
    visiblePages.clear()
    visibilityObserver = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            const number = Number((entry.target as HTMLElement).dataset.page)
            if (entry.isIntersecting) {
                visiblePages.add(number)
            } else {
                visiblePages.delete(number)
            }
        }
        scheduleRender(30)
    }, { root: props.zoomable ? scroller.value : null, rootMargin: "300px" })
    for (const entry of pages.value) {
        const element = pageElements[entry.number]
        if (element) {
            visibilityObserver.observe(element)
        }
    }
}

watch(pages, async () => {
    for (const number of Object.keys(renderedWidths)) {
        delete renderedWidths[Number(number)]
    }
    await nextTick()
    observePages()
})

watch(renderWidth, () => scheduleRender())

onMounted(() => {
    resizeObserver = new ResizeObserver(() => {
        measureFit()
        scheduleBarTone()
    })
    if (container.value) {
        resizeObserver.observe(container.value)
    }
    measureFit()
    if (props.zoomable) {
        mountedZoomableViewers.push(viewerId)
        activeZoomableViewer.value = viewerId
    }
    if (props.upload.kind === "pdf") {
        loadPdf()
    } else {
        pages.value = [{ number: 1, ratio: 0 }]
    }
})

function stopRendering() {
    renderToken++
    clearTimeout(renderTimer)
    for (const number of Object.keys(renderTasks)) {
        renderTasks[Number(number)].cancel()
        delete renderTasks[Number(number)]
    }
    pdfDocument?.destroy?.()
    pdfDocument = null
}

onBeforeUnmount(() => {
    resizeObserver?.disconnect()
    visibilityObserver?.disconnect()
    stopRendering()
    cancelAnimationFrame(barToneFrame)
    const index = mountedZoomableViewers.indexOf(viewerId)
    if (index !== -1) {
        mountedZoomableViewers.splice(index, 1)
    }
    if (activeZoomableViewer.value === viewerId) {
        activeZoomableViewer.value = mountedZoomableViewers.at(-1) ?? null
    }
})

watch(() => props.upload.preview_url, () => {
    zoom.value = 1
    if (props.upload.kind === "pdf") {
        stopRendering()
        loadPdf()
    } else {
        pages.value = [{ number: 1, ratio: 0 }]
    }
})

function onImageLoad(event: Event) {
    const image = event.target as HTMLImageElement
    if (image.naturalWidth) {
        pages.value = [{ number: 1, ratio: image.naturalHeight / image.naturalWidth }]
    }
    scheduleBarTone()
}

function clampZoom(value: number): number {
    return Math.min(Math.max(value, ZOOM_MIN), ZOOM_MAX)
}

function anchorAt(clientX: number, clientY: number) {
    let closest: { element: HTMLElement, bounds: DOMRect } | null = null
    let closestDistance = Infinity
    for (const entry of pages.value) {
        const element = pageElements[entry.number]
        if (!element) {
            continue
        }
        const bounds = element.getBoundingClientRect()
        const distance = clientY < bounds.top ? bounds.top - clientY : clientY > bounds.bottom ? clientY - bounds.bottom : 0
        if (distance < closestDistance) {
            closest = { element, bounds }
            closestDistance = distance
        }
    }
    if (!closest || !closest.bounds.width || !closest.bounds.height) {
        return null
    }
    return {
        element: closest.element,
        fractionX: (clientX - closest.bounds.left) / closest.bounds.width,
        fractionY: (clientY - closest.bounds.top) / closest.bounds.height,
    }
}

async function zoomTo(target: number, clientX?: number, clientY?: number) {
    const element = scroller.value
    if (!props.zoomable || !element) {
        return
    }
    const next = clampZoom(target)
    if (Math.abs(next - zoom.value) < 0.001) {
        return
    }
    const bounds = element.getBoundingClientRect()
    const pointX = clientX ?? bounds.left + bounds.width / 2
    const pointY = clientY ?? bounds.top + bounds.height / 2
    const anchor = anchorAt(pointX, pointY)
    zoom.value = next
    await nextTick()
    if (anchor) {
        const moved = anchor.element.getBoundingClientRect()
        element.scrollLeft += moved.left + anchor.fractionX * moved.width - pointX
        element.scrollTop += moved.top + anchor.fractionY * moved.height - pointY
    }
    scheduleBarTone()
}

const zoomIn = () => zoomTo(zoom.value * ZOOM_STEP)
const zoomOut = () => zoomTo(zoom.value / ZOOM_STEP)

function wholePageZoom(): number {
    const element = scroller.value
    const tallest = Math.max(0, ...pages.value.map((entry) => entry.ratio))
    if (!element || !tallest || !fitWidth.value) {
        return 1
    }
    const styles = getComputedStyle(element)
    const available = element.clientHeight - parseFloat(styles.paddingTop) - parseFloat(styles.paddingBottom)
    return clampZoom(Math.min(1, available / (fitWidth.value * tallest)))
}

async function showWholePage() {
    await zoomTo(wholePageZoom())
    if (scroller.value) {
        scroller.value.scrollLeft = 0
    }
}

function activate() {
    if (props.zoomable) {
        activeZoomableViewer.value = viewerId
    }
}

function isActiveViewer(): boolean {
    return !!props.zoomable && activeZoomableViewer.value === viewerId && !!scroller.value?.getClientRects().length
}

function isEditable(target: EventTarget | null): boolean {
    const element = target as HTMLElement | null
    return !!element && (element.isContentEditable || ["INPUT", "TEXTAREA", "SELECT"].includes(element.tagName))
}

function zoomCommand(event: KeyboardEvent): "in" | "out" | "reset" | null {
    if (!(event.ctrlKey || event.metaKey) || event.altKey || event.isComposing) {
        return null
    }
    if (event.key === "+" || event.key === "=" || event.code === "Equal" || event.code === "NumpadAdd") {
        return "in"
    }
    if (event.key === "-" || event.key === "_" || event.code === "NumpadSubtract") {
        return "out"
    }
    if (event.key === "0" || event.code === "Digit0" || event.code === "Numpad0") {
        return "reset"
    }
    return null
}

useEventListener(window, "keydown", (event: KeyboardEvent) => {
    if (!isActiveViewer()) {
        return
    }
    const command = zoomCommand(event)
    if (command) {
        event.preventDefault()
        if (command === "in") {
            zoomIn()
        } else if (command === "out") {
            zoomOut()
        } else {
            zoomTo(1)
        }
        return
    }
    if (event.code === "Space" && hovered.value && props.tool === "draw" && !isEditable(event.target)) {
        event.preventDefault()
        spaceHeld.value = true
    }
})

useEventListener(window, "keyup", (event: KeyboardEvent) => {
    if (event.code === "Space") {
        spaceHeld.value = false
    }
})

function luminance(pixels: Uint8ClampedArray): { total: number, count: number } {
    let total = 0
    let count = 0
    for (let index = 0; index < pixels.length; index += 4) {
        const alpha = pixels[index + 3] / 255
        total += ((0.2126 * pixels[index] + 0.7152 * pixels[index + 1] + 0.0722 * pixels[index + 2]) / 255) * alpha + (1 - alpha)
        count++
    }
    return { total, count }
}

let sampleCanvas: HTMLCanvasElement | null = null
function samplePixels(source: CanvasImageSource, sourceX: number, sourceY: number, sourceWidth: number, sourceHeight: number): Uint8ClampedArray | null {
    sampleCanvas ??= document.createElement("canvas")
    sampleCanvas.width = SAMPLE_COLUMNS
    sampleCanvas.height = SAMPLE_ROWS
    const context = sampleCanvas.getContext("2d", { willReadFrequently: true })
    if (!context || sourceWidth < 1 || sourceHeight < 1) {
        return null
    }
    try {
        context.clearRect(0, 0, SAMPLE_COLUMNS, SAMPLE_ROWS)
        context.drawImage(source, sourceX, sourceY, sourceWidth, sourceHeight, 0, 0, SAMPLE_COLUMNS, SAMPLE_ROWS)
        return context.getImageData(0, 0, SAMPLE_COLUMNS, SAMPLE_ROWS).data
    } catch {
        return null
    }
}

function updateBarTone() {
    const bar = zoomBar.value
    if (!bar) {
        return
    }
    const barBounds = bar.getBoundingClientRect()
    const barArea = barBounds.width * barBounds.height
    if (!barArea) {
        return
    }
    let weighted = 0
    let covered = 0
    for (const entry of pages.value) {
        const element = pageElements[entry.number]
        if (!element) {
            continue
        }
        const pageBounds = element.getBoundingClientRect()
        const left = Math.max(barBounds.left, pageBounds.left)
        const right = Math.min(barBounds.right, pageBounds.right)
        const top = Math.max(barBounds.top, pageBounds.top)
        const bottom = Math.min(barBounds.bottom, pageBounds.bottom)
        if (right <= left || bottom <= top || !pageBounds.width || !pageBounds.height) {
            continue
        }
        const area = (right - left) * (bottom - top)
        const source: HTMLCanvasElement | HTMLImageElement | null = props.upload.kind === "pdf" ? canvases.value[entry.number] ?? null : element.querySelector("img")
        const sourceWidth = source instanceof HTMLImageElement ? source.naturalWidth : source?.width ?? 0
        const sourceHeight = source instanceof HTMLImageElement ? source.naturalHeight : source?.height ?? 0
        const scaleX = sourceWidth / pageBounds.width
        const scaleY = sourceHeight / pageBounds.height
        const pixels = source && sourceWidth ? samplePixels(source, (left - pageBounds.left) * scaleX, (top - pageBounds.top) * scaleY, (right - left) * scaleX, (bottom - top) * scaleY) : null
        const sample = pixels ? luminance(pixels) : { total: 1, count: 1 }
        weighted += (sample.total / sample.count) * area
        covered += area
    }
    weighted += 0.97 * (barArea - covered)
    backdropIsDark.value = weighted / barArea < DARK_BACKDROP
}

let barToneFrame = 0
function scheduleBarTone() {
    if (!props.zoomable || barToneFrame) {
        return
    }
    barToneFrame = requestAnimationFrame(() => {
        barToneFrame = 0
        updateBarTone()
    })
}

useEventListener(scroller, "scroll", scheduleBarTone, { passive: true })

useEventListener(window, "blur", () => {
    spaceHeld.value = false
})

useEventListener(scroller, "wheel", (event: WheelEvent) => {
    if (!props.zoomable || !(event.ctrlKey || event.metaKey)) {
        return
    }
    event.preventDefault()
    activate()
    const delta = event.deltaY * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? 400 : 1)
    zoomTo(zoom.value * Math.exp(-Math.min(Math.max(delta, -25), 25) * 0.01), event.clientX, event.clientY)
}, { passive: false })

type SafariGestureEvent = Event & { scale: number, clientX: number, clientY: number }
let gestureStartZoom = 1

useEventListener(scroller, "gesturestart", (event: Event) => {
    if (!props.zoomable) {
        return
    }
    event.preventDefault()
    gestureStartZoom = zoom.value
}, { passive: false })

useEventListener(scroller, "gesturechange", (event: Event) => {
    if (!props.zoomable) {
        return
    }
    event.preventDefault()
    const gestureEvent = event as SafariGestureEvent
    zoomTo(gestureStartZoom * gestureEvent.scale, gestureEvent.clientX, gestureEvent.clientY)
}, { passive: false })

function fraction(event: PointerEvent): [number, number] {
    const bounds = (event.currentTarget as HTMLElement).getBoundingClientRect()
    return [
        Math.min(Math.max((event.clientX - bounds.left) / bounds.width, 0), 1),
        Math.min(Math.max((event.clientY - bounds.top) / bounds.height, 0), 1),
    ]
}

function onPointerDown(event: PointerEvent, page: number) {
    const panRequested = !!props.zoomable && (event.button === 1 || (props.tool === "draw" && spaceHeld.value))
    if (props.tool === "draw" && !panRequested) {
        if (event.button !== 0) {
            return
        }
        (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
        drawing.value = { page, points: [fraction(event)] }
        return
    }
    if (!panRequested && (event.button !== 0 || (props.tool !== "pin" && !props.zoomable))) {
        return
    }
    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId)
    gesture = {
        pointerId: event.pointerId,
        page,
        point: fraction(event),
        startX: event.clientX,
        startY: event.clientY,
        scrollLeft: scroller.value?.scrollLeft ?? 0,
        scrollTop: scroller.value?.scrollTop ?? 0,
        moved: panRequested,
    }
    panning.value = panRequested
}

function onPointerMove(event: PointerEvent, page: number) {
    if (gesture && gesture.pointerId === event.pointerId) {
        const deltaX = event.clientX - gesture.startX
        const deltaY = event.clientY - gesture.startY
        if (!gesture.moved && props.zoomable && Math.hypot(deltaX, deltaY) >= PAN_THRESHOLD) {
            gesture.moved = true
            panning.value = true
        }
        if (gesture.moved && scroller.value) {
            scroller.value.scrollLeft = gesture.scrollLeft - deltaX
            scroller.value.scrollTop = gesture.scrollTop - deltaY
        }
        return
    }
    if (!drawing.value || drawing.value.page !== page) {
        return
    }
    const point = fraction(event)
    const last = drawing.value.points[drawing.value.points.length - 1]
    if (Math.hypot(point[0] - last[0], point[1] - last[1]) >= MIN_STEP) {
        drawing.value.points.push(point)
    }
}

function finishStroke() {
    const current = drawing.value
    drawing.value = null
    if (!current || current.points.length < 2) {
        return
    }
    const step = Math.ceil(current.points.length / MAX_POINTS)
    const points = step > 1 ? current.points.filter((_, index) => index % step === 0 || index === current.points.length - 1) : current.points
    emit("stroke", { page: current.page, points })
}

function onPointerUp(event: PointerEvent) {
    const current = gesture
    if (current && current.pointerId === event.pointerId) {
        gesture = null
        panning.value = false
        if (!current.moved && props.tool === "pin") {
            emit("pin", { x: current.point[0], y: current.point[1], page: current.page })
        }
        return
    }
    finishStroke()
}

function onPointerCancel(event: PointerEvent) {
    if (gesture && gesture.pointerId === event.pointerId) {
        gesture = null
        panning.value = false
        return
    }
    finishStroke()
}

const overlayCursor = computed(() => {
    if (panning.value) {
        return "cursor-grabbing"
    }
    if (props.tool === "draw") {
        return spaceHeld.value && props.zoomable ? "cursor-grab touch-none" : "cursor-crosshair touch-none"
    }
    if (props.tool === "pin") {
        return "cursor-crosshair"
    }
    return props.zoomable && zoom.value > 1 ? "cursor-grab" : ""
})

const nextNumber = computed(() => props.nextNumber ?? ((props.pins?.length ?? 0) + (props.strokes?.length ?? 0) + 1))

const polyline = (points: [number, number][]) => points.map(([x, y]) => `${x * 1000},${y * 1000}`).join(" ")
const barSurface = computed(() => backdropIsDark.value
    ? "bg-white/95 text-gray-700 ring-1 ring-black/10"
    : "bg-gray-900/85 text-white ring-1 ring-white/25")
const barButton = computed(() => [
    "rounded p-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)] disabled:opacity-40",
    backdropIsDark.value ? "text-gray-600 hover:bg-black/5 hover:text-gray-900" : "text-white/80 hover:bg-white/10 hover:text-white",
])
const barReadout = computed(() => backdropIsDark.value ? "bg-gray-100 text-gray-800" : "bg-black/40 text-white")
const barDivider = computed(() => backdropIsDark.value ? "bg-black/10" : "bg-white/20")

const pageStyle = (ratio: number) => ({
    width: props.zoomable ? `${renderWidth.value}px` : undefined,
    height: ratio ? `${renderWidth.value * ratio}px` : undefined,
})
</script>

<template>
    <div
        ref="container"
        class="relative w-full min-w-0"
        :class="fill ? 'h-full' : ''"
        @pointerenter="hovered = true; activate()"
        @pointerleave="hovered = false"
        @focusin="activate"
    >
        <div
            ref="scroller"
            :tabindex="zoomable ? 0 : undefined"
            :aria-label="zoomable ? ctrans('Artwork') : undefined"
            :class="zoomable
                ? ['overflow-auto overscroll-contain rounded-md bg-gray-50 p-3 pb-16 [scrollbar-gutter:stable] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)]', fill ? 'h-full' : 'h-[70vh]']
                : 'overflow-hidden'"
        >
            <div :class="zoomable ? 'flex min-h-full w-max min-w-full flex-col items-center justify-center gap-3' : 'space-y-3'">
                <div v-if="loading" class="flex h-48 w-full items-center justify-center text-sm text-gray-400">
                    <LoadingIcon />
                </div>
                <p v-if="failed" class="self-stretch rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ ctrans("This PDF could not be shown") }}</p>

                <div
                    v-for="page in pages"
                    :key="page.number"
                    :ref="(element: unknown) => pageElements[page.number] = element as HTMLElement | null"
                    :data-page="page.number"
                    class="relative shrink-0 overflow-hidden bg-white shadow-sm ring-1 ring-gray-200"
                    :style="pageStyle(page.ratio)"
                >
                    <canvas v-if="upload.kind === 'pdf'" :ref="(element: unknown) => canvases[page.number] = element as HTMLCanvasElement | null" class="block h-full w-full" />
                    <img v-else :src="upload.preview_url" :alt="upload.name ?? ''" class="block w-full select-none" :class="page.ratio ? 'h-full' : ''" draggable="false" @load="onImageLoad" />

                    <div
                        class="absolute inset-0"
                        :class="overlayCursor"
                        @pointerdown="onPointerDown($event, page.number)"
                        @pointermove="onPointerMove($event, page.number)"
                        @pointerup="onPointerUp"
                        @pointercancel="onPointerCancel"
                        @mousedown.middle.prevent
                    >
                        <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true">
                            <polyline
                                v-for="stroke in (strokes ?? []).filter((item) => item.page === page.number)"
                                :key="stroke.id"
                                :points="polyline(stroke.points)"
                                fill="none"
                                :stroke="markupColour(stroke.number)"
                                :stroke-opacity="stroke.resolved ? 0.45 : 1"
                                :stroke-width="stroke.active ? 4 : 2.5"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                vector-effect="non-scaling-stroke"
                            />
                            <polyline v-if="drawing && drawing.page === page.number" :points="polyline(drawing.points)" fill="none" :stroke="markupColour(nextNumber)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                        </svg>

                        <button
                            v-for="marker in [
                                ...(pins ?? []).filter((item) => item.page === page.number).map((item) => ({ ...item, at: [item.x, item.y] })),
                                ...(strokes ?? []).filter((item) => item.page === page.number).map((item) => ({ ...item, at: item.points[0] })),
                            ]"
                            :key="`m${marker.id}`"
                            type="button"
                            class="absolute z-10 flex h-6 w-6 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-white text-xs font-semibold shadow text-white"
                            :class="[marker.resolved ? 'opacity-50' : '', marker.active ? 'scale-125 ring-2 ring-gray-400' : '']"
                            :style="{ left: `${marker.at[0] * 100}%`, top: `${marker.at[1] * 100}%`, backgroundColor: markupColour(marker.number) }"
                            :aria-label="ctrans('Comment :number', { number: String(marker.number) })"
                            @pointerdown.stop
                            @click.stop="emit('focus', marker.id)"
                        >
                            {{ marker.number }}
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="zoomable && pages.length && !failed"
            ref="zoomBar"
            role="toolbar"
            :aria-label="ctrans('Zoom')"
            class="absolute bottom-5 left-1/2 z-20 flex -translate-x-1/2 items-center gap-0.5 rounded-md p-1 shadow-lg backdrop-blur-sm transition-colors"
            :class="barSurface"
        >
            <button type="button" :class="barButton" :disabled="zoom <= ZOOM_MIN" v-tooltip="ctrans('Zoom out')" :aria-label="ctrans('Zoom out')" @click="zoomOut">
                <FontAwesomeIcon icon="fal fa-search-minus" fixed-width aria-hidden="true" />
            </button>
            <span class="min-w-[3.25rem] rounded px-2 py-1 text-center text-xs tabular-nums transition-colors" :class="barReadout" role="status" aria-live="polite" :aria-label="ctrans('Zoom :percent percent', { percent: String(zoomPercent) })">{{ zoomPercent }}%</span>
            <button type="button" :class="barButton" :disabled="zoom >= ZOOM_MAX" v-tooltip="ctrans('Zoom in')" :aria-label="ctrans('Zoom in')" @click="zoomIn">
                <FontAwesomeIcon icon="fal fa-search-plus" fixed-width aria-hidden="true" />
            </button>
            <span class="mx-1 h-5 w-px" :class="barDivider" aria-hidden="true" />
            <button type="button" :class="barButton" v-tooltip="ctrans('Zoom to show the whole page')" :aria-label="ctrans('Zoom to show the whole page')" @click="showWholePage">
                <FontAwesomeIcon icon="fal fa-expand-arrows" fixed-width aria-hidden="true" />
            </button>
        </div>
    </div>
</template>

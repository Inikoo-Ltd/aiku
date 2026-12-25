<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from "vue"
import JsBarcode from "jsbarcode"
import axios from "axios"
import { notify } from "@kyvg/vue3-notification"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCopy, faEyeDropper, faEyeSlash, faFilePdf, faImage, faPlus, faTags, faTimes, faTrashAlt } from "@fal"
import pdfWorkerUrl from "pdfjs-dist/legacy/build/pdf.worker.min.mjs?url"
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { routeType } from "@/types/route"
import PingIcon from "@/Components/Utils/PingIcon.vue"

library.add(faCopy, faEyeDropper, faEyeSlash, faFilePdf, faImage, faPlus, faTags, faTimes, faTrashAlt)

interface StoredArtwork {
    name: string
    size: number
    mime_type: string
    url: string
}

type LabelState = "raw" | "processed" | "published"

interface SavedLabel {
    id: number
    name: string
    layout: Record<string, any>
    state: LabelState
    state_label: string
    published_at: string | null
    pdf_url: string | null
    artwork: StoredArtwork | null
    updated_at: string | null
}

const props = defineProps<{
    isOpen: boolean
    labelToEdit: SavedLabel | null
    labelSheet: {
        route: routeType
        store_route: routeType
        update_route: routeType
        delete_route: routeType
        publish_route: routeType
        unpublish_route: routeType
        batch_code: string
        expiry_date: string
        barcode: string
        labels: SavedLabel[]
        information?: Record<string, string>
        information_options?: { value: string, label: string, is_icon: boolean, can_be_typed: boolean }[]
        icons?: Record<string, string>
        abilities?: { edit: boolean, publish: boolean, set_mandatory: boolean }
    }
}>()

const emits = defineEmits<{ (e: "onClose"): void; (e: "onSaved"): void }>()

const ITEM_SOURCES = ["batch_code", "expiry_date", "barcode"] as const

type ItemSource = string

type BarcodeType = "ean13" | "code128"

interface LabelItem {
    id: number
    source: ItemSource
    text: string
    x: number
    y: number
    fontSize: number
    color: string
    backgroundColor: string | null
    bold: boolean
    rotation: Rotation
    barcodeType: BarcodeType
    barcodeWidth: number
    barcodeHeight: number
    barcodeShowValue: boolean
    boxWidth: number | null
    iconSize: number
}

type Rotation = 0 | 90 | 180 | 270

const ROTATIONS: Rotation[] = [0, 90, 180, 270]

const PAGE_SIZES = {
    portrait: { width: 210, height: 297 },
    landscape: { width: 297, height: 210 },
}

const PREVIEW_BOX = { width: 460, height: 600 }
const HIGHLIGHTED_ARTWORK_OPACITY = 0.15
const HIGHLIGHT_ON_DARK_TEXT = { backgroundColor: "#fde047", boxShadow: "0 0 0 2px #b45309" }
const HIGHLIGHT_ON_LIGHT_TEXT = { backgroundColor: "#111827", boxShadow: "0 0 0 2px #fbbf24" }
const LINE_HEIGHT = 1.1
const BARCODE_FORMATS: Record<BarcodeType, string> = { ean13: "EAN13", code128: "CODE128" }
const DEFAULT_BARCODE_SIZE = { width: 0.6, height: 0.3 }
const DEFAULT_ICON_SIZE = 0.2
const ICON_GAP = 0.15
const MIN_BOX_WIDTH = 0.05

/**
 * Under this the modules print too narrow for a hand scanner to separate them, so the panel says so
 * rather than letting a sheet go out that cannot be read at the bench.
 */
const MIN_SCANNABLE_WIDTH_MM = 20
const ZOOM_LIMITS = { min: 0.5, max: 8 }
const ZOOM_STEP = 1.25

/**
 * Web servers commonly cap an upload at one megabyte, and an A4 background at 300 dpi is all the
 * detail a printer can use, so the artwork is shrunk here rather than being refused in transit.
 */
const MAX_UPLOAD_BYTES = 700 * 1024
const A4_300DPI_EDGE = 3508

const IMAGE_VARIANTS = [
    { maxEdge: A4_300DPI_EDGE, type: "image/png", quality: undefined },
    { maxEdge: A4_300DPI_EDGE, type: "image/jpeg", quality: 0.9 },
    { maxEdge: A4_300DPI_EDGE, type: "image/jpeg", quality: 0.75 },
    { maxEdge: A4_300DPI_EDGE / 2, type: "image/jpeg", quality: 0.75 },
]
const A4_ASPECT_RATIO = 210 / 297
const A4_ASPECT_TOLERANCE = 0.06

/**
 * A PDF artwork is uploaded byte for byte so its text and vectors reach the sheet intact, the
 * picture drawn here is only ever the on screen preview.
 */
const PDF_MIME_TYPE = "application/pdf"
const PDF_PREVIEW_EDGE = 1400

const DEFAULT_LAYOUT = {
    orientation: "portrait" as "portrait" | "landscape",
    columns: 3,
    rows: 8,
    pageMargin: 8,
    gap: 3,
    cutGuides: true,
    isSheetArtwork: false,
    canvasRotation: 0 as Rotation,
}

const orientation = ref<"portrait" | "landscape">(DEFAULT_LAYOUT.orientation)
const columns = ref(DEFAULT_LAYOUT.columns)
const rows = ref(DEFAULT_LAYOUT.rows)
const pageMargin = ref(DEFAULT_LAYOUT.pageMargin)
const gap = ref(DEFAULT_LAYOUT.gap)
const cutGuides = ref(DEFAULT_LAYOUT.cutGuides)
const isSheetArtwork = ref(DEFAULT_LAYOUT.isSheetArtwork)
const canvasRotation = ref<Rotation>(DEFAULT_LAYOUT.canvasRotation)
const isGenerating = ref(false)

const backgroundFile = ref<File | null>(null)
const backgroundPreview = ref<string | null>(null)
const isVectorArtwork = ref(false)
const storedArtwork = ref<StoredArtwork | null>(null)
const isArtworkRemovedByUser = ref(false)

const currentLabelId = ref<number | null>(null)
const labelName = ref("")
const isSaving = ref(false)
const isLoadingLabel = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const isPreparingArtwork = ref(false)

const gridBeforeSheetArtwork = {
    columns: columns.value,
    rows: rows.value,
    pageMargin: pageMargin.value,
    gap: gap.value,
    cutGuides: cutGuides.value,
}

let nextItemId = 1

const SOURCE_DEFAULT_Y: Record<string, number> = {
    batch_code: 0.08,
    expiry_date: 0.28,
    barcode: 0.48,
}

/**
 * EAN13 only reads back the 13 digit codes, so anything else, the outer CODE 128 with its letter
 * included, is drawn as a CODE 128.
 */
const detectBarcodeType = (text: string): BarcodeType => (/^\d{13}$/.test(text.trim()) ? "ean13" : "code128")

const createItem = (source: ItemSource, overrides: Partial<LabelItem> = {}): LabelItem => {
    const text = props.labelSheet.information?.[source] ?? (props.labelSheet as Record<string, any>)[source] ?? ""

    return {
        id: nextItemId++,
        source,
        text,
        x: 0.06,
        y: SOURCE_DEFAULT_Y[source] ?? 0.5,
        fontSize: 8,
        color: "#111827",
        backgroundColor: null,
        bold: true,
        rotation: 0,
        barcodeType: detectBarcodeType(text),
        barcodeWidth: DEFAULT_BARCODE_SIZE.width,
        barcodeHeight: DEFAULT_BARCODE_SIZE.height,
        barcodeShowValue: true,
        boxWidth: null,
        iconSize: DEFAULT_ICON_SIZE,
        ...overrides,
    }
}

const items = ref<LabelItem[]>([createItem("batch_code"), createItem("expiry_date")])
const selectedItemId = ref<number | null>(items.value[0]?.id ?? null)

const selectedItem = computed(() => items.value.find(item => item.id === selectedItemId.value) ?? null)

const sourceLabels = computed<Record<string, string>>(() => ({
    batch_code: ctrans("Batch code"),
    expiry_date: ctrans("Expiry date"),
    barcode: ctrans("Barcode"),
    ...Object.fromEntries((props.labelSheet.information_options ?? []).map(option => [option.value, option.label])),
}))

const productInformationOptions = computed(() =>
    (props.labelSheet.information_options ?? []).filter(option => !(ITEM_SOURCES as readonly string[]).includes(option.value))
)

const iconSources = computed(() =>
    new Set((props.labelSheet.information_options ?? []).filter(option => option.is_icon).map(option => option.value))
)

const isIconItem = (item: LabelItem) => iconSources.value.has(item.source)

const iconUris = (item: LabelItem) =>
    item.text.split(",").map(icon => props.labelSheet.icons?.[icon.trim()]).filter((uri): uri is string => Boolean(uri))

const productInformationToAdd = ref("")

const addProductInformation = () => {
    if (!productInformationToAdd.value) return

    addItem(productInformationToAdd.value)
    productInformationToAdd.value = ""
}

const addItem = (source: ItemSource) => {
    const item = createItem(source, { x: 0.1, y: 0.1 })
    items.value.push(item)
    selectedItemId.value = item.id
}

const duplicateItem = (item: LabelItem) => {
    const copy = createItem(item.source, {
        text: item.text,
        x: Math.min(item.x + 0.05, 0.95),
        y: Math.min(item.y + 0.05, 0.95),
        fontSize: item.fontSize,
        color: item.color,
        backgroundColor: item.backgroundColor,
        bold: item.bold,
        rotation: item.rotation,
        barcodeType: item.barcodeType,
        barcodeWidth: item.barcodeWidth,
        barcodeHeight: item.barcodeHeight,
        barcodeShowValue: item.barcodeShowValue,
        boxWidth: item.boxWidth,
        iconSize: item.iconSize,
    })
    items.value.push(copy)
    selectedItemId.value = copy.id
}

const removeItem = (item: LabelItem) => {
    items.value = items.value.filter(candidate => candidate.id !== item.id)
    if (selectedItemId.value === item.id) {
        selectedItemId.value = items.value[0]?.id ?? null
    }
}

const pageWidth = computed(() => PAGE_SIZES[orientation.value].width)
const pageHeight = computed(() => PAGE_SIZES[orientation.value].height)

const labelWidth = computed(
    () => (pageWidth.value - 2 * pageMargin.value - gap.value * (columns.value - 1)) / columns.value
)
const labelHeight = computed(
    () => (pageHeight.value - 2 * pageMargin.value - gap.value * (rows.value - 1)) / rows.value
)

const isGridValid = computed(() => labelWidth.value > 2 && labelHeight.value > 2)

const zoom = ref(1)
const isHighlightingTexts = ref(false)
const previewViewport = ref<HTMLElement | null>(null)

const fitScale = computed(() =>
    Math.min(PREVIEW_BOX.width / pageWidth.value, PREVIEW_BOX.height / pageHeight.value)
)

const scale = computed(() => fitScale.value * zoom.value)

const toPx = (millimeters: number) => millimeters * scale.value

const setZoom = (value: number) => {
    zoom.value = Math.min(Math.max(value, ZOOM_LIMITS.min), ZOOM_LIMITS.max)
}

const zoomBy = (factor: number) => setZoom(zoom.value * factor)

const showWholePage = () => setZoom(1)

const showEditedLabel = async () => {
    if (!isGridValid.value) return

    setZoom(
        Math.min(
            PREVIEW_BOX.width / (labelWidth.value * fitScale.value),
            PREVIEW_BOX.height / (labelHeight.value * fitScale.value)
        )
    )

    await nextTick()
    centreEditedLabel()
}

/**
 * Scrolls the preview pane itself rather than letting the browser drag the whole modal around.
 */
const centreEditedLabel = () => {
    const viewport = previewViewport.value
    const cell = editorCell.value
    if (!viewport || !cell) return

    const cellRect = cell.getBoundingClientRect()
    const viewportRect = viewport.getBoundingClientRect()

    viewport.scrollLeft += cellRect.left - viewportRect.left - (viewportRect.width - cellRect.width) / 2
    viewport.scrollTop += cellRect.top - viewportRect.top - (viewportRect.height - cellRect.height) / 2
}

const onPreviewWheel = (event: WheelEvent) => {
    if (!event.ctrlKey && !event.metaKey) return

    event.preventDefault()
    zoomBy(event.deltaY < 0 ? ZOOM_STEP : 1 / ZOOM_STEP)
}

const cells = computed(() => {
    if (!isGridValid.value) return []

    const placed: { left: number; top: number; index: number }[] = []

    for (let row = 0; row < rows.value; row++) {
        for (let column = 0; column < columns.value; column++) {
            placed.push({
                index: row * columns.value + column,
                left: pageMargin.value + column * (labelWidth.value + gap.value),
                top: pageMargin.value + row * (labelHeight.value + gap.value),
            })
        }
    }

    return placed
})

const printableItems = computed(() => items.value.filter(item => item.text.trim()))

/**
 * The bars are drawn once per text and handed to every cell as a picture, the same way the sheet
 * places them, so what is dragged here is what comes out of the PDF.
 */
const isValidEan13 = (text: string) => {
    if (!/^\d{13}$/.test(text)) return false

    const digits = text.split("").map(Number)
    const check = digits.pop() as number
    const sum = digits.reduce((total, digit, index) => total + digit * (index % 2 === 0 ? 1 : 3), 0)

    return (10 - (sum % 10)) % 10 === check
}

const renderBarcodeUri = (item: LabelItem): string | null => {
    const text = item.text.trim()

    if (!text) return null

    if (item.barcodeType === "ean13" && !isValidEan13(text)) return null

    const element = document.createElementNS("http://www.w3.org/2000/svg", "svg")
    let isValid = true

    try {
        JsBarcode(element, text, {
            format: BARCODE_FORMATS[item.barcodeType],
            displayValue: false,
            margin: 0,
            width: 2,
            height: 60,
            lineColor: item.color,
            background: "transparent",
            valid: (valid: boolean) => { isValid = valid },
        })
    } catch {
        return null
    }

    if (!isValid) return null

    const width = element.getAttribute("width")
    const height = element.getAttribute("height")

    element.setAttribute("viewBox", `0 0 ${width} ${height}`)
    element.setAttribute("preserveAspectRatio", "none")
    element.removeAttribute("width")
    element.removeAttribute("height")

    return `data:image/svg+xml;base64,${window.btoa(new XMLSerializer().serializeToString(element))}`
}

const barcodeUris = computed(() => {
    const uris: Record<number, string | null> = {}

    items.value.forEach(item => {
        if (item.source === "barcode") {
            uris[item.id] = renderBarcodeUri(item)
        }
    })

    return uris
})

const barcodeWidthInMillimeters = (item: LabelItem) => item.barcodeWidth * labelWidth.value

const isBarcodeReadable = (item: LabelItem) =>
    Boolean(barcodeUris.value[item.id]) && barcodeWidthInMillimeters(item) >= MIN_SCANNABLE_WIDTH_MM

const fontSizePx = (item: LabelItem) => item.fontSize * (25.4 / 72) * scale.value

const backgroundStyle = computed(() => {
    const width = toPx(labelWidth.value)
    const height = toPx(labelHeight.value)
    const runsSideways = canvasRotation.value === 90 || canvasRotation.value === 270

    return {
        left: "50%",
        top: "50%",
        width: `${runsSideways ? height : width}px`,
        height: `${runsSideways ? width : height}px`,
        transform: `translate(-50%, -50%) rotate(${canvasRotation.value}deg)`,
        objectFit: "fill",
        opacity: isHighlightingTexts.value ? String(HIGHLIGHTED_ARTWORK_OPACITY) : "1",
    }
})

/**
 * Keeps the top left corner of the turned text where it was before the turn, which is where mPDF
 * anchors a rotated block too.
 */
const itemTransform = (item: LabelItem) => {
    switch (item.rotation) {
        case 90:
            return "rotate(90deg) translateY(-100%)"
        case 180:
            return "rotate(180deg) translate(-100%, -100%)"
        case 270:
            return "rotate(270deg) translateX(-100%)"
        default:
            return "none"
    }
}

const isLightText = (color: string) => {
    const hex = color.replace("#", "")

    if (hex.length !== 6) return false

    const [red, green, blue] = [0, 2, 4].map(offset => parseInt(hex.slice(offset, offset + 2), 16))

    return 0.299 * red + 0.587 * green + 0.114 * blue > 140
}

const previewOnlyHighlightStyle = (item: LabelItem) => {
    if (!isHighlightingTexts.value) return {}

    return isLightText(item.color) ? HIGHLIGHT_ON_LIGHT_TEXT : HIGHLIGHT_ON_DARK_TEXT
}

const barsStyle = (item: LabelItem) => ({
    display: "block",
    width: `${item.barcodeWidth * toPx(labelWidth.value)}px`,
    height: `${item.barcodeHeight * toPx(labelHeight.value)}px`,
})

const iconStyle = (item: LabelItem, isLast: boolean) => {
    const size = item.iconSize * toPx(labelHeight.value)

    return { display: "inline-block", width: `${size}px`, height: `${size}px`, marginRight: isLast ? "0" : `${size * ICON_GAP}px` }
}

const itemStyle = (item: LabelItem) => ({
    left: `${item.x * toPx(labelWidth.value)}px`,
    top: `${item.y * toPx(labelHeight.value)}px`,
    width: item.boxWidth ? `${item.boxWidth * toPx(labelWidth.value)}px` : undefined,
    whiteSpace: item.boxWidth ? "pre-wrap" : "pre",
    overflowWrap: "break-word",
    fontSize: `${fontSizePx(item)}px`,
    lineHeight: String(LINE_HEIGHT),
    color: item.color,
    backgroundColor: item.backgroundColor ?? "transparent",
    fontWeight: item.bold ? 700 : 400,
    fontFamily: "Arial, sans-serif",
    transform: itemTransform(item),
    transformOrigin: "0 0",
    ...previewOnlyHighlightStyle(item),
})

type ColorTarget = "color" | "backgroundColor"

type EyeDropperConstructor = new () => { open: () => Promise<{ sRGBHex: string }> }

const isEyeDropperSupported = typeof window !== "undefined" && "EyeDropper" in window

const pickingColorTarget = ref<ColorTarget | null>(null)

const toHexColor = (color: string) => {
    if (color.startsWith("#")) return color.slice(0, 7).toLowerCase()

    const channels = color.match(/\d+/g)?.slice(0, 3).map(Number) ?? [0, 0, 0]

    return `#${channels.map(channel => channel.toString(16).padStart(2, "0")).join("")}`
}

const pickColorFromScreen = async (item: LabelItem, target: ColorTarget) => {
    if (pickingColorTarget.value) return

    if (!isEyeDropperSupported) {
        notify({
            title: ctrans("Eyedropper not available"),
            text: ctrans("This browser cannot pick colors from the screen, open the label in Chrome or Edge on a computer."),
            type: "warn",
        })
        return
    }

    pickingColorTarget.value = target

    try {
        const EyeDropper = (window as unknown as { EyeDropper: EyeDropperConstructor }).EyeDropper
        const { sRGBHex } = await new EyeDropper().open()

        item[target] = toHexColor(sRGBHex)
    } catch {
        return
    } finally {
        pickingColorTarget.value = null
    }
}

/**
 * mPDF needs the length of the run to lay a turned block out, and the browser is the only side that
 * knows how wide the text actually draws.
 */
const textLengthInMillimeters = (item: LabelItem) => {
    const chip = chipElements[item.id]

    return chip ? chip.offsetWidth / scale.value : null
}

const textHeightInMillimeters = (item: LabelItem) => {
    const chip = chipElements[item.id]

    return chip ? chip.offsetHeight / scale.value : null
}

const applySheetArtwork = () => {
    columns.value = 1
    rows.value = 1
    pageMargin.value = 0
    gap.value = 0
    cutGuides.value = false
}

const toggleSheetArtwork = (enabled: boolean) => {
    isSheetArtwork.value = enabled

    if (enabled) {
        gridBeforeSheetArtwork.columns = columns.value
        gridBeforeSheetArtwork.rows = rows.value
        gridBeforeSheetArtwork.pageMargin = pageMargin.value
        gridBeforeSheetArtwork.gap = gap.value
        gridBeforeSheetArtwork.cutGuides = cutGuides.value
        applySheetArtwork()
        return
    }

    columns.value = gridBeforeSheetArtwork.columns
    rows.value = gridBeforeSheetArtwork.rows
    pageMargin.value = gridBeforeSheetArtwork.pageMargin
    gap.value = gridBeforeSheetArtwork.gap
    cutGuides.value = gridBeforeSheetArtwork.cutGuides
}

const detectSheetArtwork = (width: number, height: number) => {
    const ratio = width / height
    const looksPortrait = Math.abs(ratio - A4_ASPECT_RATIO) < A4_ASPECT_TOLERANCE
    const looksLandscape = Math.abs(ratio - 1 / A4_ASPECT_RATIO) < A4_ASPECT_TOLERANCE

    if (!looksPortrait && !looksLandscape) return

    orientation.value = looksPortrait ? "portrait" : "landscape"
    toggleSheetArtwork(true)

    notify({
        title: ctrans("Full sheet artwork detected"),
        text: ctrans("The artwork has A4 proportions, the grid is set to 1 × 1 so it covers the whole page."),
        type: "success",
    })
}

const isPdf = (file: File) => file.type === PDF_MIME_TYPE || /\.pdf$/i.test(file.name)

let pdfjs: typeof import("pdfjs-dist/legacy/build/pdf.mjs") | null = null

const loadPdfjs = async () => {
    if (!pdfjs) {
        pdfjs = await import("pdfjs-dist/legacy/build/pdf.mjs")
        pdfjs.GlobalWorkerOptions.workerSrc = pdfWorkerUrl
    }

    return pdfjs
}

const renderPdfPreview = async (file: File): Promise<{ preview: string; width: number; height: number }> => {
    const { getDocument } = await loadPdfjs()
    const loadingTask = getDocument({ data: new Uint8Array(await file.arrayBuffer()) })

    try {
        const page = await (await loadingTask.promise).getPage(1)
        const { width, height } = page.getViewport({ scale: 1 })
        const viewport = page.getViewport({ scale: Math.min(PDF_PREVIEW_EDGE / Math.max(width, height), 4) })

        const canvas = document.createElement("canvas")
        canvas.width = Math.round(viewport.width)
        canvas.height = Math.round(viewport.height)

        await page.render({ canvas, viewport }).promise

        return { preview: canvas.toDataURL("image/png"), width, height }
    } finally {
        loadingTask.destroy()
    }
}

const loadImage = (source: string) =>
    new Promise<HTMLImageElement>((resolve, reject) => {
        const image = new Image()
        image.onload = () => resolve(image)
        image.onerror = () => reject(new Error("The image could not be read"))
        image.src = source
    })

const drawScaled = (image: HTMLImageElement, maxEdge: number) => {
    const ratio = Math.min(1, maxEdge / Math.max(image.width, image.height))
    const canvas = document.createElement("canvas")
    canvas.width = Math.max(Math.round(image.width * ratio), 1)
    canvas.height = Math.max(Math.round(image.height * ratio), 1)
    canvas.getContext("2d")?.drawImage(image, 0, 0, canvas.width, canvas.height)

    return canvas
}

const toBlob = (canvas: HTMLCanvasElement, type: string, quality?: number) =>
    new Promise<Blob | null>(resolve => canvas.toBlob(resolve, type, quality))

const shrinkForUpload = async (file: File, image: HTMLImageElement): Promise<File> => {
    const alreadySmall = file.size <= MAX_UPLOAD_BYTES && Math.max(image.width, image.height) <= A4_300DPI_EDGE

    if (alreadySmall) {
        return file
    }

    const variants = IMAGE_VARIANTS.filter(variant => variant.type !== "image/png" || file.type === "image/png")
    let smallest: { blob: Blob; type: string } | null = null

    for (const variant of variants) {
        const blob = await toBlob(drawScaled(image, variant.maxEdge), variant.type, variant.quality)
        if (!blob) continue

        if (!smallest || blob.size < smallest.blob.size) {
            smallest = { blob, type: variant.type }
        }

        if (blob.size <= MAX_UPLOAD_BYTES) break
    }

    if (!smallest) {
        return file
    }

    const extension = smallest.type === "image/png" ? "png" : "jpg"
    const name = file.name.replace(/\.[^.]+$/, "")

    return new File([smallest.blob], `${name}.${extension}`, { type: smallest.type })
}

const formatBytes = (bytes: number) =>
    bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.round(bytes / 1024)} KB`

const chipElements = reactive<Record<number, HTMLElement | null>>({})
const editorCell = ref<HTMLElement | null>(null)
const draggingId = ref<number | null>(null)
const dragOffset = reactive({ x: 0, y: 0 })
const resizing = ref<{ id: number; startX: number; startY: number; startLength: number; startFontSize: number; startBarcodeWidth: number; startBarcodeHeight: number; startBoxWidth: number | null; startIconSize: number } | null>(null)

const clamp = (value: number, min: number, max: number) => Math.min(Math.max(value, min), max)

const startDrag = (item: LabelItem, event: PointerEvent) => {
    selectedItemId.value = item.id

    const chip = event.currentTarget as HTMLElement
    const chipRect = chip.getBoundingClientRect()
    dragOffset.x = event.clientX - chipRect.left
    dragOffset.y = event.clientY - chipRect.top
    draggingId.value = item.id
    chip.setPointerCapture(event.pointerId)
}

const onDrag = (item: LabelItem, event: PointerEvent) => {
    if (draggingId.value !== item.id || !editorCell.value) return

    const cellRect = editorCell.value.getBoundingClientRect()
    const chipRect = (event.currentTarget as HTMLElement).getBoundingClientRect()
    const maxLeft = Math.max(cellRect.width - chipRect.width, 0)
    const maxTop = Math.max(cellRect.height - chipRect.height, 0)

    const left = clamp(event.clientX - cellRect.left - dragOffset.x, 0, maxLeft)
    const top = clamp(event.clientY - cellRect.top - dragOffset.y, 0, maxTop)

    item.x = cellRect.width ? left / cellRect.width : 0
    item.y = cellRect.height ? top / cellRect.height : 0
}

const stopDrag = (event: PointerEvent) => {
    const chip = event.currentTarget as HTMLElement
    if (chip.hasPointerCapture(event.pointerId)) {
        chip.releasePointerCapture(event.pointerId)
    }
    draggingId.value = null
}

const startResize = (item: LabelItem, event: PointerEvent) => {
    event.stopPropagation()

    const chip = chipElements[item.id]
    if (!chip) return

    resizing.value = {
        id: item.id,
        startX: event.clientX,
        startY: event.clientY,
        startLength: chip.offsetWidth,
        startFontSize: item.fontSize,
        startBarcodeWidth: item.barcodeWidth,
        startBarcodeHeight: item.barcodeHeight,
        startBoxWidth: item.boxWidth,
        startIconSize: item.iconSize,
    }

    const handle = event.currentTarget as HTMLElement
    handle.setPointerCapture(event.pointerId)
}

const onResize = (item: LabelItem, event: PointerEvent) => {
    if (resizing.value?.id !== item.id) return

    const { startX, startY, startLength, startFontSize, startBarcodeWidth, startBarcodeHeight, startBoxWidth, startIconSize } = resizing.value

    if (item.source === "barcode") {
        item.barcodeWidth = clamp(
            Number((startBarcodeWidth + (event.clientX - startX) / toPx(labelWidth.value)).toFixed(4)), 0.02, 1
        )
        item.barcodeHeight = clamp(
            Number((startBarcodeHeight + (event.clientY - startY) / toPx(labelHeight.value)).toFixed(4)), 0.02, 1
        )
        return
    }

    const alongText = {
        0: event.clientX - startX,
        90: event.clientY - startY,
        180: startX - event.clientX,
        270: startY - event.clientY,
    }[item.rotation]

    if (startBoxWidth) {
        item.boxWidth = clamp(Number((startBoxWidth + alongText / toPx(labelWidth.value)).toFixed(4)), MIN_BOX_WIDTH, 1)
        return
    }

    const nextLength = Math.max(startLength + alongText, 8)

    if (isIconItem(item)) {
        item.iconSize = clamp(Number(((startIconSize * nextLength) / startLength).toFixed(4)), 0.02, 1)
        return
    }

    item.fontSize = clamp(Number(((startFontSize * nextLength) / startLength).toFixed(1)), 3, 72)
}

const stopResize = (event: PointerEvent) => {
    const handle = event.currentTarget as HTMLElement
    if (handle.hasPointerCapture(event.pointerId)) {
        handle.releasePointerCapture(event.pointerId)
    }
    resizing.value = null
}

const anchorTo = (item: LabelItem, horizontal: number, vertical: number) => {
    const chip = chipElements[item.id]
    const cellRect = editorCell.value?.getBoundingClientRect()
    if (!chip || !cellRect || !cellRect.width || !cellRect.height) return

    const chipRect = chip.getBoundingClientRect()

    item.x = clamp(horizontal * (1 - chipRect.width / cellRect.width), 0, 1)
    item.y = clamp(vertical * (1 - chipRect.height / cellRect.height), 0, 1)
}

const onFileChange = async (event: Event) => {
    const target = event.target as HTMLInputElement
    const file = target.files?.[0]
    target.value = ""
    if (!file) return

    await applyArtworkFile(file, true)
}

const applyArtworkFile = async (file: File, isFromDisk: boolean) => {
    isPreparingArtwork.value = true

    try {
        if (isPdf(file)) {
            const { preview, width, height } = await renderPdfPreview(file)

            replaceBackground(file, preview, true)

            if (isFromDisk) {
                detectSheetArtwork(width, height)
                warnAboutPdfSize(file)
            }
        } else {
            const sourceUrl = URL.createObjectURL(file)

            try {
                const image = await loadImage(sourceUrl)
                const prepared = isFromDisk ? await shrinkForUpload(file, image) : file

                replaceBackground(prepared, URL.createObjectURL(prepared), false)

                if (isFromDisk) {
                    detectSheetArtwork(image.width, image.height)
                }
            } finally {
                URL.revokeObjectURL(sourceUrl)
            }
        }
    } catch (error: any) {
        console.error('error applyArtworkFile', error)

        const summary = isPdf(file) ? ctrans("The PDF could not be read") : ctrans("The image could not be read")
        const detail = [error?.name, error?.message].filter(Boolean).join(": ")

        notify({
            title: ctrans("Something went wrong"),
            text: detail ? `${summary} (${detail})` : summary,
            type: "error",
        })
    } finally {
        isPreparingArtwork.value = false
    }
}

const warnAboutPdfSize = (file: File) => {
    if (file.size <= MAX_UPLOAD_BYTES) return

    notify({
        title: ctrans("Large PDF"),
        text: ctrans("Shrinking it would flatten the text, so it is sent as it is and the server may refuse it."),
        type: "warn",
    })
}

const replaceBackground = (file: File, preview: string, vector: boolean) => {
    releasePreview()

    backgroundFile.value = file
    backgroundPreview.value = preview
    isVectorArtwork.value = vector
    storedArtwork.value = null
    isArtworkRemovedByUser.value = false
}

const releasePreview = () => {
    if (backgroundPreview.value?.startsWith("blob:")) {
        URL.revokeObjectURL(backgroundPreview.value)
    }
}

const removeBackground = () => {
    releasePreview()

    backgroundFile.value = null
    backgroundPreview.value = null
    isVectorArtwork.value = false
    storedArtwork.value = null
}

const appendLayout = (formData: FormData) => {
    formData.append("orientation", orientation.value)
    formData.append("columns", String(columns.value))
    formData.append("rows", String(rows.value))
    formData.append("page_margin", String(pageMargin.value))
    formData.append("gap", String(gap.value))
    formData.append("cut_guides", cutGuides.value ? "1" : "0")
    formData.append("canvas_rotation", String(canvasRotation.value))
    formData.append("is_sheet_artwork", isSheetArtwork.value ? "1" : "0")

    printableItems.value.forEach((item, index) => {
        formData.append(`fields[${index}][source]`, item.source)
        formData.append(`fields[${index}][text]`, item.text)
        formData.append(`fields[${index}][x]`, String(item.x))
        formData.append(`fields[${index}][y]`, String(item.y))
        formData.append(`fields[${index}][font_size]`, String(item.fontSize))
        formData.append(`fields[${index}][color]`, item.color)
        if (item.backgroundColor) {
            formData.append(`fields[${index}][background_color]`, item.backgroundColor)
        }
        formData.append(`fields[${index}][bold]`, item.bold ? "1" : "0")
        formData.append(`fields[${index}][rotation]`, String(item.rotation))

        if (item.source === "barcode") {
            formData.append(`fields[${index}][barcode_type]`, item.barcodeType)
            formData.append(`fields[${index}][barcode_width]`, String(item.barcodeWidth))
            formData.append(`fields[${index}][barcode_height]`, String(item.barcodeHeight))
            formData.append(`fields[${index}][barcode_show_value]`, item.barcodeShowValue ? "1" : "0")
        }

        if (item.boxWidth) {
            formData.append(`fields[${index}][box_width]`, String(item.boxWidth))
        }

        if (isIconItem(item)) {
            formData.append(`fields[${index}][icon_size]`, String(item.iconSize))
        }

        const length = textLengthInMillimeters(item)
        if (length) {
            formData.append(`fields[${index}][length]`, length.toFixed(3))
        }

        const height = textHeightInMillimeters(item)
        if (height) {
            formData.append(`fields[${index}][height]`, height.toFixed(3))
        }
    })
}

const generatePdf = async () => {
    if (!isGridValid.value) return

    isGenerating.value = true

    try {
        const formData = new FormData()
        appendLayout(formData)

        if (storedArtwork.value && currentLabelId.value) {
            formData.append("artefact_label_id", String(currentLabelId.value))
        } else if (backgroundFile.value) {
            formData.append("background_artwork", backgroundFile.value)
        }

        const response = await axios.post(
            route(props.labelSheet.route.name, props.labelSheet.route.parameters),
            formData,
            { responseType: "blob" }
        )

        const pdfUrl = URL.createObjectURL(new Blob([response.data], { type: "application/pdf" }))
        window.open(pdfUrl, "_blank")
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: await describeFailure(error),
            type: "error",
        })
    } finally {
        isGenerating.value = false
    }
}

const LABEL_STATE_CLASSES: Record<LabelState, string> = {
    raw: "bg-gray-100 text-gray-600",
    processed: "bg-amber-50 text-amber-700",
    published: "bg-emerald-50 text-emerald-700",
}

const currentLabel = computed(() => props.labelSheet.labels.find(label => label.id === currentLabelId.value) ?? null)

const publishLabel = async (labelId: number): Promise<SavedLabel> => {
    const response = await axios.post(
        route(props.labelSheet.publish_route.name, {
            ...props.labelSheet.publish_route.parameters,
            label: labelId,
        })
    )

    return response.data?.data ?? response.data
}

const unpublishLabel = async () => {
    if (!currentLabelId.value) {
        return
    }

    isSaving.value = true

    try {
        const response = await axios.post(
            route(props.labelSheet.unpublish_route.name, {
                ...props.labelSheet.unpublish_route.parameters,
                label: currentLabelId.value,
            })
        )

        rememberSavedLabel(response.data?.data ?? response.data)
        emits("onSaved")

        notify({
            title: ctrans("Unpublished"),
            text: ctrans("The label is back to processed, it can no longer be downloaded from the to produce board."),
            type: "success",
        })
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: error?.response?.data?.message ?? ctrans("The label could not be unpublished"),
            type: "error",
        })
    } finally {
        isSaving.value = false
    }
}

const saveLabel = async (asNewLabel: boolean, shouldPublish = false) => {
    const name = labelName.value.trim()

    if (!name) {
        notify({
            title: ctrans("Name the label first"),
            text: ctrans("A saved label is found back by its name."),
            type: "warn",
        })
        return
    }

    const isUpdate = !asNewLabel && !!currentLabelId.value

    isSaving.value = true

    try {
        const formData = new FormData()
        formData.append("name", name)
        appendLayout(formData)

        if (backgroundFile.value && (!storedArtwork.value || !isUpdate)) {
            formData.append("artwork", backgroundFile.value)
        } else if (isArtworkRemovedByUser.value && isUpdate) {
            formData.append("remove_artwork", "1")
        }

        const response = await axios.post(
            isUpdate
                ? route(props.labelSheet.update_route.name, {
                    ...props.labelSheet.update_route.parameters,
                    label: currentLabelId.value,
                })
                : route(props.labelSheet.store_route.name, props.labelSheet.store_route.parameters),
            formData
        )

        const savedLabel: SavedLabel = response.data?.data ?? response.data

        rememberSavedLabel(shouldPublish ? await publishLabel(savedLabel.id) : savedLabel)
        emits("onSaved")

        const staysPublished = !shouldPublish && savedLabel.state === "published"

        notify({
            title: shouldPublish ? ctrans("Published") : ctrans("Saved"),
            text: shouldPublish
                ? ctrans("The label can now be downloaded from the Preparing lane of the to produce board.")
                : staysPublished
                    ? ctrans("The changes are live, the label stays published.")
                    : ctrans("The label can be picked up again later."),
            type: "success",
        })
    } catch (error: any) {
        notify({
            title: ctrans("Something went wrong"),
            text: error?.response?.data?.message ?? ctrans("The label could not be saved"),
            type: "error",
        })
    } finally {
        isSaving.value = false
    }
}

/**
 * The freshly uploaded bytes are now on the server, so the label points at the stored artwork and
 * printing it stops carrying the file up again.
 */
const rememberSavedLabel = (label: SavedLabel) => {
    currentLabelId.value = label.id
    labelName.value = label.name
    storedArtwork.value = label.artwork
}

const loadLabel = async (label: SavedLabel) => {
    if (isLoadingLabel.value) return

    isLoadingLabel.value = true

    try {
        const layout = label.layout ?? {}

        orientation.value = layout.orientation === "landscape" ? "landscape" : "portrait"
        columns.value = Number(layout.columns ?? columns.value)
        rows.value = Number(layout.rows ?? rows.value)
        pageMargin.value = Number(layout.page_margin ?? pageMargin.value)
        gap.value = Number(layout.gap ?? gap.value)
        cutGuides.value = Boolean(layout.cut_guides)
        isSheetArtwork.value = Boolean(layout.is_sheet_artwork)
        canvasRotation.value = (Number(layout.canvas_rotation ?? 0) as Rotation)

        items.value = (layout.fields ?? []).map((field: Record<string, any>) =>
            createItem(field.source && field.source in sourceLabels.value ? field.source as ItemSource : "batch_code", {
                text: String(field.text ?? ""),
                x: Number(field.x ?? 0),
                y: Number(field.y ?? 0),
                fontSize: Number(field.font_size ?? 8),
                color: String(field.color ?? "#111827"),
                backgroundColor: field.background_color ? String(field.background_color) : null,
                bold: Boolean(field.bold),
                rotation: (Number(field.rotation ?? 0) as Rotation),
                barcodeType: field.barcode_type === "ean13" ? "ean13" : "code128",
                barcodeWidth: Number(field.barcode_width ?? DEFAULT_BARCODE_SIZE.width),
                barcodeHeight: Number(field.barcode_height ?? DEFAULT_BARCODE_SIZE.height),
                barcodeShowValue: field.barcode_show_value === undefined ? true : Boolean(field.barcode_show_value),
                boxWidth: field.box_width ? Number(field.box_width) : null,
                iconSize: Number(field.icon_size ?? DEFAULT_ICON_SIZE),
            })
        )
        selectedItemId.value = items.value[0]?.id ?? null

        currentLabelId.value = label.id
        labelName.value = label.name

        removeBackground()

        if (label.artwork) {
            await loadStoredArtwork(label.artwork)
        }
    } finally {
        isLoadingLabel.value = false
    }
}

/**
 * The stored file is pulled back only to draw the preview, the sheet itself is rendered from the
 * copy that never left the server.
 */
const loadStoredArtwork = async (artwork: StoredArtwork) => {
    try {
        const response = await axios.get(artwork.url, { responseType: "blob" })
        const file = new File([response.data], artwork.name, { type: artwork.mime_type })

        await applyArtworkFile(file, false)

        storedArtwork.value = artwork
    } catch {
        notify({
            title: ctrans("Something went wrong"),
            text: ctrans("The saved artwork could not be loaded"),
            type: "error",
        })
    }
}

const startNewLabel = () => {
    currentLabelId.value = null
    labelName.value = ""

    orientation.value = DEFAULT_LAYOUT.orientation
    columns.value = DEFAULT_LAYOUT.columns
    rows.value = DEFAULT_LAYOUT.rows
    pageMargin.value = DEFAULT_LAYOUT.pageMargin
    gap.value = DEFAULT_LAYOUT.gap
    cutGuides.value = DEFAULT_LAYOUT.cutGuides
    isSheetArtwork.value = DEFAULT_LAYOUT.isSheetArtwork
    canvasRotation.value = DEFAULT_LAYOUT.canvasRotation

    removeBackground()

    items.value = [createItem("batch_code"), createItem("expiry_date")]
    selectedItemId.value = items.value[0]?.id ?? null
}

/**
 * Highlighting needs a text to highlight, so the button turns itself off once the last one is gone,
 * otherwise it would stay disabled while the artwork keeps being faded.
 */
watch(
    () => items.value.length,
    count => {
        if (!count) {
            isHighlightingTexts.value = false
        }
    }
)

/**
 * The modal is opened either on a saved label or on a blank one, so the design it shows is decided
 * on the way in rather than being whatever the last visit left behind.
 */
watch(
    () => props.isOpen,
    async isOpen => {
        if (!isOpen) return

        if (props.labelToEdit) {
            await loadLabel(props.labelToEdit)
        } else {
            startNewLabel()
        }
    }
)


/**
 * The response arrives as a blob because a sheet is expected, so an error body has to be read back
 * as text before it can say anything useful.
 */
const describeFailure = async (error: any): Promise<string> => {
    const status = error?.response?.status

    if (status === 413) {
        return ctrans("The background artwork is too large for the server to accept, use a smaller one.")
    }

    try {
        const body = await (error?.response?.data as Blob)?.text()
        const message = JSON.parse(body ?? "")?.message

        if (message) {
            return message
        }
    } catch {
        return ctrans("The label sheet could not be generated")
    }

    return ctrans("The label sheet could not be generated")
}
</script>

<template>
    <Modal :isOpen="isOpen" closeButton :isClosableInBackground="false" @onClose="emits('onClose')" width="w-full max-w-6xl">
        <header class="flex flex-wrap items-center gap-2 mb-4" :aria-label="ctrans('Label editor toolbar')">
            <FontAwesomeIcon icon="fal fa-tags" class="text-gray-400" fixed-width aria-hidden="true" />
            <h2 id="artefact-label-sheet-title" class="text-lg font-semibold">{{ currentLabelId ? ctrans("Edit label") : ctrans("New label") }}</h2>
            <span
                v-if="currentLabel"
                class="rounded-full px-2 py-0.5 text-xs uppercase tracking-wide"
                role="status"
                :aria-label="ctrans('Label state: :state', { state: currentLabel.state_label })"
                :data-label-state="currentLabel.state"
                :class="LABEL_STATE_CLASSES[currentLabel.state]">
                {{ currentLabel.state_label }}
            </span>
            <a
                v-if="currentLabel?.pdf_url"
                :href="currentLabel.pdf_url"
                target="_blank"
                rel="noopener"
                :aria-label="ctrans('Open published PDF of :name in a new tab', { name: currentLabel.name })"
                class="text-xs text-indigo-600 hover:underline">
                <FontAwesomeIcon icon="fal fa-file-pdf" fixed-width aria-hidden="true" />
                {{ ctrans("Published PDF") }}
            </a>

            <div class="ml-auto flex items-center gap-2" role="toolbar" :aria-label="ctrans('Save and publish actions')">
                <input
                    v-model="labelName"
                    type="text"
                    name="label_name"
                    class="w-56 rounded border border-gray-300 px-2 py-1 text-sm"
                    :aria-label="ctrans('Label name')"
                    aria-required="true"
                    :aria-invalid="!labelName.trim()"
                    :placeholder="ctrans('Label name')" />
                <Button
                    type="save"
                    size="xs"
                    :label="currentLabelId ? ctrans('Save') : ctrans('Save label')"
                    :aria-label="currentLabelId ? ctrans('Save changes to this label') : ctrans('Save as a new label')"
                    :aria-busy="isSaving"
                    :loading="isSaving"
                    :disabled="!isGridValid"
                    @click="saveLabel(false)" />
                <Button
                    v-if="currentLabelId"
                    type="tertiary"
                    size="xs"
                    icon="fal fa-copy"
                    :label="ctrans('Save as new')"
                    :aria-label="ctrans('Save a copy as a new label')"
                    :aria-busy="isSaving"
                    :loading="isSaving"
                    :disabled="!isGridValid"
                    @click="saveLabel(true)" />
                <div v-if="labelSheet.abilities?.publish !== false" class="relative">
                    <Button
                        :type="currentLabel?.state === 'published' ? 'tertiary' : 'green'"
                        :key="currentLabel?.state"
                        size="xs"
                        :label="currentLabel?.state === 'published' ? ctrans('Publish again') : ctrans('Publish')"
                        :aria-label="currentLabel?.state === 'published' ? ctrans('Save and publish the label again') : ctrans('Save and publish the label')"
                        :aria-busy="isSaving"
                        :loading="isSaving"
                        :disabled="!isGridValid"
                        @click="saveLabel(false, true)" />
                    <PingIcon v-if="currentLabel?.state !== 'published'" class="text-[7px] text-red-500 !absolute -top-0.5 -right-0.5" aria-hidden="true" />
                </div>
                <Button
                    v-if="currentLabel?.state === 'published' && labelSheet.abilities?.publish !== false"
                    type="negative"
                    size="xs"
                    icon="fal fa-eye-slash"
                    :label="ctrans('Unpublish')"
                    :aria-label="ctrans('Take the label back to processed, it stops being downloadable')"
                    :tooltip="ctrans('Take the label back to processed, it stops being downloadable from the to produce board')"
                    :aria-busy="isSaving"
                    :loading="isSaving"
                    @click="unpublishLabel" />
                <div class="ml-1 border-l border-gray-200 pl-3">
                    <Button
                        type="tertiary"
                        size="xs"
                        icon="fal fa-times"
                        :label="ctrans('Close')"
                        :aria-label="ctrans('Close the label editor')"
                        @click="emits('onClose')" />
                </div>
            </div>
        </header>

        <div class="flex flex-col lg:flex-row gap-6">
            <aside class="w-full lg:w-80 shrink-0 space-y-4" :aria-label="ctrans('Label settings')">
                <!-- Field: Background artwork -->
                <div role="group" aria-labelledby="artefact-label-artwork-title">
                    <div id="artefact-label-artwork-title" class="text-xs text-gray-500 uppercase tracking-wide mb-1">
                        {{ ctrans("Background artwork") }}
                        <PingIcon v-if="!backgroundFile" class="text-[6px] text-red-500" aria-hidden="true" />
                    </div>
                    <input
                        ref="fileInput"
                        type="file"
                        name="background_artwork"
                        accept="image/*,application/pdf"
                        class="hidden"
                        :aria-label="ctrans('Background artwork file, image or PDF')"
                        @change="onFileChange" />
                    <div class="flex gap-2">
                        <Button
                            type="tertiary"
                            size="xs"
                            :icon="isVectorArtwork ? 'fal fa-file-pdf' : 'fal fa-image'"
                            :loading="isPreparingArtwork || isLoadingLabel"
                            :label="backgroundFile ? ctrans('Replace artwork') : ctrans('Upload image or PDF')"
                            :aria-label="backgroundFile ? ctrans('Replace background artwork') : ctrans('Upload background artwork, image or PDF')"
                            :aria-busy="isPreparingArtwork || isLoadingLabel"
                            aria-describedby="artefact-label-artwork-status"
                            @click="() => fileInput?.click()" />
                        <Button
                            v-if="backgroundFile"
                            type="negative"
                            size="xs"
                            icon="fal fa-trash-alt"
                            :aria-label="ctrans('Remove background artwork')"
                            :tooltip="ctrans('Remove background artwork')"
                            @click="() => (removeBackground(), isArtworkRemovedByUser = true)" />
                    </div>
                    <div id="artefact-label-artwork-status" aria-live="polite">
                        <div v-if="backgroundFile" class="mt-1 truncate text-xs text-gray-500">
                            {{ backgroundFile.name }} • {{ formatBytes(backgroundFile.size) }}
                        </div>
                        <div v-if="storedArtwork" class="mt-1 text-xs text-gray-500">
                            {{ ctrans("Kept with this label, it does not have to be uploaded again.") }}
                        </div>
                        <div v-if="isVectorArtwork" class="mt-1 text-xs text-emerald-600">
                            {{ ctrans("Placed as vector, the text inside the PDF stays selectable.") }}
                        </div>
                    </div>
                </div>

                <hr class="border-t border-gray-400 border-dashed" aria-hidden="true" />

                <label class="flex items-start gap-2 rounded border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700">
                    <input
                        type="checkbox"
                        name="is_sheet_artwork"
                        class="mt-0.5 rounded border-gray-300"
                        aria-describedby="artefact-label-sheet-artwork-hint"
                        :checked="isSheetArtwork"
                        @change="toggleSheetArtwork(($event.target as HTMLInputElement).checked)" />
                    <span>
                        {{ ctrans("Artwork already contains the grid") }}
                        <span id="artefact-label-sheet-artwork-hint" class="block text-xs text-gray-500">
                            {{ ctrans("The whole A4 is one label, drop the texts straight onto the artwork.") }}
                        </span>
                    </span>
                </label>

                <fieldset
                    class="grid grid-cols-2 gap-3"
                    :class="isSheetArtwork ? 'opacity-50' : ''"
                    :aria-label="ctrans('Label grid')"
                    :aria-disabled="isSheetArtwork"
                    aria-describedby="artefact-label-grid-summary">
                    <label class="block">
                        <span class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans("Columns") }}</span>
                        <input v-model.number="columns" type="number" name="columns" min="1" max="20" :disabled="isSheetArtwork"
                            :aria-invalid="!isGridValid"
                            class="mt-1 w-full rounded border border-gray-300 px-2 py-1 text-sm" />
                    </label>
                    <label class="block">
                        <span class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans("Rows") }}</span>
                        <input v-model.number="rows" type="number" name="rows" min="1" max="30" :disabled="isSheetArtwork"
                            :aria-invalid="!isGridValid"
                            class="mt-1 w-full rounded border border-gray-300 px-2 py-1 text-sm" />
                    </label>
                    <label class="block">
                        <span class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans("Page margin (mm)") }}</span>
                        <input v-model.number="pageMargin" type="number" name="page_margin" min="0" max="40" step="0.5" :disabled="isSheetArtwork"
                            :aria-invalid="!isGridValid"
                            class="mt-1 w-full rounded border border-gray-300 px-2 py-1 text-sm" />
                    </label>
                    <label class="block">
                        <span class="text-xs text-gray-500 uppercase tracking-wide">{{ ctrans("Gap (mm)") }}</span>
                        <input v-model.number="gap" type="number" name="gap" min="0" max="30" step="0.5" :disabled="isSheetArtwork"
                            :aria-invalid="!isGridValid"
                            class="mt-1 w-full rounded border border-gray-300 px-2 py-1 text-sm" />
                    </label>
                </fieldset>

                <div
                    id="artefact-label-grid-summary"
                    class="rounded border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600"
                    :role="isGridValid ? 'status' : 'alert'"
                    aria-live="polite">
                    <span v-if="isGridValid">
                        {{ ctransChoice(":count label|:count labels", columns * rows) }} ·
                        {{ labelWidth.toFixed(1) }} × {{ labelHeight.toFixed(1) }} mm
                    </span>
                    <span v-else class="text-red-600">
                        {{ ctrans("The grid does not fit on the page, reduce the labels, the margin or the gap.") }}
                    </span>
                </div>

                <hr class="border-t border-gray-400 border-dashed" aria-hidden="true" />

                <label v-if="!isSheetArtwork" class="flex items-center gap-2 text-sm text-gray-700">
                    <input v-model="cutGuides" type="checkbox" name="cut_guides" class="rounded border-gray-300" />
                    {{ ctrans("Show cutting guides") }}
                </label>

                <div class="space-y-2" role="group" aria-labelledby="artefact-label-texts-title">
                    <div class="flex justify-between">
                        <div id="artefact-label-texts-title" class="flex items-center gap-2 text-xs text-gray-500 uppercase tracking-wide">
                            {{ ctrans("Texts") }}
                            <span
                                class="rounded-full bg-gray-200 px-1.5 py-0.5 text-[10px] font-semibold tabular-nums text-gray-600"
                                :aria-label="ctrans(':count texts on the label', { count: String(items.length) })">
                                {{ items.length }}
                            </span>
                        </div>

                        
                        <button
                            v-tooltip="ctrans('Highlights batch code and expiry date in the preview PDF, so can find it easier.')"
                            type="button"
                            :disabled="items.length === 0"
                            class="rounded border px-2 py-0.5 text-xs border-amber-500 disabled:border-gray-300 disabled:text-gray-400"
                            :class="isHighlightingTexts ? ' bg-amber-100 text-amber-700' : 'text-gray-600 hover:bg-gray-50'"
                            :title="ctrans('Fades the artwork and puts the texts on a contrasting patch, only here in the preview.')"
                            :aria-pressed="isHighlightingTexts"
                            @click="isHighlightingTexts = !isHighlightingTexts">
                            {{ ctrans("Highlight texts") }}
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-2" role="toolbar" :aria-label="ctrans('Add text')">
                        <Button type="tertiary" size="xs" icon="fal fa-plus"
                            :label="sourceLabels.batch_code"
                            :aria-label="ctrans('Add :field text', { field: sourceLabels.batch_code })"
                            @click="addItem('batch_code')" />
                        <Button type="tertiary" size="xs" icon="fal fa-plus"
                            :label="sourceLabels.expiry_date"
                            :aria-label="ctrans('Add :field text', { field: sourceLabels.expiry_date })"
                            @click="addItem('expiry_date')" />
                        <Button type="tertiary" size="xs" icon="fal fa-plus"
                            :label="sourceLabels.barcode"
                            :aria-label="ctrans('Add :field text', { field: sourceLabels.barcode })"
                            :tooltip="labelSheet.barcode
                                ? ctrans('The barcode kept on the stock (SKU), :barcode', { barcode: labelSheet.barcode })
                                : ctrans('The stock (SKU) has no barcode yet, type it in after adding it')"
                            @click="addItem('barcode')" />
                        <select
                            v-if="productInformationOptions.length"
                            v-model="productInformationToAdd"
                            class="rounded border border-gray-300 py-0.5 pl-2 pr-7 text-xs"
                            :aria-label="ctrans('Add product information')"
                            @change="addProductInformation">
                            <option value="">{{ ctrans("+ Product information") }}</option>
                            <option
                                v-for="option in productInformationOptions"
                                :key="option.value"
                                :value="option.value"
                                :disabled="!labelSheet.information?.[option.value] && !option.can_be_typed">
                                {{ option.label }}{{ labelSheet.information?.[option.value]
                                    ? ""
                                    : " (" + (option.can_be_typed ? ctrans("type it in") : ctrans("not on the product record")) + ")" }}
                            </option>
                        </select>
                    </div>

                    <div v-if="!items.length" class="rounded border border-dashed border-gray-300 px-3 py-2 text-xs text-gray-500" role="status">
                        {{ ctrans("No text on the label yet.") }}
                    </div>

                    <ul v-if="items.length" class="max-h-56 space-y-2 overflow-y-auto pr-1" role="listbox" :aria-label="ctrans('Texts on the label')">
                        <li
                            v-for="(item, index) in items"
                            :key="item.id"
                            role="option"
                            tabindex="0"
                            :aria-selected="item.id === selectedItemId"
                            :aria-label="ctrans('Text :number, :field: :text, :size pt, rotated :angle degrees', {
                                number: String(index + 1),
                                field: sourceLabels[item.source],
                                text: item.text,
                                size: String(item.fontSize),
                                angle: String(item.rotation),
                            })"
                            :data-item-source="item.source"
                            class="flex items-center gap-2 rounded border px-2 py-1.5 cursor-pointer"
                            :class="item.id === selectedItemId ? 'border-indigo-500 bg-indigo-50' : 'border-gray-200 hover:bg-gray-50'"
                            @click="selectedItemId = item.id"
                            @keydown.enter.self.prevent="selectedItemId = item.id"
                            @keydown.space.self.prevent="selectedItemId = item.id">
                            <span class="w-4 shrink-0 text-xs tabular-nums text-gray-400" aria-hidden="true">{{ index + 1 }}</span>
                            <span class="min-w-0 flex-1 truncate text-sm">
                                <span class="rounded-sm px-0.5" :style="{ color: item.color, backgroundColor: item.backgroundColor ?? 'transparent' }">{{ item.text || sourceLabels[item.source] }}</span>
                            </span>
                            <span class="text-xs text-gray-400" aria-hidden="true">{{ item.fontSize }}pt</span>
                            <span v-if="item.rotation" class="text-xs text-gray-400" aria-hidden="true">{{ item.rotation }}°</span>
                            <button
                                type="button"
                                class="text-gray-400 hover:text-indigo-600"
                                :aria-label="ctrans('Duplicate text :number', { number: String(index + 1) })"
                                :title="ctrans('Duplicate')"
                                @click.stop="duplicateItem(item)"
                                @keydown.stop>
                                <FontAwesomeIcon icon="fal fa-copy" fixed-width aria-hidden="true" />
                            </button>
                            <button
                                type="button"
                                class="text-gray-400 hover:text-red-600"
                                :aria-label="ctrans('Remove text :number', { number: String(index + 1) })"
                                :title="ctrans('Remove')"
                                @click.stop="removeItem(item)"
                                @keydown.stop>
                                <FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
                            </button>
                        </li>
                    </ul>
                </div>

                <div
                    v-if="selectedItem"
                    class="rounded border border-gray-200 p-3 space-y-2"
                    role="group"
                    aria-labelledby="artefact-label-selected-text-title">
                    <div id="artefact-label-selected-text-title" class="text-xs text-gray-500 uppercase tracking-wide">{{ sourceLabels[selectedItem.source] }}</div>

                    <template v-if="isIconItem(selectedItem)">
                        <div class="flex flex-wrap gap-1" role="list" :aria-label="ctrans('Icons on the label')">
                            <img v-for="uri in iconUris(selectedItem)" :key="uri" :src="uri" alt="" role="listitem" class="tone-light h-8 w-8 rounded border border-gray-200 bg-white p-0.5" />
                        </div>
                        <label class="flex items-center gap-1 text-xs text-gray-500">
                            {{ ctrans("Height") }}
                            <input type="number" name="icon_size" min="1" step="0.5"
                                :value="(selectedItem.iconSize * labelHeight).toFixed(1)"
                                :aria-label="ctrans('Icon height in millimetres')"
                                class="w-16 rounded border border-gray-300 px-1.5 py-1 text-sm"
                                @change="selectedItem.iconSize = Math.min(Math.max(Number(($event.target as HTMLInputElement).value) / labelHeight, 0.02), 1)" />
                            mm
                        </label>
                    </template>

                    <input v-else-if="selectedItem.source === 'barcode'" v-model="selectedItem.text" type="text" name="text"
                        :aria-label="ctrans(':field text content', { field: sourceLabels[selectedItem.source] })"
                        class="w-full rounded border border-gray-300 px-2 py-1 text-sm" />

                    <template v-else>
                        <textarea v-model="selectedItem.text" name="text" rows="3"
                            :aria-label="ctrans(':field text content', { field: sourceLabels[selectedItem.source] })"
                            class="w-full rounded border border-gray-300 px-2 py-1 text-sm" />
                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                <input type="checkbox" name="wrap" class="rounded border-gray-300"
                                    :checked="!!selectedItem.boxWidth"
                                    @change="selectedItem.boxWidth = ($event.target as HTMLInputElement).checked ? Math.max(1 - selectedItem.x - 0.04, MIN_BOX_WIDTH) : null" />
                                {{ ctrans("Wrap in a box") }}
                            </label>
                            <label v-if="selectedItem.boxWidth" class="flex items-center gap-1 text-xs text-gray-500">
                                {{ ctrans("Width") }}
                                <input type="number" name="box_width" min="1" step="0.5"
                                    :value="(selectedItem.boxWidth * labelWidth).toFixed(1)"
                                    :aria-label="ctrans('Box width in millimetres')"
                                    class="w-16 rounded border border-gray-300 px-1.5 py-1 text-sm"
                                    @change="selectedItem.boxWidth = Math.min(Math.max(Number(($event.target as HTMLInputElement).value) / labelWidth, MIN_BOX_WIDTH), 1)" />
                                mm
                            </label>
                        </div>
                    </template>

                    <template v-if="selectedItem.source === 'barcode'">
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                {{ ctrans("Symbology") }}
                                <select v-model="selectedItem.barcodeType" name="barcode_type"
                                    :aria-label="ctrans('Barcode symbology')"
                                    class="rounded border border-gray-300 px-1.5 py-1 text-sm">
                                    <option value="code128">{{ ctrans("CODE 128") }}</option>
                                    <option value="ean13">{{ ctrans("EAN13") }}</option>
                                </select>
                            </label>
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                <input v-model="selectedItem.barcodeShowValue" type="checkbox" name="barcode_show_value" class="rounded border-gray-300" />
                                {{ ctrans("Digits below") }}
                            </label>
                        </div>

                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                {{ ctrans("Width") }}
                                <input v-model.number="selectedItem.barcodeWidth" type="number" name="barcode_width" min="0.02" max="1" step="0.02"
                                    :aria-label="ctrans('Barcode width as a part of the label')"
                                    class="w-16 rounded border border-gray-300 px-1.5 py-1 text-sm" />
                            </label>
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                {{ ctrans("Height") }}
                                <input v-model.number="selectedItem.barcodeHeight" type="number" name="barcode_height" min="0.02" max="1" step="0.02"
                                    :aria-label="ctrans('Barcode height as a part of the label')"
                                    class="w-16 rounded border border-gray-300 px-1.5 py-1 text-sm" />
                            </label>
                            <span class="text-xs tabular-nums text-gray-400" aria-hidden="true">
                                {{ (selectedItem.barcodeWidth * labelWidth).toFixed(1) }} × {{ (selectedItem.barcodeHeight * labelHeight).toFixed(1) }} mm
                            </span>
                        </div>

                        <div
                            v-if="!barcodeUris[selectedItem.id]"
                            class="rounded border border-red-200 bg-red-50 px-2 py-1 text-xs text-red-700"
                            role="alert">
                            {{ selectedItem.barcodeType === 'ean13'
                                ? ctrans("EAN13 needs exactly 13 digits, switch to CODE 128 to print this one.")
                                : ctrans("This text cannot be drawn as a CODE 128 barcode.") }}
                        </div>
                        <div
                            v-else-if="!isBarcodeReadable(selectedItem)"
                            class="rounded border border-amber-200 bg-amber-50 px-2 py-1 text-xs text-amber-700"
                            role="status">
                            {{ ctrans("At :width mm the bars print too narrow to scan reliably, widen it to at least :minimum mm.", {
                                width: (selectedItem.barcodeWidth * labelWidth).toFixed(1),
                                minimum: String(MIN_SCANNABLE_WIDTH_MM),
                            }) }}
                        </div>
                    </template>

                    <template v-if="!isIconItem(selectedItem)">
                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                {{ ctrans("Size") }}
                                <input v-model.number="selectedItem.fontSize" type="number" name="font_size" min="3" max="72" step="0.5"
                                    :aria-label="ctrans('Font size in points')"
                                    class="w-16 rounded border border-gray-300 px-1.5 py-1 text-sm" />
                            </label>
                            <label class="flex items-center gap-1 text-xs text-gray-500" :title="ctrans('Text color')">
                                {{ ctrans("Text") }}
                                <input v-model="selectedItem.color" type="color" name="color" :aria-label="ctrans('Text color')" class="h-7 w-8 rounded border border-gray-300" />
                            </label>
                            <button
                                type="button"
                                class="rounded border border-gray-300 px-1.5 py-1 text-xs text-gray-600 hover:bg-gray-50 disabled:cursor-wait disabled:opacity-60"
                                :title="ctrans('Pick text color from the screen')"
                                :aria-label="ctrans('Pick text color from the screen')"
                                :aria-pressed="pickingColorTarget === 'color'"
                                :disabled="!!pickingColorTarget"
                                @click="pickColorFromScreen(selectedItem, 'color')">
                                <FontAwesomeIcon icon="fal fa-eye-dropper" fixed-width aria-hidden="true" />
                            </button>
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                <input v-model="selectedItem.bold" type="checkbox" name="bold" class="rounded border-gray-300" />
                                {{ ctrans("Bold") }}
                            </label>
                        </div>

                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1 text-xs text-gray-500">
                                <input
                                    type="checkbox"
                                    name="has_background_color"
                                    class="rounded border-gray-300"
                                    :aria-label="ctrans('Use a background color behind the text')"
                                    :checked="!!selectedItem.backgroundColor"
                                    @change="selectedItem.backgroundColor = ($event.target as HTMLInputElement).checked ? '#ffffff' : null" />
                                {{ ctrans("Background") }}
                            </label>
                            <input
                                v-if="selectedItem.backgroundColor"
                                v-model="selectedItem.backgroundColor"
                                type="color"
                                name="background_color"
                                class="h-7 w-8 rounded border border-gray-300"
                                :aria-label="ctrans('Background color')"
                                :title="ctrans('Background color')" />
                            <span v-else class="text-xs text-gray-400">{{ ctrans("Transparent") }}</span>
                            <button
                                type="button"
                                class="rounded border border-gray-300 px-1.5 py-1 text-xs text-gray-600 hover:bg-gray-50 disabled:cursor-wait disabled:opacity-60"
                                :title="ctrans('Pick background color from the screen')"
                                :aria-label="ctrans('Pick background color from the screen')"
                                :aria-pressed="pickingColorTarget === 'backgroundColor'"
                                :disabled="!!pickingColorTarget"
                                @click="pickColorFromScreen(selectedItem, 'backgroundColor')">
                                <FontAwesomeIcon icon="fal fa-eye-dropper" fixed-width aria-hidden="true" />
                            </button>
                        </div>
                    </template>

                    <div class="flex items-center gap-2">
                        <span id="artefact-label-text-rotation-title" class="text-xs text-gray-400">{{ ctrans("Rotation") }}</span>
                        <div class="flex gap-1" role="radiogroup" aria-labelledby="artefact-label-text-rotation-title">
                            <button
                                v-for="angle in ROTATIONS"
                                :key="angle"
                                type="button"
                                role="radio"
                                :aria-checked="selectedItem.rotation === angle"
                                :aria-label="ctrans('Rotate text :angle degrees', { angle: String(angle) })"
                                class="rounded border px-1.5 py-0.5 text-xs"
                                :class="selectedItem.rotation === angle ? 'border-indigo-500 bg-indigo-50 text-indigo-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                                @click="selectedItem.rotation = angle">
                                {{ angle }}°
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <span id="artefact-label-snap-title" class="text-xs text-gray-400">{{ ctrans("Snap to") }}</span>
                        <div class="grid grid-cols-3 gap-0.5" role="group" aria-labelledby="artefact-label-snap-title">
                            <button
                                v-for="anchor in [
                                    { h: 0, v: 0, name: 'top left' }, { h: 0.5, v: 0, name: 'top center' }, { h: 1, v: 0, name: 'top right' },
                                    { h: 0, v: 0.5, name: 'middle left' }, { h: 0.5, v: 0.5, name: 'center' }, { h: 1, v: 0.5, name: 'middle right' },
                                    { h: 0, v: 1, name: 'bottom left' }, { h: 0.5, v: 1, name: 'bottom center' }, { h: 1, v: 1, name: 'bottom right' },
                                ]"
                                :key="`${anchor.h}-${anchor.v}`"
                                type="button"
                                :aria-label="ctrans('Snap text to :position', { position: ctrans(anchor.name) })"
                                :title="ctrans(anchor.name)"
                                class="h-5 w-5 rounded-sm border border-gray-300 hover:bg-indigo-100"
                                @click="anchorTo(selectedItem, anchor.h, anchor.v)" />
                        </div>
                    </div>
                </div>
            </aside>

            <section class="flex-1 min-w-0" :aria-label="ctrans('Label sheet preview')">
                <p id="artefact-label-preview-hint" class="mb-2 text-xs text-gray-500">
                    <template v-if="isSheetArtwork">
                        {{ ctrans("Drag each text onto the artwork, duplicate it to cover every label the image already has.") }}
                    </template>
                    <template v-else>
                        {{ ctrans("Drag the texts inside the highlighted label, the positions are applied to every label on the sheet.") }}
                    </template>
                </p>

                <div class="mb-2 flex flex-wrap items-center gap-x-4 gap-y-2 rounded border border-gray-200 bg-gray-50 px-2 py-1.5">
                    <div class="flex items-center gap-1" role="group" aria-labelledby="artefact-label-orientation-title">
                        <span id="artefact-label-orientation-title" class="text-xs text-gray-400">{{ ctrans("Sheet") }}</span>
                        <div class="flex gap-1" role="radiogroup" aria-labelledby="artefact-label-orientation-title">
                            <button
                                v-for="option in (['portrait', 'landscape'] as const)"
                                :key="option"
                                type="button"
                                role="radio"
                                :aria-checked="orientation === option"
                                class="rounded border px-2 py-0.5 text-xs"
                                :class="orientation === option ? 'border-indigo-500 bg-indigo-50 text-indigo-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                                @click="orientation = option">
                                {{ option === 'portrait' ? ctrans("Vertical") : ctrans("Horizontal") }}
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-1" role="group" aria-labelledby="artefact-label-canvas-rotation-title">
                        <span id="artefact-label-canvas-rotation-title" class="text-xs text-gray-400">{{ ctrans("Canvas rotation") }}</span>
                        <div class="flex gap-1" role="radiogroup" aria-labelledby="artefact-label-canvas-rotation-title">
                            <button
                                v-for="angle in ROTATIONS"
                                :key="angle"
                                type="button"
                                role="radio"
                                :aria-checked="canvasRotation === angle"
                                :aria-label="ctrans('Rotate artwork :angle degrees', { angle: String(angle) })"
                                class="rounded border px-2 py-0.5 text-xs tabular-nums"
                                :class="canvasRotation === angle ? 'border-indigo-500 bg-indigo-50 text-indigo-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50'"
                                @click="canvasRotation = angle">
                                {{ angle }}°
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-1" role="toolbar" :aria-label="ctrans('Preview zoom')">
                        <button
                            type="button"
                            class="h-6 w-6 rounded border border-gray-300 text-gray-600 hover:bg-gray-50"
                            :title="ctrans('Zoom out')"
                            :aria-label="ctrans('Zoom out')"
                            :disabled="zoom <= ZOOM_LIMITS.min"
                            @click="zoomBy(1 / ZOOM_STEP)"><span aria-hidden="true">−</span></button>
                        <span
                            class="w-12 text-center text-xs tabular-nums text-gray-500"
                            role="status"
                            aria-live="polite"
                            :aria-label="ctrans('Zoom :percent percent', { percent: String(Math.round(zoom * 100)) })">{{ Math.round(zoom * 100) }}%</span>
                        <button
                            type="button"
                            class="h-6 w-6 rounded border border-gray-300 text-gray-600 hover:bg-gray-50"
                            :title="ctrans('Zoom in')"
                            :aria-label="ctrans('Zoom in')"
                            :disabled="zoom >= ZOOM_LIMITS.max"
                            @click="zoomBy(ZOOM_STEP)"><span aria-hidden="true">+</span></button>
                        <button
                            type="button"
                            class="rounded border border-gray-300 px-2 py-0.5 text-xs text-gray-600 hover:bg-gray-50"
                            :aria-label="ctrans('Zoom to show the whole page')"
                            @click="showWholePage">{{ ctrans("Whole page") }}</button>
                        <button
                            type="button"
                            class="rounded border border-gray-300 px-2 py-0.5 text-xs text-gray-600 hover:bg-gray-50"
                            :aria-label="ctrans('Zoom to the edited label')"
                            @click="showEditedLabel">{{ ctrans("Edited label") }}</button>
                    </div>

                    <div class="ml-auto flex gap-2">
                        <Button
                            type="secondary"
                            size="xs"
                            icon="fas fa-download"
                            :label="ctrans('Download PDF')"
                            :aria-label="ctrans('Generate and download the label sheet as PDF')"
                            :aria-busy="isGenerating"
                            :loading="isGenerating"
                            :disabled="!isGridValid"
                            @click="generatePdf"
                        />
                    </div>
                </div>

                <div
                    ref="previewViewport"
                    class="max-h-[70vh] overflow-auto rounded border border-gray-200 bg-gray-100 p-4"
                    role="region"
                    tabindex="0"
                    :aria-label="ctrans('Label sheet preview canvas')"
                    aria-describedby="artefact-label-preview-hint"
                    @wheel="onPreviewWheel">
                    <div
                        class="tone-light relative mx-auto bg-white shadow-sm"
                        role="group"
                        :aria-label="ctrans(':orientation A4 sheet, :count labels of :width × :height mm', {
                            orientation: orientation === 'portrait' ? ctrans('Vertical') : ctrans('Horizontal'),
                            count: String(cells.length),
                            width: labelWidth.toFixed(1),
                            height: labelHeight.toFixed(1),
                        })"
                        :style="{ width: `${toPx(pageWidth)}px`, height: `${toPx(pageHeight)}px` }">
                        <div
                            v-for="cell in cells"
                            :key="cell.index"
                            :ref="element => { if (cell.index === 0) editorCell = element as HTMLElement }"
                            class="absolute overflow-hidden"
                            :class="cell.index === 0 ? 'ring-1 ring-indigo-500' : cutGuides ? 'border border-dashed border-gray-300' : ''"
                            :aria-hidden="cell.index === 0 ? undefined : 'true'"
                            :data-label-cell="cell.index"
                            :style="{
                                left: `${toPx(cell.left)}px`,
                                top: `${toPx(cell.top)}px`,
                                width: `${toPx(labelWidth)}px`,
                                height: `${toPx(labelHeight)}px`,
                            }">
                            <img
                                v-if="backgroundPreview"
                                :src="backgroundPreview"
                                class="absolute max-w-none"
                                :style="backgroundStyle"
                                draggable="false"
                                alt=""
                                aria-hidden="true" />

                            <template v-if="cell.index === 0">
                                <div
                                    v-for="item in printableItems"
                                    :key="item.id"
                                    :ref="element => { chipElements[item.id] = element as HTMLElement }"
                                    class="absolute cursor-move select-none outline outline-1 outline-dashed"
                                    :class="item.id === selectedItemId ? 'outline-indigo-500' : 'outline-indigo-300/60'"
                                    :style="itemStyle(item)"
                                    :aria-label="ctrans('Draggable :field text: :text', { field: sourceLabels[item.source], text: item.text })"
                                    aria-roledescription="draggable text"
                                    :aria-current="item.id === selectedItemId ? 'true' : undefined"
                                    :data-item-source="item.source"
                                    @pointerdown="startDrag(item, $event)"
                                    @pointermove="onDrag(item, $event)"
                                    @pointerup="stopDrag"
                                    @pointercancel="stopDrag">
                                    <template v-if="item.source === 'barcode'">
                                        <img
                                            v-if="barcodeUris[item.id]"
                                            :src="barcodeUris[item.id] ?? undefined"
                                            :style="barsStyle(item)"
                                            draggable="false"
                                            alt=""
                                            aria-hidden="true" />
                                        <div
                                            v-else
                                            class="flex items-center justify-center bg-red-50 text-center text-red-600"
                                            :style="barsStyle(item)"
                                            role="alert">
                                            {{ ctrans("Not a :type barcode", { type: item.barcodeType === 'ean13' ? 'EAN13' : 'CODE 128' }) }}
                                        </div>
                                        <div v-if="item.barcodeShowValue" class="text-center">{{ item.text }}</div>
                                    </template>
                                    <template v-else-if="isIconItem(item)">
                                        <img v-for="(uri, index) in iconUris(item)" :key="uri" :src="uri" :style="iconStyle(item, index === iconUris(item).length - 1)" draggable="false" alt="" aria-hidden="true" />
                                    </template>
                                    <template v-else>{{ item.text }}</template>
                                    <span
                                        v-if="item.id === selectedItemId"
                                        class="absolute -bottom-1 -right-1 h-2.5 w-2.5 cursor-nwse-resize rounded-sm border border-white bg-indigo-500"
                                        role="separator"
                                        :aria-label="item.source === 'barcode' || isIconItem(item)
                                            ? ctrans('Resize handle, drag to change the size')
                                            : item.boxWidth
                                                ? ctrans('Resize handle, drag to change the width of the box')
                                                : ctrans('Resize handle, drag to change the font size')"
                                        :aria-valuenow="item.fontSize"
                                        aria-valuemin="3"
                                        aria-valuemax="72"
                                        @pointerdown="startResize(item, $event)"
                                        @pointermove="onResize(item, $event)"
                                        @pointerup="stopResize"
                                        @pointercancel="stopResize" />
                                </div>
                            </template>

                            <template v-else>
                                <div
                                    v-for="item in printableItems"
                                    :key="item.id"
                                    class="absolute select-none"
                                    :style="itemStyle(item)">
                                    <template v-if="item.source === 'barcode'">
                                        <img
                                            v-if="barcodeUris[item.id]"
                                            :src="barcodeUris[item.id] ?? undefined"
                                            :style="barsStyle(item)"
                                            draggable="false"
                                            alt=""
                                            aria-hidden="true" />
                                        <div v-if="item.barcodeShowValue" class="text-center">{{ item.text }}</div>
                                    </template>
                                    <template v-else-if="isIconItem(item)">
                                        <img v-for="(uri, index) in iconUris(item)" :key="uri" :src="uri" :style="iconStyle(item, index === iconUris(item).length - 1)" draggable="false" alt="" aria-hidden="true" />
                                    </template>
                                    <template v-else>{{ item.text }}</template>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </Modal>
</template>

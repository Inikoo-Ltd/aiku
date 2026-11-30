Z<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import draggable from 'vuedraggable'
import axios from 'axios'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { library } from '@fortawesome/fontawesome-svg-core'
import {
    faHeading, faParagraph, faListUl, faImage, faSquare, faMinus, faArrowsV, faShareAlt, faVideo, faCode,
    faClone, faTrashAlt, faDesktop, faMobile, faPaperPlane, faColumns, faCog, faCubes, faPuzzlePiece,
    faUndo, faRedo, faTimes, faArrowsAlt, faPlus, faIcons, faText, faUserSlash, faLock, faEye, faEyeSlash, faTable,
    faExclamationTriangle, faCheck, faKeyboard, faExpandWide, faCompressWide, faSpellCheck,
    faArrowUp, faArrowDown, faCopy, faPaste,
} from '@fal'
import { routeType } from '@/types/route'
import Dialog from 'primevue/dialog'
import BeefreeDynamicProducts from '../BeefreeDynamicProducts.vue'
import BeefreeDynamicBlocks from '../BeefreeDynamicBlocks.vue'
import EmailWorkshopProperties from './EmailWorkshopProperties.vue'
import EmailWorkshopSettings from './EmailWorkshopSettings.vue'
import EmailWorkshopInlineEditor from './EmailWorkshopInlineEditor.vue'
import EmailWorkshopTableEditor from './EmailWorkshopTableEditor.vue'
import EmailWorkshopPlaceholder from './EmailWorkshopPlaceholder.vue'
import WritingQualityPanel from '@/Components/WritingQuality/WritingQualityPanel.vue'
import { WritingQualityIssue, checkWritingQuality, replaceQuoteInHtml } from '@/Components/WritingQuality/writingQuality'
import WorkshopShortcutsDialog from '@/Components/Workshop/WorkshopShortcutsDialog.vue'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import { WorkshopShortcut, formatShortcutCombo, useWorkshopShortcuts } from '@/Composables/useWorkshopShortcuts'
import { ctrans } from '@/Composables/useTrans'
import {
    DELETE_SELECTION_COMBOS, ROW_DRAG_MODE, UploadedImage, droppedImageFiles, isDraggingFiles, setModuleImage, EmailColumn, EmailJson, EmailModule, EmailRow, INLINE_EDITABLE_TYPES, MailshotMetadata, MODULE_TYPES,
    columnWidthPercent, createDynamicBlockRows, createModule, createProductRows, createRow, dynamicContentSource, ProductCard, ProductCardAppearance, isEmptyMergeContent, duplicateWithNewUuids, normaliseEmailJson,
    UNSUBSCRIBE_BLOCK, emailHasUnsubscribeBlock, isTableModule, modulePlaceholder, isUnsubscribeMergeTag, isUnsubscribeModule, moduleDisplayName, paletteModuleTypes, getModuleText, setModuleText,
    EMAIL_CLIPBOARD_STORAGE_KEY, EmailClipboard, copyEmailSelection, pasteEmailClipboard, readEmailClipboard,
    isRowLockedByUnsubscribe, isUnsubscribeModuleLocked, rowHasUnsubscribeBlock, rowLayouts, setSocialIconSources, hasCurrentVideoEmailThumbnail, videoEmailThumbnailKey, videoThumbnailFromUrl,
} from './emailWorkshopBlocks'
import { WebsiteTheme, applyThemeToModule } from './emailWorkshopTheme'
import { moduleSurroundingStyle, columnWidth, createRenderContext, messageWidth, renderEmailHtml, renderModuleHtml, styleToString, withDerivedHtml } from './renderEmailHtml'

library.add(
    faHeading, faParagraph, faListUl, faImage, faSquare, faMinus, faArrowsV, faShareAlt, faVideo, faCode,
    faClone, faTrashAlt, faDesktop, faMobile, faPaperPlane, faColumns, faCog, faCubes, faPuzzlePiece,
    faUndo, faRedo, faTimes, faArrowsAlt, faPlus, faIcons, faText, faUserSlash, faLock, faEye, faEyeSlash, faTable,
    faExclamationTriangle, faCheck, faKeyboard, faExpandWide, faCompressWide, faSpellCheck,
    faArrowUp, faArrowDown, faCopy, faPaste,
)

const props = withDefaults(defineProps<{
    updateRoute?: routeType
    imagesUploadRoute?: routeType
    videoThumbnailRoute?: routeType
    websiteTheme?: WebsiteTheme | null
    imageCategories?: Array<{ key: string, label: string, route: routeType }>
    snapshot: any
    unpublished_layout?: any
    mergeTags: Array<any>
    readyMadeLinks?: Array<{ key: string, label: string, url: string }>
    socialIcons?: Record<string, string>
    mergeContents?: Array<any> | null
    organisationSlug: string
    shopSlug?: string
    shopId?: number
    builderType?: string
    mailshot?: MailshotMetadata | null
    updateMailshotRoute?: routeType
    autoSaveRoute?: routeType
}>(), {
    builderType: 'email',
})

const emits = defineEmits<{
    (e: 'onSave', value: { jsonFile: string, htmlFile: string }): void
    (e: 'sendTest', value: { jsonFile: string, htmlFile: string }): void
    (e: 'saveTemplate', value: { jsonFile: string, htmlFile: string }): void
    (e: 'autoSave', value: string): void
    (e: 'ready', value: boolean): void
    (e: 'mailshotSaved', value: MailshotMetadata): void
}>()

const AUTOSAVE_DEBOUNCE_MS = 3000
const AUTOSAVE_MAX_WAIT_MS = 20000
const HISTORY_DEBOUNCE_MS = 400
const HISTORY_LIMIT = 50
const MOBILE_CANVAS_WIDTH = 320
const MOBILE_CANVAS_BACKDROP = '#8C8C8C'

setSocialIconSources(props.socialIcons)

const email = ref<EmailJson>(normaliseEmailJson(props.unpublished_layout ?? props.snapshot?.layout))
const selectedModuleUuid = ref<string | null>(null)
const selectedRowUuid = ref<string | null>(null)
const sidebarTab = ref<'content' | 'rows' | 'writing' | 'settings'>('content')
const device = ref<'desktop' | 'mobile'>('desktop')
const isDirty = ref(false)
const autoSaveStatus = ref<'idle' | 'pending' | 'saving' | 'saved' | 'error'>('idle')
const lastSavedAt = ref<Date | null>(null)
const lastSavedTime = computed(() => lastSavedAt.value
    ? lastSavedAt.value.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })
    : '')
const STRUCTURE_VISIBILITY_STORAGE_KEY = 'email-workshop-show-structure'

const readStructureVisibility = (): boolean => {
    try {
        return localStorage.getItem(STRUCTURE_VISIBILITY_STORAGE_KEY) === '1'
    } catch {
        return false
    }
}

const isStructureVisible = ref(readStructureVisibility())

watch(isStructureVisible, (isVisible) => {
    try {
        localStorage.setItem(STRUCTURE_VISIBILITY_STORAGE_KEY, isVisible ? '1' : '0')
    } catch {
        return
    }
})
const editorRevision = ref(0)
const canvasTextRevision = ref(0)
const panelTextRevision = ref(0)
const TEXT_SYNC_DELAY_MS = 300
let textSyncTimer: ReturnType<typeof setTimeout> | null = null

const scheduleTextSync = (target: 'canvas' | 'panel') => {
    if (textSyncTimer) {
        clearTimeout(textSyncTimer)
    }
    textSyncTimer = setTimeout(() => {
        if (target === 'canvas') {
            canvasTextRevision.value += 1
        } else {
            panelTextRevision.value += 1
        }
    }, TEXT_SYNC_DELAY_MS)
}
let isLoadingEmail = true
let isApplyingHistory = false
let autoSaveTimer: ReturnType<typeof setTimeout> | null = null
let pendingChangesSince: number | null = null
let isAutoSaveRunning = false
let autoSaveRequest: Promise<void> | null = null
let hasChangesDuringAutoSave = false
let historyTimer: ReturnType<typeof setTimeout> | null = null

const sidebarTabs = [
    { key: 'content', label: 'Content', icon: 'fal fa-cubes' },
    { key: 'rows', label: 'Rows', icon: 'fal fa-columns' },
    { key: 'writing', label: 'Writing', icon: 'fal fa-spell-check' },
    { key: 'settings', label: 'Settings', icon: 'fal fa-cog' },
] as const

const findModuleLocation = (uuid: string | null): { row: EmailRow, column: EmailColumn, module: EmailModule, index: number } | null => {
    if (!uuid) {
        return null
    }
    for (const row of email.value.page.rows) {
        for (const column of row.columns) {
            const index = column.modules.findIndex((module) => module.uuid === uuid)
            if (index !== -1) {
                return { row, column, module: column.modules[index], index }
            }
        }
    }

    return null
}

const selectedModule = computed(() => findModuleLocation(selectedModuleUuid.value)?.module ?? null)
const selectedRow = computed(() => email.value.page.rows.find((row) => row.uuid === selectedRowUuid.value) ?? null)
const isRowSelected = (row: EmailRow) => selectedRowUuid.value === row.uuid && !selectedModuleUuid.value

const selectModule = (module: EmailModule | undefined, row: EmailRow) => {
    if (!module) {
        return
    }
    selectedModuleUuid.value = module.uuid ?? null
    selectedRowUuid.value = row.uuid ?? null
}

const selectRow = (row: EmailRow) => {
    selectedModuleUuid.value = null
    selectedRowUuid.value = row.uuid ?? null
}

const clearSelection = () => {
    selectedModuleUuid.value = null
    selectedRowUuid.value = null
}

const openSidebarTab = (tab: 'content' | 'rows' | 'writing' | 'settings') => {
    clearSelection()
    sidebarTab.value = tab
}

const writingIssues = ref<WritingQualityIssue[]>([])
const isCheckingWriting = ref(false)
const hasCheckedWriting = ref(false)
const writingError = ref<string | null>(null)

const checkWriting = async () => {
    isCheckingWriting.value = true
    writingError.value = null
    try {
        const segments = email.value.page.rows
            .flatMap((row) => row.columns.flatMap((column) => column.modules))
            .filter((module) => module.uuid && INLINE_EDITABLE_TYPES.includes(module.type))
            .map((module) => ({ id: module.uuid!, text: getModuleText(module) }))
        if (!segments.length) {
            writingIssues.value = []
            writingError.value = ctrans('This email has no text to check yet.')
            return
        }
        writingIssues.value = await checkWritingQuality(segments, props.mailshot ? 'newsletter' : 'customer_email')
        hasCheckedWriting.value = true
    } catch (exception: any) {
        writingIssues.value = []
        writingError.value = exception.message
    } finally {
        isCheckingWriting.value = false
    }
}

const ignoreWritingIssue = (issue: WritingQualityIssue) => {
    writingIssues.value = writingIssues.value.filter((open) => open.key !== issue.key)
}

const acceptWritingIssue = (issue: WritingQualityIssue) => {
    const module = findModuleLocation(issue.segment)?.module
    const html = module ? replaceQuoteInHtml(getModuleText(module), issue.quote, issue.suggestion) : null
    ignoreWritingIssue(issue)
    if (!module || html === null) {
        writingError.value = ctrans('That text has changed since the check. Edit it by hand or check again.')
        return
    }

    writingError.value = null
    setModuleText(module, html)
    editorRevision.value += 1
}

const writingIssueBlock = (uuid: string): string | null => {
    const module = findModuleLocation(uuid)?.module
    return module ? moduleDisplayName(module) : null
}

const propertiesTitle = computed(() => {
    if (selectedModule.value) {
        const type = moduleDisplayName(selectedModule.value)
        return `${type.charAt(0).toUpperCase()}${type.slice(1)} ${ctrans('properties')}`
    }

    return ctrans('Row properties')
})

const contentWidth = computed(() => messageWidth(email.value))
const canvasWidth = computed(() => device.value === 'mobile' ? MOBILE_CANVAS_WIDTH : contentWidth.value)

watch(contentWidth, (width) => {
    for (const row of email.value.page.rows) {
        row.content.style.width = `${width}px`
    }
})

const stripUnsafePreviewTags = (html: string): string =>
    html.replace(/<style[\s\S]*?<\/style>/gi, '').replace(/<script[\s\S]*?<\/script>/gi, '')

const modulePreviewHtml = (row: EmailRow, column: EmailColumn, module: EmailModule): string => {
    const context = createRenderContext(email.value, columnWidth(email.value, row, column), true, device.value === 'mobile')
    return stripUnsafePreviewTags(renderModuleHtml(module, context))
}

const isStackedOnMobile = (row: EmailRow): boolean =>
    device.value === 'mobile' && row.content?.computedStyle?.rowColStackOnMobile !== false

const columnStyle = (row: EmailRow, column: EmailColumn): string => {
    const width = isStackedOnMobile(row) ? '100%' : `${columnWidthPercent(column)}%`
    return `${styleToString(column.style)};width:${width}`
}

const rowContentStyle = (row: EmailRow): string => {
    const alignItems = { top: 'flex-start', middle: 'center', bottom: 'flex-end' }[row.content?.computedStyle?.verticalAlign as string] ?? 'flex-start'
    return `${styleToString(row.content?.style, ['width'])};width:${canvasWidth.value}px;max-width:100%;align-items:${alignItems}`
}

const deviceVisibilityClass = (computedStyle: Record<string, any> | undefined, isSelected: boolean): string => {
    const isHiddenOnMobile = !!computedStyle?.hideContentOnMobile
    const isHiddenOnDesktop = !!computedStyle?.hideContentOnDesktop
    if (!(device.value === 'mobile' ? isHiddenOnMobile : isHiddenOnDesktop)) {
        return ''
    }
    return isSelected || (isHiddenOnMobile && isHiddenOnDesktop) ? 'opacity-40' : 'hidden'
}

const isRowOutOfView = (row: EmailRow): boolean => deviceVisibilityClass(row.content?.computedStyle, false) === 'hidden'
const isModuleOutOfView = (module: EmailModule): boolean => deviceVisibilityClass(module.descriptor?.computedStyle, false) === 'hidden'

const nextInViewIndex = <T>(items: T[], index: number, direction: -1 | 1, isOutOfView: (item: T) => boolean): number => {
    let target = index + direction
    while (target >= 0 && target < items.length && isOutOfView(items[target])) {
        target += direction
    }
    return target >= 0 && target < items.length ? target : -1
}

const bodyLinkColor = computed(() => email.value.page.body.content?.computedStyle?.linkColor ?? '#0068A5')
const isBodyLinkUnderlined = computed(() => email.value.page.body.content?.computedStyle?.linkUnderline !== false)
const selectedTextSurroundingStyle = computed(() => moduleSurroundingStyle(email.value, selectedModuleUuid.value))
const isInlineEditing = (module: EmailModule): boolean =>
    selectedModuleUuid.value === module.uuid && INLINE_EDITABLE_TYPES.includes(module.type)

const bodyStyle = computed(() => styleToString(email.value.page.body.content?.style))
const webFontUrls = computed(() => [...new Set((email.value.page.body.webFonts ?? []).map((font) => font.url).filter((url): url is string => !!url))])
const loadedWebFontLinks: HTMLLinkElement[] = []

watch(webFontUrls, (urls) => {
    for (const url of urls) {
        if (document.head.querySelector(`link[href="${CSS.escape(url)}"]`)) {
            continue
        }
        const link = document.createElement('link')
        link.rel = 'stylesheet'
        link.href = url
        document.head.appendChild(link)
        loadedWebFontLinks.push(link)
    }
}, { immediate: true })

onBeforeUnmount(() => loadedWebFontLinks.forEach((link) => link.remove()))

const bodyBackground = computed(() => email.value.page.body.container?.style?.['background-color'] ?? '#FFFFFF')
const canvasBackground = computed(() => device.value === 'mobile' ? MOBILE_CANVAS_BACKDROP : bodyBackground.value)
const emailFrameStyle = computed(() => device.value === 'mobile'
    ? [bodyStyle.value, { width: `${MOBILE_CANVAS_WIDTH}px`, maxWidth: '100%', margin: '0 auto', minHeight: '100%', backgroundColor: bodyBackground.value }]
    : bodyStyle.value)

const addRow = (gridColumns: number[]) => {
    const row = createRow(gridColumns, `${contentWidth.value}px`)
    email.value.page.rows.push(row)
    selectRow(row)
}

const duplicateRow = (row: EmailRow) => {
    if (rowHasUnsubscribeBlock(row)) {
        return
    }
    const index = email.value.page.rows.indexOf(row)
    const copy = duplicateWithNewUuids(row)
    email.value.page.rows.splice(index + 1, 0, copy)
    selectRow(copy)
}

const deleteRow = (row: EmailRow) => {
    const index = email.value.page.rows.indexOf(row)
    if (index === -1 || isRowLockedByUnsubscribe(email.value, row)) {
        return
    }
    email.value.page.rows.splice(index, 1)
    if (row.uuid === selectedRowUuid.value) {
        clearSelection()
    }
}

const onModuleAdded = (module: EmailModule | undefined, row: EmailRow) => {
    selectModule(module, row)
    if (isEmptyMergeContent(module)) {
        openDynamicContentPicker(module!)
    }
}

const insertModule = (module: EmailModule) => {
    const location = findModuleLocation(selectedModuleUuid.value)
    if (location) {
        location.column.modules.splice(location.index + 1, 0, module)
        onModuleAdded(module, location.row)
        return
    }

    const targetRow = selectedRow.value ?? email.value.page.rows.find((row) => !isRowOutOfView(row) && row.columns.some((column) => column.modules.length === 0))
    const targetColumn = targetRow?.columns.find((column) => column.modules.length === 0) ?? targetRow?.columns[0]
    if (targetRow && targetColumn) {
        targetColumn.modules.push(module)
        onModuleAdded(module, targetRow)
        return
    }

    const row = createRow([12], `${contentWidth.value}px`)
    row.columns[0].modules.push(module)
    email.value.page.rows.push(row)
    onModuleAdded(module, row)
}

const duplicateSelectedModule = () => {
    const location = findModuleLocation(selectedModuleUuid.value)
    if (!location || isUnsubscribeModule(location.module)) {
        return
    }
    const copy = duplicateWithNewUuids(location.module)
    location.column.modules.splice(location.index + 1, 0, copy)
    selectModule(copy, location.row)
}

const deleteSelectedModule = () => {
    const location = findModuleLocation(selectedModuleUuid.value)
    if (!location || isUnsubscribeModuleLocked(email.value, location.module)) {
        return
    }
    location.column.modules.splice(location.index, 1)
    selectedModuleUuid.value = null
}

const isSelectionLocked = computed(() => selectedModule.value
    ? isUnsubscribeModule(selectedModule.value)
    : !!selectedRow.value && rowHasUnsubscribeBlock(selectedRow.value))

const isSelectionDeleteLocked = computed(() => selectedModule.value
    ? isUnsubscribeModuleLocked(email.value, selectedModule.value)
    : !!selectedRow.value && isRowLockedByUnsubscribe(email.value, selectedRow.value))

const duplicateSelection = () => {
    if (selectedModule.value) {
        duplicateSelectedModule()
    } else if (selectedRow.value) {
        duplicateRow(selectedRow.value)
    }
}

const readStoredClipboard = (): EmailClipboard | null => {
    try {
        return readEmailClipboard(window.localStorage.getItem(EMAIL_CLIPBOARD_STORAGE_KEY))
    } catch {
        return null
    }
}

const clipboard = ref<EmailClipboard | null>(readStoredClipboard())
const clipboardNotice = ref<string | null>(null)
let clipboardNoticeTimer: ReturnType<typeof setTimeout> | null = null

const showClipboardNotice = (message: string) => {
    clipboardNotice.value = message
    if (clipboardNoticeTimer) {
        clearTimeout(clipboardNoticeTimer)
    }
    clipboardNoticeTimer = setTimeout(() => clipboardNotice.value = null, 1800)
}

const copySelection = () => {
    const copied = copyEmailSelection(selectedModule.value, selectedModule.value ? null : selectedRow.value)
    if (!copied) {
        return
    }
    clipboard.value = copied
    try {
        window.localStorage.setItem(EMAIL_CLIPBOARD_STORAGE_KEY, JSON.stringify(copied))
    } catch (error) {
        console.warn('Unable to keep the copied block for other newsletters', error)
    }
    showClipboardNotice(copied.kind === 'row' ? ctrans('Row copied') : ctrans('Block copied'))
}

const pasteClipboard = () => {
    const source = readStoredClipboard() ?? clipboard.value
    if (!source) {
        return
    }
    clipboard.value = source
    const pasted = pasteEmailClipboard(
        email.value,
        source,
        { moduleUuid: selectedModuleUuid.value, rowUuid: selectedRowUuid.value },
        `${contentWidth.value}px`,
    )
    if (!pasted) {
        return
    }
    if (pasted.module) {
        onModuleAdded(pasted.module, pasted.row)
    } else {
        selectRow(pasted.row)
    }
    showClipboardNotice(source.kind === 'row' ? ctrans('Row pasted') : ctrans('Block pasted'))
}

const onClipboardStorage = (event: StorageEvent) => {
    if (event.key === EMAIL_CLIPBOARD_STORAGE_KEY) {
        clipboard.value = readEmailClipboard(event.newValue)
    }
}

onMounted(() => window.addEventListener('storage', onClipboardStorage))
onBeforeUnmount(() => {
    window.removeEventListener('storage', onClipboardStorage)
    if (clipboardNoticeTimer) {
        clearTimeout(clipboardNoticeTimer)
    }
})

const deleteSelection = () => {
    if (selectedModule.value) {
        deleteSelectedModule()
    } else if (selectedRow.value) {
        deleteRow(selectedRow.value)
    }
}

const isDraggingRow = ref(false)
const isDraggingNewRow = ref(false)

const onRowDragStart = () => {
    window.getSelection()?.removeAllRanges()
    isDraggingRow.value = true
}

const onRowLayoutDragStart = () => {
    onRowDragStart()
    isDraggingNewRow.value = true
}

const onRowDragEnd = () => {
    isDraggingRow.value = false
    isDraggingNewRow.value = false
}

const dropLabels = computed(() => ({
    '--email-drop-row-label': JSON.stringify(ctrans('Drop row here')),
    '--email-drop-block-label': JSON.stringify(ctrans('Drop block here')),
}))

const isFileDragOver = ref(false)
const uploadingImageCount = ref(0)
const imageDropError = ref<string | null>(null)

const uploadImages = async (files: File[]): Promise<UploadedImage[]> => {
    const formData = new FormData()
    files.forEach((file, index) => formData.append(`images[${index}]`, file))
    const response = await axios.post(route(props.imagesUploadRoute!.name, props.imagesUploadRoute!.parameters), formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
    })

    return response.data?.data ?? []
}

const placeDroppedImages = (uploads: UploadedImage[], moduleUuid: string | null, rowUuid: string | null) => {
    const location = findModuleLocation(moduleUuid)
    const remaining = [...uploads]
    if (location?.module.type === MODULE_TYPES.image && remaining.length) {
        setModuleImage(location.module, remaining.shift()!)
        selectModule(location.module, location.row)
    }

    const modules = remaining.map((upload) => {
        const module = createThemedModule(MODULE_TYPES.image)
        setModuleImage(module, upload)

        return module
    }).filter((module) => !!module.descriptor.image?.src)
    if (!modules.length) {
        return
    }

    if (location) {
        location.column.modules.splice(location.index + 1, 0, ...modules)
        selectModule(modules[modules.length - 1], location.row)
        return
    }

    const row = createRow([12], `${contentWidth.value}px`)
    row.columns[0].modules.push(...modules)
    const rowIndex = email.value.page.rows.findIndex((candidate) => candidate.uuid === rowUuid)
    email.value.page.rows.splice(rowIndex === -1 ? email.value.page.rows.length : rowIndex + 1, 0, row)
    selectModule(modules[0], row)
}

const onCanvasDragOver = (event: DragEvent) => {
    if (!props.imagesUploadRoute || !isDraggingFiles(event.dataTransfer)) {
        return
    }
    event.preventDefault()
    event.dataTransfer!.dropEffect = 'copy'
    isFileDragOver.value = true
}

const onCanvasDragLeave = (event: DragEvent) => {
    if (!(event.currentTarget as HTMLElement).contains(event.relatedTarget as Node | null)) {
        isFileDragOver.value = false
    }
}

const onCanvasDrop = async (event: DragEvent) => {
    if (event.defaultPrevented || !props.imagesUploadRoute || !isDraggingFiles(event.dataTransfer)) {
        return
    }
    event.preventDefault()
    isFileDragOver.value = false
    imageDropError.value = null

    const files = droppedImageFiles(event.dataTransfer)
    if (!files.length) {
        imageDropError.value = ctrans('Only image files can be dropped into the email')
        return
    }

    const target = event.target as HTMLElement | null
    const moduleUuid = target?.closest<HTMLElement>('[data-module-uuid]')?.dataset.moduleUuid ?? null
    const rowUuid = target?.closest<HTMLElement>('[data-row-uuid]')?.dataset.rowUuid ?? null

    uploadingImageCount.value += files.length
    try {
        placeDroppedImages(await uploadImages(files), moduleUuid, rowUuid)
    } catch {
        imageDropError.value = ctrans('The image could not be uploaded, please try again')
    } finally {
        uploadingImageCount.value -= files.length
    }
}

const cloneRowLayout = (gridColumns: number[]) => createRow(gridColumns, `${contentWidth.value}px`)

const createThemedModule = (type: string): EmailModule => {
    const module = createModule(type)
    if (email.value.page.aikuTheme) {
        applyThemeToModule(module, email.value.page.aikuTheme)
    }

    return module
}

const clonePaletteModule = (item: { type: string }) => createThemedModule(item.type)

const dynamicProductsRef = ref<InstanceType<typeof BeefreeDynamicProducts> | null>(null)
const dynamicBlocksRef = ref<InstanceType<typeof BeefreeDynamicBlocks> | null>(null)
const isDynamicContentChooserOpen = ref(false)

const replaceModuleWithRows = (module: EmailModule, rows: EmailRow[]) => {
    const location = findModuleLocation(module.uuid ?? null)
    if (!location || !rows.length) {
        return
    }
    location.column.modules.splice(location.index, 1)
    const rowIndex = email.value.page.rows.indexOf(location.row)
    const isRowLeftEmpty = location.row.columns.every((column) => column.modules.length === 0)
    email.value.page.rows.splice(isRowLeftEmpty ? rowIndex : rowIndex + 1, isRowLeftEmpty ? 1 : 0, ...rows)
    selectRow(rows[0])
}

const chooseProducts = async (target: EmailModule) => {
    try {
        const selection = await dynamicProductsRef.value?.openModal({ withProductData: true }) as { products?: ProductCard[], appearance: ProductCardAppearance } | undefined
        if (selection?.products?.length) {
            replaceModuleWithRows(target, createProductRows(selection.products, selection.appearance, `${contentWidth.value}px`, createThemedModule))
        }
    } catch {
        return
    }
}

const chooseBlock = async (target: EmailModule) => {
    try {
        const selection = await dynamicBlocksRef.value?.openModal({ withLayout: true }) as { name: string, value: string, layout?: unknown } | undefined
        if (!selection) {
            return
        }
        const rows = createDynamicBlockRows(selection.layout, `${contentWidth.value}px`, emailHasUnsubscribeBlock(email.value))
        if (rows.length) {
            replaceModuleWithRows(target, rows)
        } else if (target.type === MODULE_TYPES.mergeContent) {
            target.descriptor.mergeContent = { name: selection.name, value: selection.value }
        }
    } catch {
        return
    }
}

const chooseDynamicContent = (choose: (target: EmailModule) => Promise<void>) => {
    isDynamicContentChooserOpen.value = false
    if (selectedModule.value) {
        choose(selectedModule.value)
    }
}

const openDynamicContentPicker = (module: EmailModule) => {
    const source = dynamicContentSource(module)
    if (source === 'products') {
        chooseProducts(module)
    } else if (source === 'blocks') {
        chooseBlock(module)
    } else {
        isDynamicContentChooserOpen.value = true
    }
}

const history = ref<string[]>([])
const historyIndex = ref(-1)
const canUndo = computed(() => historyIndex.value > 0)
const canRedo = computed(() => historyIndex.value < history.value.length - 1)

const recordHistory = () => {
    const snapshot = JSON.stringify(email.value)
    if (history.value[historyIndex.value] === snapshot) {
        return
    }
    const nextHistory = [...history.value.slice(0, historyIndex.value + 1), snapshot].slice(-HISTORY_LIMIT)
    history.value = nextHistory
    historyIndex.value = nextHistory.length - 1
}

const resetHistory = () => {
    history.value = []
    historyIndex.value = -1
    recordHistory()
}

const applyHistory = async (index: number) => {
    if (index < 0 || index >= history.value.length) {
        return
    }
    if (historyTimer) {
        clearTimeout(historyTimer)
    }
    isApplyingHistory = true
    historyIndex.value = index
    email.value = JSON.parse(history.value[index])
    editorRevision.value += 1
    markDirty()
    await nextTick()
    isApplyingHistory = false
}

const undo = () => applyHistory(historyIndex.value - 1)
const redo = () => applyHistory(historyIndex.value + 1)

const VIDEO_THUMBNAIL_DEBOUNCE_MS = 800
const videoThumbnailStates = ref<Record<string, 'loading' | 'error'>>({})
const videoThumbnailRequests = new Map<string, Promise<void>>()
let videoThumbnailTimer: ReturnType<typeof setTimeout> | null = null

const videoModules = (): EmailModule[] =>
    email.value.page.rows.flatMap((row) => row.columns.flatMap((column) => column.modules)).filter((module) => module.type === MODULE_TYPES.video)

const needsVideoThumbnail = (module: EmailModule): boolean => {
    const video = module.descriptor?.video
    return !!props.videoThumbnailRoute && !!video?.src && !!video?.thumbSrc && !hasCurrentVideoEmailThumbnail(video)
}

const videoThumbnailPayload = (video: Record<string, any>) => ({
    video_url: video.src,
    thumbnail_url: video.thumbSrc === videoThumbnailFromUrl(video.src) ? null : video.thumbSrc,
    ratio: video.thumbRatio ?? '16-9',
    show_play_button: String(video.iconType ?? 1) !== '0',
    play_button_size: Math.min(160, Math.max(24, parseInt(String(video.iconSize ?? 64), 10) || 64)),
    play_button_color: video.iconColor2 ?? '#000000',
    play_icon_color: video.iconColor1 ?? '#ffffff',
})

const preloadImage = (src: string | undefined): Promise<void> => new Promise((resolve, reject) => {
    if (!src) {
        reject(new Error('Missing image source'))
        return
    }
    const image = new Image()
    image.onload = () => resolve()
    image.onerror = () => reject(new Error('Image could not be loaded'))
    image.src = src
})

const requestVideoThumbnail = (module: EmailModule): Promise<void> => {
    const video = module.descriptor.video
    const key = videoEmailThumbnailKey(video)
    const requestId = `${module.uuid}:${key}`
    const pendingRequest = videoThumbnailRequests.get(requestId)
    if (pendingRequest) {
        return pendingRequest
    }

    videoThumbnailStates.value[module.uuid!] = 'loading'
    const request = axios.post(route(props.videoThumbnailRoute!.name, props.videoThumbnailRoute!.parameters), videoThumbnailPayload(video))
        .then(async ({ data }) => {
            const src = (data?.data ?? data)?.source?.original
            await preloadImage(src)
            if (videoEmailThumbnailKey(module.descriptor.video) === key) {
                module.descriptor.video.emailThumbnail = { src, key }
            }
            delete videoThumbnailStates.value[module.uuid!]
        })
        .catch(() => {
            videoThumbnailStates.value[module.uuid!] = 'error'
        })
        .finally(() => videoThumbnailRequests.delete(requestId))

    videoThumbnailRequests.set(requestId, request)

    return request
}

const refreshVideoThumbnails = async (): Promise<void> => {
    if (videoThumbnailTimer) {
        clearTimeout(videoThumbnailTimer)
        videoThumbnailTimer = null
    }
    await Promise.all(videoModules().filter(needsVideoThumbnail).map(requestVideoThumbnail))
}

watch(
    () => videoModules().map((module) => `${module.uuid}:${videoEmailThumbnailKey(module.descriptor?.video)}`).join('|'),
    () => {
        if (videoThumbnailTimer) {
            clearTimeout(videoThumbnailTimer)
        }
        videoThumbnailTimer = setTimeout(refreshVideoThumbnails, VIDEO_THUMBNAIL_DEBOUNCE_MS)
    },
    { immediate: true },
)

const exportFiles = () => ({
    jsonFile: JSON.stringify(withDerivedHtml(email.value)),
    htmlFile: renderEmailHtml(email.value),
})

const hasUnsubscribeMergeTag = computed(() => (props.mergeTags ?? []).some(isUnsubscribeMergeTag))

const editorMergeTags = computed(() => (props.mergeTags ?? []).filter((tag) => !isUnsubscribeMergeTag(tag)))

const availablePaletteModuleTypes = computed(() =>
    paletteModuleTypes.filter((item) => item.type !== UNSUBSCRIBE_BLOCK || (hasUnsubscribeMergeTag.value && !emailHasUnsubscribeBlock(email.value)))
)

const clearAutoSaveTimer = () => {
    if (autoSaveTimer) {
        clearTimeout(autoSaveTimer)
        autoSaveTimer = null
    }
}

const persistDraft = async () => {
    clearAutoSaveTimer()
    if (!isDirty.value) {
        return
    }
    if (!props.autoSaveRoute) {
        isDirty.value = false
        pendingChangesSince = null
        emits('autoSave', JSON.stringify(withDerivedHtml(email.value)))
        return
    }
    if (isAutoSaveRunning) {
        hasChangesDuringAutoSave = true
        return
    }

    isAutoSaveRunning = true
    isDirty.value = false
    pendingChangesSince = null
    autoSaveStatus.value = 'saving'
    autoSaveRequest = sendDraft()
    await autoSaveRequest
    autoSaveRequest = null
}

const sendDraft = async () => {
    try {
        await axios.patch(route(props.autoSaveRoute.name, props.autoSaveRoute.parameters), { layout: withDerivedHtml(email.value), compiled_layout: renderEmailHtml(email.value) })
        lastSavedAt.value = new Date()
        autoSaveStatus.value = isDirty.value ? 'pending' : 'saved'
    } catch {
        isDirty.value = true
        autoSaveStatus.value = 'error'
    } finally {
        isAutoSaveRunning = false
        if (hasChangesDuringAutoSave) {
            hasChangesDuringAutoSave = false
            scheduleAutoSave()
        }
    }
}

const scheduleAutoSave = () => {
    clearAutoSaveTimer()
    pendingChangesSince ??= Date.now()
    if (autoSaveStatus.value !== 'saving') {
        autoSaveStatus.value = 'pending'
    }
    const waitedFor = Date.now() - pendingChangesSince
    autoSaveTimer = setTimeout(persistDraft, Math.max(0, Math.min(AUTOSAVE_DEBOUNCE_MS, AUTOSAVE_MAX_WAIT_MS - waitedFor)))
}

const markDirty = () => {
    isDirty.value = true
    if (isAutoSaveRunning) {
        hasChangesDuringAutoSave = true
        return
    }
    scheduleAutoSave()
}

const saveDraftNow = async () => {
    if (autoSaveRequest) {
        await autoSaveRequest
    }
    if (isDirty.value) {
        await persistDraft()
    }
}

const isShortcutsDialogVisible = ref(false)
const isFullScreen = ref(false)

const enterFullScreen = async () => {
    isFullScreen.value = true
    try {
        if (!document.fullscreenElement) {
            await document.documentElement.requestFullscreen()
        }
    } catch {
        return
    }
}

const exitFullScreen = async () => {
    isFullScreen.value = false
    try {
        if (document.fullscreenElement) {
            await document.exitFullscreen()
        }
    } catch {
        return
    }
}

const toggleFullScreen = () => isFullScreen.value ? exitFullScreen() : enterFullScreen()

const onFullScreenChange = () => {
    if (!document.fullscreenElement) {
        isFullScreen.value = false
    }
}

const moveSelectedModule = (direction: -1 | 1) => {
    const location = findModuleLocation(selectedModuleUuid.value)
    if (!location) {
        return
    }
    const target = nextInViewIndex(location.column.modules, location.index, direction, isModuleOutOfView)
    if (target === -1) {
        return
    }
    location.column.modules.splice(target, 0, location.column.modules.splice(location.index, 1)[0])
}

const isFirstRow = (row: EmailRow) => nextInViewIndex(email.value.page.rows, email.value.page.rows.indexOf(row), -1, isRowOutOfView) === -1
const isLastRow = (row: EmailRow) => nextInViewIndex(email.value.page.rows, email.value.page.rows.indexOf(row), 1, isRowOutOfView) === -1

const moveRow = (row: EmailRow, direction: -1 | 1) => {
    const rows = email.value.page.rows
    const index = rows.indexOf(row)
    const target = index === -1 ? -1 : nextInViewIndex(rows, index, direction, isRowOutOfView)
    if (target === -1) {
        return
    }
    rows.splice(target, 0, rows.splice(index, 1)[0])
}

const moveSelection = (direction: -1 | 1) => {
    if (selectedModule.value) {
        moveSelectedModule(direction)
    } else if (selectedRow.value) {
        moveRow(selectedRow.value, direction)
    }
}

const hasSelection = () => !!selectedModule.value || !!selectedRow.value

const shortcuts: WorkshopShortcut[] = [
    {
        id: 'save', group: 'Editor', label: 'Save and publish', combos: [['Mod', 'S']],
        run: () => save(), allowWhileTyping: true,
    },
    {
        id: 'undo', group: 'History', label: 'Undo', combos: [['Mod', 'Z']],
        run: () => undo(), isAvailable: () => canUndo.value,
    },
    {
        id: 'redo', group: 'History', label: 'Redo', combos: [['Mod', 'Shift', 'Z'], ['Mod', 'Y']],
        run: () => redo(), isAvailable: () => canRedo.value,
    },
    {
        id: 'copy', group: 'Blocks', label: 'Copy selected block or row', combos: [['Mod', 'C']],
        run: () => copySelection(), isAvailable: () => hasSelection() && !isSelectionLocked.value, skipWhenTextSelected: true,
    },
    {
        id: 'paste', group: 'Blocks', label: 'Paste below the selected block or row', combos: [['Mod', 'V']],
        run: () => pasteClipboard(), isAvailable: () => !!clipboard.value || !!readStoredClipboard(),
    },
    {
        id: 'duplicate', group: 'Blocks', label: 'Duplicate selected block or row', combos: [['Mod', 'D']],
        run: () => duplicateSelection(), isAvailable: () => hasSelection() && !isSelectionLocked.value,
    },
    {
        id: 'delete', group: 'Blocks', label: 'Delete selected block or row', combos: DELETE_SELECTION_COMBOS,
        run: () => deleteSelection(), isAvailable: () => hasSelection() && !isSelectionDeleteLocked.value,
    },
    {
        id: 'move-up', group: 'Blocks', label: 'Move selected block or row up', combos: [['Alt', 'ArrowUp']],
        run: () => moveSelection(-1), isAvailable: () => hasSelection(),
    },
    {
        id: 'move-down', group: 'Blocks', label: 'Move selected block or row down', combos: [['Alt', 'ArrowDown']],
        run: () => moveSelection(1), isAvailable: () => hasSelection(),
    },
    {
        id: 'deselect', group: 'Blocks', label: 'Deselect or exit full screen', combos: [['Escape']],
        run: () => hasSelection() ? clearSelection() : exitFullScreen(), isAvailable: () => hasSelection() || isFullScreen.value,
    },
    {
        id: 'device', group: 'View', label: 'Switch between desktop and mobile', combos: [['Mod', 'Shift', 'M']],
        run: () => device.value = device.value === 'desktop' ? 'mobile' : 'desktop',
    },
    {
        id: 'full-screen', group: 'View', label: 'Full screen', combos: [['F11']],
        run: toggleFullScreen, allowWhileTyping: true,
    },
    {
        id: 'structure', group: 'View', label: 'Show or hide structure', combos: [['Mod', 'Shift', 'O']],
        run: () => isStructureVisible.value = !isStructureVisible.value,
    },
    {
        id: 'shortcuts', group: 'View', label: 'Show keyboard shortcuts', combos: [['?'], ['Mod', '/']],
        run: () => isShortcutsDialogVisible.value = true,
    },
]

const publishShortcutLabel = formatShortcutCombo(['Mod', 'S'])
const copyShortcutLabel = formatShortcutCombo(['Mod', 'C'])
const pasteShortcutLabel = formatShortcutCombo(['Mod', 'V'])

const isShortcutBlocked = () => isShortcutsDialogVisible.value || !!document.querySelector('.p-dialog-mask')

const { listenTo: listenForShortcuts } = useWorkshopShortcuts(shortcuts, isShortcutBlocked)

const onBeforeUnload = (event: BeforeUnloadEvent) => {
    if (isDirty.value || isAutoSaveRunning) {
        event.preventDefault()
        event.returnValue = ''
    }
}

const save = async () => {
    await refreshVideoThumbnails()
    clearAutoSaveTimer()
    isDirty.value = false
    pendingChangesSince = null
    emits('onSave', exportFiles())
}

const sendTest = async () => {
    await refreshVideoThumbnails()
    emits('sendTest', exportFiles())
}

const saveAsTemplate = async () => {
    await refreshVideoThumbnails()
    emits('saveTemplate', exportFiles())
}

watch(email, () => {
    if (isLoadingEmail || isApplyingHistory) {
        return
    }
    markDirty()
    if (historyTimer) {
        clearTimeout(historyTimer)
    }
    historyTimer = setTimeout(recordHistory, HISTORY_DEBOUNCE_MS)
}, { deep: true })

watch(
    () => props.snapshot,
    async (newSnapshot) => {
        if (!newSnapshot) {
            return
        }
        isLoadingEmail = true
        email.value = normaliseEmailJson(newSnapshot)
        editorRevision.value += 1
        clearSelection()
        await nextTick()
        isLoadingEmail = false
        markDirty()
        resetHistory()
    },
    { deep: true },
)

const wrapperRef = ref<HTMLElement | null>(null)
const wrapperTop = ref(177)
const wrapperHeight = computed(() => isFullScreen.value ? '100vh' : wrapperTop.value < window.innerHeight / 2 ? `calc(100vh - ${wrapperTop.value}px)` : '100vh')

onMounted(async () => {
    await nextTick()
    isLoadingEmail = false
    resetHistory()
    if (wrapperRef.value) {
        wrapperTop.value = Math.round(wrapperRef.value.getBoundingClientRect().top)
    }
    listenForShortcuts(window)
    window.addEventListener('beforeunload', onBeforeUnload)
    document.addEventListener('fullscreenchange', onFullScreenChange)
    emits('ready', true)
})

onBeforeUnmount(() => {
    persistDraft()
    if (historyTimer) {
        clearTimeout(historyTimer)
    }
    if (textSyncTimer) {
        clearTimeout(textSyncTimer)
    }
    if (videoThumbnailTimer) {
        clearTimeout(videoThumbnailTimer)
    }
    window.removeEventListener('beforeunload', onBeforeUnload)
    document.removeEventListener('fullscreenchange', onFullScreenChange)
    if (document.fullscreenElement) {
        document.exitFullscreen().catch(() => undefined)
    }
})

defineExpose({
    save,
    saveDraftNow,
    email,
})
</script>

<template>
    <div>
        <div ref="wrapperRef" class="flex flex-col border-t border-gray-200 bg-white" :class="isFullScreen ? 'fixed inset-0 z-[45]' : ''" :style="{ height: wrapperHeight }">
            <div class="flex h-12 shrink-0 items-center justify-between gap-x-3 border-b border-gray-200 bg-white px-3">
                <div class="flex items-center gap-x-1">
                    <button type="button" class="h-8 w-8 rounded text-gray-600 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-30"
                        :disabled="!canUndo" v-tooltip="ctrans('Undo')" @click="undo">
                        <FontAwesomeIcon icon="fal fa-undo" fixed-width aria-hidden="true" />
                    </button>
                    <button type="button" class="h-8 w-8 rounded text-gray-600 hover:bg-gray-100 disabled:cursor-not-allowed disabled:opacity-30"
                        :disabled="!canRedo" v-tooltip="ctrans('Redo')" @click="redo">
                        <FontAwesomeIcon icon="fal fa-redo" fixed-width aria-hidden="true" />
                    </button>
                    <div class="mx-2 h-5 w-px bg-gray-200" />
                    <div class="flex items-center rounded bg-gray-100 p-0.5">
                        <button type="button" class="h-7 w-9 rounded text-sm"
                            :class="device === 'desktop' ? 'bg-white text-[var(--theme-color-4)] shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                            v-tooltip="ctrans('Desktop')" @click="device = 'desktop'">
                            <FontAwesomeIcon icon="fal fa-desktop" fixed-width aria-hidden="true" />
                        </button>
                        <button type="button" class="h-7 w-9 rounded text-sm"
                            :class="device === 'mobile' ? 'bg-white text-[var(--theme-color-4)] shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                            v-tooltip="ctrans('Mobile')" @click="device = 'mobile'">
                            <FontAwesomeIcon icon="fal fa-mobile" fixed-width aria-hidden="true" />
                        </button>
                    </div>
                    <button type="button" class="ml-2 flex h-8 items-center gap-x-1.5 rounded px-2.5 text-[13px] transition"
                        :class="isStructureVisible ? 'bg-[color-mix(in_srgb,var(--theme-color-4)_12%,white)] text-[var(--theme-color-4)]' : 'text-gray-600 hover:bg-gray-100'"
                        :aria-pressed="isStructureVisible" v-tooltip="ctrans('Show the outline of every row, column and block')"
                        @click="isStructureVisible = !isStructureVisible">
                        <FontAwesomeIcon :icon="isStructureVisible ? 'fal fa-eye-slash' : 'fal fa-eye'" fixed-width aria-hidden="true" />
                        {{ ctrans('Show structure') }}
                    </button>
                    <span v-if="autoSaveRoute" class="ml-3 flex items-center gap-x-1.5 text-xs" aria-live="polite">
                        <template v-if="autoSaveStatus === 'saving'">
                            <LoadingIcon class="text-gray-400" />
                            <span class="text-gray-500">{{ ctrans('Saving') }}…</span>
                        </template>
                        <template v-else-if="autoSaveStatus === 'error'">
                            <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-red-500" fixed-width aria-hidden="true" />
                            <span class="text-red-600">{{ ctrans('Autosave failed') }}</span>
                            <button type="button" class="font-medium text-[var(--theme-color-4)] hover:underline" @click="saveDraftNow">{{ ctrans('Retry') }}</button>
                        </template>
                        <template v-else-if="autoSaveStatus === 'pending' || isDirty">
                            <span class="h-1.5 w-1.5 rounded-full bg-amber-400" />
                            <span class="text-gray-500" v-tooltip="ctrans('Saved automatically in a few seconds')">{{ ctrans('Unsaved changes') }}</span>
                        </template>
                        <template v-else-if="autoSaveStatus === 'saved'">
                            <FontAwesomeIcon icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                            <span class="text-gray-500">{{ ctrans('Draft saved') }} {{ lastSavedTime }}</span>
                        </template>
                    </span>
                    <span v-else-if="isDirty" class="ml-3 text-xs text-gray-400">{{ ctrans('Unsaved changes') }}</span>
                    <span v-if="clipboardNotice" class="ml-3 flex items-center gap-1 whitespace-nowrap text-xs text-green-600" role="status">
                        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />{{ clipboardNotice }}
                    </span>
                </div>

                <div class="flex items-center gap-x-1">
                     <button type="button" class="flex h-8 w-8 items-center justify-center rounded text-gray-600 hover:bg-gray-100"
                        v-tooltip="`${ctrans('Keyboard shortcuts')} (?)`" :aria-label="ctrans('Keyboard shortcuts')" @click="isShortcutsDialogVisible = true">
                        <FontAwesomeIcon icon="fal fa-keyboard" fixed-width aria-hidden="true" />
                    </button>
                    <button type="button" class="flex h-8 items-center gap-x-1.5 rounded transition-colors"
                        :class="isFullScreen ? 'bg-gray-900 px-2.5 text-[13px] text-white hover:bg-gray-700' : 'w-8 justify-center text-gray-600 hover:bg-gray-100'"
                        v-tooltip="isFullScreen ? '' : `${ctrans('Full screen')} (F11)`" :aria-label="isFullScreen ? ctrans('Exit full screen') : ctrans('Full screen')"
                        :aria-pressed="isFullScreen" @click="toggleFullScreen">
                        <FontAwesomeIcon :icon="isFullScreen ? 'fal fa-compress-wide' : 'fal fa-expand-wide'" fixed-width aria-hidden="true" />
                        <span v-if="isFullScreen">{{ ctrans('Exit full screen') }}</span>
                    </button>
                    <span class="mx-1 h-5 w-px bg-gray-200" />
                    <slot name="toolbar" />
                    <template v-if="builderType === 'email'">
                        <button type="button" class="flex h-8 items-center gap-x-1.5 rounded px-3 text-[13px] text-gray-700 hover:bg-gray-100" @click="sendTest">
                            <FontAwesomeIcon icon="fal fa-paper-plane" fixed-width aria-hidden="true" />
                            {{ ctrans('Send test') }}
                        </button>
                        <button type="button" class="h-8 rounded border border-gray-300 px-3 text-[13px] text-gray-700 hover:bg-gray-50" @click="saveAsTemplate">
                            {{ ctrans('Save as template') }}
                        </button>
                    </template>
                    <button type="button" class="h-8 rounded bg-[var(--theme-color-4)] px-3 text-[13px] text-white hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)]"
                        v-tooltip="`${ctrans('Save and publish')} (${publishShortcutLabel})`" @click="save">
                        {{ ctrans('Save') }}
                    </button>
                 
                    <!-- <span class="hidden items-center gap-x-1.5 text-xs text-gray-500 lg:flex" v-tooltip="ctrans('Saves and publishes the email. Drafts are saved automatically.')">
                        {{ ctrans('Publish') }}
                        <kbd class="rounded border border-b-2 border-gray-200 bg-gray-50 px-1.5 py-0.5 font-sans text-[11px] leading-none text-gray-600">{{ publishShortcutLabel }}</kbd>
                    </span> -->
                </div>
            </div>

            <div class="flex min-h-0 flex-1">
                <main class="relative min-h-0 flex-1 overflow-auto py-1" :class="{ 'show-structure': isStructureVisible, 'mobile-canvas': device === 'mobile', 'desktop-canvas': device === 'desktop', 'outline-dashed outline-2 -outline-offset-4 outline-[var(--app-accent)]': isFileDragOver || isDraggingNewRow, 'select-none cursor-grabbing': isDraggingRow }" :style="[{ backgroundColor: canvasBackground }, dropLabels]" @click.self="clearSelection"
                    @dragover="onCanvasDragOver" @dragleave="onCanvasDragLeave" @drop="onCanvasDrop">
                    <div v-if="isDraggingNewRow" class="sticky top-0 z-20 mx-auto mb-1 flex w-fit items-center gap-x-2 rounded border border-[var(--app-accent-muted)] bg-white px-3 py-1.5 text-xs text-gray-700 shadow" aria-live="polite">
                        <FontAwesomeIcon icon="fal fa-columns" fixed-width aria-hidden="true" />
                        {{ ctrans('Drop the row where it should go in the email') }}
                    </div>
                    <div v-else-if="isFileDragOver || uploadingImageCount || imageDropError" class="sticky top-0 z-20 mx-auto mb-1 flex w-fit items-center gap-x-2 rounded border bg-white px-3 py-1.5 text-xs shadow"
                        :class="imageDropError && !isFileDragOver && !uploadingImageCount ? 'border-red-200 text-red-600' : 'border-[var(--app-accent-muted)] text-gray-700'" aria-live="polite">
                        <template v-if="isFileDragOver">
                            <FontAwesomeIcon icon="fal fa-image" fixed-width aria-hidden="true" />
                            {{ ctrans('Drop the images onto an image block to replace it, or anywhere else to add them') }}
                        </template>
                        <template v-else-if="uploadingImageCount">
                            <LoadingIcon />
                            {{ ctrans('Uploading images') }}…
                        </template>
                        <template v-else>
                            <FontAwesomeIcon icon="fal fa-exclamation-triangle" fixed-width aria-hidden="true" />
                            {{ imageDropError }}
                            <button type="button" class="ml-1 text-gray-400 hover:text-gray-600" v-tooltip="ctrans('Close')" @click="imageDropError = null">
                                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                            </button>
                        </template>
                    </div>
                    <div :style="emailFrameStyle">
                        <draggable v-model="email.page.rows" item-key="uuid" group="email-rows" handle=".row-handle" direction="vertical" ghost-class="email-row-ghost" class="min-h-[200px]"
                            v-bind="ROW_DRAG_MODE"
                            :scroll="true" :scroll-sensitivity="120" :scroll-speed="20" :bubble-scroll="true"
                            @start="onRowDragStart" @end="onRowDragEnd">
                            <template #item="{ element: row }">
                                <div class="email-row group/row relative" :data-row-uuid="row.uuid"
                                    :class="[isRowSelected(row) ? 'z-[1] outline outline-2 -outline-offset-2 outline-[var(--theme-color-4)]' : 'hover:outline hover:outline-2 hover:-outline-offset-2 hover:outline-[color-mix(in_srgb,var(--theme-color-4)_45%,white)]', deviceVisibilityClass(row.content?.computedStyle, selectedRowUuid === row.uuid)]"
                                    :style="styleToString(row.container?.style)"
                                    @click.self="selectRow(row)">
                                    <div class="row-handle absolute right-0 top-1/2 z-10 hidden -translate-y-1/2 cursor-grab items-center gap-x-1 rounded-l bg-[var(--theme-color-4)] px-2 py-1 text-[11px] font-medium text-[var(--theme-color-5)] group-hover/row:flex"
                                        :class="isRowSelected(row) ? '!flex' : ''" @click="selectRow(row)">
                                        <FontAwesomeIcon icon="fal fa-arrows-alt" fixed-width aria-hidden="true" />
                                        {{ ctrans('Row') }}
                                    </div>

                                    <div v-if="isRowSelected(row)" class="absolute bottom-0 right-0 z-20 flex translate-y-full overflow-hidden rounded-b bg-[var(--theme-color-4)] text-[var(--theme-color-5)]">
                                        <button type="button" class="px-2 py-1 hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)] disabled:opacity-40" :disabled="isFirstRow(row)" v-tooltip="ctrans('Move up')" @click.stop="moveRow(row, -1)">
                                            <FontAwesomeIcon icon="fal fa-arrow-up" fixed-width aria-hidden="true" />
                                        </button>
                                        <button type="button" class="px-2 py-1 hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)] disabled:opacity-40" :disabled="isLastRow(row)" v-tooltip="ctrans('Move down')" @click.stop="moveRow(row, 1)">
                                            <FontAwesomeIcon icon="fal fa-arrow-down" fixed-width aria-hidden="true" />
                                        </button>
                                        <button v-if="!isRowLockedByUnsubscribe(email, row)" type="button" class="px-2 py-1 hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)]" v-tooltip="ctrans('Delete')" @click.stop="deleteRow(row)">
                                            <FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
                                        </button>
                                        <button v-if="!rowHasUnsubscribeBlock(row)" type="button" class="px-2 py-1 hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)]" v-tooltip="ctrans('Duplicate')" @click.stop="duplicateRow(row)">
                                            <FontAwesomeIcon icon="fal fa-clone" fixed-width aria-hidden="true" />
                                        </button>
                                        <span v-if="isRowLockedByUnsubscribe(email, row)" class="px-2 py-1" v-tooltip="ctrans('This row holds the unsubscribe block, so it cannot be deleted or duplicated')">
                                            <FontAwesomeIcon icon="fal fa-lock" fixed-width aria-hidden="true" />
                                        </span>
                                    </div>

                                    <div class="mx-auto flex transition-[width]" :class="isStackedOnMobile(row) ? 'flex-col' : ''" :style="rowContentStyle(row)" @click.self="selectRow(row)">
                                        <div v-for="column in row.columns" :key="column.uuid" :style="columnStyle(row, column)" class="email-column relative min-w-0">
                                            <draggable v-model="column.modules" item-key="uuid" group="email-modules" direction="vertical" ghost-class="email-module-ghost" class="min-h-[40px]"
                                                filter=".email-inline-editor" :prevent-on-filter="false"
                                                @add="(event: any) => onModuleAdded(column.modules[event.newIndex], row)">
                                                <template #item="{ element: module }">
                                                    <div class="email-module group/module relative cursor-pointer" :data-module-uuid="module.uuid"
                                                        :class="[selectedModuleUuid === module.uuid ? 'z-[2] outline outline-2 -outline-offset-1 outline-[var(--theme-color-4)]' : 'hover:outline hover:outline-1 hover:-outline-offset-1 hover:outline-[var(--theme-color-4)]', deviceVisibilityClass(module.descriptor?.computedStyle, selectedModuleUuid === module.uuid)]"
                                                        @click.stop="selectModule(module, row)">
                                                        <div v-if="module.type === MODULE_TYPES.empty" class="p-4 text-center text-xs text-gray-400">
                                                            {{ ctrans('Empty block') }}
                                                        </div>
                                                        <EmailWorkshopTableEditor v-else-if="selectedModuleUuid === module.uuid && isTableModule(module)" :module="module" />
                                                        <EmailWorkshopInlineEditor v-else-if="isInlineEditing(module)" :key="`${module.uuid}-${editorRevision}-${canvasTextRevision}`"
                                                            :module="module" :linkColor="bodyLinkColor" :isLinkUnderlined="isBodyLinkUnderlined" :isMobile="device === 'mobile'" :mergeTags="editorMergeTags" :readyMadeLinks="readyMadeLinks"
                                                            @edited="scheduleTextSync('panel')" />
                                                        <EmailWorkshopPlaceholder v-else-if="modulePlaceholder(module)" :placeholder="modulePlaceholder(module)!" />
                                                        <div v-else class="pointer-events-none" v-html="modulePreviewHtml(row, column, module)" />

                                                        <span class="absolute left-0 top-0 hidden -translate-y-full rounded-t bg-[var(--theme-color-4)] px-1.5 py-0.5 text-[10px] capitalize text-[var(--theme-color-5)] group-hover/module:block"
                                                            :class="selectedModuleUuid === module.uuid ? '!block' : ''">
                                                            {{ moduleDisplayName(module) }}
                                                        </span>

                                                        <div v-if="selectedModuleUuid === module.uuid" class="absolute bottom-0 right-0 z-10 flex overflow-hidden rounded-tl bg-[var(--theme-color-4)] text-[11px] text-[var(--theme-color-5)]">
                                                            <button v-if="!isUnsubscribeModuleLocked(email, module)" type="button" class="px-1.5 py-0.5 hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)]" v-tooltip="ctrans('Delete')" @click.stop="deleteSelectedModule">
                                                                <FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
                                                            </button>
                                                            <button v-if="!isUnsubscribeModule(module)" type="button" class="px-1.5 py-0.5 hover:bg-[color-mix(in_srgb,var(--theme-color-4)_85%,black)]" v-tooltip="ctrans('Duplicate')" @click.stop="duplicateSelectedModule">
                                                                <FontAwesomeIcon icon="fal fa-clone" fixed-width aria-hidden="true" />
                                                            </button>
                                                            <span v-if="isUnsubscribeModuleLocked(email, module)" class="px-1.5 py-0.5" v-tooltip="ctrans('The unsubscribe block is required and cannot be deleted')">
                                                                <FontAwesomeIcon icon="fal fa-lock" fixed-width aria-hidden="true" />
                                                            </span>
                                                            <span class="cursor-grab px-1.5 py-0.5" v-tooltip="ctrans('Drag to move')">
                                                                <FontAwesomeIcon icon="fal fa-arrows-alt" fixed-width aria-hidden="true" />
                                                            </span>
                                                        </div>
                                                    </div>
                                                </template>
                                                <template #footer>
                                                    <div v-if="column.modules.length === 0"
                                                        class="m-1 flex h-[72px] items-center justify-center border border-dashed border-[var(--theme-color-4)] bg-[color-mix(in_srgb,var(--theme-color-4)_8%,white)] text-xs text-[var(--theme-color-4)]">
                                                        {{ ctrans('Drag content here') }}
                                                    </div>
                                                </template>
                                            </draggable>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <template #footer>
                                <div class="mx-auto mt-3" :style="{ width: `${canvasWidth}px`, maxWidth: '100%' }">
                                    <button type="button" class="flex w-full items-center justify-center gap-x-1.5 border border-dashed border-gray-400 bg-white/70 py-3 text-xs text-gray-600 hover:border-[var(--theme-color-4)] hover:text-[var(--theme-color-4)]"
                                        @click="addRow([12])">
                                        <FontAwesomeIcon icon="fal fa-plus" fixed-width aria-hidden="true" />
                                        {{ ctrans('Add row') }}
                                    </button>
                                </div>
                            </template>
                        </draggable>
                    </div>
                </main>

                <aside class="flex w-[360px] shrink-0 flex-col border-l border-gray-200 bg-white">
                    <div class="flex h-12 shrink-0 border-b border-gray-200">
                        <button v-for="tab in sidebarTabs" :key="tab.key" type="button"
                            class="flex flex-1 items-center justify-center gap-x-1.5 border-b-2 text-[13px]"
                            :class="!hasSelection() && sidebarTab === tab.key ? 'border-[var(--theme-color-4)] font-medium text-[var(--theme-color-4)]' : 'border-transparent text-gray-500 hover:text-gray-800'"
                            @click="openSidebarTab(tab.key)">
                            <FontAwesomeIcon :icon="tab.icon" fixed-width aria-hidden="true" />
                            {{ ctrans(tab.label) }}
                        </button>
                    </div>

                    <template v-if="hasSelection()">
                        <div class="flex h-12 shrink-0 items-center justify-between border-b border-gray-200 bg-gray-50 px-4">
                            <span class="text-[12px] font-semibold uppercase tracking-wider text-gray-800">{{ propertiesTitle }}</span>
                            <div class="flex items-center gap-x-1 text-gray-500">
                                <button v-if="!isSelectionDeleteLocked" type="button" class="h-7 w-7 rounded hover:bg-gray-100 hover:text-red-500" v-tooltip="ctrans('Delete')" @click="deleteSelection">
                                    <FontAwesomeIcon icon="fal fa-trash-alt" fixed-width aria-hidden="true" />
                                </button>
                                <button v-if="!isSelectionLocked" type="button" class="h-7 w-7 rounded hover:bg-gray-100" v-tooltip="`${ctrans('Copy')} (${copyShortcutLabel})`" :aria-label="ctrans('Copy')" @click="copySelection">
                                    <FontAwesomeIcon icon="fal fa-copy" fixed-width aria-hidden="true" />
                                </button>
                                <button v-if="clipboard" type="button" class="h-7 w-7 rounded hover:bg-gray-100" v-tooltip="`${ctrans('Paste below')} (${pasteShortcutLabel})`" :aria-label="ctrans('Paste below')" @click="pasteClipboard">
                                    <FontAwesomeIcon icon="fal fa-paste" fixed-width aria-hidden="true" />
                                </button>
                                <button v-if="!isSelectionLocked" type="button" class="h-7 w-7 rounded hover:bg-gray-100" v-tooltip="ctrans('Duplicate')" @click="duplicateSelection">
                                    <FontAwesomeIcon icon="fal fa-clone" fixed-width aria-hidden="true" />
                                </button>
                                <span v-if="isSelectionDeleteLocked" class="flex h-7 w-7 items-center justify-center text-gray-400" v-tooltip="ctrans('Required for unsubscribe, cannot be deleted')">
                                    <FontAwesomeIcon icon="fal fa-lock" fixed-width aria-hidden="true" />
                                </span>
                                <button type="button" class="h-7 w-7 rounded hover:bg-gray-100" v-tooltip="ctrans('Close')" @click="clearSelection">
                                    <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                        <div class="min-h-0 flex-1 overflow-y-auto">
                            <EmailWorkshopProperties :module="selectedModule" :row="selectedModule ? null : selectedRow" :body="email.page.body" :rows="email.page.rows"
                                :imagesUploadRoute="imagesUploadRoute" :imageCategories="imageCategories" :mergeTags="editorMergeTags" :readyMadeLinks="readyMadeLinks" :textRevision="editorRevision + panelTextRevision" :isMobile="device === 'mobile'" :textSurroundingStyle="selectedTextSurroundingStyle"
                                :videoThumbnailState="selectedModule ? videoThumbnailStates[selectedModule.uuid!] : undefined"
                                @textEdited="scheduleTextSync('canvas')"
                                @replaceDynamicContent="openDynamicContentPicker(selectedModule!)" />
                        </div>
                    </template>

                    <template v-else>
                        <div class="min-h-0 flex-1 overflow-y-auto">
                            <div v-if="sidebarTab === 'content'" class="p-4">
                                <draggable :list="availablePaletteModuleTypes" item-key="type" :group="{ name: 'email-modules', pull: 'clone', put: false }"
                                    :sort="false" :clone="clonePaletteModule" class="grid grid-cols-3 gap-2">
                                    <template #item="{ element }">
                                        <button type="button"
                                            class="flex h-[84px] cursor-grab flex-col items-center justify-center gap-y-2 rounded border border-gray-200 bg-white text-[12px] text-gray-700 transition hover:border-[var(--theme-color-4)] hover:shadow-md active:cursor-grabbing"
                                            @click="insertModule(createThemedModule(element.type))">
                                            <FontAwesomeIcon :icon="element.icon" class="text-2xl text-gray-500" fixed-width aria-hidden="true" />
                                            {{ ctrans(element.label) }}
                                        </button>
                                    </template>
                                </draggable>
                            </div>

                            <div v-else-if="sidebarTab === 'rows'" class="p-4">
                                <div class="mb-3 text-[11px] font-semibold uppercase tracking-wider text-gray-700">{{ ctrans('Empty rows') }}</div>
                                <draggable :list="rowLayouts" :item-key="(layout: number[]) => layout.join('-')" :group="{ name: 'email-rows', pull: 'clone', put: false }"
                                    v-bind="ROW_DRAG_MODE" :sort="false" :clone="cloneRowLayout" class="space-y-2"
                                    @start="onRowLayoutDragStart" @end="onRowDragEnd">
                                    <template #item="{ element }">
                                        <button type="button" class="flex w-full cursor-grab gap-x-1 rounded border border-gray-200 bg-white p-2 transition hover:border-[var(--theme-color-4)] hover:shadow-md"
                                            @click="addRow(element)">
                                            <div v-for="(gridColumns, index) in element" :key="index"
                                                class="flex h-10 items-center justify-center rounded-sm border border-dashed border-gray-300 bg-gray-50 text-[10px] text-gray-400"
                                                :style="{ width: `${gridColumns / 12 * 100}%` }">
                                                {{ gridColumns }}
                                            </div>
                                        </button>
                                    </template>
                                </draggable>
                            </div>

                            <div v-else-if="sidebarTab === 'writing'" class="p-4">
                                <p class="mb-3 text-xs text-gray-500">{{ ctrans('Points at wording that sounds generic, padded or unnatural, with a suggestion for each. Nothing changes until you accept it.') }}</p>
                                <WritingQualityPanel :issues="writingIssues" :isChecking="isCheckingWriting" :hasChecked="hasCheckedWriting" :error="writingError"
                                    :segmentLabel="writingIssueBlock" @check="checkWriting" @accept="acceptWritingIssue" @ignore="ignoreWritingIssue" />
                            </div>

                            <EmailWorkshopSettings v-else :email="email" :mailshot="mailshot" :updateMailshotRoute="updateMailshotRoute"
                                :imagesUploadRoute="imagesUploadRoute" :imageCategories="imageCategories" :websiteTheme="websiteTheme" @mailshotSaved="emits('mailshotSaved', $event)" />
                        </div>
                    </template>
                </aside>
            </div>
        </div>

        <BeefreeDynamicProducts ref="dynamicProductsRef" :shopSlug="shopSlug" :shopId="shopId" :organisationSlug="organisationSlug" />
        <BeefreeDynamicBlocks ref="dynamicBlocksRef" :shopSlug="shopSlug" />

        <Dialog v-model:visible="isDynamicContentChooserOpen" modal dismissableMask :draggable="false" :header="ctrans('Insert dynamic content')"
            :style="{ width: '34rem' }" :breakpoints="{ '640px': '95vw' }">
            <div>
                <p class="mb-4 text-sm text-gray-500">{{ ctrans('Choose what you want to add to the email.') }}</p>
                <div class="grid grid-cols-2 gap-3">
                    <button type="button"
                        class="flex flex-col items-start gap-y-2 rounded-lg border border-gray-200 p-4 text-left transition hover:border-[var(--theme-color-4)] hover:shadow-md"
                        @click="chooseDynamicContent(chooseProducts)">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-[color-mix(in_srgb,var(--theme-color-4)_10%,white)] text-lg text-[var(--theme-color-4)]">
                            <FontAwesomeIcon icon="fal fa-cubes" fixed-width aria-hidden="true" />
                        </span>
                        <span class="text-sm font-semibold text-gray-900">{{ ctrans('Products') }}</span>
                        <span class="text-xs text-gray-500">{{ ctrans('Pick products from the shop and show them with image, name and a shop button.') }}</span>
                    </button>
                    <button type="button"
                        class="flex flex-col items-start gap-y-2 rounded-lg border border-gray-200 p-4 text-left transition hover:border-[var(--theme-color-4)] hover:shadow-md"
                        @click="chooseDynamicContent(chooseBlock)">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-[color-mix(in_srgb,var(--theme-color-4)_10%,white)] text-lg text-[var(--theme-color-4)]">
                            <FontAwesomeIcon icon="fal fa-puzzle-piece" fixed-width aria-hidden="true" />
                        </span>
                        <span class="text-sm font-semibold text-gray-900">{{ ctrans('Dynamic blocks') }}</span>
                        <span class="text-xs text-gray-500">{{ ctrans('Insert a saved block, such as a shared header or footer.') }}</span>
                    </button>
                </div>
            </div>
        </Dialog>

        <WorkshopShortcutsDialog v-model:visible="isShortcutsDialogVisible" :shortcuts="shortcuts" />
    </div>
</template>

<style>
.email-drag-preview {
    max-height: 72px !important;
    overflow: hidden !important;
    opacity: 0.9 !important;
    outline: 2px solid var(--app-accent) !important;
    box-shadow: 0 12px 28px rgb(0 0 0 / 0.25);
    rotate: 1deg;
}

.email-row-ghost,
.email-module-ghost {
    position: relative;
    display: block !important;
    width: 100% !important;
    color: transparent !important;
    overflow: hidden !important;
    padding: 0 !important;
    border: 2px dashed var(--app-accent) !important;
    border-radius: 4px;
    background: var(--app-accent-soft) !important;
    background-image: none !important;
    box-shadow: none !important;
    outline: none !important;
}

.email-row-ghost {
    height: 56px !important;
    min-height: 0 !important;
}

.email-module-ghost {
    height: 40px !important;
    min-height: 0 !important;
}

.email-row-ghost > *,
.email-module-ghost > * {
    visibility: hidden !important;
}

.email-row-ghost::before,
.email-module-ghost::before {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 500;
    color: var(--app-accent);
    visibility: visible;
}

.email-row-ghost::before {
    content: var(--email-drop-row-label, "");
}

.email-module-ghost::before {
    content: var(--email-drop-block-label, "");
}
</style>

<style scoped>
.show-structure .email-row::after,
.show-structure .email-column::after,
.show-structure .email-module::after {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
}

.show-structure .email-row::after {
    border: 1px dashed #9ca3af;
}

.show-structure .email-column::after {
    border: 1px dashed #c7d2fe;
}

.show-structure .email-module::after {
    border: 1px dotted #d1d5db;
}

.email-module :deep(:is(.paragraph_block, .text_block) :is(ul, ol)) {
    margin: 1em 0;
    padding: 0 0 0 40px;
}

.email-module :deep(:is(.paragraph_block, .text_block) :is(ul, ol) :is(ul, ol)) {
    margin: 0;
}

.email-module :deep(:is(.paragraph_block, .text_block) ul) {
    list-style-type: disc;
}

.email-module :deep(:is(.paragraph_block, .text_block) ol) {
    list-style-type: decimal;
}

.desktop-canvas :deep(.merge_content_block .desktop_hide),
.desktop-canvas :deep(.merge_content_block .desktop_hide table) {
    display: none !important;
}

.mobile-canvas :deep(.row-content) {
    width: 100% !important;
}

.mobile-canvas :deep(.stack .column),
.mobile-canvas :deep(.product-cell),
.mobile-canvas :deep(.icons-stack .icon-item) {
    display: block !important;
    width: 100% !important;
}

.mobile-canvas :deep(.icons-stack .icons-row),
.mobile-canvas :deep(.icons-stack .icons-row tbody),
.mobile-canvas :deep(.icons-stack .icons-row tr) {
    display: block !important;
    width: 100% !important;
}

.mobile-canvas :deep(.merge_content_block .mobile_hide) {
    display: none !important;
}

.mobile-canvas :deep(.merge_content_block .desktop_hide),
.mobile-canvas :deep(.merge_content_block .desktop_hide table) {
    display: table !important;
    max-height: none !important;
}

.mobile-canvas :deep(img) {
    max-width: 100%;
    height: auto;
}
</style>

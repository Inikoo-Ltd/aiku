<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Tue, 22 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from "vue"
import Modal from "@/Components/Utils/Modal.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureCheckbox from "@/Components/Pure/PureCheckbox.vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import ProductDevelopmentFactoryPhotos from "@/Components/Goods/ProductDevelopment/ProductDevelopmentFactoryPhotos.vue"
import ProductDevelopmentValueInput from "@/Components/Goods/ProductDevelopment/ProductDevelopmentValueInput.vue"
import ProductDevelopmentApplyDialog from "@/Components/Goods/ProductDevelopment/ProductDevelopmentApplyDialog.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { canWrite, cellText, editText, isEmptyValue, isTypedInCell, parseCell, parseClipboardTable, rowByKey, useBulkSave, type ChecklistValue } from "@/Components/Goods/ProductDevelopment/productDevelopmentBulk"
import type { ChecklistEditorData, ChecklistRow, ChecklistSku } from "@/Components/Goods/ProductDevelopment/productDevelopmentChecklist"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArrowToBottom, faCheck, faLink, faPencil, faTimes, faUndoAlt } from "@fal"
import { faAsterisk, faSave } from "@fas"

const props = defineProps<{
    data: ChecklistEditorData
    skus: ChecklistSku[]
}>()

const emit = defineEmits<{ link: [sku: ChecklistSku] }>()

const drafts = defineModel<Record<number, ChecklistValue>>("drafts", { required: true })

const columns = computed(() => {
    const found = new Map<string, ChecklistRow>()
    props.skus.forEach((sku) => sku.rows.forEach((row) => !found.has(row.key) && found.set(row.key, row)))

    return [...found.values()]
})
const canEditAny = computed(() => props.skus.some((sku) => sku.rows.some((row) => row.can_edit)))
const rowAt = (skuIndex: number, columnIndex: number) => props.skus[skuIndex] && columns.value[columnIndex] ? rowByKey(props.skus[skuIndex], columns.value[columnIndex].key) : undefined
const hasDraft = (row: ChecklistRow) => row.id in drafts.value
const valueOf = (row: ChecklistRow) => hasDraft(row) ? drafts.value[row.id] : row.value
const isMissing = (row: ChecklistRow) => row.required && row.state === "missing" && !hasDraft(row)
const textOf = (row: ChecklistRow) => row.state === "missing" && !hasDraft(row) && ["pictograms", "label_marks"].includes(row.input_type) ? "" : cellText(row, valueOf(row), props.data)
const takesPaste = (row: ChecklistRow | undefined): row is ChecklistRow => canWrite(row) && row.state !== "not_applicable"

const { saving, errors: saveErrors, generalError, save } = useBulkSave(() => props.data)
const readErrors = ref<Record<number, string>>({})
const errorOf = (row: ChecklistRow) => readErrors.value[row.id] ?? saveErrors.value[row.id] ?? null
const note = ref<string | null>(null)

const comparable = (row: ChecklistRow, value: ChecklistValue) => row.input_type === "pictograms" || row.input_type === "label_marks" ? JSON.stringify(value) : editText(row, value, props.data)

function setDraft(row: ChecklistRow, value: ChecklistValue) {
    delete readErrors.value[row.id]
    delete saveErrors.value[row.id]
    if (row.state !== "missing" && comparable(row, value) === comparable(row, row.state === "not_applicable" ? null : row.value)) {
        delete drafts.value[row.id]
    } else {
        drafts.value[row.id] = value
    }
}

async function setFromText(row: ChecklistRow, text: string) {
    const parsed = await parseCell(row, text, props.data)
    if ("error" in parsed) {
        delete drafts.value[row.id]
        readErrors.value[row.id] = parsed.error
    } else {
        setDraft(row, parsed.value)
    }
}

const grid = ref<HTMLElement | null>(null)
const active = ref({ sku: 0, column: 0 })
const hasFocus = ref(false)
const isActive = (skuIndex: number, columnIndex: number) => active.value.sku === skuIndex && active.value.column === columnIndex
const activeRow = computed(() => rowAt(active.value.sku, active.value.column))

function focusCell(skuIndex: number, columnIndex: number) {
    active.value = { sku: Math.min(Math.max(skuIndex, 0), props.skus.length - 1), column: Math.min(Math.max(columnIndex, 0), columns.value.length - 1) }
    nextTick(() => grid.value?.querySelector<HTMLElement>(`[data-cell="${active.value.sku}:${active.value.column}"]`)?.focus())
}

const editing = ref<{ rowId: number, text: string } | null>(null)
const boxed = ref<{ skuId: number, key: string, value: ChecklistValue } | null>(null)
const boxedSku = computed(() => props.skus.find((sku) => sku.id === boxed.value?.skuId) ?? null)
const boxedRow = computed(() => boxedSku.value && boxed.value ? rowByKey(boxedSku.value, boxed.value.key) ?? null : null)
const photoError = ref<string | null>(null)

function startEditing(skuIndex: number, columnIndex: number, typed?: string) {
    const row = rowAt(skuIndex, columnIndex)
    if (!canWrite(row) && !(row?.can_edit && row.input_type === "photos")) {
        return
    }
    active.value = { sku: skuIndex, column: columnIndex }
    if (!isTypedInCell(row!)) {
        photoError.value = null
        boxed.value = { skuId: props.skus[skuIndex].id, key: row!.key, value: JSON.parse(JSON.stringify(valueOf(row!) ?? null)) }
        return
    }
    editing.value = { rowId: row!.id, text: typed ?? editText(row!, valueOf(row!), props.data) }
    nextTick(() => {
        const input = grid.value?.querySelector<HTMLInputElement | HTMLTextAreaElement>("[data-cell-input] input, [data-cell-input] textarea")
        if (row!.input_type === "country") {
            input?.setAttribute("list", "pd-table-countries")
        }
        input?.focus()
        if (typed === undefined) {
            input?.select()
        }
    })
}

function commit() {
    const current = editing.value
    editing.value = null
    const row = props.skus.flatMap((sku) => sku.rows).find((candidate) => candidate.id === current?.rowId)
    if (!current || !row || current.text.trim() === editText(row, valueOf(row), props.data).trim()) {
        return
    }
    if (current.text.trim() !== "") {
        setFromText(row, current.text)
    } else if (row.can_clear && row.value !== null) {
        setDraft(row, null)
    } else {
        delete drafts.value[row.id]
        delete readErrors.value[row.id]
    }
}

function onEditKey(event: KeyboardEvent) {
    event.stopPropagation()
    const { sku, column } = active.value
    if (event.key === "Escape") {
        event.preventDefault()
        editing.value = null
        focusCell(sku, column)
    } else if (event.key === "Enter" && !event.shiftKey && !event.altKey && !event.isComposing) {
        event.preventDefault()
        commit()
        focusCell(sku + 1, column)
    } else if (event.key === "Tab") {
        event.preventDefault()
        commit()
        focusCell(sku, column + (event.shiftKey ? -1 : 1))
    }
}

function onCellKey(event: KeyboardEvent) {
    const { sku, column } = active.value
    const moves: Record<string, [number, number]> = { ArrowUp: [-1, 0], ArrowDown: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] }
    if (event.target !== event.currentTarget) {
        return
    }
    if (moves[event.key]) {
        event.preventDefault()
        focusCell(sku + moves[event.key][0], column + moves[event.key][1])
    } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === "d") {
        event.preventDefault()
        fillDown()
    } else if (event.key === "Enter" || event.key === "F2") {
        event.preventDefault()
        startEditing(sku, column)
    } else if ((event.key === "Delete" || event.key === "Backspace") && activeRow.value) {
        event.preventDefault()
        delete drafts.value[activeRow.value.id]
        delete readErrors.value[activeRow.value.id]
    } else if (event.key?.length === 1 && !event.metaKey && !event.ctrlKey && !event.altKey && activeRow.value && isTypedInCell(activeRow.value)) {
        event.preventDefault()
        startEditing(sku, column, event.key)
    }
}

const canFillDown = computed(() => {
    const row = activeRow.value
    return !!row && row.input_type !== "photos" && active.value.sku < props.skus.length - 1 && canWrite(row)
        && (hasDraft(row) || row.state === "complete") && !isEmptyValue(row, valueOf(row))
})

function fillDown() {
    if (!canFillDown.value) {
        return
    }
    const value = valueOf(activeRow.value!)
    for (let skuIndex = active.value.sku + 1; skuIndex < props.skus.length; skuIndex++) {
        const row = rowAt(skuIndex, active.value.column)
        if (takesPaste(row)) {
            setDraft(row, JSON.parse(JSON.stringify(value)))
        }
    }
    focusCell(active.value.sku, active.value.column)
}

async function pasteBlock(block: string[][]) {
    const start = { ...active.value }
    let skipped = 0
    const reads: Promise<void>[] = []
    block.forEach((cells, rowOffset) => cells.forEach((cell, columnOffset) => {
        if (cell.trim() === "") {
            return
        }
        const row = rowAt(start.sku + rowOffset, start.column + columnOffset)
        if (takesPaste(row)) {
            reads.push(setFromText(row, cell))
        } else {
            skipped++
        }
    }))
    await Promise.all(reads)
    note.value = skipped ? ctransChoice(":count pasted value had no cell to go in.|:count pasted values had no cell to go in.", skipped) : null
}

function onPaste(event: ClipboardEvent) {
    if (!grid.value?.contains(document.activeElement) || boxed.value) {
        return
    }
    const text = event.clipboardData?.getData("text/plain") ?? ""
    const isBlock = text.includes("\t") || (activeRow.value?.input_type !== "textarea" && text.replace(/\r?\n$/, "").includes("\n"))
    if (!text || (editing.value && !isBlock)) {
        return
    }
    event.preventDefault()
    editing.value = null
    const block = parseClipboardTable(text)
    const isProse = activeRow.value?.input_type === "textarea" && block.length > 1 && !text.includes("\t") && !/google-sheets|office:excel|LibreOffice/i.test(event.clipboardData?.getData("text/html") ?? "")
    pasteBlock(isProse ? [[text.trim()]] : block)
    focusCell(active.value.sku, active.value.column)
}

function onCopy(event: ClipboardEvent) {
    if (editing.value || boxed.value || !activeRow.value || !grid.value?.contains(document.activeElement) || window.getSelection()?.toString()) {
        return
    }
    const text = textOf(activeRow.value)
    event.clipboardData?.setData("text/plain", /[\t\n"]/.test(text) ? `"${text.replace(/"/g, "\"\"")}"` : text)
    event.preventDefault()
}

onMounted(() => {
    document.addEventListener("paste", onPaste)
    document.addEventListener("copy", onCopy)
})
onBeforeUnmount(() => {
    document.removeEventListener("paste", onPaste)
    document.removeEventListener("copy", onCopy)
})

function closeBox(keep: boolean) {
    if (keep && boxedRow.value && boxed.value && !isEmptyValue(boxedRow.value, boxed.value.value)) {
        setDraft(boxedRow.value, boxed.value.value)
    }
    boxed.value = null
    focusCell(active.value.sku, active.value.column)
}

const tickedIds = ref<number[]>([])
const allTicked = computed(() => tickedIds.value.length === props.skus.length)
const toggleAll = () => tickedIds.value = allTicked.value ? [] : props.skus.map((sku) => sku.id)
const applyDialog = ref<InstanceType<typeof ProductDevelopmentApplyDialog> | null>(null)
const openApply = (fields: string[]) => applyDialog.value?.open({ fields, skuIds: tickedIds.value.length ? [...tickedIds.value] : undefined })

const dropDrafts = (ids: number[]) => ids.forEach((id) => {
    delete drafts.value[id]
    delete readErrors.value[id]
})

const draftRows = computed(() => props.skus.flatMap((sku) => sku.rows).filter(hasDraft))

function saveDrafts() {
    commit()
    nextTick(() => {
        const rows = draftRows.value
        save(rows.map((row) => ({ row, operation: "save", value: drafts.value[row.id] })), () => {
            dropDrafts(rows.map((row) => row.id))
            note.value = null
        })
    })
}

function discard() {
    drafts.value = {}
    readErrors.value = {}
    saveErrors.value = {}
    generalError.value = null
    note.value = null
}

const unitOf = (row: ChecklistRow) => {
    const unit = row.unit ?? row.currency
    return unit && !row.label.includes(`(${unit})`) ? unit : null
}
const columnWidth = (row: ChecklistRow) => ["integer", "decimal"].includes(row.input_type) ? "min-w-[7rem]" : ["text", "country", "photos"].includes(row.input_type) ? "min-w-[10rem]" : "min-w-[14rem]"
const cellClass = (row: ChecklistRow) => errorOf(row)
    ? "bg-red-50"
    : hasDraft(row) ? "bg-[var(--app-accent-soft)]" : !canWrite(row) || row.state === "not_applicable" ? "bg-gray-50" : isMissing(row) ? "bg-orange-50" : ""
</script>

<template>
    <div class="space-y-2 p-4">
        <div v-if="canEditAny" class="flex min-h-9 flex-wrap items-center gap-2">
            <Button type="tertiary" size="s" :label="tickedIds.length ? ctransChoice('Set fields for :count SKU|Set fields for :count SKUs', tickedIds.length) : ctrans('Set fields for all SKUs')" @click="openApply([])">
                <template #icon><FontAwesomeIcon :icon="faPencil" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
            </Button>
            <span class="min-w-0 flex-1 text-xs text-gray-500">{{ ctrans("Click a cell and type, or paste a block copied from a spreadsheet. Nothing is saved until you press Save.") }}</span>
            <template v-if="draftRows.length || Object.keys(readErrors).length">
                <span v-if="draftRows.length" class="whitespace-nowrap text-xs font-medium text-gray-700">{{ ctransChoice(":count value not saved|:count values not saved", draftRows.length) }}</span>
                <Button type="tertiary" size="s" :label="ctrans('Discard')" :disabled="saving" @click="discard">
                    <template #icon><FontAwesomeIcon :icon="faUndoAlt" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button v-if="draftRows.length" type="tertiary" size="s" :label="ctrans('Save')" :loading="saving" @click="saveDrafts">
                    <template #icon><FontAwesomeIcon :icon="faSave" class="text-green-600" fixed-width aria-hidden="true" /></template>
                </Button>
            </template>
        </div>
        <p v-if="generalError" class="text-xs text-red-600" role="alert">{{ generalError }}</p>
        <p v-if="Object.keys(readErrors).length" class="text-xs text-red-600" role="alert">{{ ctransChoice(":count cell in red could not be read and is not saved.|:count cells in red could not be read and are not saved.", Object.keys(readErrors).length) }}</p>
        <p v-if="note" class="text-xs text-amber-700" role="status">{{ note }}</p>

        <datalist id="pd-table-countries"><option v-for="country in data.countries" :key="country.value" :value="country.label" /></datalist>

        <div ref="grid" class="scroll-pl-56 overflow-x-auto rounded-md border border-gray-200" @focusin="hasFocus = true" @focusout="hasFocus = false">
            <table class="w-full border-separate border-spacing-0 text-sm" role="grid">
                <thead class="whitespace-nowrap bg-gray-50 text-left text-xs font-medium text-gray-500">
                    <tr>
                        <th class="sticky left-0 z-20 border-b border-r border-gray-200 bg-gray-50 px-3 py-2">
                            <label class="flex cursor-pointer items-center gap-2">
                                <PureCheckbox v-if="canEditAny" :modelValue="allTicked" class="!h-4 !w-4" @update:modelValue="toggleAll" />
                                {{ ctrans("SKU") }}
                            </label>
                        </th>
                        <th v-for="column in columns" :key="column.key" class="border-b border-r border-gray-200 px-2 py-2 last:border-r-0" :class="columnWidth(column)">
                            <span class="flex items-center gap-1">
                                {{ column.label }}<template v-if="column.input_type === 'dimensions'"> W × L × H</template>
                                <span v-if="unitOf(column)" class="font-normal text-gray-400">{{ unitOf(column) }}</span>
                                <FontAwesomeIcon v-if="column.required" :icon="faAsterisk" class="text-[9px] text-red-500" :aria-label="ctrans('Required')" />
                                <button v-if="column.can_edit" type="button" class="ml-auto rounded px-1 py-0.5 text-gray-400 hover:bg-gray-200 hover:text-gray-700" v-tooltip="ctrans('Set for several SKUs')" :aria-label="ctrans('Set :field for several SKUs', { field: column.label })" @click="openApply([column.key])">
                                    <FontAwesomeIcon :icon="faPencil" fixed-width aria-hidden="true" />
                                </button>
                            </span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(sku, skuIndex) in skus" :key="sku.id">
                        <th scope="row" class="sticky left-0 z-10 border-b border-r border-gray-200 bg-white px-3 py-2 text-left align-top font-normal">
                            <label class="flex cursor-pointer items-start gap-2">
                                <PureCheckbox v-if="canEditAny" v-model="tickedIds" :value="sku.id" class="!h-4 !w-4" />
                                <span class="min-w-0">
                                    <span class="block whitespace-nowrap font-medium text-gray-900">{{ sku.code }}</span>
                                    <span class="block max-w-[11rem] truncate text-xs text-gray-500" :title="sku.name">{{ sku.name }}</span>
                                </span>
                            </label>
                            <Button v-if="sku.can_link_supplier_product && sku.rows.some((row) => row.needs_supplier_product)" type="tertiary" size="xs" class="mt-1" :label="ctrans('Link supplier product')" @click="emit('link', sku)">
                                <template #icon><FontAwesomeIcon :icon="faLink" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" /></template>
                            </Button>
                        </th>
                        <template v-for="(column, columnIndex) in columns" :key="column.key">
                            <td
                                v-if="rowByKey(sku, column.key)"
                                :id="`pd-check-${rowByKey(sku, column.key)!.id}`"
                                :data-cell="`${skuIndex}:${columnIndex}`"
                                role="gridcell"
                                :tabindex="isActive(skuIndex, columnIndex) ? 0 : -1"
                                :aria-label="`${sku.code}, ${column.label}`"
                                :aria-invalid="!!errorOf(rowByKey(sku, column.key)!)"
                                class="relative border-b border-r border-gray-200 align-top last:border-r-0 focus:outline-none"
                                :class="[cellClass(rowByKey(sku, column.key)!), hasFocus && isActive(skuIndex, columnIndex) ? 'shadow-[inset_0_0_0_2px_var(--app-accent)]' : '', canWrite(rowByKey(sku, column.key)) ? 'cursor-cell' : 'cursor-default']"
                                @focus="active = { sku: skuIndex, column: columnIndex }"
                                @dblclick="editing?.rowId !== rowByKey(sku, column.key)!.id && startEditing(skuIndex, columnIndex)"
                                @keydown="onCellKey"
                            >
                                <div v-if="editing?.rowId === rowByKey(sku, column.key)!.id" data-cell-input class="p-0.5" @keydown="onEditKey" @focusout="commit">
                                    <PureTextarea v-if="column.input_type === 'textarea'" v-model="editing.text" rows="3" :placeholder="column.placeholder ?? ' '" />
                                    <PureInput v-else v-model="editing.text" :label="column.label" autocomplete="off" :placeholder="column.input_type === 'dimensions' ? '10 × 20 × 5 cm' : column.input_type === 'materials' ? ctrans('e.g. Mango wood 70%, Iron 30%') : ''" classInput="!px-1.5 !py-1.5" />
                                </div>
                                <div v-else class="min-h-[2.75rem] px-2 py-1.5">
                                    <span v-if="rowByKey(sku, column.key)!.needs_supplier_product" class="whitespace-nowrap text-xs text-gray-400">{{ ctrans("No supplier product") }}</span>
                                    <span v-else-if="rowByKey(sku, column.key)!.state === 'not_applicable' && !hasDraft(rowByKey(sku, column.key)!)" class="line-clamp-2 text-xs text-gray-500">{{ ctrans("N/A") }}: {{ rowByKey(sku, column.key)!.na_reason }}</span>
                                    <span v-else-if="textOf(rowByKey(sku, column.key)!)" class="line-clamp-3 whitespace-pre-line break-words text-gray-900" :class="['integer', 'decimal'].includes(column.input_type) ? 'tabular-nums' : ''">{{ textOf(rowByKey(sku, column.key)!) }}</span>
                                    <span v-else-if="isMissing(rowByKey(sku, column.key)!) && !errorOf(rowByKey(sku, column.key)!)" class="text-xs text-orange-700">{{ ctrans("Missing") }}</span>
                                    <span v-if="errorOf(rowByKey(sku, column.key)!)" class="mt-0.5 block text-xs text-red-600">{{ errorOf(rowByKey(sku, column.key)!) }}</span>
                                </div>
                                <button
                                    v-if="hasFocus && canFillDown && !editing && isActive(skuIndex, columnIndex)"
                                    type="button"
                                    tabindex="-1"
                                    class="absolute -bottom-3 right-1 z-10 flex h-6 items-center gap-1 whitespace-nowrap rounded border border-gray-300 bg-white px-1.5 text-xs text-gray-700 shadow-sm hover:bg-gray-50"
                                    @mousedown.prevent
                                    @click="fillDown"
                                >
                                    <FontAwesomeIcon :icon="faArrowToBottom" class="text-[var(--app-accent)]" fixed-width aria-hidden="true" />
                                    {{ ctrans("Fill down") }}
                                </button>
                            </td>
                            <td v-else class="border-b border-r border-gray-200 bg-gray-50 last:border-r-0" />
                        </template>
                    </tr>
                </tbody>
            </table>
        </div>

        <Modal :isOpen="!!boxedRow" width="w-full max-w-2xl" :isClosableInBackground="false" @onClose="closeBox(false)">
            <div v-if="boxed && boxedRow && boxedSku" class="space-y-4 text-sm">
                <h3 class="text-sm font-semibold text-gray-600">{{ boxedSku.code }} · {{ boxedRow.label }}</h3>
                <template v-if="boxedRow.input_type === 'photos'">
                    <ProductDevelopmentFactoryPhotos :value="(boxedRow.value as any)" :editable="boxedRow.can_edit" @error="(message) => photoError = message" />
                    <p v-if="photoError" class="text-xs text-red-600">{{ photoError }}</p>
                </template>
                <ProductDevelopmentValueInput v-else v-model="boxed.value" :row="boxedRow" :data="data" />
                <div class="flex w-full gap-2">
                    <Button v-if="boxedRow.input_type !== 'photos'" type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="closeBox(false)">
                        <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                    <Button :type="boxedRow.input_type === 'photos' ? 'tertiary' : 'primary'" full :label="boxedRow.input_type === 'photos' ? ctrans('Close') : ctrans('Put in the table')" @click="closeBox(boxedRow.input_type !== 'photos')">
                        <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
            </div>
        </Modal>

        <ProductDevelopmentApplyDialog ref="applyDialog" :data="data" :skus="skus" @saved="dropDrafts" />
    </div>
</template>

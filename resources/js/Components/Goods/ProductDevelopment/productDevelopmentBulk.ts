/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 22 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

import axios from "axios"
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import type { RequestPayload } from "@inertiajs/core"
import { ctrans } from "@/Composables/useTrans"
import { formatChecklistValue, type ChecklistCountry, type ChecklistDimensions, type ChecklistEditorData, type ChecklistMaterial, type ChecklistRow, type ChecklistSku } from "@/Components/Goods/ProductDevelopment/productDevelopmentChecklist"

export type ChecklistValue = ChecklistRow["value"]
export type ChecklistChange = { row: ChecklistRow, operation: "save" | "not_applicable", value?: ChecklistValue, na_reason?: string }
export type ParsedCell = { value: ChecklistValue } | { error: string }

const GROUP_TYPES = ["pictograms", "label_marks", "ingredients", "photos"]

/** Groups of switches, ingredient lists and photos are edited in a box of their own; the rest is typed in the cell */
export const isTypedInCell = (row: ChecklistRow) => !GROUP_TYPES.includes(row.input_type)

export const canWrite = (row: ChecklistRow | undefined): row is ChecklistRow => !!row && row.can_edit && !row.needs_supplier_product

export const isEmptyValue = (row: ChecklistRow, value: ChecklistValue): boolean => {
    if (value === null || value === undefined || value === "") {
        return true
    }
    if (row.input_type === "ingredients") {
        return !(value as unknown[]).length
    }
    if (row.input_type === "materials") {
        return !(value as ChecklistMaterial[]).some((line) => line.material.trim() !== "")
    }
    if (row.input_type === "dimensions") {
        const dimensions = value as ChecklistDimensions
        return ![dimensions.w, dimensions.l, dimensions.h].every((side) => Number(side ?? 0) > 0)
    }

    return typeof value === "string" && value.trim() === ""
}

/** The value of any field in one line, also for the groups that formatChecklistValue leaves to their own component */
export function cellText(row: ChecklistRow, value: ChecklistValue, data: ChecklistEditorData): string {
    if (value === null || value === undefined) {
        return ""
    }
    if (row.input_type === "pictograms") {
        const chosen = (data.options.pictograms ?? []).filter((pictogram) => (value as Record<string, unknown>)[pictogram.key])
        return chosen.map((pictogram) => pictogram.label).join(", ") || ctrans("No hazard pictograms")
    }
    if (row.input_type === "label_marks") {
        const marks = value as Record<string, any>
        const options = data.options.label_marks
        return [
            (marks.markets ?? []).map((market: string) => options?.markets.find((option) => option.value === market)?.label ?? market).join(", "),
            (marks.languages ?? []).map((language: string) => language.toUpperCase()).join(", "),
            options?.best_before.find((option) => option.value === marks.best_before)?.label,
            (marks.packaging_material_codes ?? []).map((code: string) => options?.packaging.find((option) => option.value === code)?.code ?? code).join(", "),
            [...(options?.presence ?? []).filter((mark) => marks[mark.key]).map((mark) => mark.label), ...(marks.show_net_quantity ? [ctrans("Net quantity")] : [])].join(", "),
        ].filter(Boolean).join(" · ") || ctrans("None")
    }
    if (row.input_type === "photos") {
        const angles = (value as { angles: { preview_url: string | null }[] }).angles
        return ctrans(":done of :total photos", { done: String(angles.filter((angle) => angle.preview_url).length), total: String(angles.length) })
    }

    return formatChecklistValue({ ...row, value }, data.countries) ?? ""
}

/** The text a cell opens with: what parseCell reads back, so without the unit or currency shown around it */
export function editText(row: ChecklistRow, value: ChecklistValue, data: ChecklistEditorData): string {
    if (isEmptyValue(row, value)) {
        return ""
    }

    return row.input_type === "integer" || row.input_type === "decimal" ? String(Number(value)) : cellText(row, value, data)
}

/**
 * Reads 1,250.5 and 1.250,5 and 12,5 alike; a comma followed by exactly three digits is a thousands separator.
 * Only the field's own unit may follow the number: 2 kg in a field kept in grams is refused, not read as 2 g.
 */
export function parseNumber(text: string, unit?: string | null): number | null {
    let number = text.replace(/[\s\u00a0\u202f']/g, "").replace(/^[£$€¥]/, "").toLowerCase().replace("m³", "m3")
    const suffix = (unit ?? "").toLowerCase().replace("m³", "m3")
    if (suffix && number.endsWith(suffix)) {
        number = number.slice(0, -suffix.length)
    }
    const comma = number.lastIndexOf(",")
    const dot = number.lastIndexOf(".")
    if (comma > -1 && dot > -1) {
        number = comma > dot ? number.replace(/\./g, "").replace(",", ".") : number.replace(/,/g, "")
    } else if (comma > -1) {
        number = /^[1-9]\d{0,2}(,\d{3})+$/.test(number) ? number.replace(/,/g, "") : number.replace(",", ".")
    }

    return /^\d*\.?\d+$/.test(number) ? Number(number) : null
}

function parseDimensions(text: string): ParsedCell {
    const units = text.trim().match(/(mm|cm)$/i)?.[1]?.toLowerCase() ?? "cm"
    const sides = text.replace(/(mm|cm)/gi, "").split(/[x×*;/]/i).map((side) => parseNumber(side))
    if (sides.length !== 3 || sides.some((side) => !side)) {
        return { error: ctrans("Write it as width × length × height, e.g. 10 × 20 × 5 cm") }
    }

    return { value: { w: sides[0], l: sides[1], h: sides[2], units } }
}

function parseMaterials(text: string): ParsedCell {
    const lines = text.split(/[;\n]|,(?!\d)/).map((line) => line.trim()).filter(Boolean).map((line) => {
        const match = line.match(/^(.*?)[\s(]*(\d+(?:[.,]\d+)?)\s*%\)?$/)
        return match && match[1].trim() ? { material: match[1].trim(), percentage: Number(match[2].replace(",", ".")) } : { material: line, percentage: null }
    })

    return { value: lines }
}

const sameText = (one: string, other: string) => one.localeCompare(other, undefined, { sensitivity: "base" }) === 0

function parseCountry(text: string, countries: ChecklistCountry[]): ParsedCell {
    const country = countries.find((option) => sameText(option.label, text) || (option.codes ?? []).some((code) => sameText(code, text)))

    return country ? { value: country.value } : { error: ctrans("No country is called :name", { name: text }) }
}

function parsePictograms(text: string, data: ChecklistEditorData): ParsedCell {
    const pictograms = data.options.pictograms ?? []
    const names = sameText(text, ctrans("No hazard pictograms")) || /^(none|no|-|n\/a)$/i.test(text) ? [] : text.split(/[,;\n]/).map((name) => name.trim()).filter(Boolean)
    const unknown = names.find((name) => !pictograms.some((pictogram) => sameText(pictogram.label, name)))
    if (unknown) {
        return { error: ctrans("No hazard pictogram is called :name", { name: unknown }) }
    }

    return { value: Object.fromEntries(pictograms.map((pictogram) => [pictogram.key, names.some((name) => sameText(pictogram.label, name))])) }
}

async function parseIngredients(text: string, data: ChecklistEditorData): Promise<ParsedCell> {
    const parseRoute = data.options.ingredients!.parseRoute
    try {
        const { data: found } = await axios.post<{ name: string, slug: string | null }[]>(route(parseRoute.name, parseRoute.parameters), { text, commit: false })
        const unknown = found.filter((ingredient) => !ingredient.slug)

        return unknown.length
            ? { error: ctrans("Not in the ingredients list yet: :names. Open the cell to add them", { names: unknown.map((ingredient) => ingredient.name).join(", ") }) }
            : { value: found.map((ingredient) => ({ slug: ingredient.slug!, name: ingredient.name })) }
    } catch (error: any) {
        return { error: error.response?.data?.message ?? ctrans("Failed to parse the ingredients") }
    }
}

export async function parseCell(row: ChecklistRow, rawText: string, data: ChecklistEditorData): Promise<ParsedCell> {
    const text = rawText.trim()

    switch (row.input_type) {
        case "integer":
        case "decimal": {
            const number = parseNumber(text, row.unit ?? row.currency)
            if (number === null || (row.input_type === "integer" && !Number.isInteger(number))) {
                return { error: row.input_type === "integer" ? ctrans(":text is not a whole number", { text }) : ctrans(":text is not a number", { text }) }
            }
            return { value: number }
        }
        case "country":
            return parseCountry(text, data.countries)
        case "dimensions":
            return parseDimensions(text)
        case "materials":
            return parseMaterials(text)
        case "pictograms":
            return parsePictograms(text, data)
        case "ingredients":
            return parseIngredients(text, data)
        case "label_marks":
            return { error: ctrans("Label marks cannot be pasted: open the cell, or fill down") }
        case "photos":
            return { error: ctrans("Photos cannot be pasted: open the cell to upload them") }
        default:
            return { value: text }
    }
}

/** Rows and cells of a block copied from a spreadsheet, where a cell with line breaks comes in quotes */
export function parseClipboardTable(text: string): string[][] {
    const rows: string[][] = [[]]
    let cell = ""
    let quoted = false
    const source = text.replace(/\r\n?/g, "\n").replace(/\n$/, "")
    for (let index = 0; index < source.length; index++) {
        const character = source[index]
        if (quoted) {
            if (character !== "\"") {
                cell += character
            } else if (source[index + 1] === "\"") {
                cell += character
                index++
            } else {
                quoted = false
            }
        } else if (character === "\"" && cell === "") {
            quoted = true
        } else if (character === "\t" || character === "\n") {
            rows[rows.length - 1].push(cell)
            cell = ""
            if (character === "\n") {
                rows.push([])
            }
        } else {
            cell += character
        }
    }
    rows[rows.length - 1].push(cell)

    return rows
}

function payloadValue(row: ChecklistRow, value: ChecklistValue): unknown {
    if (row.input_type === "ingredients") {
        return ((value ?? []) as { slug: string }[]).map((ingredient) => ingredient.slug)
    }
    if (row.input_type === "materials") {
        return (value as ChecklistMaterial[]).filter((line) => line.material.trim() !== "")
    }
    if (row.input_type === "dimensions") {
        return { ...(value as ChecklistDimensions), type: "rectangular" }
    }

    return value
}

/** Saves many fields in one go, all or nothing. An error comes back under the id of the field it is about. */
export function useBulkSave(data: () => ChecklistEditorData) {
    const saving = ref(false)
    const errors = ref<Record<number, string>>({})
    const generalError = ref<string | null>(null)

    function save(changes: ChecklistChange[], onSuccess: () => void) {
        if (!changes.length || saving.value) {
            return
        }
        const target = data().routes.bulk_update
        errors.value = {}
        generalError.value = null
        router.patch(route(target.name, target.parameters), {
            changes: changes.map(({ row, operation, value, na_reason }) => operation === "save" ? { id: row.id, operation, value: payloadValue(row, value ?? null) } : { id: row.id, operation, na_reason }),
        } as RequestPayload, {
            preserveScroll: true,
            preserveState: true,
            onStart: () => saving.value = true,
            onFinish: () => saving.value = false,
            onSuccess,
            onError: (failed) => {
                for (const [field, message] of Object.entries(failed)) {
                    const change = changes[Number(field.match(/^changes\.(\d+)\./)?.[1] ?? -1)]
                    if (change) {
                        errors.value[change.row.id] = message
                    }
                }
                generalError.value = Object.values(failed)[0] ?? null
            },
        })
    }

    return { saving, errors, generalError, save }
}

/** Values typed in the table and not saved yet, by field id. They outlive switching the view, and leaving the tab asks first. */
export function useBulkDrafts(skus: () => ChecklistSku[]) {
    const drafts = ref<Record<number, ChecklistValue>>({})
    const savedValues = computed(() => new Map(skus().flatMap((sku) => sku.rows).map((row) => [row.id, JSON.stringify([row.state, row.value])])))
    /** A value saved elsewhere is newer than the one typed here before it, so saving the table must not put the old one back */
    watch(savedValues, (now, before) => Object.keys(drafts.value).map(Number).filter((id) => now.get(id) !== before.get(id)).forEach((id) => delete drafts.value[id]))
    const draftCount = computed(() => Object.keys(drafts.value).length)

    const warnBeforeUnload = (event: BeforeUnloadEvent) => {
        if (draftCount.value) {
            event.preventDefault()
        }
    }
    let removeGuard: (() => void) | null = null

    onMounted(() => {
        window.addEventListener("beforeunload", warnBeforeUnload)
        removeGuard = router.on("before", (event) => {
            const visit = event.detail.visit
            if (!draftCount.value || visit.prefetch || visit.method.toLowerCase() !== "get" || visit.url.href === window.location.href) {
                return
            }
            if (!window.confirm(ctrans("Values typed in the table are not saved yet. Leave without saving them?"))) {
                return false
            }
            drafts.value = {}
        })
    })
    onBeforeUnmount(() => {
        window.removeEventListener("beforeunload", warnBeforeUnload)
        removeGuard?.()
    })

    return { drafts, draftCount }
}

export const rowByKey = (sku: ChecklistSku, key: string) => sku.rows.find((row) => row.key === key)

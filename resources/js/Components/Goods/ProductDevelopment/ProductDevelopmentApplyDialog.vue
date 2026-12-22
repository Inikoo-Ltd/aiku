<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Tue, 22 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import Modal from "@/Components/Utils/Modal.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PureCheckbox from "@/Components/Pure/PureCheckbox.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import ProductDevelopmentValueInput from "@/Components/Goods/ProductDevelopment/ProductDevelopmentValueInput.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { canWrite, cellText, isEmptyValue, rowByKey, useBulkSave, type ChecklistChange, type ChecklistValue } from "@/Components/Goods/ProductDevelopment/productDevelopmentBulk"
import type { ChecklistEditorData, ChecklistRow, ChecklistSku } from "@/Components/Goods/ProductDevelopment/productDevelopmentChecklist"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faBan, faCheck, faPencil, faTimes } from "@fal"

const props = defineProps<{
    data: ChecklistEditorData
    skus: ChecklistSku[]
}>()

const emit = defineEmits<{ saved: [ids: number[]] }>()

type Mode = "value" | "not_applicable"
interface Line { key: string, mode: Mode, value: ChecklistValue, reason: string }

const isOpen = ref(false)
const lines = ref<Line[]>([])
const chosenIds = ref<number[]>([])
const { saving, generalError, save } = useBulkSave(() => props.data)

const fields = computed(() => {
    const found = new Map<string, ChecklistRow>()
    props.skus.forEach((sku) => sku.rows.forEach((row) => row.can_edit && !found.has(row.key) && found.set(row.key, row)))

    return found
})
const remaining = computed(() => [...fields.value.values()].filter((row) => !lines.value.some((line) => line.key === row.key)).map((row) => ({ value: row.key, label: row.label })))
const modesOf = (key: string) => [
    ...(fields.value.get(key)?.input_type === "photos" ? [] : [{ value: "value" as Mode, label: ctrans("Set value"), icon: faPencil }]),
    { value: "not_applicable" as Mode, label: ctrans("Not applicable"), icon: faBan },
]

/** Every switch starts as a sent "no": one left out would keep whatever the SKU has, although the dialog shows it off */
function emptyValue(row: ChecklistRow): ChecklistValue {
    const switchedOff = (marks: { key: string }[] = []) => Object.fromEntries(marks.map((mark) => [mark.key, false]))
    if (row.input_type === "pictograms") {
        return switchedOff(props.data.options.pictograms)
    }
    if (row.input_type === "label_marks") {
        return { markets: [], languages: [], best_before: null, packaging_material_codes: [], packaging_material_codes_show: false, show_net_quantity: false, ...switchedOff(props.data.options.label_marks?.presence) }
    }

    return row.input_type === "ingredients" ? [] : null
}

function addLine(key: string, value?: ChecklistValue) {
    const row = fields.value.get(key)
    if (row) {
        lines.value.push({ key, mode: row.input_type === "photos" ? "not_applicable" : "value", value: value === undefined || value === null ? emptyValue(row) : value, reason: "" })
    }
}

/** With one field open, why a SKU is left out of it, or null when it takes the value */
const blockedReason = (line: Line, sku: ChecklistSku): string | null => {
    const row = rowByKey(sku, line.key)
    if (!row) {
        return ctrans("Does not have this field")
    }
    if (line.mode === "not_applicable") {
        return !row.can_edit ? ctrans("You cannot edit this field") : row.state !== "missing" ? ctrans("Only for empty fields") : null
    }
    if (row.needs_supplier_product) {
        return ctrans("Link a supplier product first")
    }

    return canWrite(row) ? null : ctrans("You cannot edit this field")
}

function open(options: { fields: string[], skuIds?: number[], value?: ChecklistValue }) {
    generalError.value = null
    lines.value = []
    options.fields.forEach((key) => addLine(key, options.value))
    chosenIds.value = options.skuIds ?? props.skus.filter((sku) => lines.value.every((line) => rowByKey(sku, line.key)?.state !== "not_applicable")).map((sku) => sku.id)
    isOpen.value = true
}

const onlyLine = computed(() => lines.value.length === 1 ? lines.value[0] : null)
const takes = (sku: ChecklistSku) => lines.value.some((line) => !blockedReason(line, sku))
const available = computed(() => props.skus.filter(takes))
const chosen = computed(() => available.value.filter((sku) => chosenIds.value.includes(sku.id)))
const allChosen = computed(() => available.value.length > 0 && chosen.value.length === available.value.length)
const toggleAll = () => chosenIds.value = allChosen.value ? [] : available.value.map((sku) => sku.id)

const currentText = (sku: ChecklistSku, line: Line) => {
    const row = rowByKey(sku, line.key)
    if (!row) {
        return ""
    }
    if (row.state === "not_applicable") {
        return `${ctrans("N/A")}: ${row.na_reason}`
    }

    return row.state === "missing" && row.input_type !== "photos" && !isTyped(row) ? ctrans("Empty") : cellText(row, row.value, props.data)
}
const isTyped = (row: ChecklistRow) => !["pictograms", "label_marks"].includes(row.input_type) && !isEmptyValue(row, row.value)

const changes = computed<ChecklistChange[]>(() => lines.value.flatMap((line) => chosen.value.filter((sku) => !blockedReason(line, sku)).map((sku) => {
    const row = rowByKey(sku, line.key)!
    return line.mode === "value" ? { row, operation: "save" as const, value: line.value } : { row, operation: "not_applicable" as const, na_reason: line.reason.trim() }
})))
const replaced = computed(() => new Set(changes.value.filter((change) => change.operation === "save" && change.row.state !== "missing").map((change) => change.row.id)).size)
const skipped = computed(() => lines.value.length > 1 ? lines.value.length * chosen.value.length - changes.value.length : 0)
const isComplete = computed(() => lines.value.length > 0 && changes.value.length > 0 && lines.value.every((line) => line.mode === "value" ? !isEmptyValue(fields.value.get(line.key)!, line.value) : line.reason.trim() !== ""))

function submit() {
    const ids = changes.value.map((change) => change.row.id)
    save(changes.value, () => {
        isOpen.value = false
        emit("saved", ids)
    })
}

defineExpose({ open })
</script>

<template>
    <Modal :isOpen="isOpen" width="w-full max-w-2xl" :isClosableInBackground="false" @onClose="isOpen = false">
        <div class="space-y-4 text-sm">
            <h3 class="text-sm font-semibold text-gray-600">{{ onlyLine ? ctrans(":field for several SKUs", { field: fields.get(onlyLine.key)?.label ?? "" }) : ctrans("Set fields for several SKUs") }}</h3>

            <section v-for="(line, index) in lines" :key="line.key" class="space-y-2" :class="lines.length > 1 ? 'rounded-md border border-gray-200 p-3' : ''">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-medium text-gray-800">{{ fields.get(line.key)?.label }} <span class="text-red-500">*</span></span>
                    <SegmentedToggle v-if="modesOf(line.key).length > 1" v-model="line.mode" :options="modesOf(line.key)" :ariaLabel="ctrans('What to save')" soft class="ml-auto" />
                    <Button v-if="lines.length > 1" type="transparent" size="xs" :aria-label="ctrans('Remove')" @click="lines.splice(index, 1)">
                        <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                    </Button>
                </div>
                <ProductDevelopmentValueInput v-if="line.mode === 'value'" v-model="line.value" :row="fields.get(line.key)!" :data="data" />
                <PureTextarea v-else v-model="line.reason" rows="2" maxlength="1000" :placeholder="ctrans('Why does this not apply?')" />
            </section>

            <PureMultiselect v-if="remaining.length" :key="`add-${lines.length}`" :modelValue="null" :options="remaining" searchable :placeholder="lines.length ? ctrans('Add another field') : ctrans('Choose a field')" @update:modelValue="(key: any) => key && addLine(key)" />

            <div v-if="lines.length" class="rounded-md border border-gray-200">
                <label class="flex cursor-pointer items-center gap-2 border-b border-gray-100 bg-gray-50 px-3 py-1.5 text-xs font-medium text-gray-600">
                    <PureCheckbox :modelValue="allChosen" class="!h-4 !w-4" @update:modelValue="toggleAll" />
                    {{ ctrans("All SKUs") }}
                </label>
                <div class="max-h-64 divide-y divide-gray-50 overflow-y-auto">
                    <label v-for="sku in skus" :key="sku.id" class="flex items-center gap-2 px-3 py-1.5" :class="takes(sku) ? 'cursor-pointer hover:bg-gray-50' : 'cursor-not-allowed opacity-60'">
                        <PureCheckbox :modelValue="takes(sku) ? chosenIds : []" :value="sku.id" :disabled="!takes(sku)" class="!h-4 !w-4" @update:modelValue="(ids: any) => chosenIds = ids" />
                        <span class="shrink-0 whitespace-nowrap font-medium text-gray-900">{{ sku.code }}</span>
                        <span class="min-w-0 flex-1 truncate text-xs text-gray-500">{{ sku.name }}</span>
                        <span v-if="onlyLine" class="max-w-[45%] truncate text-xs" :class="blockedReason(onlyLine, sku) ? 'text-amber-700' : 'text-gray-600'">{{ blockedReason(onlyLine, sku) ?? currentText(sku, onlyLine) }}</span>
                    </label>
                </div>
            </div>

            <p v-if="replaced" class="rounded-md bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800">{{ ctransChoice("This replaces :count value already saved.|This replaces :count values already saved.", replaced) }}</p>
            <p v-if="skipped" class="text-xs text-gray-500">{{ ctransChoice(":count value is left out, because its SKU cannot take it.|:count values are left out, because their SKUs cannot take them.", skipped) }}</p>
            <p v-if="generalError" class="text-xs text-red-600">{{ generalError }}</p>

            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="isOpen = false">
                    <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                </Button>
                <Button type="primary" full :label="ctransChoice('Save on :count SKU|Save on :count SKUs', chosen.length)" :loading="saving" :disabled="!isComplete" @click="submit">
                    <template #icon><FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" /></template>
                </Button>
            </div>
        </div>
    </Modal>
</template>

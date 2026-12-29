<script setup lang="ts">
import { computed, reactive, watchEffect } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { faPlus, faTrash } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

library.add(faPlus, faTrash)

type FieldConfig = {
    key: string
    placeholder?: string
    label?: string
    options?: { value: string | number; label: string }[]
}

type RowData = Record<string, string> & { _key: number }

let _counter = 0
const nextKey = () => ++_counter

const props = defineProps<{
    form: any
    fieldName: string
    fieldData?: {
        fields?: FieldConfig[]
        addLabel?: string
    }
}>()

const fields = props.fieldData?.fields ?? [{ key: "value", placeholder: ctrans("Value") }]

const hasLabels = fields.some((field) => !!field.label)

const toEmptyRow = (): RowData => {
    const row: RowData = { _key: nextKey() }
    for (const f of fields) row[f.key] = ""
    return row
}

const initial: Record<string, string>[] = Array.isArray(props.form[props.fieldName])
    ? props.form[props.fieldName]
    : []

const rows = reactive<RowData[]>(
    initial.map((d) => {
        const row: RowData = { _key: nextKey() }
        for (const f of fields) row[f.key] = d[f.key] ?? ""
        return row
    })
)

const isBlankRow = (row: RowData) => fields.every((f) => !String(row[f.key] ?? "").trim())

const filledRows = computed(() => rows.filter((row) => !isBlankRow(row)))

watchEffect(() => {
    props.form[props.fieldName] = filledRows.value.map(({ _key: _, ...d }) => ({ ...d }))
})

const errorFor = (row: RowData, fieldKey: string) => {
    const index = filledRows.value.findIndex((r) => r._key === row._key)
    if (index === -1) return undefined
    return props.form?.errors?.[`${props.fieldName}.${index}.${fieldKey}`]
}

const addRow = () => rows.push(toEmptyRow())

const removeRow = (key: number) => {
    const index = rows.findIndex((r) => r._key === key)
    if (index !== -1) rows.splice(index, 1)
}
</script>

<template>
    <div class="space-y-3">
        <div v-if="hasLabels" class="flex gap-2 items-end">
            <div
                v-for="field in fields"
                :key="`label-${field.key}`"
                class="flex-1">
                <span v-if="field.label" class="block text-xs font-medium text-gray-500">
                    {{ ctrans(field.label) }}
                </span>
            </div>
            <div class="w-8 shrink-0" aria-hidden="true" />
        </div>

        <div
            v-for="row in rows"
            :key="row._key"
            class="flex gap-2 items-start">
            <div
                v-for="field in fields"
                :key="field.key"
                class="flex-1">
                <select
                    v-if="field.options"
                    v-model="row[field.key]"
                    class="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm focus:border-indigo-500 focus:ring-indigo-500">
                    <option value="">
                        {{ field.placeholder ? ctrans(field.placeholder) : ctrans("Select") }}
                    </option>
                    <option
                        v-for="option in field.options"
                        :key="option.value"
                        :value="String(option.value)">
                        {{ option.label }}
                    </option>
                </select>
                <input
                    v-else
                    v-model="row[field.key]"
                    type="text"
                    :placeholder="field.placeholder ? ctrans(field.placeholder) : field.key"
                    class="block w-full rounded-md px-3 py-2 text-sm border"
                    :class="errorFor(row, field.key)
                        ? 'border-red-500 focus:border-red-500 focus:ring-red-500'
                        : 'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500'" />
                <p v-if="errorFor(row, field.key)" class="mt-1 text-sm text-red-600">
                    {{ errorFor(row, field.key) }}
                </p>
            </div>
            <button
                type="button"
                @click.stop.prevent="removeRow(row._key)"
                class="mt-1 p-2 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-md transition-colors">
                <FontAwesomeIcon :icon="faTrash" class="h-4 w-4" fixed-width />
            </button>
        </div>

        <button
            type="button"
            @click.stop.prevent="addRow"
            class="inline-flex items-center gap-2 text-sm text-indigo-600 hover:text-indigo-800 font-medium">
            <FontAwesomeIcon :icon="faPlus" class="h-3.5 w-3.5" fixed-width />
            {{ fieldData?.addLabel ? ctrans(fieldData.addLabel) : ctrans("Add row") }}
        </button>

        <p v-if="form?.errors?.[fieldName]" class="mt-1 text-sm text-red-600">
            {{ form.errors[fieldName] }}
        </p>
    </div>
</template>

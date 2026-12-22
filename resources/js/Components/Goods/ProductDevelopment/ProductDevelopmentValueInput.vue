<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Tue, 22 Dec 2026 23:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import PureInput from "@/Components/Pure/PureInput.vue"
import PureInputNumber from "@/Components/Pure/PureInputNumber.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue"
import PureTextarea from "@/Components/Pure/PureTextarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import ProductDevelopmentSpecGroup from "@/Components/Goods/ProductDevelopment/ProductDevelopmentSpecGroup.vue"
import { ctrans } from "@/Composables/useTrans"
import type { ChecklistValue } from "@/Components/Goods/ProductDevelopment/productDevelopmentBulk"
import type { ChecklistDimensions, ChecklistEditorData, ChecklistMaterial, ChecklistRow } from "@/Components/Goods/ProductDevelopment/productDevelopmentChecklist"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faPlus, faTimes } from "@fal"

const props = defineProps<{
    row: ChecklistRow
    data: ChecklistEditorData
}>()

const model = defineModel<ChecklistValue>({ required: true })

type Ingredient = { slug: string, name: string }

const copy = <T,>(value: T): T => JSON.parse(JSON.stringify(value ?? null))
const isGroup = computed(() => ["pictograms", "label_marks", "ingredients"].includes(props.row.input_type))
const initialIngredients = (props.row.input_type === "ingredients" ? copy(model.value) ?? [] : []) as Ingredient[]
const ingredientNames = new Map(initialIngredients.map((ingredient) => [ingredient.slug, ingredient.name]))
const group = ref<Record<string, any>>(props.row.input_type === "ingredients"
    ? { ingredients: initialIngredients.map((ingredient) => ingredient.slug), errors: {}, recentlySuccessful: false }
    : isGroup.value ? copy(model.value as Record<string, any>) ?? {} : {})
const dimensions = ref<ChecklistDimensions>(props.row.input_type === "dimensions" ? { units: "cm", ...copy(model.value as ChecklistDimensions) } : {})
const materials = ref<ChecklistMaterial[]>(props.row.input_type === "materials" && (model.value as ChecklistMaterial[] | null)?.length ? copy(model.value as ChecklistMaterial[]) : [{ material: "", percentage: null }])

const typedNumber = (value: number) => Number.isNaN(value) ? null : value

function emitGroup() {
    model.value = props.row.input_type === "ingredients"
        ? (group.value.ingredients ?? []).map((slug: string) => ({ slug, name: ingredientNames.get(slug) ?? slug }))
        : copy(group.value)
}

function rememberIngredients(known: Ingredient[]) {
    known.forEach((ingredient) => ingredientNames.set(ingredient.slug, ingredient.name))
    if (props.row.input_type === "ingredients") {
        emitGroup()
    }
}

watch(group, emitGroup, { deep: true })
watch(dimensions, (value) => model.value = { ...value }, { deep: true })
watch(materials, (value) => model.value = copy(value), { deep: true })
</script>

<template>
    <ProductDevelopmentSpecGroup v-if="isGroup" v-model="group" :type="(row.input_type as 'pictograms' | 'label_marks' | 'ingredients')" :options="data.options" :ingredientOptions="initialIngredients" overlayTo="self" @known="rememberIngredients" />

    <div v-else-if="row.input_type === 'materials'" class="space-y-1.5">
        <div v-for="(line, index) in materials" :key="index" class="flex items-center gap-1.5">
            <PureInput v-model="line.material" :placeholder="ctrans('e.g. Mango wood')" class="min-w-0 flex-1" />
            <div class="w-28 shrink-0"><PureInputNumber :modelValue="line.percentage" :minValue="0" :maxValue="100" suffix="%" :placeholder="ctrans('optional')" @update:modelValue="(value: number) => line.percentage = typedNumber(value)" /></div>
            <Button v-if="materials.length > 1" type="transparent" size="xs" :aria-label="ctrans('Remove')" @click="materials.splice(index, 1)">
                <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
            </Button>
        </div>
        <Button type="tertiary" size="xs" :label="ctrans('Add material')" @click="materials.push({ material: '', percentage: null })">
            <template #icon><FontAwesomeIcon :icon="faPlus" class="text-green-600" fixed-width aria-hidden="true" /></template>
        </Button>
    </div>

    <div v-else-if="row.input_type === 'dimensions'" class="flex items-center gap-1.5">
        <PureInputNumber v-for="side in (['w', 'l', 'h'] as const)" :key="side" :modelValue="dimensions[side]" :minValue="0" :placeholder="side.toUpperCase()" @update:modelValue="(value: number) => dimensions[side] = typedNumber(value)" />
        <div class="w-24 shrink-0"><PureMultiselect v-model="dimensions.units" :options="['mm', 'cm']" required /></div>
    </div>

    <PureMultiselect v-else-if="row.input_type === 'country'" :modelValue="model" :options="(data.countries as any)" label="label" valueProp="value" searchable required :placeholder="ctrans('Select a country')" @update:modelValue="(value: any) => model = value" />

    <PureTextarea v-else-if="row.input_type === 'textarea'" :modelValue="(model as string | null)" rows="3" :placeholder="row.placeholder ?? ' '" @update:modelValue="(value: string) => model = value" />

    <PureInput v-else-if="row.input_type === 'text'" :modelValue="model" :label="row.label" :placeholder="row.placeholder ?? ''" @update:modelValue="(value: any) => model = value" />

    <div v-else class="flex items-center gap-2">
        <PureInputNumber :modelValue="(model as number | null)" :minValue="0" :placeholder="row.placeholder ?? ' '" @update:modelValue="(value: number) => model = typedNumber(value)" />
        <span v-if="row.unit ?? row.currency" class="shrink-0 text-sm text-gray-500">{{ row.unit ?? row.currency }}</span>
    </div>
</template>

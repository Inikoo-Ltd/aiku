<script setup lang="ts">
import { set } from "lodash-es"
import Editor from "@/Components/Forms/Fields/BubleTextEditor/EditorV2.vue"
import { getStyles } from "@/Composables/styles"
import ProductionCalculator from "@/Components/CMS/Webpage/ProductionCalculator/ProductionCalculator.vue"
import { demoProductionEnquiry, demoProductionEstimate } from "@/Components/CMS/Webpage/ProductionCalculator/productionEstimate"
import type { ProductionEstimateInput } from "@/Components/CMS/Webpage/ProductionCalculator/productionEstimate"

const props = defineProps<{
    modelValue: any
    webpageData?: any
    screenType: "mobile" | "tablet" | "desktop"
}>()

const emits = defineEmits<{
    (e: "update:modelValue", value: any): void
    (e: "autoSave"): void
}>()

const editorToggle = [
    "heading1", "heading2", "heading3", "fontSize", "bold", "italic", "underline", "fontFamily",
    "alignLeft", "alignRight", "alignCenter", "customLink", "undo", "redo", "color", "clear",
]

const updateText = (key: "headline" | "description", value: string) => {
    set(props.modelValue, ["value", key], value)
    emits("autoSave")
}

let lastInput: ProductionEstimateInput = { product_type: "bath_bombs", designs: 1, pieces: 350, is_new: false }
const calculate = async (input: ProductionEstimateInput) => {
    lastInput = input
    return demoProductionEstimate(input)
}
const submit = async () => demoProductionEnquiry(lastInput)
</script>

<template>
    <div :style="getStyles(modelValue?.container?.properties, screenType)">
        <div class="mx-auto max-w-5xl px-4 py-10">
            <div class="mb-2 text-center text-2xl font-semibold">
                <Editor :modelValue="modelValue?.value?.headline" :toggle="editorToggle" class="hover-text-input"
                    @update:modelValue="(value: string) => updateText('headline', value)" />
            </div>
            <div class="mb-8 text-center">
                <Editor :modelValue="modelValue?.value?.description" :toggle="editorToggle" class="hover-text-input"
                    @update:modelValue="(value: string) => updateText('description', value)" />
            </div>
            <ProductionCalculator :calculate="calculate" :submit="submit" />
        </div>
    </div>
</template>

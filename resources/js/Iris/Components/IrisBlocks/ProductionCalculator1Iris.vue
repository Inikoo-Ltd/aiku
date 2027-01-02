<script setup lang="ts">
import { computed, inject } from "vue"
import axios from "axios"
import { getStyles } from "@/Composables/styles"
import { retinaLayoutStructure } from "@/Composables/useRetinaLayoutStructure"
import { urlLoginWithRedirect } from "@/Composables/urlLoginWithRedirect"
import ProductionCalculator from "@/Components/CMS/Webpage/ProductionCalculator/ProductionCalculator.vue"
import type { ProductionEnquiryResult, ProductionEstimate, ProductionEstimateInput } from "@/Components/CMS/Webpage/ProductionCalculator/productionEstimate"

defineProps<{
    fieldValue: any
    theme?: any
    screenType: "mobile" | "tablet" | "desktop"
}>()

const layout: any = inject("layout", retinaLayoutStructure)
const isLoggedIn = computed(() => !!layout?.iris?.is_logged_in)

const calculate = async (input: ProductionEstimateInput): Promise<ProductionEstimate> => {
    const { data } = await axios.get(route("iris.json.production_estimate"), { params: { ...input, is_new: input.is_new ? 1 : 0 } })
    return data
}

const submit = async (formData: FormData): Promise<ProductionEnquiryResult> => {
    const { data } = await axios.post(route("iris.models.production_enquiry.store"), formData)
    return data
}

const hasText = (html?: string | null) => !!html?.replace(/<[^>]*>/g, "").trim()
</script>

<template>
    <div
        :id="fieldValue?.id ? fieldValue.id : 'production-calculator-1'"
        component="production-calculator-1"
        :style="getStyles(fieldValue?.container?.properties, screenType)">
        <div class="mx-auto max-w-5xl px-4 py-10">
            <div v-if="hasText(fieldValue?.value?.headline) || hasText(fieldValue?.value?.description)" class="mb-8 space-y-2 text-center">
                <div v-if="hasText(fieldValue?.value?.headline)" class="text-2xl font-semibold" v-html="fieldValue.value.headline" />
                <div v-if="hasText(fieldValue?.value?.description)" v-html="fieldValue.value.description" />
            </div>
            <ProductionCalculator
                :calculate="calculate"
                :submit="submit"
                :loginUrl="isLoggedIn ? undefined : urlLoginWithRedirect()"
                :prefill="{ contact_name: layout?.iris_variables?.name, email: layout?.iris_variables?.email }" />
        </div>
    </div>
</template>

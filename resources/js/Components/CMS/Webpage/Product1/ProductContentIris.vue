<script setup lang="ts">
import { computed, ref } from 'vue'
import { faChevronDown } from '@fortawesome/free-solid-svg-icons'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import ProductSpecDocumentation from '@/Components/CMS/Webpage/Product1/ProductSpec&Documentation.vue';
import { getStyles } from "@/Composables/styles"
import { ctrans } from '@/Composables/useTrans'

const props = defineProps<{
    product: {
        id: number
        name: string
        description: string
        images: { source: string }[]
        contents: {
            data: Array<{ id: number; title: string; text: string; type: 'information' | 'faq' }>
        }
    }
      setting : {
        product_specs : boolean,
        faqs : boolean
    }
    styleData?: object
    fullWidth?: boolean
}>()


const localContents = ref(props.product.contents)

const informationContents = computed(() =>
    localContents.value.filter((item) => item.type === 'information')
)

const faqContents = computed(() =>
    localContents.value.filter((item) => item.type === 'faq')
)


const openDisclosureId = ref<number | null>(null)

</script>

<template>
    <div class="w-full">
         <div v-if="setting?.product_specs &&  product.specifications" class="relative">
            <div class="space-y-2">
                <!-- Spec Item #1 -->
                <div class="relative rounded transition">
                    <div @click="openDisclosureId = openDisclosureId === 'spec-1' ? null : 'spec-1'"  :style="getStyles(styleData?.title)"
                        class="w-full mb-1 border-b border-gray-400 font-bold text-gray-800 py-1 flex justify-between items-center cursor-pointer"
                        :class="'w-full'"
                        >
                        <h2 class="!text-base !font-semibold">{{ ctrans("Product Specifications & Documentations") }}</h2>
                        <FontAwesomeIcon :icon="faChevronDown"
                            class="text-sm text-gray-500 transform transition-transform duration-200"
                            :class="{ 'rotate-180': openDisclosureId === 'spec-1' }" fixed-width />
                    </div>
                    <div v-show="openDisclosureId === 'spec-1'" class="text-sm text-gray-600 whitespace-pre-line py-2" :style="getStyles(styleData?.content)">
                       <ProductSpecDocumentation :product="product" ></ProductSpecDocumentation>
                    </div>
                </div>
            </div>
        </div>

        <!-- FAQ Section -->
    </div>
</template>

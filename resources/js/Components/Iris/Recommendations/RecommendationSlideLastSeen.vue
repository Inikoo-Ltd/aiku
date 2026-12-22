<script setup lang="ts">
import Button from '@/Components/Elements/Buttons/Button.vue'
import { aikuLocaleStructure } from '@/Composables/useLocaleStructure'
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { RecommendationProduct } from '@/types/RecommendationProduct'
import { inject, ref } from 'vue'
import LinkIris from '@/Iris/Components/LinkIris.vue'
import LoadingIcon from '@/Components/Utils/LoadingIcon.vue'
import Image from "@common/Components/Image.vue"

const props = defineProps<{
  product: RecommendationProduct
  isProductLoading: (productId: string) => boolean
}>()

const layout = inject('layout', retinaLayoutStructure)
const locale = inject('locale', aikuLocaleStructure)
const currency = layout?.iris?.currency
const isLoadingVisit = ref(false)



</script>

<template>
  <div class="relative flex flex-col h-full md:p-3 rounded bg-white">

    <!-- IMAGE -->
    <div class="mb-3 flex justify-center relative">
      <component :is="product.url ? LinkIris : 'div'" :href="product.url"
        class="w-full max-w-[220px] aspect-square flex items-center justify-center"
        @start="() => isLoadingVisit = true" @finish="() => isLoadingVisit = false">
        <Image :src="product?.web_images?.main?.original" :alt="product.name" class="object-contain w-full h-full" />
      </component>

    </div>

    <!-- TITLE -->
    <span class="mb-1 text-[13px] md:text-[16px] text-justify font-semibold leading-snug line-clamp-2 min-h-[3em]"  :title="product.name">
      <component :is="product.url ? LinkIris : 'div'"  :href="product.url" class="hover:underline"
        @start="() => isLoadingVisit = true"
        @finish="() => isLoadingVisit = false">
        {{ product.name }}
      </component>
    </span>

    <!-- CODE -->
    <div class="flex justify-between">
      <div class="text-xs text-gray-400 mb-2">
        {{ product.code }}
      </div>
      <div class="font-semibold underline text-xs">
        <component :is="product.url ? LinkIris : 'div'"  :href="product.url" class="hover:underline"
        @start="() => isLoadingVisit = true"
        @finish="() => isLoadingVisit = false">
          {{ ctrans('See Details') }}
      </component>
      
      </div>
    </div>
    

    <!-- STOCK -->

    <!-- LOADING -->
    <div v-if="isLoadingVisit" class="absolute inset-0 z-10 grid place-items-center bg-black/50 text-white text-4xl">
      <LoadingIcon />
    </div>

  </div>

  <!-- PRICES (KEEP COMPONENTS) -->
</template>

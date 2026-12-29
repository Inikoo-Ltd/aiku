<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { faCube, faStar, faImage, faPencil } from "@fortawesome/free-solid-svg-icons"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { Swiper, SwiperSlide } from "swiper/vue"
import { Autoplay, Pagination } from "swiper/modules"
import { inject, computed } from "vue"
import Image from "@common/Components/Image.vue"
import { getStyles } from "@/Composables/styles"
import { resolveResponsiveValue } from "@/Composables/Workshop"
import Blueprint from './Blueprint'

import 'swiper/css'
import 'swiper/css/autoplay'

library.add(faCube, faStar, faImage, faPencil)

interface LinkData {
  url?: string
  workshop_url?: string
  image_alt?: string
}

interface ImageData {
  source: string
  properties?: Record<string, any>
  attributes?: Record<string, any>
  link_data?: LinkData
  caption?: string
  alt?: string
}

interface LayoutData {
  layout_type: string
  properties?: Record<string, any>
  images?: ImageData[]
  caption?: { use_caption: boolean, properties?: Record<string, any> }
}

interface ModelValue {
  value: LayoutData
  mobile?: { type?: string }
  container?: { properties?: Record<string, any> }
}

const props = defineProps<{
  modelValue: ModelValue
  webpageData?: any
  blockData?: Record<string, any>
  screenType: 'mobile' | 'tablet' | 'desktop'
  indexBlock:number
}>()

const layout: any = inject("layout", {})
const bKeys = Blueprint?.blueprint?.map(b => b?.key?.join("-")) || []

const getHref = (image?: ImageData) => {
  return image?.link_data?.url || image?.link_data?.workshop_url || ''
}

const getGridTemplate = (layoutType: string) => {
  switch (layoutType) {
    case "12": return { gridTemplateColumns: "repeat(2, 1fr)" }
    case "21": return { gridTemplateColumns: "repeat(2, 1fr)" }
    case "13": return { gridTemplateColumns: "1fr 3fr" }
    case "31": return { gridTemplateColumns: "3fr 1fr" }
    case "211": return { gridTemplateColumns: "2fr 1fr 1fr" }
    case "2": return { gridTemplateColumns: "repeat(2, 1fr)" }
    case "3": return { gridTemplateColumns: "repeat(3, 1fr)" }
    case "4": return { gridTemplateColumns: "repeat(4, 1fr)" }
    case "6": return { gridTemplateColumns: "repeat(6, 1fr)" }
    default: return { gridTemplateColumns: "1fr" }
  }
}

const getVal = (base: any, path?: string[]) => {
  return resolveResponsiveValue(base, props.screenType, path)
}

const resolvedGap = computed(() => {
  return (props.modelValue?.value?.gap?.[props.screenType || 'desktop'] || 0) + 'px'
})
</script>

<template>
  <div :id="modelValue?.id ? modelValue?.id  : 'image_iris'+indexBlock">
    <section :style="{
      ...getStyles(layout?.app?.webpage_layout?.container?.properties, screenType),
      ...getStyles(modelValue.container?.properties, screenType),
      width: 'auto'
    }" :aria-label="ctrans('Image Gallery Section')">
      <!-- MOBILE: Swiper -->
      <Swiper v-if="screenType === 'mobile' && modelValue?.mobile?.type === 'carousel'" :slides-per-view="1"
        :loop="true" :autoplay="false" :pagination="{ clickable: true }" :modules="[Autoplay, Pagination]"
        class="w-full">
        <SwiperSlide v-for="(image, index) in modelValue?.value?.images || []" :key="index" class="w-full">
          <component :is="'div'" :href="getHref(image) || undefined" target="_blank"
            rel="noopener noreferrer" class="block w-full h-full">
            <Image :src="image.source" :alt="image?.properties?.alt || image?.link_data?.image_alt || image?.alt || `image ${index + 1}`" :imageCover="true" :style="{
              ...getStyles(modelValue.value.layout?.properties, screenType),
              ...getStyles(image.properties, screenType)
            }" :imgAttributes="{ ...image.attributes, loading: 'lazy' }"
              :height="getStyles(modelValue?.container?.properties, screenType, false)?.height"
              :width="getStyles(modelValue?.container?.properties, screenType, false)?.width" />
          </component>
        </SwiperSlide>
      </Swiper>

      <!-- DESKTOP/TABLET GRID -->
      <div v-else class="grid w-full" :style="{
        gap: resolvedGap,
        ...getGridTemplate(getVal(modelValue.value.layout_type))
      }">
        <div v-for="(image, index) in modelValue?.value?.images || []" :key="index"
          class="group relative hover:bg-white/40 flex flex-col h-full">
          <component :is="'div'" :href="getHref(image) || undefined" target="_blank"
            rel="noopener noreferrer" class="block w-full h-full">
            <Image v-if="image?.source" :src="image.source" :alt="image?.properties?.alt || image?.link_data?.image_alt || image?.alt || `image ${index + 1}`"
              :imageCover="true" class="w-full h-full aspect-square object-cover rounded-lg" :style="{
                ...getStyles(modelValue.value.layout?.properties, screenType),
                ...getStyles(image.properties, screenType)
              }" :imgAttributes="{ ...image.attributes, loading: 'lazy' }"
              :height="getStyles(modelValue?.container?.properties, screenType, false)?.height"
              :width="getStyles(modelValue?.container?.properties, screenType, false)?.width" />
            <div v-else
              class="flex items-center justify-center w-full h-32 bg-gray-200 rounded-lg aspect-square transition-all duration-300 hover:bg-gray-300 hover:shadow-lg hover:scale-105 cursor-pointer">
              <font-awesome-icon :icon="['fas', 'image']" class="text-gray-500 text-4xl group-hover:text-gray-700" fixed-width />
            </div>
          </component>

          <div v-if="modelValue.value.caption?.use_caption" class="flex mt-2">
            <div class="text-center w-full">
              <span v-if="image.caption" :style="getStyles(modelValue.value.caption?.properties, screenType)">
                <div v-html="image.caption"></div>
              </span>
            </div>
          </div>
        </div>
      </div>

    </section>
  </div>
</template>

<style scoped lang="scss">
:deep(.swiper-pagination-bullet) {
  background-color: #d1d5db !important;
  opacity: 1;
  transition: background-color 0.3s ease;
}

:deep(.swiper-pagination-bullet-active) {
  background: #4b5563 !important;
}
</style>

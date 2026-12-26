<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { Swiper, SwiperSlide } from 'swiper/vue'
import { Autoplay } from 'swiper/modules'
import Image from "@common/Components/Image.vue"
import { ulid } from 'ulid'
import { inject, ref, watch, computed, nextTick } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faImage } from '@fal'
import { getStyles } from '@/Composables/styles'
import CardBlueprint from './CardBlueprint'
import { sendMessageToParent } from "@/Composables/Workshop"
import EditorV2 from '@/Components/Forms/Fields/BubleTextEditor/EditorV2.vue'
import { faChevronRight, faChevronLeft } from '@fas'
import { createReusableTemplate } from '@vueuse/core'
import { imageUploadRecommendations } from "@/Composables/imageUploadRecommendations"

const [DefineCard, ReuseCard] = createReusableTemplate<{ data: any; index: number }>()

const props = defineProps<{
  modelValue: {
    id?: string
    container?: { properties?: any }
    carousel_data: {
      mobile_display?: 'carousel' | 'grid'
      carousel_setting: {
        slidesPerView: { mobile: number; tablet: number; desktop: number }
        loop?: boolean
        autoplay?: any
        interval?: number
        spaceBetween?: number
        use_text?: boolean
      }
      cards: Array<any>
      card_container: {
        properties?: any
        container_image?: any
        image_properties?: any
      }
    }
  }
  webpageData?: any
  blockData?: Record<string, any>
  screenType: 'mobile' | 'tablet' | 'desktop'
  indexBlock : number
}>()
const emits = defineEmits<{ (e: 'autoSave'): void }>()
const baKeys = CardBlueprint?.blueprint?.map((b) => b?.key?.join("-")) || []

const keySwiper = ref(ulid())
const layout: any = inject("layout", {})
const refreshTrigger = ref(0)
const swiperInstance = ref<any>(null)
const imageSettings = {
  key: ["image", "source"],
  recommendation: imageUploadRecommendations["carousel-1"],
  stencilProps: {
    aspectRatio: [1, 4 / 3, 16 / 9],
    movable: true,
    scalable: true,
    resizable: true,
  },
}

const hasCards = computed(() =>
  Array.isArray(props.modelValue?.carousel_data?.cards) &&
  props.modelValue.carousel_data.cards.length > 0
)

const slidesPerView = computed(() =>
  props.modelValue?.carousel_data?.carousel_setting?.slidesPerView?.[props.screenType] || 1
)

const isLooping = computed(() => {
  const settingsLoop = props.modelValue?.carousel_data?.carousel_setting?.loop || false
  return settingsLoop && props.modelValue.carousel_data.cards.length > slidesPerView.value
})

const mobileDisplay = computed(() =>
  props.modelValue?.carousel_data?.mobile_display ?? 'carousel'
)

const isMobileGrid = computed(() =>
  props.screenType === 'mobile' && mobileDisplay.value === 'grid'
)

const gridStyle = computed(() => ({
  gridTemplateColumns: `repeat(${slidesPerView.value}, minmax(0, 1fr))`,
  gap: `${spaceBetween.value}px`,
}))

const cardStyle = ref(getStyles(props.modelValue?.carousel_data?.card_container?.properties, props.screenType, false))
const ImageContainer = ref(getStyles(props.modelValue.carousel_data.card_container?.container_image, props.screenType, false))

const spaceBetween = ref(((props.modelValue?.carousel_data?.carousel_setting?.spaceBetween || 0)))



const refreshCarousel = async (delay = 100) => {
  await new Promise(resolve => setTimeout(resolve, delay))
  keySwiper.value = ulid()
  await nextTick()
}

watch(
  () => [props.modelValue?.carousel_data?.carousel_setting, props.screenType],
  () => refreshCarousel(),
  { deep: true }
)

watch(
  () => props.modelValue?.carousel_data?.card_container,
  async () => {
    cardStyle.value = getStyles(props.modelValue?.carousel_data?.card_container?.properties, props.screenType, false)
    ImageContainer.value = getStyles(props.modelValue.carousel_data.card_container?.container_image, props.screenType, false)
    await refreshCarousel(200)
  },
  { deep: true }
)

watch(
  () => props.modelValue?.carousel_data?.carousel_setting?.spaceBetween,
  (newVal) => {
    spaceBetween.value = (newVal || 0)
    refreshCarousel()
  },
  { immediate: true, deep: true }
)

const breakpoints = computed(() => {
  const settings = props.modelValue?.carousel_data?.carousel_setting || {}
  return {
    0: { slidesPerView: settings.slidesPerView?.mobile || 1 },
    768: { slidesPerView: settings.slidesPerView?.tablet || 2 },
    1200: { slidesPerView: settings.slidesPerView?.desktop || 4 }
  }
})

const onSwiper = (swiper: any) => {
  swiperInstance.value = swiper
}

const scrollLeft = () => {
  if (!swiperInstance.value) return
  swiperInstance.value.slidePrev()
}

const scrollRight = () => {
  if (!swiperInstance.value) return
  swiperInstance.value.slideNext()
}

const onArrowKeyLeft = (e: KeyboardEvent) => {
  if (e.key === 'Enter' || e.key === ' ') scrollLeft()
}

const onArrowKeyRight = (e: KeyboardEvent) => {
  if (e.key === 'Enter' || e.key === ' ') scrollRight()
}

const idxSlideLoading = ref<number | null>(null)

const openCardsInSideEditor = () => {
  sendMessageToParent('activeBlock', props.indexBlock)
  sendMessageToParent('activeChildBlock', 'carousel_data-cards')
}

const openCardInSideEditor = (index: number, childBlockArrayBlock: string) => {
  openCardsInSideEditor()
  sendMessageToParent('activeChildBlockArray', index)
  sendMessageToParent('activeChildBlockArrayBlock', childBlockArrayBlock)
}

</script>

<template>
  <div :id="modelValue?.id ? modelValue?.id : 'carousel' + indexBlock" component="carousel"
    class="relative overflow-hidden">
    <div :data-refresh="refreshTrigger" :key="keySwiper" :style="{
      ...getStyles(layout?.app?.webpage_layout?.container?.properties, props.screenType),
      ...getStyles(modelValue?.container?.properties, props.screenType)
    }">
      <button v-if="swiperInstance?.allowSlidePrev && isLooping" ref="prevEl"
        class="absolute left-6 top-1/2 -translate-y-1/2 z-20 p-2 rounded-full cursor-pointer text-gray-500"
        @click.stop="scrollLeft" @keydown="onArrowKeyLeft" :aria-label="ctrans('Scroll left')" type="button">
        <FontAwesomeIcon :icon="faChevronLeft" fixed-width />
      </button>
      
      <DefineCard v-slot="{ data, index }">
        <div class="space-card flex justify-center items-center w-full h-full">
          <div class="card flex flex-col h-full">
            <div class="flex flex-1 flex-col">

              <!-- Image -->
              <div class="flex justify-center overflow-visible"
                :style="getStyles(modelValue.carousel_data.card_container?.container_image, screenType)"
                @click.stop="() => openCardInSideEditor(index, baKeys[0])"
                @dblclick.stop="() => sendMessageToParent('uploadImage', { ...imageSettings, key: ['carousel_data', 'cards', index, 'image', 'source'] })">
                <div class="overflow-hidden w-full flex items-center justify-center"
                  :style="{ ...getStyles(modelValue.carousel_data.card_container?.image_properties, screenType) }">
                  <Image v-if="data?.image?.source" :src="data.image.source"
                    :alt="data.image.alt || `image-${index}`"
                    class="w-full h-full flex justify-center items-center"
                    :height="getStyles(modelValue.carousel_data.card_container?.image_properties, screenType, false)?.height"
                    :width="getStyles(modelValue.carousel_data.card_container?.image_properties, screenType, false)?.width" />
                    <div v-else class="flex items-center justify-center w-full h-full bg-gray-100">
                      <FontAwesomeIcon :icon="faImage" class="text-gray-400 text-4xl" fixed-width />
                    </div>
                </div>
              </div>

              <!-- Text -->
              <div v-if="modelValue.carousel_data.carousel_setting?.use_text"
                class="p-4 flex flex-col flex-1 justify-between">
                <div class="text-center leading-relaxed">
                  <EditorV2 v-model="data.text" @focus="openCardsInSideEditor"
                    @update:modelValue="() => emits('autoSave')" :uploadImageRoute="{
                      name: webpageData.images_upload_route.name,
                      parameters: {
                        ...webpageData.images_upload_route.parameters,
                        modelHasWebBlocks: blockData?.id,
                      },
                    }" />
                </div>
              </div>

            </div>
          </div>
        </div>
      </DefineCard>

      <div class="mx-10 overflow-hidden">
        <div v-if="hasCards && isMobileGrid" class="grid w-full" :style="gridStyle">
          <div v-for="(data, index) in modelValue.carousel_data.cards" :key="index"
            class="flex justify-center items-center">
            <ReuseCard :data="data" :index="index" />
          </div>
        </div>

        <Swiper v-else-if="hasCards" :modules="[Autoplay]" :slides-per-view="slidesPerView" :loop="isLooping"
          :space-between="spaceBetween" :breakpoints="breakpoints" :autoplay="modelValue.carousel_data.carousel_setting?.interval && modelValue.carousel_data.carousel_setting?.autoplay
            ? {
              delay: modelValue.carousel_data.carousel_setting.interval,
              disableOnInteraction: false,
              pauseOnMouseEnter: true
            }
            : false" @swiper="onSwiper" class="w-full">

        <SwiperSlide v-for="(data, index) in modelValue.carousel_data.cards" :key="index"
            class="!flex !justify-center !items-center">
            <ReuseCard :data="data" :index="index" />
          </SwiperSlide>
        </Swiper>

      </div>
      <button v-if="swiperInstance?.allowSlideNext && isLooping" ref="nextEl"
        class="absolute right-6 top-1/2 -translate-y-1/2 z-20 p-2 rounded-full cursor-pointer text-gray-500"
        @click.stop="scrollRight" @keydown="onArrowKeyRight" :aria-label="ctrans('Scroll right')" type="button">
        <FontAwesomeIcon :icon="faChevronRight" fixed-width />
      </button>
    </div>
  </div>
</template>

<style scoped>
/* hide indicator if you later enable pagination */
:deep(.swiper-pagination) {
  display: none;
}


/* :deep(.p-carousel-indicator-list) {
  display: none;
} */

/* spacing between cards (same behavior as previous carousel gap logic) */
.space-card {
  box-sizing: border-box;
  height: 100%;
}

/* main card styling (UNCHANGED — keep exactly same dynamic binding) */
.card {
  display: flex;
  flex-direction: column;
  height: v-bind('cardStyle?.height || "100%"') !important;
  width: v-bind('cardStyle?.width || "95%"') !important;
  background: v-bind('cardStyle?.background || "transparent"') !important;

  padding-top: v-bind('cardStyle?.paddingTop || "0px"') !important;
  padding-right: v-bind('cardStyle?.paddingRight || "0px"') !important;
  padding-bottom: v-bind('cardStyle?.paddingBottom || "0px"') !important;
  padding-left: v-bind('cardStyle?.paddingLeft || "0px"') !important;

  margin-top: v-bind('cardStyle?.marginTop || "0px"') !important;
  margin-right: v-bind('cardStyle?.marginRight || "0px"') !important;
  margin-bottom: v-bind('cardStyle?.marginBottom || "0px"') !important;
  margin-left: v-bind('cardStyle?.marginLeft || "0px"') !important;

  border-top-left-radius: v-bind('cardStyle?.borderTopLeftRadius || "0px"') !important;
  border-top-right-radius: v-bind('cardStyle?.borderTopRightRadius || "0px"') !important;
  border-bottom-left-radius: v-bind('cardStyle?.borderBottomLeftRadius || "0px"') !important;
  border-bottom-right-radius: v-bind('cardStyle?.borderBottomRightRadius || "0px"') !important;

  border-top: v-bind('cardStyle?.borderTop || "0px solid transparent"') !important;
  border-bottom: v-bind('cardStyle?.borderBottom || "0px solid transparent"') !important;
  border-left: v-bind('cardStyle?.borderLeft || "0px solid transparent"') !important;
  border-right: v-bind('cardStyle?.borderRight || "0px solid transparent"') !important;
}

/* ensure swiper slide takes full height */
:deep(.swiper-slide) {
  height: auto;
  display: flex;
}

/* allow card stretch full height */
:deep(.swiper-slide > .space-card) {
  width: 100%;
  display: flex;
}

/* image alignment dynamic */
.image-container {
  justify-content: v-bind('ImageContainer?.justifyContent || "center"') !important;
}

/* smooth fade (optional if you use transitions later) */
.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.25s ease;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

/* optional: remove overflow clipping if builder needs edit outside */
:deep(.swiper) {
  overflow: visible;
}

:deep(.swiper-wrapper) {
  align-items: stretch;
}
</style>

<script setup lang="ts">
import HostedOrEmbedVideo from "@/Components/Video/HostedOrEmbedVideo.vue"
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import {
  faChevronCircleLeft,
  faChevronCircleRight,
  faDownload,
  faRedo,
  faSearchMinus,
  faSearchPlus,
  faTimes,
  faUndo,
} from '@fal'
import { ctrans } from '@/Composables/useTrans'
import Image from '@common/Components/Image.vue'
import Button from '@/Components/Elements/Buttons/Button.vue'
import Dialog from '@/Components/Utils/Dialog.vue'
import { clampZoom, HIGHEST_ZOOM, isSideways, LOWEST_ZOOM, steppedZoom } from '@/Composables/imageViewerTools'

const props = defineProps<{
  images: { source: any; thumbnail?: any; zoom?: any; alt?: string; original_url?: string | null; download_url?: string | null }[]
  video?: string
  showVideo?: boolean
  showTools?: boolean
}>()

const visible = defineModel<boolean>('visible', { required: true })
const selectedIndex = defineModel<number>('index', { default: 0 })

const currentImage = computed(() => props.images[selectedIndex.value])

const onPrevNavigation = () => {
  selectedIndex.value = (selectedIndex.value - 1 + props.images.length) % props.images.length
}

const onNextNavigation = () => {
  selectedIndex.value = (selectedIndex.value + 1) % props.images.length
}

const zoom = ref(1)
const pan = ref({ x: 0, y: 0 })
const rotation = ref(0)
const zoomStyle = computed(() => ({ transform: `translate(${pan.value.x}px, ${pan.value.y}px) scale(${zoom.value}) rotate(${rotation.value}deg)` }))
let touchStart: { x: number; y: number; distance: number; zoom: number; pan: { x: number; y: number } } | null = null
let wasPinched = false

const touchDistance = (touches: TouchList) => Math.hypot(touches[0].clientX - touches[1].clientX, touches[0].clientY - touches[1].clientY)

watch(selectedIndex, () => {
  zoom.value = 1
  rotation.value = 0
  pan.value = { x: 0, y: 0 }
})

function stepZoom(direction: 1 | -1) {
  zoom.value = steppedZoom(zoom.value, direction)
  if (zoom.value === LOWEST_ZOOM) pan.value = { x: 0, y: 0 }
}

function startMousePan(e: PointerEvent) {
  if (e.pointerType !== 'mouse' || e.button !== 0 || zoom.value === LOWEST_ZOOM) return
  e.preventDefault()
  const start = { x: e.clientX - pan.value.x, y: e.clientY - pan.value.y }
  const move = (moved: PointerEvent) => (pan.value = { x: moved.clientX - start.x, y: moved.clientY - start.y })
  const stop = () => {
    window.removeEventListener('pointermove', move)
    window.removeEventListener('pointerup', stop)
    window.removeEventListener('pointercancel', stop)
  }
  window.addEventListener('pointermove', move)
  window.addEventListener('pointerup', stop)
  window.addEventListener('pointercancel', stop)
}

function onTouchStart(e: TouchEvent) {
  wasPinched ||= e.touches.length > 1
  touchStart = {
    x: e.touches[0].clientX,
    y: e.touches[0].clientY,
    distance: e.touches.length > 1 ? touchDistance(e.touches) : 0,
    zoom: zoom.value,
    pan: { ...pan.value },
  }
}

function onTouchMove(e: TouchEvent) {
  if (!touchStart) return
  if (e.touches.length > 1 && touchStart.distance) {
    zoom.value = clampZoom((touchStart.zoom * touchDistance(e.touches)) / touchStart.distance)
    if (zoom.value === 1) pan.value = { x: 0, y: 0 }
  } else if (zoom.value > 1) {
    pan.value = { x: touchStart.pan.x + e.touches[0].clientX - touchStart.x, y: touchStart.pan.y + e.touches[0].clientY - touchStart.y }
  }
}

function onTouchEnd(e: TouchEvent) {
  if (e.touches.length) {
    onTouchStart(e)
    return
  }
  if (touchStart && !wasPinched && zoom.value === 1) {
    const dx = e.changedTouches[0].clientX - touchStart.x
    const dy = e.changedTouches[0].clientY - touchStart.y
    if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) && props.images.length > 1) {
      if (dx < 0) onNextNavigation()
      else onPrevNavigation()
    } else if (dy > 80 && dy > Math.abs(dx)) {
      visible.value = false
    } else if (Math.abs(dx) < 10 && Math.abs(dy) < 10 && isOutsidePicture(e.currentTarget as HTMLElement, e.changedTouches[0])) {
      e.preventDefault()
      visible.value = false
    }
  }
  onTouchCancel()
}

function onTouchCancel() {
  touchStart = null
  wasPinched = false
}

function isOutsidePicture(box: HTMLElement, touch: Touch) {
  const picture = box.querySelector('img')
  if (!picture?.naturalWidth) return false
  const rect = picture.getBoundingClientRect()
  const [width, height] = isSideways(rotation.value) ? [picture.naturalHeight, picture.naturalWidth] : [picture.naturalWidth, picture.naturalHeight]
  const scale = Math.min(rect.width / width, rect.height / height)
  const marginX = (rect.width - width * scale) / 2
  const marginY = (rect.height - height * scale) / 2
  return touch.clientX < rect.left + marginX || touch.clientX > rect.right - marginX || touch.clientY < rect.top + marginY || touch.clientY > rect.bottom - marginY
}

const tools = computed(() => [
  { label: ctrans('Rotate left'), icon: faUndo, disabled: false, run: () => { rotation.value -= 90 } },
  { label: ctrans('Rotate right'), icon: faRedo, disabled: false, run: () => { rotation.value += 90 } },
  { label: ctrans('Zoom out'), icon: faSearchMinus, disabled: zoom.value <= LOWEST_ZOOM, run: () => { stepZoom(-1) } },
  { label: ctrans('Zoom in'), icon: faSearchPlus, disabled: zoom.value >= HIGHEST_ZOOM, run: () => { stepZoom(1) } },
])

const isDownloading = ref(false)

const getFilenameFromDisposition = (disposition: string | null): string | null => {
  const encodedMatch = disposition?.match(/filename\*=(?:UTF-8|utf-8)''([^;]+)/)
  if (encodedMatch) return decodeURIComponent(encodedMatch[1])

  return disposition?.match(/filename="?([^";]+)"?/)?.[1] ?? null
}

const downloadCurrentImage = async () => {
  const downloadUrl = currentImage.value?.download_url
  if (!downloadUrl || isDownloading.value) return

  isDownloading.value = true

  try {
    const response = await fetch(downloadUrl, { credentials: 'same-origin' })
    if (!response.ok) throw new Error(response.statusText)

    const objectUrl = URL.createObjectURL(await response.blob())
    const link = document.createElement('a')
    link.href = objectUrl
    link.download = getFilenameFromDisposition(response.headers.get('Content-Disposition')) || currentImage.value?.alt || 'image'
    link.click()
    setTimeout(() => URL.revokeObjectURL(objectUrl), 1000)
  } catch {
    window.location.href = downloadUrl
  } finally {
    isDownloading.value = false
  }
}

function onKeydown(e: KeyboardEvent) {
  if (!visible.value) return
  if (e.key === 'Escape' || e.key === 'Esc') visible.value = false
  if (props.showVideo) return
  if (e.key === 'ArrowLeft') onPrevNavigation()
  if (e.key === 'ArrowRight') onNextNavigation()
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <Dialog v-model:visible="visible" modal dismissable-mask close-on-escape :closable="false" :show-header="false"
    :pt="{ content: { class: '!p-0 !bg-transparent' } }"
    class="w-[calc(100vw-3rem)] max-w-6xl !bg-transparent !shadow-none !border-0 !border-transparent">    
    <div class="relative w-full flex flex-col items-center justify-center" @click.self="visible = false">
      <div class="pointer-events-none w-full flex items-center justify-end mb-2">
        <template v-if="showTools && !showVideo">
          <button v-for="tool in tools" :key="tool.label" type="button" v-tooltip="tool.label" :aria-label="tool.label" :disabled="tool.disabled"
            class="pointer-events-auto text-white text-2xl p-2 hover:text-gray-300 disabled:opacity-40 z-50" @click="tool.run">
            <FontAwesomeIcon :icon="tool.icon" fixed-width />
          </button>
        </template>
        <button class="pointer-events-auto text-white text-4xl p-2 hover:text-gray-300 z-50" :aria-label="ctrans('Close viewer')"
          @click="visible = false">
          <FontAwesomeIcon :icon="faTimes" fixed-width />
        </button>
      </div>

      <!-- Image Viewer -->
      <div v-if="!showVideo && currentImage?.original_url"
        class="relative w-full h-[75vh] flex items-center justify-center overflow-hidden touch-none" @click.self="visible = false"
        @touchstart="onTouchStart" @touchmove="onTouchMove" @touchend="onTouchEnd" @touchcancel="onTouchCancel">
        <img :src="currentImage.original_url" :alt="currentImage?.alt || `Image ${selectedIndex + 1}`"
          class="object-contain" :class="[isSideways(rotation) ? 'max-w-[75vh] max-h-[min(72rem,calc(100vw-3rem))]' : 'max-h-full max-w-full', { 'cursor-move': zoom > LOWEST_ZOOM }]"
          :style="zoomStyle" @pointerdown="startMousePan" />
      </div>
      <div v-else-if="!showVideo" class="relative w-full h-[75vh] overflow-hidden rounded select-none touch-none"
        @click.self="visible = false" @touchstart="onTouchStart" @touchmove="onTouchMove" @touchend="onTouchEnd" @touchcancel="onTouchCancel">
        <div class="h-full w-full" :style="zoomStyle" @click.self="visible = false">
          <Image :src="currentImage?.zoom || currentImage?.source"
            :alt="currentImage?.alt || `Image ${selectedIndex + 1}`" :style="{ objectFit: 'contain' }" :imageCover="true" />
        </div>
      </div>

      <div v-if="!showVideo && currentImage?.download_url" class="w-full flex justify-center mt-4"
        @click.self="visible = false">
        <Button type="white-w-outline" :icon="faDownload" :label="ctrans('Download image')" :loading="isDownloading"
          @click="downloadCurrentImage" />
      </div>

      <!-- Video Viewer -->
      <div v-else-if="showVideo" class="relative w-full h-[75vh]" @click.self="visible = false">
        <HostedOrEmbedVideo autoplay class="absolute inset-0 w-full h-full rounded-lg" :src="video" />
      </div>

      <!-- Navigation (for image only) -->
      <template v-if="!showVideo && images.length > 1">
        <button class="absolute left-4 top-1/2 -translate-y-1/2 text-white text-4xl z-40" :aria-label="ctrans('Previous image')"
          @click="onPrevNavigation">
          <FontAwesomeIcon :icon="faChevronCircleLeft" fixed-width />
        </button>
        <button class="absolute right-4 top-1/2 -translate-y-1/2 text-white text-4xl z-40" :aria-label="ctrans('Next image')"
          @click="onNextNavigation">
          <FontAwesomeIcon :icon="faChevronCircleRight" fixed-width />
        </button>
      </template>
    </div>
  </Dialog>
</template>

<style scoped lang="scss">
button {
  outline: none;
}
</style>

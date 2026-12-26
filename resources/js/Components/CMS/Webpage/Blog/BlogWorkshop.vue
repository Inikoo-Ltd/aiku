<script setup lang="ts">
import { faCube, faLink, faImage, faTimes } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { ref, onMounted, computed } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Editor from "@/Components/Forms/Fields/BubleTextEditor/EditorV2.vue"
import { BLOG_EDITOR_TOOLS } from "@/Components/Forms/Fields/BubleTextEditor/editorTools"
import Image from "@common/Components/Image.vue"
import { useFormatTime } from "@/Composables/useFormatTime";
import { getStyles } from "@/Composables/styles"
import { ctrans } from "@/Composables/useTrans"
import { scriptBlockHtml } from "@/Components/Forms/Fields/BubleTextEditor/ScriptBlock/ScriptBlockExtension"

library.add(faCube, faLink, faImage)

const props = defineProps<{
  modelValue?: any
  webpageData?: any
  blockData?: Object
  indexBlock?: number
  screenType: 'mobile' | 'tablet' | 'desktop'
}>()

const emits = defineEmits<{
  (e: "update:modelValue", value: string): void
  (e: "autoSave"): void
}>()

const titleTextarea = ref<HTMLTextAreaElement | null>(null)
const moveScriptFieldIntoContent = () => {
  const script = props.modelValue?.script
  if (!script || !String(script).trim()) {
    return false
  }
  props.modelValue.content = `${props.modelValue.content ?? ""}${scriptBlockHtml(String(script))}`
  props.modelValue.script = null

  return true
}

const movedScriptField = moveScriptFieldIntoContent()

const autoResize = (event: Event) => {
  const target = event.target as HTMLTextAreaElement
  target.style.height = 'auto'
  target.style.height = target.scrollHeight + 'px'
}

onMounted(() => {
  if (movedScriptField) {
    emits('autoSave')
  }
  if (titleTextarea.value) {
    titleTextarea.value.style.height = 'auto'
    titleTextarea.value.style.height = titleTextarea.value.scrollHeight + 'px'
  }
})

const clearAuthor = () => {
  props.modelValue.author = null
  emits('autoSave')
}

const productCarouselRoutes = computed(() => {
  const shopId = props.webpageData?.shop_id ?? props.webpageData?.shop?.id
  const shopSlug = props.webpageData?.shop_slug ?? props.webpageData?.shop?.slug

  if (!shopId || !shopSlug) {
    return undefined
  }

  return {
    lookupProducts: { name: "grp.json.shop.products_by_codes", parameters: { shop: shopId } },
    searchProducts: { name: "grp.json.shop.products", parameters: { shop: shopSlug } },
    searchFamilies: { name: "grp.json.shop.families", parameters: { shop: shopId } },
    previewProducts: props.webpageData?.id ? { name: "grp.json.webpage.blog_product_carousel_preview", parameters: { webpage: props.webpageData.id } } : undefined,
  }
})

const displayDate = computed(() => {
  return props.modelValue.published_date ? props.modelValue.published_date : new Date();
});

</script>


<template>
  <article class="max-w-3xl mx-auto px-4 py-8 text-gray-800" :style="{fontFamily: 'Raleway, sans-serif'}">
    <!-- Title as textarea -->
    <div  class="text-4xl font-bold tracking-tight mb-3 leading-snug text-gray-900" :style="{fontFamily: 'Raleway, sans-serif', ...getStyles(modelValue?.properties, screenType)}">
        <Editor v-model="modelValue.title" @update:modelValue="() => emits('autoSave')" class="mb-6"
          :placeholder="ctrans('Blog Title')" :uploadImageRoute="{
            name: webpageData.images_upload_route.name,
            parameters: {
              ...webpageData.images_upload_route.parameters,
              modelHasWebBlocks: blockData?.id,
            }
          }" />
    </div>

    <!-- Date and author -->
    <div class="flex flex-wrap items-center gap-x-2 text-sm text-gray-500 mb-6">
      <span>{{ useFormatTime(displayDate) }}</span>
      <span>·</span>
      <span v-if="modelValue?.author?.name" class="flex items-center gap-1">
        {{ ctrans("By :author", { author: modelValue.author.name }) }}
        <button
          type="button"
          @click="clearAuthor"
          v-tooltip="ctrans('Remove author')"
          class="text-gray-400 hover:text-red-500">
          <FontAwesomeIcon :icon="faTimes" fixed-width />
        </button>
      </span>
      <span v-else class="italic">{{ ctrans("No author") }}</span>
    </div>

    <!-- Hero Image or Placeholder -->
    <div
      class="w-full mb-8 rounded-xl shadow-md overflow-hidden aspect-[2/1] bg-gray-100 flex items-center justify-center">
      <Image v-if="modelValue?.image?.source" :src="modelValue?.image?.source" :alt="modelValue?.image.alt"
        :imageCover="true" class="w-full h-full object-cover" />
      <FontAwesomeIcon v-else :icon="['fas', 'image']" class="text-gray-400 text-6xl" fixed-width />
    </div>

    <!-- Content Editor -->
    <div :style="{fontFamily: 'Raleway, sans-serif', fontSize: '1.1250rem', ...getStyles(modelValue?.properties, screenType)}" >
      <Editor v-model="modelValue.content" @update:modelValue="() => emits('autoSave')" class="mb-6"
        :placeholder="ctrans('Blog content')" :toggle="BLOG_EDITOR_TOOLS" :productCarouselRoutes="productCarouselRoutes" :uploadImageRoute="{
          name: webpageData.images_upload_route.name,
          parameters: {
            ...webpageData.images_upload_route.parameters,
            modelHasWebBlocks: blockData?.id,
          }
        }" />

    </div>

  </article>
</template>


<style scoped>
textarea::placeholder {
  font-weight: 500;
  opacity: 0.5;
}

.prose img {
  border-radius: 0.5rem;
}
</style>

<script setup lang="ts">
import { computed, inject, onBeforeUnmount, onMounted, ref } from "vue"
import WebPreview from "@/Layouts/WebPreview.vue"
import WowsbarBannerIris from "@/Iris/Components/IrisBlocks/WowsbarBannerIris.vue"
import { irisStyleVariables } from "@/Composables/Workshop"
import { setColorStyleRoot } from "@/Composables/useApp"
import { ctrans } from "@/Composables/useTrans"
import type { BannerWorkshop } from "@/types/BannerWorkshop"
import "@/../css/Iris/editor.css"

defineOptions({ layout: WebPreview })

const props = defineProps<{
    ratio: string | null
    layout: { color?: string[] } | null
}>()

const irisLayout = inject<{ app: { theme: string[] } }>("layout", { app: { theme: [] } })
const banner = ref<BannerWorkshop>()

const visibleSlides = computed(() => (banner.value?.components ?? []).filter((slide) => slide.ulid && slide.visibility))

const blockForSlide = (slide: BannerWorkshop["components"][number]) => ({
    banner_id: 1,
    banners_data: {
        1: { ratio: props.ratio, compiled_layout: { ...banner.value, components: [slide] } },
    },
    container: { properties: {} },
})

const onMessage = (event: MessageEvent) => {
    if (event.origin === window.location.origin && event.data?.key === "previewData") {
        banner.value = JSON.parse(event.data.value)
    }
}

onMounted(() => {
    window.addEventListener("message", onMessage)
    if (props.layout?.color) {
        irisLayout.app.theme = props.layout.color
        setColorStyleRoot(props.layout.color)
        irisStyleVariables(props.layout.color)
    }
})
onBeforeUnmount(() => {
    window.removeEventListener("message", onMessage)
})
</script>

<template>
    <div class="editor-class" data-mobile-check-ready inert>
        <div v-for="(slide, index) in visibleSlides" :key="slide.ulid" class="mb-3" :data-mobile-check-block="ctrans('Slide :number', { number: index + 1 })">
            <WowsbarBannerIris :fieldValue="blockForSlide(slide)" screenType="mobile" :indexBlock="index" />
        </div>
    </div>
</template>

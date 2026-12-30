<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-29 11:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed, defineAsyncComponent, ref } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faEye } from "@fal"
import { ctrans } from "@/Composables/useTrans"

const ProductImageViewerDialog = defineAsyncComponent(() => import("@/Components/Product/ProductImageViewerDialog.vue"))

const props = defineProps<{
    src?: string | null
    previewSrc?: string | null
    alt?: string | null
    imageClass?: string
}>()

const isViewerVisible = ref(false)
const viewerImages = computed(() => [{ source: null, original_url: props.previewSrc ?? props.src, alt: props.alt ?? undefined }])
</script>

<template>
    <button type="button" class="previewable-image" :aria-label="alt ? `${ctrans('Enlarge image')}: ${alt}` : ctrans('Enlarge image')" @click="isViewerVisible = true">
        <img :src="src ?? previewSrc ?? undefined" :alt="alt ?? ''" :class="imageClass" />
        <span class="previewable-image-hint">
            <FontAwesomeIcon :icon="faEye" fixed-width aria-hidden="true" />
        </span>
        <ProductImageViewerDialog v-if="isViewerVisible" v-model:visible="isViewerVisible" :images="viewerImages" showTools />
    </button>
</template>

<style scoped>
:where(.previewable-image) {
    position: relative;
    display: inline-flex;
    line-height: 0;
    cursor: zoom-in;
}

.previewable-image-hint {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.25rem;
    color: #ffffff;
    background: rgba(0, 0, 0, 0.4);
    opacity: 0;
    transition: opacity 200ms;
}

.previewable-image:hover > .previewable-image-hint,
.previewable-image:focus-visible > .previewable-image-hint {
    opacity: 1;
}
</style>

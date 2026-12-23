<script setup lang="ts">
import { downloadFile } from "../state/downloads"
import { faDownload } from "../icons"
import { t } from "../i18n"
import Icon from "./Icon.vue"
import SignedMedia from "./SignedMedia.vue"

defineProps<{ url: string, thumbnailUrl?: string | null, name: string }>()
const emit = defineEmits<{ open: [] }>()
</script>

<template>
    <div class="image-attachment" :data-picture-url="url">
        <button type="button" class="open" :aria-label="t('Open :name', { name })" @click="emit('open')"><SignedMedia :url="thumbnailUrl || url" kind="image" :alt="name" /></button>
        <button type="button" class="download" :title="t('Download')" :aria-label="t('Download :name', { name })" @click="downloadFile(url, name)"><Icon :icon="faDownload" /></button>
    </div>
</template>

<style scoped>
.image-attachment {
    position: relative;
    display: block;
    width: fit-content;
    max-width: 100%;
    align-self: flex-start;
}

.open :deep(.image) {
    max-width: 360px;
}

.open {
    display: block;
    padding: 0;
    border: none;
    background: none;
    border-radius: 8px;
    cursor: zoom-in;
    transition: filter 0.15s var(--ease-out);
}

.open:hover {
    filter: brightness(0.94);
}

.download {
    position: absolute;
    top: 14px;
    right: 8px;
    width: 30px;
    height: 30px;
    border: none;
    border-radius: 7px;
    background: rgba(20, 20, 24, 0.72);
    color: #fff;
    font-size: 14px;
    display: grid;
    place-items: center;
    cursor: pointer;
    opacity: 0;
    transform: translateY(-2px);
    transition: opacity 0.15s var(--ease-out), transform 0.15s var(--ease-out), background-color 0.15s var(--ease-out);
}

.image-attachment:hover .download,
.download:focus-visible {
    opacity: 1;
    transform: none;
}

.download:hover {
    background: rgba(20, 20, 24, 0.92);
}
</style>

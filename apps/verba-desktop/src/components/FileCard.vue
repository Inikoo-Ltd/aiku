<script setup lang="ts">
import { computed } from "vue"
import { downloadFile } from "../state/downloads"
import { faDownload, faEye } from "../icons"
import { t, phrase } from "../i18n"
import { extensionOf } from "../state/preview"
import Icon from "./Icon.vue"

const props = defineProps<{ name: string, url: string, size?: number | null, canPreview?: boolean }>()
const emit = defineEmits<{ open: [] }>()

const TYPES: Array<{ extensions: string[], label: string, colour: string }> = [
    { extensions: ["pdf"], label: phrase("PDF"), colour: "#d4483b" },
    { extensions: ["doc", "docx", "odt", "rtf"], label: phrase("Word document"), colour: "#2f6fd6" },
    { extensions: ["xls", "xlsx", "xlsm", "ods", "csv"], label: phrase("Spreadsheet"), colour: "#1e8a4f" },
    { extensions: ["ppt", "pptx", "odp"], label: phrase("Presentation"), colour: "#d4692b" },
    { extensions: ["zip", "rar", "7z", "tar", "gz"], label: phrase("Archive"), colour: "#b7801f" },
    { extensions: ["png", "jpg", "jpeg", "gif", "webp", "svg"], label: phrase("Image"), colour: "#7c5cff" },
    { extensions: ["mp4", "mov", "webm", "mkv"], label: phrase("Video"), colour: "#c83f7a" },
    { extensions: ["mp3", "wav", "ogg", "m4a"], label: phrase("Audio"), colour: "#0f8f9a" },
]

const extension = computed(() => extensionOf(props.name))
const type = computed(() => TYPES.find((entry) => entry.extensions.includes(extension.value)) ?? { label: phrase("File"), colour: "#5b6b84" })
const badge = computed(() => (extension.value || "file").slice(0, 4).toUpperCase())
const sizeText = computed(() => {
    const bytes = props.size
    if (!bytes) {
        return ""
    }
    return bytes > 1_048_576 ? t(":size MB", { size: (bytes / 1_048_576).toFixed(1) }) : t(":size KB", { size: Math.max(1, Math.round(bytes / 1024)) })
})

function open() {
    if (props.canPreview) {
        emit("open")
    } else {
        void downloadFile(props.url, props.name)
    }
}
</script>

<template>
    <div class="file-card" :class="{ previewable: canPreview }">
        <button type="button" class="main" :title="canPreview ? t('Open :name', { name }) : t('Download :name', { name })" @click="open">
            <span class="badge" :style="{ background: type.colour }">{{ badge }}</span>
            <span class="text">
                <strong>{{ name }}</strong>
                <span class="meta">{{ t(type.label) }}<template v-if="sizeText"> · {{ sizeText }}</template><span v-if="canPreview" class="hint"><Icon :icon="faEye" /> {{ t("Preview") }}</span></span>
            </span>
        </button>
        <button type="button" class="download" :title="t('Download :name', { name })" :aria-label="t('Download :name', { name })" @click="downloadFile(url, name)"><Icon :icon="faDownload" /></button>
    </div>
</template>

<style scoped>
.file-card {
    display: flex;
    align-items: center;
    gap: 6px;
    width: min(380px, 100%);
    margin-top: 6px;
    padding: 6px 8px 6px 6px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    background: var(--surface);
    transition: border-color 0.15s var(--ease-out), box-shadow 0.15s var(--ease-out);
}

.file-card:hover {
    border-color: color-mix(in srgb, var(--desk-accent) 45%, var(--chat-line-strong));
    box-shadow: 0 2px 8px rgba(17, 12, 34, 0.08);
}

.main {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 2px;
    border: none;
    border-radius: 7px;
    background: transparent;
    color: inherit;
    font: inherit;
    text-align: left;
    cursor: pointer;
}

.badge {
    width: 40px;
    height: 40px;
    flex: none;
    border-radius: 8px;
    color: #fff;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.02em;
    display: grid;
    place-items: center;
}

.text {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.text strong {
    font-size: 13px;
    line-height: 1.3;
    color: var(--chat-text);
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    word-break: break-word;
}

.meta {
    font-size: 12px;
    color: var(--chat-muted);
    display: flex;
    align-items: center;
    gap: 4px;
}

.hint {
    margin-left: 4px;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    color: var(--desk-accent);
    font-weight: 600;
    opacity: 0;
    transition: opacity 0.15s var(--ease-out);
}

.file-card:hover .hint {
    opacity: 1;
}

.download {
    width: 34px;
    height: 34px;
    flex: none;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    background: var(--surface-soft);
    color: var(--chat-text);
    font-size: 15px;
    display: grid;
    place-items: center;
    cursor: pointer;
    transition: background-color 0.15s var(--ease-out), color 0.15s var(--ease-out), border-color 0.15s var(--ease-out);
}

.download:hover {
    background: var(--desk-accent);
    border-color: var(--desk-accent);
    color: var(--desk-accent-text);
}
</style>

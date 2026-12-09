<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from "vue"
import { listShareSources, shareSource, shareSourceThumbnail, shareWithSystemPicker, type ShareSource } from "../state/calls"
import { t } from "../i18n"
import { UserFacingError } from "../api/http"
import { faDesktop, faRedo } from "../icons"
import Icon from "./Icon.vue"

const emit = defineEmits<{ close: [] }>()

const sources = ref<ShareSource[]>([])
const thumbnails = reactive<Record<string, string>>({})
const tab = ref<"screen" | "window">("screen")
const chosenId = ref<string | null>(null)
const isLoading = ref(true)
const isSharing = ref(false)
const problem = ref<string | null>(null)

const shown = computed(() => sources.value.filter((source) => source.kind === tab.value))
const screenLabel = (source: ShareSource, index: number) => (source.is_primary ? t("Main screen") : t("Screen :number", { number: index + 1 }))

async function loadThumbnail(source: ShareSource) {
    const url = await shareSourceThumbnail(source.id).catch(() => null)
    if (url) {
        if (thumbnails[source.id]) {
            URL.revokeObjectURL(thumbnails[source.id])
        }
        thumbnails[source.id] = url
    }
}

async function load() {
    isLoading.value = true
    problem.value = null
    try {
        sources.value = await listShareSources()
        const screens = sources.value.filter((source) => source.kind === "screen")
        chosenId.value ??= (screens.find((source) => source.is_primary) ?? screens[0])?.id ?? null
        await Promise.all(sources.value.map(loadThumbnail))
    } catch {
        problem.value = t("The screens and windows could not be listed.")
    } finally {
        isLoading.value = false
    }
}

async function share() {
    if (!chosenId.value) {
        return
    }
    isSharing.value = true
    problem.value = null
    try {
        await shareSource(chosenId.value)
        emit("close")
    } catch (error) {
        problem.value = error instanceof UserFacingError ? error.message : t("This screen could not be shared.")
    } finally {
        isSharing.value = false
    }
}

async function useSystemPicker() {
    emit("close")
    await shareWithSystemPicker().catch(() => undefined)
}

onMounted(load)

onBeforeUnmount(() => Object.values(thumbnails).forEach((url) => URL.revokeObjectURL(url)))
</script>

<template>
    <div class="picker-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="picker" role="dialog" :aria-label="t('Share your screen')">
            <header>
                <h2>{{ t("Share your screen") }}</h2>
                <button type="button" class="refresh" :aria-label="t('Refresh')" :title="t('Refresh')" :disabled="isLoading" @click="load"><Icon :icon="faRedo" /></button>
            </header>
            <nav role="tablist">
                <button type="button" role="tab" :aria-selected="tab === 'screen'" :class="{ on: tab === 'screen' }" @click="tab = 'screen'">{{ t("Entire screen") }}</button>
                <button type="button" role="tab" :aria-selected="tab === 'window'" :class="{ on: tab === 'window' }" @click="tab = 'window'">{{ t("Window") }}</button>
            </nav>
            <div class="sources">
                <p v-if="isLoading && !sources.length" class="quiet">{{ t("Looking for screens and windows…") }}</p>
                <p v-else-if="!shown.length" class="quiet">{{ tab === "screen" ? t("No screens found.") : t("No windows to share. Open the window you want to share, then refresh.") }}</p>
                <button v-for="(source, index) in shown" :key="source.id" type="button" class="source" :class="{ chosen: chosenId === source.id }" :aria-pressed="chosenId === source.id" @click="chosenId = source.id" @dblclick="chosenId = source.id; share()">
                    <span class="thumb">
                        <img v-if="thumbnails[source.id]" :src="thumbnails[source.id]" alt="">
                        <Icon v-else :icon="faDesktop" />
                    </span>
                    <span class="label">{{ source.kind === "screen" ? screenLabel(source, index) : source.name }}</span>
                    <span v-if="source.kind === 'window' && source.app" class="app" :title="source.app">{{ source.app }}</span>
                </button>
            </div>
            <p v-if="problem" class="problem">{{ problem }}</p>
            <footer>
                <button type="button" class="system" @click="useSystemPicker">{{ t("Share with sound instead") }}</button>
                <span class="spacer" />
                <button type="button" class="cancel" @click="emit('close')">{{ t("Cancel") }}</button>
                <button type="button" class="share" :disabled="!chosenId || isSharing" @click="share">{{ isSharing ? t("Starting…") : t("Share") }}</button>
            </footer>
        </section>
    </div>
</template>

<style scoped>
.picker-backdrop {
    position: fixed;
    inset: 0;
    z-index: 95;
    display: grid;
    place-items: center;
    background: rgba(8, 6, 12, 0.6);
}

.picker {
    width: min(720px, 94vw);
    max-height: 86vh;
    display: flex;
    flex-direction: column;
    gap: 12px;
    padding: 20px;
    border-radius: 16px;
    background: var(--call-panel);
    border: 1px solid var(--call-line-strong);
    color: var(--call-text);
    box-shadow: 0 24px 64px rgba(0, 0, 0, 0.5);
}

header {
    display: flex;
    align-items: center;
    gap: 10px;
}

h2 {
    flex: 1;
    margin: 0;
    font-size: 17px;
}

.refresh {
    width: 32px;
    height: 32px;
    border: 0;
    border-radius: 8px;
    background: var(--call-tile);
    color: var(--call-muted);
}

nav {
    display: flex;
    gap: 4px;
    border-bottom: 1px solid var(--call-line);
}

nav button {
    height: 36px;
    padding: 0 14px;
    border: 0;
    border-bottom: 2px solid transparent;
    background: transparent;
    color: var(--call-muted);
    font-size: 13.5px;
    font-weight: 700;
}

nav button.on {
    color: var(--call-text);
    border-bottom-color: var(--desk-accent, #7c5cff);
}

.sources {
    flex: 1;
    min-height: 200px;
    overflow: auto;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 12px;
    align-content: start;
    padding: 2px;
}

.source {
    min-width: 0;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 8px;
    border-radius: 12px;
    border: 2px solid transparent;
    background: var(--call-tile);
    color: var(--call-text);
    text-align: left;
}

.source:hover {
    background: var(--call-raised);
}

.source.chosen {
    border-color: var(--desk-accent, #7c5cff);
}

.thumb {
    aspect-ratio: 16 / 10;
    border-radius: 8px;
    overflow: hidden;
    background: var(--call-panel);
    display: grid;
    place-items: center;
    color: var(--call-muted);
    font-size: 26px;
}

.thumb img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.label {
    font-size: 13px;
    font-weight: 700;
    line-height: 1.35;
    padding-bottom: 1px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.app {
    margin-top: -2px;
    font-size: 11.5px;
    line-height: 1.35;
    padding-bottom: 1px;
    color: var(--call-muted);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.quiet {
    grid-column: 1 / -1;
    margin: 24px 0;
    text-align: center;
    color: var(--call-muted);
    font-size: 13px;
}

.problem {
    margin: 0;
    color: var(--call-off-text);
    font-size: 13px;
}

footer {
    display: flex;
    align-items: center;
    gap: 10px;
}

.spacer {
    flex: 1;
}

.system {
    border: 0;
    background: transparent;
    color: var(--call-on-text);
    font-size: 12.5px;
    font-weight: 700;
    padding: 0;
}

.cancel,
.share {
    height: 36px;
    padding: 0 18px;
    border-radius: 10px;
    font-size: 13.5px;
    font-weight: 800;
}

.cancel {
    border: 1px solid var(--call-line-strong);
    background: transparent;
    color: var(--call-text);
}

.share {
    border: 0;
    background: var(--desk-accent, #7c5cff);
    color: var(--desk-accent-text, #ffffff);
}

.share:disabled {
    opacity: 0.5;
}
</style>

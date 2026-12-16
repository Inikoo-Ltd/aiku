<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue"
import { phrase, t } from "../i18n"
import { CUSTOM_GROUP, customEntries, customEntryOf } from "../state/customEmoji"
import { prefillGlyphs } from "../state/emojiAtlas"
import { EMOJI_GROUPS, findEmoji, loadEmoji, loadedEmoji, lookUpEmoji, withTone, type EmojiEntry } from "../state/emojiData"
import { SKIN_TONES, emojiPreferences, loadEmojiPreferences, rememberEmoji, setSkinTone } from "../state/emojiPreferences"
import EmojiGlyph from "./EmojiGlyph.vue"
import EmojiRowArt from "./EmojiRowArt.vue"

const props = defineProps<{ custom?: boolean }>()
const emit = defineEmits<{ pick: [emoji: string], close: [] }>()

const OFTEN_USED = ["✅", "👀", "🙌", "👍", "👎", "🙏", "❤️", "😂", "🎉", "🔥", "💯", "👏", "😊", "🤔", "😅", "😮"]
const GROUP_LABELS: Record<number, string> = {
    0: phrase("Smileys and emotions"),
    1: phrase("People and body"),
    3: phrase("Animals and nature"),
    4: phrase("Food and drink"),
    5: phrase("Travel and places"),
    6: phrase("Activities"),
    7: phrase("Objects"),
    8: phrase("Symbols"),
    9: phrase("Flags"),
}
const COLUMNS = 8
const CELL_WIDTH = 40
const ROW_HEIGHT = 38
const HEADING_HEIGHT = 28
const OVERSCAN = 160
const PREVIEW_DELAY_MS = 120

type Section = { key: string, name: string, icon: string, entries: EmojiEntry[] }
type Line =
    | { kind: "heading", id: string, top: number, section: Section }
    | { kind: "row", id: string, top: number, section: Section, start: number, entries: EmojiEntry[], glyphs: string[] }

const entries = shallowRef<EmojiEntry[]>(loadedEmoji())
const filter = ref("")
const scroller = ref<HTMLElement | null>(null)
const scrollTop = ref(0)
const viewHeight = ref(320)
const hovered = shallowRef<EmojiEntry | null>(null)
const previewEmoji = ref("")
const isToneOpen = ref(false)
let scrollFrame = 0
let previewTimer: ReturnType<typeof setTimeout> | undefined

onMounted(async () => {
    void loadEmojiPreferences()
    if (!entries.value.length) {
        entries.value = await loadEmoji().catch(() => [])
    }
    viewHeight.value = scroller.value?.clientHeight ?? viewHeight.value
})

onBeforeUnmount(() => {
    cancelAnimationFrame(scrollFrame)
    clearTimeout(previewTimer)
})

const entriesOf = (emojis: string[]) => emojis.flatMap((emoji) => {
    const found = lookUpEmoji(emoji)?.entry ?? (props.custom ? customEntryOf(emoji) : null)
    return found ? [found] : []
})

const shown = (entry: EmojiEntry) => withTone(entry, emojiPreferences.tone)
const isCustom = (entry: EmojiEntry) => entry.group === CUSTOM_GROUP
const drawnGlyph = (entry: EmojiEntry) => (isCustom(entry) ? "" : shown(entry))
const searchable = computed(() => (props.custom ? [...customEntries, ...entries.value] : entries.value))

const sections = computed<Section[]>(() => {
    if (!entries.value.length) {
        return []
    }
    const recent = entriesOf(emojiPreferences.recent)
    return [
        recent.length
            ? { key: "recent", name: phrase("Recently used"), icon: "🕘", entries: recent }
            : { key: "recent", name: phrase("Often used"), icon: "🕘", entries: entriesOf(OFTEN_USED) },
        { key: "custom", name: phrase("Custom"), icon: "✨", entries: props.custom ? customEntries : [] },
        ...EMOJI_GROUPS.map((group) => ({ key: String(group.id), name: GROUP_LABELS[group.id], icon: group.icon, entries: entries.value.filter((entry) => entry.group === group.id) })),
    ].filter((section) => section.entries.length)
})

const results = computed(() => {
    const text = filter.value.trim()
    if (!text) {
        return null
    }
    if (/^[\p{L}\p{N}:_+ -]+$/u.test(text)) {
        return findEmoji(searchable.value, text, 160)
    }
    const found = lookUpEmoji(text)
    return found ? [found.entry] : []
})

const listedSections = computed<Section[]>(() => (results.value ? [{ key: "results", name: phrase("Results"), icon: "", entries: results.value }] : sections.value))

const layout = computed(() => {
    const lines: Line[] = []
    let top = 0
    for (const section of listedSections.value) {
        lines.push({ kind: "heading", id: `${section.key}-heading`, top, section })
        top += HEADING_HEIGHT
        for (let start = 0; start < section.entries.length; start += COLUMNS) {
            const rowEntries = section.entries.slice(start, start + COLUMNS)
            lines.push({ kind: "row", id: `${section.key}-${start}`, top, section, start, entries: rowEntries, glyphs: rowEntries.map(drawnGlyph) })
            top += ROW_HEIGHT
        }
    }
    return { lines, height: top }
})

const visibleLines = computed(() => {
    const from = scrollTop.value - OVERSCAN
    const to = scrollTop.value + viewHeight.value + OVERSCAN
    return layout.value.lines.filter((line) => line.top + (line.kind === "row" ? ROW_HEIGHT : HEADING_HEIGHT) >= from && line.top <= to)
})

const currentSection = computed(() => {
    let current: Section | null = null
    for (const line of layout.value.lines) {
        if (line.kind === "heading" && line.top <= scrollTop.value + 1) {
            current = line.section
        }
    }
    return current
})

watch(entries, (loaded) => {
    if (loaded.length) {
        prefillGlyphs(layout.value.lines.flatMap((line) => (line.kind === "row" ? line.glyphs : [])))
    }
}, { immediate: true })

watch(() => emojiPreferences.tone, () => prefillGlyphs(entries.value.filter((entry) => entry.skins.length).map(shown)))

watch(filter, () => {
    if (scroller.value) {
        scroller.value.scrollTop = 0
    }
    scrollTop.value = 0
})

const currentTone = computed(() => SKIN_TONES[emojiPreferences.tone] ?? SKIN_TONES[0])
const codeOf = (entry: EmojiEntry) => (entry.codes[0] ? `:${entry.codes[0]}:` : entry.name)

function entryAt(event: Event): EmojiEntry | null {
    const button = (event.target as HTMLElement | null)?.closest<HTMLElement>("[data-index]")
    const key = button?.closest<HTMLElement>("[data-section]")?.dataset.section
    const section = listedSections.value.find((candidate) => candidate.key === key)
    return section?.entries[Number(button?.dataset.index)] ?? null
}

function pick(entry: EmojiEntry) {
    const emoji = shown(entry)
    rememberEmoji(emoji)
    emit("pick", emoji)
}

function onGridClick(event: Event) {
    const entry = entryAt(event)
    if (entry) {
        pick(entry)
    }
}

function onGridPoint(event: Event) {
    const entry = entryAt(event)
    if (!entry || entry === hovered.value) {
        return
    }
    hovered.value = entry
    clearTimeout(previewTimer)
    previewTimer = setTimeout(() => (previewEmoji.value = hovered.value ? shown(hovered.value) : ""), PREVIEW_DELAY_MS)
}

function chooseTone(tone: number) {
    setSkinTone(tone)
    isToneOpen.value = false
}

async function showSection(key: string) {
    filter.value = ""
    await nextTick()
    const heading = layout.value.lines.find((line) => line.kind === "heading" && line.section.key === key)
    if (scroller.value && heading) {
        scroller.value.scrollTop = heading.top
        scrollTop.value = heading.top
    }
}

function onScroll() {
    cancelAnimationFrame(scrollFrame)
    scrollFrame = requestAnimationFrame(() => {
        scrollTop.value = scroller.value?.scrollTop ?? 0
        viewHeight.value = scroller.value?.clientHeight ?? viewHeight.value
    })
}

function onEscape() {
    if (isToneOpen.value) {
        isToneOpen.value = false
        return
    }
    emit("close")
}
</script>

<template>
    <div class="picker" role="dialog" :aria-label="t('Emoji')" @keydown.esc.stop="onEscape">
        <div class="top">
            <input v-model="filter" class="filter" :placeholder="t('Find an emoji')" :aria-label="t('Find an emoji')" autofocus>
            <div class="tone">
                <button type="button" class="tone-button" :title="t('Skin tone: :name', { name: t(currentTone.label) })" :aria-label="t('Skin tone: :name', { name: t(currentTone.label) })" :aria-expanded="isToneOpen" @click="isToneOpen = !isToneOpen">{{ currentTone.hand }}</button>
                <div v-if="isToneOpen" class="tone-menu" role="listbox" :aria-label="t('Skin tone')">
                    <button v-for="option in SKIN_TONES" :key="option.tone" type="button" role="option" :aria-selected="option.tone === emojiPreferences.tone" :class="{ on: option.tone === emojiPreferences.tone }" :title="t(option.label)" :aria-label="t(option.label)" @click="chooseTone(option.tone)">{{ option.hand }}</button>
                </div>
            </div>
        </div>
        <div class="body">
            <nav class="rail" :aria-label="t('Emoji categories')">
                <button v-for="section in sections" :key="section.key" type="button" :class="{ on: !results && currentSection?.key === section.key }" :title="t(section.name)" :aria-label="t(section.name)" @click="showSection(section.key)">{{ section.icon }}</button>
            </nav>
            <div class="list">
                <p v-if="currentSection && scrollTop > 0" class="heading pinned">{{ t(currentSection.name) }}</p>
                <div ref="scroller" class="groups" @scroll.passive="onScroll" @click="onGridClick" @mouseover="onGridPoint" @focusin="onGridPoint">
                    <div class="space" :style="{ height: `${layout.height}px` }">
                        <template v-for="line in visibleLines" :key="line.id">
                            <p v-if="line.kind === 'heading'" class="heading" :style="{ top: `${line.top}px` }">{{ t(line.section.name) }}</p>
                            <div v-else class="row" :data-section="line.section.key" :style="{ top: `${line.top}px` }">
                                <button v-for="(entry, offset) in line.entries" :key="entry.emoji" type="button" :data-index="line.start + offset" :aria-label="entry.name">
                                    <EmojiGlyph v-if="isCustom(entry)" :emoji="entry.emoji" />
                                </button>
                                <EmojiRowArt :glyphs="line.glyphs" :cell-width="CELL_WIDTH" :height="ROW_HEIGHT" />
                            </div>
                        </template>
                    </div>
                    <p v-if="results && !results.length" class="none">{{ t("No emoji found") }}</p>
                </div>
            </div>
        </div>
        <div class="preview" aria-live="polite">
            <template v-if="hovered">
                <span class="preview-emoji"><EmojiGlyph :emoji="previewEmoji" /></span>
                <span class="preview-text"><strong>{{ codeOf(hovered) }}</strong><small>{{ hovered.name }}</small></span>
            </template>
            <span v-else class="preview-hint">{{ t("Point at an emoji to see its name") }}</span>
        </div>
    </div>
</template>

<style scoped>
.picker {
    width: 388px;
    height: 420px;
    display: flex;
    flex-direction: column;
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.18);
    overflow: hidden;
}

.top {
    display: flex;
    gap: 8px;
    align-items: center;
    padding: 10px 10px 8px;
    border-bottom: 1px solid var(--chat-line);
}

.filter {
    flex: 1;
    min-width: 0;
    border: 1px solid var(--chat-line-strong);
    border-radius: 8px;
    padding: 7px 10px;
    font-size: 13px;
    background: var(--surface-soft);
    color: var(--chat-text);
    outline: none;
}

.filter:focus {
    border-color: var(--desk-accent);
}

.tone {
    position: relative;
}

.tone-button,
.tone-menu button {
    width: 32px;
    height: 32px;
    padding: 0;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    font-size: 19px;
    line-height: 1;
    display: grid;
    place-items: center;
    cursor: pointer;
}

.tone-button:hover,
.tone-button[aria-expanded="true"] {
    background: var(--surface-soft);
    border-color: var(--chat-line-strong);
}

.tone-menu {
    position: absolute;
    top: calc(100% + 4px);
    right: 0;
    z-index: 3;
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 4px;
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.18);
}

.tone-menu button:hover {
    background: var(--surface-soft);
}

.tone-menu button.on {
    border-color: var(--desk-accent);
}

.body {
    flex: 1;
    min-height: 0;
    display: flex;
}

.rail {
    flex: none;
    width: 44px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    padding: 6px 0;
    border-right: 1px solid var(--chat-line);
    background: var(--surface-soft);
    overflow-y: auto;
}

.rail button {
    width: 32px;
    height: 32px;
    padding: 0;
    border: 0;
    border-radius: 8px;
    background: transparent;
    font-size: 17px;
    line-height: 1;
    display: grid;
    place-items: center;
    filter: grayscale(1);
    opacity: 0.55;
    transition: filter 0.15s, opacity 0.15s, background 0.15s;
    cursor: pointer;
}

.rail button:hover,
.rail button.on {
    filter: none;
    opacity: 1;
}

.rail button.on {
    background: var(--surface);
    box-shadow: inset 0 0 0 1px var(--chat-line-strong);
}

.list {
    position: relative;
    flex: 1;
    min-width: 0;
}

.groups {
    position: absolute;
    inset: 0;
    overflow-x: hidden;
    overflow-y: auto;
    padding: 0 6px;
}

.space {
    position: relative;
    width: 320px;
    margin: 0 auto;
}

.heading {
    position: absolute;
    left: 0;
    right: 0;
    height: 28px;
    margin: 0;
    padding: 9px 4px 0;
    box-sizing: border-box;
    font-size: 11px;
    font-weight: 700;
    color: var(--chat-muted);
}

.heading.pinned {
    top: 0;
    left: 6px;
    right: 14px;
    z-index: 2;
    background: var(--surface);
}

.row {
    position: absolute;
    left: 0;
    width: 320px;
    height: 38px;
    display: flex;
}

.row button {
    flex: none;
    width: 40px;
    height: 38px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    cursor: pointer;
}

.row .custom-emoji {
    width: 24px;
    height: 24px;
    vertical-align: middle;
}

.row button:hover,
.row button:focus-visible {
    background: var(--surface-soft);
    outline: none;
}

.row button:active {
    background: var(--chat-line-strong);
}

.none {
    margin: 16px 4px;
    font-size: 13px;
    color: var(--chat-muted);
}

.preview {
    flex: none;
    height: 48px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 12px;
    border-top: 1px solid var(--chat-line);
    background: var(--surface-soft);
    contain: strict;
}

.preview-emoji {
    width: 28px;
    font-size: 26px;
    line-height: 1;
}

.preview-text {
    min-width: 0;
    display: flex;
    flex-direction: column;
    line-height: 1.25;
}

.preview-text strong {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 13px;
    color: var(--chat-text);
}

.preview-text small,
.preview-hint {
    font-size: 11.5px;
    color: var(--chat-muted);
}
</style>

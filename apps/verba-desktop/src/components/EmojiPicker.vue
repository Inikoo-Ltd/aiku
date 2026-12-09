<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef } from "vue"
import { phrase, t } from "../i18n"
import { EMOJI_GROUPS, findEmoji, loadEmoji, loadedEmoji, lookUpEmoji, withTone, type EmojiEntry } from "../state/emojiData"
import { SKIN_TONES, emojiPreferences, loadEmojiPreferences, rememberEmoji, setSkinTone } from "../state/emojiPreferences"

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

type Section = { key: string, name: string, icon: string, entries: EmojiEntry[] }

const entries = shallowRef<EmojiEntry[]>(loadedEmoji())
const filter = ref("")
const scroller = ref<HTMLElement | null>(null)
const activeKey = ref("recent")
const hovered = shallowRef<EmojiEntry | null>(null)
const renderedCount = ref(2)
let growFrame = 0
let scrollFrame = 0

function growSections() {
    growFrame = requestAnimationFrame(() => {
        renderedCount.value += 1
        if (renderedCount.value < sections.value.length) {
            growSections()
        }
    })
}

onBeforeUnmount(() => {
    cancelAnimationFrame(growFrame)
    cancelAnimationFrame(scrollFrame)
})
const isToneOpen = ref(false)

onMounted(async () => {
    void loadEmojiPreferences()
    if (!entries.value.length) {
        entries.value = await loadEmoji().catch(() => [])
    }
    growSections()
})

const entriesOf = (emojis: string[]) => emojis.flatMap((emoji) => {
    const found = lookUpEmoji(emoji)
    return found ? [found.entry] : []
})

const sections = computed<Section[]>(() => {
    if (!entries.value.length) {
        return []
    }
    const recent = entriesOf(emojiPreferences.recent)
    return [
        recent.length
            ? { key: "recent", name: phrase("Recently used"), icon: "🕘", entries: recent }
            : { key: "recent", name: phrase("Often used"), icon: "🕘", entries: entriesOf(OFTEN_USED) },
        ...EMOJI_GROUPS.map((group) => ({ key: String(group.id), name: GROUP_LABELS[group.id], icon: group.icon, entries: entries.value.filter((entry) => entry.group === group.id) })),
    ].filter((section) => section.entries.length)
})

const results = computed(() => {
    const text = filter.value.trim()
    if (!text) {
        return null
    }
    if (/^[\p{L}\p{N}:_+ -]+$/u.test(text)) {
        return findEmoji(entries.value, text, 160)
    }
    const found = lookUpEmoji(text)
    return found ? [found.entry] : []
})

const visibleSections = computed<Section[]>(() => (results.value ? [{ key: "results", name: phrase("Results"), icon: "", entries: results.value }] : sections.value.slice(0, renderedCount.value)))

function entryAt(event: Event): EmojiEntry | null {
    const button = (event.target as HTMLElement | null)?.closest<HTMLElement>("[data-index]")
    const key = button?.closest<HTMLElement>("[data-section]")?.dataset.section
    const section = visibleSections.value.find((candidate) => candidate.key === key)
    return section?.entries[Number(button?.dataset.index)] ?? null
}

function onGridClick(event: Event) {
    const entry = entryAt(event)
    if (entry) {
        pick(entry)
    }
}

function onGridPoint(event: Event) {
    const entry = entryAt(event)
    if (entry && entry !== hovered.value) {
        hovered.value = entry
    }
}

const currentTone = computed(() => SKIN_TONES[emojiPreferences.tone] ?? SKIN_TONES[0])
const shown = (entry: EmojiEntry) => withTone(entry, emojiPreferences.tone)
const codeOf = (entry: EmojiEntry) => (entry.codes[0] ? `:${entry.codes[0]}:` : entry.name)

function pick(entry: EmojiEntry) {
    const emoji = shown(entry)
    rememberEmoji(emoji)
    emit("pick", emoji)
}

function chooseTone(tone: number) {
    setSkinTone(tone)
    isToneOpen.value = false
}

async function showSection(key: string) {
    filter.value = ""
    renderedCount.value = sections.value.length
    await nextTick()
    const target = scroller.value?.querySelector<HTMLElement>(`[data-section="${key}"]`)
    if (scroller.value && target) {
        scroller.value.scrollTop = target.offsetTop
        activeKey.value = key
    }
}

function onScroll() {
    cancelAnimationFrame(scrollFrame)
    scrollFrame = requestAnimationFrame(markActiveSection)
}

function markActiveSection() {
    const box = scroller.value
    if (!box || results.value) {
        return
    }
    const top = box.scrollTop + 8
    let current = sections.value[0]?.key ?? "recent"
    box.querySelectorAll<HTMLElement>("[data-section]").forEach((section) => {
        if (section.offsetTop <= top) {
            current = section.dataset.section ?? current
        }
    })
    activeKey.value = current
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
                <button v-for="section in sections" :key="section.key" type="button" :class="{ on: !results && activeKey === section.key }" :title="t(section.name)" :aria-label="t(section.name)" @click="showSection(section.key)">{{ section.icon }}</button>
            </nav>
            <div ref="scroller" class="groups" @scroll.passive="onScroll" @click="onGridClick" @mouseover="onGridPoint" @focusin="onGridPoint">
                <section v-for="section in visibleSections" :key="section.key" v-memo="[section.entries, emojiPreferences.tone]" :data-section="section.key">
                    <p class="heading">{{ t(section.name) }}</p>
                    <div class="grid">
                        <button v-for="(entry, index) in section.entries" :key="entry.emoji" type="button" :data-index="index" :aria-label="entry.name">{{ shown(entry) }}</button>
                    </div>
                </section>
                <p v-if="results && !results.length" class="none">{{ t("No emoji found") }}</p>
            </div>
        </div>
        <div class="preview" aria-live="polite">
            <template v-if="hovered">
                <span class="preview-emoji">{{ shown(hovered) }}</span>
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
    z-index: 2;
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

.groups {
    position: relative;
    flex: 1;
    min-width: 0;
    overflow-x: hidden;
    overflow-y: auto;
    padding: 0 6px 6px;
}

section {
    content-visibility: auto;
    contain-intrinsic-size: auto 300px;
}

.heading {
    position: sticky;
    top: 0;
    z-index: 1;
    margin: 0;
    padding: 8px 4px 4px;
    background: var(--surface);
    font-size: 11px;
    font-weight: 700;
    color: var(--chat-muted);
}

.none {
    margin: 16px 4px;
    font-size: 13px;
    color: var(--chat-muted);
}

.grid {
    display: grid;
    grid-template-columns: repeat(8, minmax(0, 1fr));
}

.grid button {
    min-width: 0;
    padding: 0;
    border: 0;
    background: transparent;
    font-size: 22px;
    line-height: 1;
    height: 38px;
    border-radius: 6px;
    display: grid;
    place-items: center;
    transition: background 0.1s, transform 0.1s;
    cursor: pointer;
}

.grid button:active {
    transform: scale(0.9);
}

.grid button:hover,
.grid button:focus-visible {
    background: var(--surface-soft);
    outline: none;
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
}

.preview-emoji {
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

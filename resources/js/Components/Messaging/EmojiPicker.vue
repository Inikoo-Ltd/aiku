<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from "vue"
import { usePage } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { prefillGlyphs } from "@/Composables/emojiAtlas"
import { EMOJI_GROUPS, findEmoji, loadEmoji, loadedEmoji, lookUpEmoji, withTone, type EmojiEntry } from "@/Composables/emojiCatalogue"
import { SKIN_TONES, emojiPreferences, readEmojiPreferences, rememberEmoji, setSkinTone } from "@/Composables/useEmojiPreferences"
import { addCustomEmoji, customEmoji, customEmojiName, loadCustomEmoji, mayRemoveCustomEmoji, pickableCustomEmoji, removeCustomEmoji, type CustomEmoji } from "@/Composables/useCustomEmoji"
import EmojiRowArt from "@/Components/Messaging/EmojiRowArt.vue"

const props = defineProps<{
    /** Verba only: offers the custom emoji. Customer chat, WhatsApp and statuses leave it off, as they cannot show them. */
    withCustom?: boolean
    /** In a Slack conversation: only Slack's own custom emoji, and no adding (Slack would show a Verba one as text). */
    slackOnly?: boolean
}>()

const emit = defineEmits<{
    pick: [emoji: string]
}>()

const OFTEN_USED = ["✅", "👀", "🙌", "👍", "👎", "🙏", "❤️", "😂", "🎉", "🔥", "💯", "👏", "😊", "🤔", "😅", "😮"]
const COLUMNS = 8
const ROW_HEIGHT = 38
const HEADING_HEIGHT = 28
const OVERSCAN = 160
const PREVIEW_DELAY_MS = 120

type Item = EmojiEntry | CustomEmoji
type Section = { key: string, name: string, icon: string, entries: Item[] }
type Line =
    | { kind: "heading", id: string, top: number, section: Section }
    | { kind: "row", id: string, top: number, section: Section, start: number, entries: Item[], glyphs: string[] }

const isCustom = (item: Item): item is CustomEmoji => "url" in item
const keyOf = (item: Item) => (isCustom(item) ? `:${item.name}:` : item.emoji)

const page = usePage()
const myId = computed<number | null>(() => (page.props as any).auth?.user?.id ?? null)

const entries = shallowRef<EmojiEntry[]>(loadedEmoji())
const filter = ref("")
const scroller = ref<HTMLElement | null>(null)
const scrollTop = ref(0)
const viewHeight = ref(300)
const listWidth = ref(320)
const hovered = shallowRef<Item | null>(null)
const previewEmoji = ref("")
const isToneOpen = ref(false)
let scrollFrame = 0
let previewTimer: ReturnType<typeof setTimeout> | undefined
let resizeObserver: ResizeObserver | null = null

const cellWidth = computed(() => Math.max(32, Math.min(40, Math.floor(listWidth.value / COLUMNS))))

function measure() {
    viewHeight.value = scroller.value?.clientHeight ?? viewHeight.value
    listWidth.value = (scroller.value?.clientWidth ?? listWidth.value + 12) - 12
}

onMounted(async () => {
    readEmojiPreferences()
    measure()
    if (scroller.value && "ResizeObserver" in window) {
        resizeObserver = new ResizeObserver(measure)
        resizeObserver.observe(scroller.value)
    }
    if (props.withCustom) {
        void loadCustomEmoji()
    }
    if (!entries.value.length) {
        entries.value = await loadEmoji().catch(() => [])
    }
})

onBeforeUnmount(() => {
    cancelAnimationFrame(scrollFrame)
    clearTimeout(previewTimer)
    resizeObserver?.disconnect()
})

const customs = computed(() => (props.withCustom ? pickableCustomEmoji(!!props.slackOnly) : []))
const customByName = computed(() => new Map(customs.value.map((emoji) => [emoji.name, emoji])))

const entriesOf = (emojis: string[]) => emojis.flatMap((emoji): Item[] => {
    const name = customEmojiName(emoji)
    if (name !== null) {
        const custom = customByName.value.get(name)
        return custom ? [custom] : []
    }
    const found = lookUpEmoji(emoji)
    return found ? [found.entry] : []
})

const shown = (entry: EmojiEntry) => withTone(entry, emojiPreferences.tone)
const glyphOf = (item: Item) => (isCustom(item) ? "" : shown(item))

const sections = computed<Section[]>(() => {
    if (!entries.value.length) {
        return []
    }
    const recent = entriesOf(emojiPreferences.recent)
    return [
        recent.length
            ? { key: "recent", name: "Recently used", icon: "🕘", entries: recent }
            : { key: "recent", name: "Often used", icon: "🕘", entries: entriesOf(OFTEN_USED) },
        { key: "custom", name: "Custom", icon: "✨", entries: customs.value },
        ...EMOJI_GROUPS.map((group) => ({ key: String(group.id), name: group.label, icon: group.icon, entries: entries.value.filter((entry) => entry.group === group.id) })),
    ].filter((section) => section.entries.length)
})

const findCustom = (text: string): CustomEmoji[] => {
    const wanted = text.toLowerCase().replace(/:/g, "").trim().replace(/\s+/g, "_")
    if (!wanted) {
        return []
    }
    const starting = customs.value.filter((emoji) => emoji.name.startsWith(wanted))
    return [...starting, ...customs.value.filter((emoji) => !emoji.name.startsWith(wanted) && emoji.name.includes(wanted))].slice(0, 80)
}

const results = computed<Item[] | null>(() => {
    const text = filter.value.trim()
    if (!text) {
        return null
    }
    if (/^[\p{L}\p{N}:_+ -]+$/u.test(text)) {
        return [...findEmoji(entries.value, text, 160), ...findCustom(text)]
    }
    const found = lookUpEmoji(text)
    return found ? [found.entry] : []
})

const listedSections = computed<Section[]>(() => (results.value ? [{ key: "results", name: "Results", icon: "", entries: results.value }] : sections.value))

const layout = computed(() => {
    const lines: Line[] = []
    let top = 0
    for (const section of listedSections.value) {
        lines.push({ kind: "heading", id: `${section.key}-heading`, top, section })
        top += HEADING_HEIGHT
        for (let start = 0; start < section.entries.length; start += COLUMNS) {
            const rowEntries = section.entries.slice(start, start + COLUMNS)
            lines.push({ kind: "row", id: `${section.key}-${start}`, top, section, start, entries: rowEntries, glyphs: rowEntries.map(glyphOf) })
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
        prefillGlyphs(layout.value.lines.flatMap((line) => (line.kind === "row" ? line.glyphs.filter(Boolean) : [])))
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
const codeOf = (item: Item) => (isCustom(item) ? `:${item.name}:` : item.codes[0] ? `:${item.codes[0]}:` : item.name)
const describe = (item: Item) => (isCustom(item) ? (item.slack ? ctrans("Custom emoji from Slack") : ctrans("Made in Verba, not shown in Slack")) : item.name)

function entryAt(event: Event): Item | null {
    const button = (event.target as HTMLElement | null)?.closest<HTMLElement>("[data-index]")
    const key = button?.closest<HTMLElement>("[data-section]")?.dataset.section
    const section = listedSections.value.find((candidate) => candidate.key === key)
    return section?.entries[Number(button?.dataset.index)] ?? null
}

function pick(item: Item) {
    const emoji = isCustom(item) ? `:${item.name}:` : shown(item)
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
    isRemoveAsked.value = false
    clearTimeout(previewTimer)
    previewTimer = setTimeout(() => (previewEmoji.value = hovered.value && !isCustom(hovered.value) ? shown(hovered.value) : ""), PREVIEW_DELAY_MS)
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
    })
}

function onEscape(event: KeyboardEvent) {
    if (isToneOpen.value) {
        event.stopPropagation()
        isToneOpen.value = false
    } else if (isAdding.value) {
        event.stopPropagation()
        closeAdd()
    }
}

const canAdd = computed(() => !!props.withCustom && !props.slackOnly && customEmoji.canAdd)
const hoveredRemovable = computed(() => (hovered.value && isCustom(hovered.value) && mayRemoveCustomEmoji(hovered.value, myId.value) ? hovered.value : null))
const isRemoveAsked = ref(false)
const isRemoving = ref(false)
const removeError = ref("")

async function confirmRemove() {
    const emoji = hoveredRemovable.value
    if (!emoji || isRemoving.value) {
        return
    }
    isRemoving.value = true
    removeError.value = ""
    try {
        await removeCustomEmoji(emoji.name)
        hovered.value = null
        isRemoveAsked.value = false
    } catch {
        removeError.value = ctrans("Could not remove it. Try again.")
    } finally {
        isRemoving.value = false
    }
}

const isAdding = ref(false)
const newName = ref("")
const newImage = ref<File | null>(null)
const newImageUrl = ref("")
const addErrors = ref<{ name?: string, image?: string, other?: string }>({})
const isSaving = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const nameInput = ref<HTMLInputElement | null>(null)

watch(newName, () => {
    if (addErrors.value.name) {
        addErrors.value = { ...addErrors.value, name: undefined }
    }
})

const cleanName = computed(() => newName.value.trim().toLowerCase().replace(/:/g, "").replace(/\s+/g, "_"))

async function openAdd() {
    isAdding.value = true
    newName.value = filter.value.trim().toLowerCase().replace(/[^a-z0-9_-]+/g, "_").replace(/^_+|_+$/g, "")
    addErrors.value = {}
    await nextTick()
    nameInput.value?.focus()
}

function closeAdd() {
    isAdding.value = false
    newImage.value = null
    if (newImageUrl.value) {
        URL.revokeObjectURL(newImageUrl.value)
    }
    newImageUrl.value = ""
    addErrors.value = {}
}

function onImageChosen(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null
    if (newImageUrl.value) {
        URL.revokeObjectURL(newImageUrl.value)
    }
    newImage.value = file
    newImageUrl.value = file ? URL.createObjectURL(file) : ""
    addErrors.value = { ...addErrors.value, image: undefined }
    if (file && !cleanName.value) {
        newName.value = file.name.replace(/\.[^.]+$/, "").toLowerCase().replace(/[^a-z0-9_-]+/g, "_").replace(/^_+|_+$/g, "").slice(0, 64)
    }
}

async function saveNew() {
    const errors: typeof addErrors.value = {}
    if (!cleanName.value) {
        errors.name = ctrans("Give it a name.")
    } else if (!/^(?=[a-z0-9_-]*[a-z])[a-z0-9][a-z0-9_-]{0,63}$/.test(cleanName.value)) {
        errors.name = ctrans("Use lowercase letters, numbers, - and _ only (up to 64), with at least one letter.")
    }
    if (!newImage.value) {
        errors.image = ctrans("Choose an image.")
    }
    addErrors.value = errors
    if (errors.name || errors.image || isSaving.value) {
        return
    }
    isSaving.value = true
    try {
        const name = cleanName.value
        await addCustomEmoji(name, newImage.value as File)
        closeAdd()
        filter.value = name
    } catch (error: any) {
        const fields = error?.response?.data?.errors ?? {}
        addErrors.value = {
            name: fields.name?.[0],
            image: fields.image?.[0],
            other: !fields.name && !fields.image ? (error?.response?.status === 429 ? ctrans("Too many at once. Wait a minute and try again.") : ctrans("Could not add it. Try again.")) : undefined,
        }
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <div class="emoji-picker" role="dialog" :aria-label="ctrans('Emoji')" @keydown.esc="onEscape">
        <form v-if="isAdding" class="add" @submit.prevent="saveNew">
            <p class="add-title">{{ ctrans("Add a custom emoji") }}</p>
            <p class="add-note">{{ ctrans("Everyone in Verba can use it. Slack does not show it.") }}</p>
            <div class="add-image">
                <button type="button" class="add-drop" :aria-label="ctrans('Choose an image')" @click="fileInput?.click()">
                    <img v-if="newImageUrl" :src="newImageUrl" alt="" class="add-preview">
                    <span v-else class="add-drop-text">{{ ctrans("Choose an image") }}</span>
                </button>
                <div class="add-image-text">
                    <button type="button" class="add-link" @click="fileInput?.click()">{{ newImage ? ctrans("Choose another") : ctrans("Choose an image") }}</button>
                    <small>{{ ctrans("Square works best. PNG, GIF, JPG or WebP, up to 2 MB.") }}</small>
                </div>
                <input ref="fileInput" type="file" accept="image/png,image/gif,image/jpeg,image/webp" class="hidden" @change="onImageChosen">
            </div>
            <p v-if="addErrors.image" class="add-error">{{ addErrors.image }}</p>
            <label class="add-label" for="custom-emoji-name">{{ ctrans("Name") }}</label>
            <div class="add-name">
                <span aria-hidden="true">:</span>
                <input id="custom-emoji-name" ref="nameInput" v-model="newName" class="filter" maxlength="66" autocomplete="off" spellcheck="false" placeholder="party_parrot">
                <span aria-hidden="true">:</span>
            </div>
            <p v-if="addErrors.name" class="add-error">{{ addErrors.name }}</p>
            <p v-if="addErrors.other" class="add-error">{{ addErrors.other }}</p>
            <div class="add-actions">
                <button type="button" class="add-button" @click="closeAdd">{{ ctrans("Cancel") }}</button>
                <button type="submit" class="add-button primary" :disabled="isSaving">{{ isSaving ? ctrans("Adding…") : ctrans("Add") }}</button>
            </div>
        </form>
        <template v-else>
        <div class="top">
            <input v-model="filter" class="filter" :placeholder="ctrans('Find an emoji')" :aria-label="ctrans('Find an emoji')">
            <div class="tone">
                <button type="button" class="tone-button" :title="ctrans('Skin tone: :name', { name: ctrans(currentTone.label) })" :aria-label="ctrans('Skin tone: :name', { name: ctrans(currentTone.label) })" :aria-expanded="isToneOpen" @click="isToneOpen = !isToneOpen">{{ currentTone.hand }}</button>
                <div v-if="isToneOpen" class="tone-menu" role="listbox" :aria-label="ctrans('Skin tone')">
                    <button v-for="option in SKIN_TONES" :key="option.tone" type="button" role="option" :aria-selected="option.tone === emojiPreferences.tone" :class="{ on: option.tone === emojiPreferences.tone }" :title="ctrans(option.label)" :aria-label="ctrans(option.label)" @click="chooseTone(option.tone)">{{ option.hand }}</button>
                </div>
            </div>
        </div>
        <div class="body">
            <nav class="rail" :aria-label="ctrans('Emoji categories')">
                <button v-for="section in sections" :key="section.key" type="button" :class="{ on: !results && currentSection?.key === section.key }" :title="ctrans(section.name)" :aria-label="ctrans(section.name)" @click="showSection(section.key)">{{ section.icon }}</button>
            </nav>
            <div class="list">
                <p v-if="currentSection && scrollTop > 0" class="heading pinned">{{ ctrans(currentSection.name) }}</p>
                <div ref="scroller" class="groups" @scroll.passive="onScroll" @click="onGridClick" @mouseover="onGridPoint" @focusin="onGridPoint">
                    <div class="space" :style="{ height: `${layout.height}px`, width: `${cellWidth * COLUMNS}px` }">
                        <template v-for="line in visibleLines" :key="line.id">
                            <p v-if="line.kind === 'heading'" class="heading" :style="{ top: `${line.top}px` }">{{ ctrans(line.section.name) }}</p>
                            <div v-else class="row" :data-section="line.section.key" :style="{ top: `${line.top}px` }">
                                <button v-for="(entry, offset) in line.entries" :key="keyOf(entry)" type="button" :data-index="line.start + offset" :aria-label="isCustom(entry) ? codeOf(entry) : entry.name" :style="{ width: `${cellWidth}px` }">
                                    <img v-if="isCustom(entry)" :src="entry.url" alt="" class="custom" loading="lazy" draggable="false">
                                </button>
                                <EmojiRowArt :glyphs="line.glyphs" :cell-width="cellWidth" :height="ROW_HEIGHT" />
                            </div>
                        </template>
                    </div>
                    <p v-if="results && !results.length" class="none">{{ ctrans("No emoji found") }}</p>
                </div>
            </div>
        </div>
        <div class="preview" aria-live="polite">
            <template v-if="hovered && isRemoveAsked && hoveredRemovable">
                <span class="preview-text"><strong>{{ ctrans("Remove :name?", { name: codeOf(hovered) }) }}</strong><small>{{ removeError || ctrans("Messages that already use it keep it.") }}</small></span>
                <span class="preview-actions">
                    <button type="button" class="add-button" @click="isRemoveAsked = false">{{ ctrans("Keep") }}</button>
                    <button type="button" class="add-button primary" :disabled="isRemoving" @click="confirmRemove">{{ ctrans("Remove") }}</button>
                </span>
            </template>
            <template v-else-if="hovered">
                <img v-if="isCustom(hovered)" :src="hovered.url" alt="" class="preview-custom">
                <span v-else class="preview-emoji">{{ previewEmoji }}</span>
                <span class="preview-text"><strong>{{ codeOf(hovered) }}</strong><small>{{ describe(hovered) }}</small></span>
                <button v-if="hoveredRemovable" type="button" class="add-link preview-end" @click="isRemoveAsked = true">{{ ctrans("Remove") }}</button>
                <button v-else-if="canAdd" type="button" class="add-link preview-end" @click="openAdd">{{ ctrans("Add emoji") }}</button>
            </template>
            <template v-else>
                <span class="preview-hint">{{ ctrans("Point at an emoji to see its name") }}</span>
                <button v-if="canAdd" type="button" class="add-link preview-end" @click="openAdd">{{ ctrans("Add emoji") }}</button>
            </template>
        </div>
        </template>
    </div>
</template>

<style scoped>
.emoji-picker {
    width: 388px;
    max-width: calc(100vw - 2rem);
    height: min(420px, 65vh);
    display: flex;
    flex-direction: column;
    background: var(--tone-canvas, #ffffff);
    border: 1px solid var(--tone-line, #e5e7eb);
    border-radius: 12px;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.18);
    overflow: hidden;
    color: var(--tone-ink, #111827);
}

.top {
    display: flex;
    gap: 8px;
    align-items: center;
    padding: 10px 10px 8px;
    border-bottom: 1px solid var(--tone-fill, #f3f4f6);
}

.filter {
    flex: 1;
    min-width: 0;
    border: 1px solid var(--tone-line, #e5e7eb);
    border-radius: 8px;
    padding: 6px 10px;
    font-size: 13px;
    background: var(--tone-subtle, #f9fafb);
    outline: none;
}

.filter:focus {
    border-color: var(--app-accent, #4f46e5);
    box-shadow: 0 0 0 1px var(--app-accent, #4f46e5);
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
    background: var(--tone-fill, #f3f4f6);
    border-color: var(--tone-line, #e5e7eb);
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
    background: var(--tone-canvas, #ffffff);
    border: 1px solid var(--tone-line, #e5e7eb);
    border-radius: 10px;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.18);
}

.tone-menu button:hover {
    background: var(--tone-fill, #f3f4f6);
}

.tone-menu button.on {
    border-color: var(--app-accent, #4f46e5);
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
    border-right: 1px solid var(--tone-fill, #f3f4f6);
    background: var(--tone-subtle, #f9fafb);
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
    background: var(--app-accent-soft, #eef2ff);
    box-shadow: inset 0 0 0 1px var(--app-accent-muted, #c7d2fe);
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
    font-weight: 600;
    color: var(--tone-ink-soft, #6b7280);
}

.heading.pinned {
    top: 0;
    left: 6px;
    right: 14px;
    z-index: 2;
    background: var(--tone-canvas, #ffffff);
}

.row {
    position: absolute;
    left: 0;
    height: 38px;
    display: flex;
}

.row button {
    flex: none;
    height: 38px;
    padding: 0;
    border: 0;
    border-radius: 6px;
    background: transparent;
    cursor: pointer;
}

.row button:hover,
.row button:focus-visible {
    background: var(--tone-fill, #f3f4f6);
    outline: none;
}

.row button:active {
    background: var(--tone-fill-strong, #e5e7eb);
}

.none {
    margin: 16px 4px;
    font-size: 13px;
    color: var(--tone-ink-soft, #6b7280);
}

.preview {
    flex: none;
    height: 48px;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 12px;
    border-top: 1px solid var(--tone-fill, #f3f4f6);
    background: var(--tone-subtle, #f9fafb);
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
    font-weight: 600;
}

.preview-text small,
.preview-hint {
    font-size: 11.5px;
    color: var(--tone-ink-soft, #6b7280);
}

.row button .custom {
    display: block;
    width: 22px;
    height: 22px;
    margin: 0 auto;
    object-fit: contain;
    pointer-events: none;
}

.preview-custom {
    width: 28px;
    height: 28px;
    object-fit: contain;
}

.preview-end,
.preview-actions {
    margin-left: auto;
    flex: none;
}

.preview-actions {
    display: flex;
    gap: 6px;
}

.add-link {
    border: 0;
    padding: 0;
    background: transparent;
    font-size: 12.5px;
    color: var(--tone-ink-body, #374151);
    text-decoration: underline;
    text-underline-offset: 2px;
    cursor: pointer;
}

.add-link:hover {
    color: var(--tone-ink, #111827);
}

.add {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 12px 14px;
    overflow-y: auto;
}

.add-title {
    margin: 0;
    font-size: 15px;
    font-weight: 700;
}

.add-note {
    margin: 0 0 6px;
    font-size: 12px;
    color: var(--tone-ink-soft, #6b7280);
}

.add-image {
    display: flex;
    gap: 12px;
    align-items: center;
}

.add-drop {
    flex: none;
    width: 64px;
    height: 64px;
    display: grid;
    place-items: center;
    border: 1px dashed var(--tone-line-strong, #d1d5db);
    border-radius: 10px;
    background: var(--tone-subtle, #f9fafb);
    cursor: pointer;
}

.add-drop:hover {
    border-color: #9ca3af;
}

.add-drop-text {
    font-size: 11px;
    color: var(--tone-ink-soft, #6b7280);
    line-height: 1.2;
}

.add-preview {
    width: 40px;
    height: 40px;
    object-fit: contain;
}

.add-image-text {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 2px;
}

.add-image-text small {
    font-size: 11.5px;
    color: var(--tone-ink-soft, #6b7280);
}

.add-label {
    margin-top: 6px;
    font-size: 12px;
    font-weight: 600;
    color: var(--tone-ink-body, #374151);
}

.add-name {
    display: flex;
    align-items: center;
    gap: 4px;
    color: var(--tone-ink-soft, #6b7280);
}

.add-error {
    margin: 0;
    font-size: 12px;
    color: theme('textColor.red.700');
}

.add-actions {
    margin-top: auto;
    padding-top: 10px;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}

.add-button {
    border: 1px solid var(--tone-line-strong, #d1d5db);
    border-radius: 6px;
    padding: 4px 12px;
    background: var(--tone-canvas, #ffffff);
    font-size: 13px;
    color: var(--tone-ink-body, #374151);
    cursor: pointer;
}

.add-button:hover {
    background: var(--tone-fill, #f3f4f6);
}

.add-button.primary {
    border-color: #374151;
    background: #374151;
    color: #ffffff;
}

.add-button.primary:hover {
    background: #1f2937;
}

.add-button:disabled {
    opacity: 0.6;
    cursor: default;
}
</style>

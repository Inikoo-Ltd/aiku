<script setup lang="ts">
import { computed, onMounted, ref } from "vue"
import { phrase, t } from "../i18n"
import { EMOJI_GROUPS, findEmoji, loadEmoji, loadedEmoji, type EmojiEntry } from "../state/emojiData"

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

const entries = ref<EmojiEntry[]>(loadedEmoji())
const filter = ref("")

onMounted(async () => {
    if (!entries.value.length) {
        entries.value = await loadEmoji().catch(() => [])
    }
})

const visibleGroups = computed(() => {
    const text = filter.value.trim()
    if (text) {
        const found = /^[\p{L}\p{N}:_+ -]+$/u.test(text) ? findEmoji(entries.value, text, 160).map((entry) => entry.emoji) : entries.value.filter((entry) => entry.emoji.includes(text)).map((entry) => entry.emoji)
        return found.length ? [{ name: phrase("Results"), emojis: found }] : []
    }
    return [
        { name: phrase("Often used"), emojis: OFTEN_USED },
        ...EMOJI_GROUPS.map((group) => ({ name: GROUP_LABELS[group.id], emojis: entries.value.filter((entry) => entry.group === group.id).map((entry) => entry.emoji) })).filter((group) => group.emojis.length),
    ]
})

const namesByEmoji = computed(() => new Map(entries.value.map((entry) => [entry.emoji, entry.name])))
const nameOf = (emoji: string) => namesByEmoji.value.get(emoji) ?? emoji
</script>

<template>
    <div class="picker" role="dialog" :aria-label="t('Emoji')" @keydown.esc.stop="emit('close')">
        <input v-model="filter" class="filter" :placeholder="t('Find an emoji')" :aria-label="t('Find an emoji')" autofocus>
        <div class="groups">
            <section v-for="group in visibleGroups" :key="group.name">
                <p>{{ t(group.name) }}</p>
                <div class="grid">
                    <button v-for="emoji in group.emojis" :key="emoji" type="button" :aria-label="nameOf(emoji)" :title="nameOf(emoji)" @click="emit('pick', emoji)">{{ emoji }}</button>
                </div>
            </section>
            <p v-if="filter.trim() && !visibleGroups.length" class="none">{{ t("No emoji found") }}</p>
        </div>
    </div>
</template>

<style scoped>
.picker {
    width: 328px;
    max-height: 380px;
    display: flex;
    flex-direction: column;
    background: var(--surface);
    border: 1px solid var(--chat-line-strong);
    border-radius: 10px;
    box-shadow: 0 12px 32px rgba(0, 0, 0, 0.18);
    padding: 8px;
    gap: 6px;
}

.filter {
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

.groups {
    overflow-x: hidden;
    overflow-y: auto;
    margin-right: -4px;
    padding-right: 4px;
}

section {
    content-visibility: auto;
    contain-intrinsic-size: auto 300px;
}

p {
    margin: 6px 2px 2px;
    font-size: 11px;
    font-weight: 700;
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
    font-size: 20px;
    line-height: 1;
    height: 34px;
    border-radius: 6px;
    display: grid;
    place-items: center;
    transition: background 0.1s, transform 0.1s;
}

.grid button:active {
    transform: scale(0.9);
}

.grid button:hover {
    background: var(--surface-soft);
}
</style>

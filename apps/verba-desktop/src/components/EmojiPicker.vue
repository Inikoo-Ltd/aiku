<script setup lang="ts">
import { computed, ref } from "vue"
import { phrase, t } from "../i18n"

const emit = defineEmits<{ pick: [emoji: string], close: [] }>()

interface EmojiGroup {
    name: string
    emojis: string[]
}

const groups: EmojiGroup[] = [
    { name: phrase("Often used"), emojis: ["✅", "👀", "🙌", "👍", "👎", "🙏", "❤️", "😂", "🎉", "🔥", "💯", "👏", "😊", "🤔", "😅", "😮"] },
    { name: phrase("Faces"), emojis: ["😀", "😃", "😄", "😁", "😆", "🥹", "🤣", "🙂", "😉", "😍", "🥰", "😘", "😋", "😎", "🤓", "🥳", "😏", "😒", "🙄", "😬", "😴", "🤒", "🤯", "😱", "😢", "😭", "😤", "😡", "🤗", "🤫", "🤐", "😐", "😑", "🫡", "🫠", "🥲"] },
    { name: phrase("Hands"), emojis: ["👋", "🤚", "✋", "🖐️", "👌", "🤌", "✌️", "🤞", "🫶", "🤝", "👊", "✊", "💪", "☝️", "👆", "👇", "👉", "👈"] },
    { name: phrase("Work"), emojis: ["📦", "🚚", "🏷️", "🧾", "📋", "📌", "📎", "🗂️", "📅", "⏰", "⏳", "📞", "💬", "📧", "💻", "🖨️", "🔧", "⚠️", "❗", "❓", "🚫", "✔️", "❌", "🆗"] },
    { name: phrase("Things"), emojis: ["☕", "🍕", "🍰", "🎂", "🎁", "🌟", "⭐", "🌈", "☀️", "🌧️", "❄️", "🌙", "🏠", "🚗", "✈️", "⚽", "🎵", "🐶", "🐱", "🌻"] },
]

const filter = ref("")
const visibleGroups = computed(() => (filter.value ? groups.map((group) => ({ ...group, emojis: group.emojis.filter((emoji) => emoji.includes(filter.value)) })).filter((group) => group.emojis.length) : groups))
</script>

<template>
    <div class="picker" role="dialog" :aria-label="t('Emoji')" @keydown.esc.stop="emit('close')">
        <input v-model="filter" class="filter" :placeholder="t('Paste or type an emoji')" :aria-label="t('Find an emoji')" autofocus>
        <div class="groups">
            <section v-for="group in visibleGroups" :key="group.name">
                <p>{{ t(group.name) }}</p>
                <div class="grid">
                    <button v-for="emoji in group.emojis" :key="emoji" type="button" :aria-label="emoji" @click="emit('pick', emoji)">{{ emoji }}</button>
                </div>
            </section>
        </div>
    </div>
</template>

<style scoped>
.picker {
    width: 328px;
    max-height: 360px;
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

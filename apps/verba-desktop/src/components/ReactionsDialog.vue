<script setup lang="ts">
import { computed, ref } from "vue"
import { t, tp } from "../i18n"
import type { ReactionGroup } from "../state/reactionPeople"
import EmojiGlyph from "./EmojiGlyph.vue"

const props = defineProps<{ groups: ReactionGroup[] }>()
const emit = defineEmits<{ close: [] }>()

const chosenKey = ref(props.groups[0]?.key ?? "")
const chosen = computed(() => props.groups.find((group) => group.key === chosenKey.value) ?? props.groups[0] ?? null)
const unnamed = computed(() => (chosen.value ? Math.max(0, chosen.value.count - chosen.value.people.length) : 0))
</script>

<template>
    <div class="dialog-backdrop" @click.self="emit('close')" @keydown.esc="emit('close')">
        <section class="dialog reactions" role="dialog" :aria-label="t('Reactions')">
            <h2>{{ t("Reactions") }}</h2>
            <div class="tabs" role="tablist">
                <button v-for="group in groups" :key="group.key" type="button" role="tab" class="tab" :class="{ chosen: group.key === chosen?.key }" :aria-selected="group.key === chosen?.key" @click="chosenKey = group.key">
                    <span class="emoji"><EmojiGlyph :emoji="group.emoji" /></span> {{ group.count }}
                </button>
            </div>
            <ul v-if="chosen" class="people">
                <li v-for="(name, index) in chosen.people" :key="index">{{ name }}</li>
                <li v-if="unnamed" class="muted-text">{{ tp(":count person not in Verba", ":count people not in Verba", unnamed) }}</li>
            </ul>
            <div class="dialog-actions">
                <button type="button" class="button" @click="emit('close')">{{ t("Close") }}</button>
            </div>
        </section>
    </div>
</template>

<style scoped>
.reactions {
    width: 340px;
}

.tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
}

.tab {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 10px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 999px;
    background: var(--surface);
    color: var(--chat-text);
    font: inherit;
    font-size: 13px;
    cursor: pointer;
}

.tab.chosen {
    border-color: var(--desk-accent);
    background: color-mix(in srgb, var(--desk-accent) 12%, var(--surface));
}

.emoji {
    font-size: 16px;
}

.people {
    list-style: none;
    margin: 0;
    padding: 0;
    max-height: 280px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 6px;
    font-size: 14px;
}
</style>

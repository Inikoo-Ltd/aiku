<script setup lang="ts">
import { computed } from "vue"
import { hintOf, type ReactionGroup } from "../state/reactionPeople"
import EmojiGlyph from "./EmojiGlyph.vue"

const props = defineProps<{ anchor: HTMLElement, group: ReactionGroup }>()

const place = computed(() => {
    const box = props.anchor.getBoundingClientRect()
    return { left: `${box.left + box.width / 2}px`, top: `${box.top - 8}px` }
})
</script>

<template>
    <Teleport to="body">
        <div class="reaction-hint" role="tooltip" :style="place">
            <span class="emoji"><EmojiGlyph :emoji="group.emoji" /></span>
            <span class="text">{{ hintOf(group) }}</span>
        </div>
    </Teleport>
</template>

<style scoped>
.reaction-hint {
    position: fixed;
    z-index: 60;
    transform: translate(-50%, -100%);
    max-width: 260px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    padding: 8px 10px;
    border-radius: 8px;
    background: #1d1c1d;
    color: #ffffff;
    font-size: 12px;
    line-height: 1.35;
    text-align: center;
    pointer-events: none;
    box-shadow: 0 6px 20px rgb(0 0 0 / 0.25);
}

.emoji {
    font-size: 26px;
    line-height: 1;
}
</style>

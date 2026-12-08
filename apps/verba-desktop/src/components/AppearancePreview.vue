<script setup lang="ts">
import { computed } from "vue"
import { phrase, t } from "../i18n"
import { session } from "../session/session"
import { avatarUrlOf } from "../state/verba"
import { chatLook, chatWallpaperStyle } from "../theme/wallpaper"
import PersonAvatar from "./PersonAvatar.vue"

const SAMPLE = [
    { mine: false, name: "Dava", colourId: 7, text: phrase("Morning! Is the Leeds order packed?"), time: "9:02" },
    { mine: true, name: "", colourId: 0, text: phrase("Yes, it went out with the 9 o'clock van."), time: "9:04" },
    { mine: false, name: "Dava", colourId: 7, text: phrase("Perfect, thanks!"), time: "9:05" },
]

const isBubbles = computed(() => chatLook.value?.style === "bubbles")
const ownOnRight = computed(() => isBubbles.value && chatLook.value?.own_side === "right")
const myName = computed(() => session.user?.name ?? t("You"))
</script>

<template>
    <figure class="preview" :aria-label="t('Preview of how Verba looks')">
        <div class="rail">
            <span class="rail-dot active" />
            <span class="rail-dot" />
            <span class="rail-dot" />
        </div>
        <div class="sidebar">
            <span class="sidebar-title" />
            <span class="row active"><i />Dava</span>
            <span class="row"><i />returns-team</span>
            <span class="row"><i />{{ t("Warehouse") }}</span>
        </div>
        <div class="chat" :style="chatWallpaperStyle">
            <div v-for="(line, index) in SAMPLE" :key="index" class="line" :class="{ bubbles: isBubbles, mine: line.mine, right: line.mine && ownOnRight }">
                <PersonAvatar v-if="!(line.mine && ownOnRight)" :name="line.mine ? myName : line.name" :url="line.mine ? avatarUrlOf(session.user?.id) : null" :colour-id="line.mine ? session.user?.id ?? 0 : line.colourId" :size="24" :radius="6" />
                <span class="body">
                    <span class="meta"><strong>{{ line.mine ? myName : line.name }}</strong> {{ line.time }}</span>
                    <span>{{ t(line.text) }}</span>
                </span>
            </div>
        </div>
    </figure>
</template>

<style scoped>
.preview {
    margin: 0;
    display: flex;
    height: 190px;
    border: 1px solid var(--chat-line-strong);
    border-radius: 12px;
    overflow: hidden;
    font-size: 12px;
    box-shadow: 0 1px 2px rgba(17, 12, 34, 0.05);
}

.rail {
    width: 34px;
    flex: none;
    background: var(--desk-rail);
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding-top: 10px;
}

.rail-dot {
    width: 18px;
    height: 18px;
    border-radius: 6px;
    background: var(--desk-chip);
}

.rail-dot.active {
    background: var(--desk-chip-strong);
}

.sidebar {
    width: 150px;
    flex: none;
    background: var(--desk-sidebar);
    color: var(--desk-text);
    display: flex;
    flex-direction: column;
    gap: 3px;
    padding: 10px 8px;
}

.sidebar-title {
    width: 70%;
    height: 10px;
    border-radius: 4px;
    background: var(--desk-chip-strong);
    margin: 0 4px 8px;
}

.row {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 4px 6px;
    border-radius: 6px;
    white-space: nowrap;
    overflow: hidden;
}

.row i {
    width: 10px;
    height: 10px;
    border-radius: 3px;
    background: var(--desk-chip-strong);
    flex: none;
}

.row.active {
    background: var(--desk-active);
    color: var(--desk-active-text);
    font-weight: 700;
}

.chat {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    gap: 6px;
    padding: 10px 14px;
    color: var(--chat-text);
    transition: background 0.2s;
}

.line {
    display: flex;
    gap: 8px;
    align-items: flex-start;
}

.line.right {
    flex-direction: row-reverse;
}

.body {
    display: flex;
    flex-direction: column;
    min-width: 0;
}

.meta {
    color: var(--chat-faint);
    font-size: 10px;
}

.meta strong {
    color: var(--chat-text);
    font-size: 11px;
}

.line.bubbles .body {
    max-width: 75%;
    padding: 5px 9px;
    border-radius: 10px;
    background: var(--surface);
    box-shadow: 0 1px 1px rgba(17, 12, 34, 0.06), 0 0 0 1px rgba(17, 12, 34, 0.04);
}

.line.bubbles.mine .body {
    background: var(--own-bubble, var(--desk-own-bubble));
    color: var(--own-bubble-text, inherit);
}

.line.bubbles.mine .meta,
.line.bubbles.mine .meta strong {
    color: inherit;
}

.line.bubbles.mine .meta {
    opacity: 0.7;
}
</style>

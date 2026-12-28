<script setup lang="ts">
import { listen } from "@tauri-apps/api/event"
import { onBeforeUnmount, onMounted, ref } from "vue"
import { freeArea, leaveNotes, openNotes, placeNotes, type Area } from "../desktop/notesView"

const LOOK_EVERY_MS = 250

const host = ref<HTMLElement | null>(null)
let shown: Area | null = null
let isOpen = false
let clock: ReturnType<typeof setInterval> | undefined
let stopListening: (() => void) | undefined
const watcher = new MutationObserver(() => place())

function place() {
    if (!host.value || !isOpen) {
        return
    }
    const next = freeArea(host.value)
    if (JSON.stringify(next) !== JSON.stringify(shown)) {
        const takesFocus = !next !== !shown
        shown = next
        void placeNotes(next, takesFocus)
    }
}

function pressShortcut(key: string) {
    window.dispatchEvent(new KeyboardEvent("keydown", { key, ctrlKey: true, bubbles: true }))
}

onMounted(async () => {
    const rect = host.value!.getBoundingClientRect()
    shown = freeArea(host.value!)
    clock = setInterval(place, LOOK_EVERY_MS)
    window.addEventListener("resize", place)
    watcher.observe(document.body, { childList: true, subtree: true })
    if (rect.width) {
        await openNotes(shown ?? { x: -10, y: 0, width: 1, height: 1, zoom: 1 })
        if (!host.value) {
            void leaveNotes()
            return
        }
        isOpen = true
        place()
    }
    stopListening = await listen<string>("notes:shortcut", ({ payload }) => pressShortcut(payload))
    if (!host.value) {
        stopListening()
    }
})

onBeforeUnmount(() => {
    clearInterval(clock)
    window.removeEventListener("resize", place)
    watcher.disconnect()
    stopListening?.()
    void leaveNotes()
})
</script>

<template>
    <div ref="host" class="notes-host" />
</template>

<style scoped>
.notes-host {
    flex: 1;
    min-width: 0;
    background: var(--surface);
}
</style>

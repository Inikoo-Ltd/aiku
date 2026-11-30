<script setup lang="ts">
import { onMounted, onUnmounted, ref } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faSearch } from "@far"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { hasOverlayOpen, isMac } from "@/Composables/useDeskShortcuts"

library.add(faSearch)

const props = defineProps<{ label: string; isOpen: boolean }>()
const emit = defineEmits<{ (e: "toggle"): void }>()

const button = ref<HTMLButtonElement | null>(null)

const onKeydown = (event: KeyboardEvent) => {
    const mod = isMac ? event.metaKey && !event.ctrlKey : event.ctrlKey && !event.metaKey
    if (!mod || event.shiftKey || event.altKey || event.key.toLowerCase() !== "f") return
    if (props.isOpen || !button.value?.getClientRects().length || hasOverlayOpen()) return
    event.preventDefault()
    emit("toggle")
}

onMounted(() => window.addEventListener("keydown", onKeydown))
onUnmounted(() => window.removeEventListener("keydown", onKeydown))

const keyClass = "flex h-[18px] items-center rounded px-1.5 text-xs leading-none ring-1 ring-[color:var(--vx-heat-3,#9ca3af)] bg-[var(--vx-heat-0,#f3f4f6)]"
</script>

<template>
    <button
        ref="button"
        type="button"
        class="ml-auto flex h-7 shrink-0 items-center justify-center gap-x-3 rounded-md px-3 text-[color:var(--vx-head-muted,#6b7280)] hover:bg-[var(--vx-heat-1,#e5e7eb)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--app-accent)] md:ring-1 md:ring-[color:var(--vx-heat-2,#d1d5db)]"
        :class="isOpen && 'bg-[var(--vx-heat-1,#e5e7eb)]'"
        :aria-label="label"
        :aria-expanded="isOpen"
        :aria-keyshortcuts="isMac ? 'Meta+F' : 'Control+F'"
        v-tooltip.bottom="label"
        @click="emit('toggle')">
        <FontAwesomeIcon icon="far fa-search" size="sm" fixed-width aria-hidden="true" />
        <span class="hidden items-center gap-x-1 md:flex" aria-hidden="true">
            <span :class="keyClass">{{ isMac ? "⌘" : "Ctrl" }}</span>
            <span :class="keyClass">F</span>
        </span>
    </button>
</template>

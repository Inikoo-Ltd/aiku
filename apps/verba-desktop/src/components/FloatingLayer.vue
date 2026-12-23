<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from "vue"
import { claimLayer, releaseLayer } from "../desktop/layers"

const props = defineProps<{ anchor?: HTMLElement | null, point?: { x: number, y: number } | null, above?: number }>()
const emit = defineEmits<{ close: [] }>()

const layer = claimLayer() + (props.above ?? 0)
const EDGE = 8
const GAP = 4

const panel = ref<HTMLElement | null>(null)
const position = ref({ left: -9999, top: -9999 })
const maxHeight = ref<number | null>(null)
let resizeObserver: ResizeObserver | null = null

function place() {
    const element = panel.value
    if (!element) {
        return
    }
    const room = window.innerHeight - EDGE * 2
    const content = element.firstElementChild as HTMLElement | null
    const naturalHeight = Math.max(element.scrollHeight, content?.offsetHeight ?? 0)
    maxHeight.value = naturalHeight > room ? room : null
    const width = element.offsetWidth
    const height = Math.min(naturalHeight, room)
    let left: number
    let top: number
    if (props.point) {
        left = props.point.x
        top = props.point.y
        if (left + width > window.innerWidth - EDGE) {
            left = props.point.x - width
        }
        if (top + height > window.innerHeight - EDGE) {
            top = props.point.y - height
        }
    } else if (props.anchor) {
        const rect = props.anchor.getBoundingClientRect()
        left = rect.right - width
        top = rect.bottom + GAP
        if (top + height > window.innerHeight - EDGE) {
            const roomAbove = rect.top - GAP - EDGE
            const roomBelow = window.innerHeight - EDGE - rect.bottom - GAP
            top = height <= roomAbove || roomAbove >= roomBelow ? rect.top - height - GAP : top
        }
    } else {
        left = (window.innerWidth - width) / 2
        top = (window.innerHeight - height) / 2
    }
    position.value = {
        left: Math.max(EDGE, Math.min(left, window.innerWidth - width - EDGE)),
        top: Math.max(EDGE, Math.min(top, window.innerHeight - height - EDGE)),
    }
}

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === "Escape") {
        event.stopPropagation()
        emit("close")
    }
}

onMounted(async () => {
    await nextTick()
    place()
    if (panel.value && typeof ResizeObserver !== "undefined") {
        resizeObserver = new ResizeObserver(() => place())
        resizeObserver.observe(panel.value)
        if (panel.value.firstElementChild) {
            resizeObserver.observe(panel.value.firstElementChild)
        }
    }
    window.addEventListener("resize", place)
    window.addEventListener("keydown", onKeydown, true)
})

onBeforeUnmount(() => {
    releaseLayer()
    resizeObserver?.disconnect()
    resizeObserver = null
    window.removeEventListener("resize", place)
    window.removeEventListener("keydown", onKeydown, true)
})
</script>

<template>
    <Teleport to="body">
        <div class="click-catcher" :style="{ zIndex: layer - 1 }" @mousedown.self="emit('close')" @contextmenu.prevent="emit('close')" />
        <div ref="panel" class="floating-panel" :class="{ squeezed: maxHeight !== null }" :style="{ zIndex: layer, left: `${position.left}px`, top: `${position.top}px`, maxHeight: maxHeight === null ? undefined : `${maxHeight}px` }" @click.stop>
            <slot />
        </div>
    </Teleport>
</template>

<style scoped>
.floating-panel {
    position: fixed;
    z-index: 90;
}

.floating-panel.squeezed {
    overflow-y: auto;
    overscroll-behavior: contain;
    border-radius: 12px;
}

.click-catcher {
    z-index: 89;
}

.floating-panel :deep(.menu) {
    position: static;
}
</style>

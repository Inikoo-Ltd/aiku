<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import { paintGlyphs } from "../state/emojiAtlas"

const props = defineProps<{ glyphs: string[], cellWidth: number, height: number }>()

const canvas = ref<HTMLCanvasElement | null>(null)

const paint = () => {
    if (canvas.value) {
        paintGlyphs(canvas.value, props.glyphs, props.cellWidth, props.height)
    }
}

onMounted(paint)
watch(() => props.glyphs, paint)
</script>

<template>
    <canvas ref="canvas" class="row-art" aria-hidden="true" :style="{ width: `${glyphs.length * cellWidth}px`, height: `${height}px` }" />
</template>

<style scoped>
.row-art {
    position: absolute;
    left: 0;
    top: 0;
    pointer-events: none;
}
</style>

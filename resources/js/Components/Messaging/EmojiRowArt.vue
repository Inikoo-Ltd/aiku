<!--
  - Author Louis Perez
  - Created on 09-12-2026-13h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { onMounted, ref, watch } from "vue"
import { paintGlyphs } from "@/Composables/emojiAtlas"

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
    <canvas ref="canvas" class="pointer-events-none absolute left-0 top-0" aria-hidden="true" :style="{ width: `${glyphs.length * cellWidth}px`, height: `${height}px` }" />
</template>

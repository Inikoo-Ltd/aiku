<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
withDefaults(defineProps<{
    width?: string
    height?: string
    size?: string
    borderRadius?: string
    shape?: "circle"
}>(), {
    width: "100%",
    height: "1rem",
})
</script>

<template>
    <div
        class="app-skeleton"
        :style="{ width: size ?? width, height: size ?? height, borderRadius: shape === 'circle' ? '50%' : borderRadius }"
        aria-hidden="true"
    />
</template>

<style>
.app-skeleton.app-skeleton {
    position: relative;
    display: block;
    overflow: hidden;
    background: theme('backgroundColor.slate.200');
    border-radius: 6px;
}

.app-skeleton::after {
    content: "";
    position: absolute;
    inset: 0;
    background: linear-gradient(90deg, transparent, color-mix(in srgb, theme('backgroundColor.white') 40%, transparent), transparent);
    transform: translateX(-100%);
    animation: app-skeleton-wave 1.2s infinite;
}

@keyframes app-skeleton-wave {
    to {
        transform: translateX(100%);
    }
}

@media (prefers-reduced-motion: reduce) {
    .app-skeleton::after {
        animation: none;
    }
}
</style>

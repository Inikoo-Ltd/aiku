<script setup lang="ts">
import { computed } from "vue"

const props = defineProps<{ quality: "excellent" | "good" | "weak" | "lost" | "unknown" }>()

const filled = computed(() => ({ excellent: 4, good: 3, weak: 2, lost: 1, unknown: 0 })[props.quality])
</script>

<template>
    <span class="signal-bars" :class="quality" aria-hidden="true">
        <span v-for="bar in 4" :key="bar" class="bar" :class="{ on: bar <= filled }" :style="{ height: `${2 + 3 * bar}px` }" />
    </span>
</template>

<style scoped>
.signal-bars {
    display: inline-flex;
    align-items: flex-end;
    gap: 2px;
    height: 14px;
    flex: none;
}

.bar {
    flex: none;
    width: 3px;
    border-radius: 1px;
    background: var(--call-line-strong, rgba(255, 255, 255, 0.22));
}

.excellent .bar.on,
.good .bar.on {
    background: #34d399;
}

.weak .bar.on {
    background: #fbbf24;
}

.lost .bar.on {
    background: #f87171;
}
</style>

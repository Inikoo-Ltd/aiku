<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
withDefaults(defineProps<{
    value?: number | null
    mode?: "determinate" | "indeterminate"
    showValue?: boolean
    valueClass?: string
}>(), {
    mode: "determinate",
    showValue: true,
})
</script>

<template>
    <div
        role="progressbar"
        class="app-progress-bar"
        :class="{ 'app-progress-bar-indeterminate': mode === 'indeterminate' }"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-valuenow="mode === 'determinate' ? value ?? 0 : undefined"
    >
        <div class="app-progress-bar-value" :class="valueClass" :style="mode === 'determinate' ? { width: `${value ?? 0}%` } : undefined">
            <span v-if="mode === 'determinate' && showValue && value">{{ value }}%</span>
        </div>
    </div>
</template>

<style>
.app-progress-bar {
    position: relative;
    height: 1.25rem;
    overflow: hidden;
    background: theme('backgroundColor.slate.200');
    border-radius: 6px;
}

.app-progress-bar-value {
    position: absolute;
    inset-block: 0;
    inset-inline-start: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--app-accent-text, theme('colors.white'));
    background: var(--app-accent, theme('colors.gray.500'));
    transition: width 1s ease-in-out;
}

.app-progress-bar-indeterminate .app-progress-bar-value {
    width: 35%;
    animation: app-progress-bar-run 1.6s ease-in-out infinite;
}

@media (prefers-reduced-motion: reduce) {
    .app-progress-bar-indeterminate .app-progress-bar-value {
        width: 100%;
        animation: none;
    }
}

@keyframes app-progress-bar-run {
    from {
        inset-inline-start: -35%;
    }

    to {
        inset-inline-start: 100%;
    }
}
</style>

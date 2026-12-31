<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
defineProps<{
    value?: string | number | null
    severity?: "success" | "info" | "warn" | "danger" | "secondary" | null
    rounded?: boolean
}>()
</script>

<template>
    <span class="app-tag" :class="[severity && `app-tag-${severity}`, { 'app-tag-rounded': rounded }]">
        <slot name="icon" />
        <slot>
            <span v-if="value !== null && value !== undefined">{{ value }}</span>
        </slot>
    </span>
</template>

<style>
.app-tag.app-tag {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.25rem;
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
    font-weight: 700;
    color: var(--app-accent-strong, theme('textColor.gray.700'));
    background: var(--app-accent-soft, theme('backgroundColor.gray.100'));
    border-radius: 6px;
}

.app-tag.app-tag-rounded {
    border-radius: 12px;
}

.app-tag.app-tag-success {
    color: theme('textColor.green.700');
    background: theme('backgroundColor.green.100');
}

.app-tag.app-tag-info {
    color: theme('textColor.sky.700');
    background: theme('backgroundColor.sky.100');
}

.app-tag.app-tag-warn {
    color: theme('textColor.orange.700');
    background: theme('backgroundColor.orange.100');
}

.app-tag.app-tag-danger {
    color: theme('textColor.red.700');
    background: theme('backgroundColor.red.100');
}

.app-tag.app-tag-secondary {
    color: theme('textColor.slate.600');
    background: theme('backgroundColor.slate.100');
}
</style>

<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
defineProps<{
    value?: string | number | null
    severity?: "success" | "warn" | null
}>()

const severityClass = {
    success: "bg-green-500 text-white",
    warn: "bg-orange-500 text-white",
}
</script>

<template>
    <span
        class="inline-flex h-6 min-w-6 items-center justify-center text-xs font-bold"
        :class="[severity ? severityClass[severity] : 'bg-[var(--app-accent)] text-[var(--app-accent-text)]', String(value ?? '').length === 1 ? 'rounded-full' : 'rounded-md px-2']"
    >
        {{ value }}
    </span>
</template>

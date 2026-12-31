<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronDown } from "@fal"

defineProps<{
    header?: string
    collapsed?: boolean
    compact?: boolean
}>()
</script>

<template>
    <details class="group rounded-md border border-slate-200 bg-white text-slate-700" :open="!collapsed">
        <summary
            class="flex cursor-pointer list-none items-center justify-between gap-2 rounded-md focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2 focus-visible:outline-[var(--app-accent)] [&::-webkit-details-marker]:hidden"
            :class="compact ? 'px-3 py-2 text-sm' : 'p-[1.125rem]'"
        >
            <slot name="header">
                <span class="font-semibold leading-none">{{ header }}</span>
            </slot>
            <FontAwesomeIcon :icon="faChevronDown" class="text-xs text-slate-500 transition-transform group-open:rotate-180" fixed-width aria-hidden="true" />
        </summary>
        <div :class="compact ? 'px-3 pb-3' : 'px-[1.125rem] pb-[1.125rem]'">
            <slot />
        </div>
    </details>
</template>

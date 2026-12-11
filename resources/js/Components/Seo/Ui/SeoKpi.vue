<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faInfoCircle } from "@fal"
import SeoDelta from "@/Components/Seo/Ui/SeoDelta.vue"

library.add(faInfoCircle)

/* One figure of a KPI strip: label, big value, its change and what it means (INI-731) */
defineProps<{
    label: string
    value: string
    hint?: string
    current?: number | null
    previous?: number | null
    percent?: boolean
    better?: "up" | "down"
    sub?: string
}>()
</script>

<template>
    <div class="min-w-0">
        <dt class="flex items-center gap-1 truncate text-xs font-medium text-gray-500">
            {{ label }}
            <FontAwesomeIcon v-if="hint" v-tooltip="hint" icon="fal fa-info-circle" class="shrink-0 text-gray-400" fixed-width aria-hidden="true" />
            <span v-if="hint" class="sr-only">{{ hint }}</span>
        </dt>
        <dd class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
            <span class="text-2xl font-semibold tabular-nums tracking-tight text-gray-900">{{ value }}</span>
            <SeoDelta :current="current" :previous="previous" :percent="percent" :better="better" />
        </dd>
        <dd v-if="sub" class="mt-0.5 truncate text-xs text-gray-500">{{ sub }}</dd>
    </div>
</template>

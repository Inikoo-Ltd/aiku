<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed } from "vue"

export type BarRow = { key: string, label: string, value: number, display?: string, note?: string, barClass?: string, emphasis?: boolean }

/* Labelled horizontal bars, each with its value in text: distributions and comparisons (INI-731) */
const props = withDefaults(defineProps<{
    rows: BarRow[]
    max?: number
    labelWidth?: string
    barClass?: string
    capitalize?: boolean
}>(), { max: undefined, labelWidth: "6rem", barClass: "bg-[var(--app-accent)]", capitalize: false })

const scale = computed(() => props.max ?? Math.max(...props.rows.map((row) => row.value), 1))
</script>

<template>
    <ul class="grid gap-1.5 text-xs">
        <li v-for="row in rows" :key="row.key" class="grid items-center gap-2" :style="{ gridTemplateColumns: `${labelWidth} minmax(0, 1fr) auto` }">
            <span class="truncate" :class="[row.emphasis ? 'font-semibold text-gray-900' : 'text-gray-600', capitalize ? 'first-letter:uppercase' : '']" :title="row.label">{{ row.label }}</span>
            <span class="h-2.5 overflow-hidden rounded-full bg-gray-100" aria-hidden="true">
                <span class="block h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none" :class="row.barClass ?? barClass" :style="{ width: `${Math.max(row.value > 0 ? 1.5 : 0, row.value / scale * 100)}%` }" />
            </span>
            <span class="min-w-[3rem] text-right tabular-nums" :class="row.emphasis ? 'font-semibold text-gray-900' : 'text-gray-700'">
                {{ row.display ?? row.value }}
                <span v-if="row.note" class="ml-1 text-gray-500">{{ row.note }}</span>
            </span>
        </li>
    </ul>
</template>

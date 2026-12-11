<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"

/* The change of a figure against the previous period, ▲ green when it got better, ▼ red when worse (INI-731) */
const props = withDefaults(defineProps<{
    current: number | null | undefined
    previous: number | null | undefined
    percent?: boolean
    better?: "up" | "down"
}>(), { percent: false, better: "up" })

const locale = useLocaleStore()

const delta = computed(() => {
    if (props.current === null || props.current === undefined || props.previous === null || props.previous === undefined || props.current === props.previous) {
        return null
    }

    const difference = props.current - props.previous
    const improved = props.better === "up" ? difference > 0 : difference < 0
    const value = props.percent
        ? (props.previous === 0 ? null : Math.round(difference / Math.abs(props.previous) * 1000) / 10)
        : Math.round(difference * 100) / 100

    if (value === null) {
        return null
    }

    return {
        up: difference > 0,
        improved,
        text: (value > 0 ? "+" : "") + locale.number(value) + (props.percent ? "%" : ""),
    }
})
</script>

<template>
    <span
        v-if="delta"
        class="inline-flex items-center gap-0.5 whitespace-nowrap rounded px-1 text-xs font-medium tabular-nums"
        :class="delta.improved ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700'">
        <span aria-hidden="true">{{ delta.up ? "▲" : "▼" }}</span>
        <span class="sr-only">{{ delta.improved ? ctrans("Better") : ctrans("Worse") }}</span>
        {{ delta.text }}
    </span>
</template>

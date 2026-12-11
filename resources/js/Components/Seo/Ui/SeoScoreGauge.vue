<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { bandFor, bandOf } from "@/Components/Seo/Ui/seoUi"

/*
 * A 0-100 score as a half gauge with its number and band in text, so it never relies on colour
 * alone (INI-731).
 */
const props = withDefaults(defineProps<{
    score: number | null
    band?: string | null
    label: string
    size?: "sm" | "md"
}>(), { band: undefined, size: "md" })

const ARC = Math.PI * 40

const resolvedBand = computed(() => props.band ?? bandFor(props.score))
const style = computed(() => bandOf(resolvedBand.value))
const filled = computed(() => props.score === null ? 0 : Math.max(0, Math.min(100, props.score)) / 100 * ARC)
</script>

<template>
    <figure class="flex flex-col items-center" :class="size === 'sm' ? 'w-24' : 'w-36'" role="img" :aria-label="score === null ? ctrans(':label: not available', { label }) : ctrans(':label: :score of 100, :band', { label, score: Math.round(score), band: ctrans(resolvedBand) })">
        <svg viewBox="0 0 100 56" class="w-full overflow-visible" aria-hidden="true">
            <path d="M 10 50 A 40 40 0 0 1 90 50" fill="none" class="stroke-gray-100" stroke-width="9" stroke-linecap="round" />
            <path
                d="M 10 50 A 40 40 0 0 1 90 50"
                fill="none"
                :class="style.stroke"
                stroke-width="9"
                stroke-linecap="round"
                :stroke-dasharray="`${filled} ${ARC}`"
                class="transition-[stroke-dasharray] duration-500 ease-out motion-reduce:transition-none" />
            <text x="50" y="47" text-anchor="middle" class="fill-gray-900 font-semibold tabular-nums" :font-size="size === 'sm' ? 20 : 22">{{ score === null ? "–" : Math.round(score) }}</text>
        </svg>
        <figcaption v-if="score !== null && resolvedBand !== 'none'" class="mt-0.5 text-xs font-semibold capitalize" :class="style.text">{{ ctrans(resolvedBand) }}</figcaption>
    </figure>
</template>

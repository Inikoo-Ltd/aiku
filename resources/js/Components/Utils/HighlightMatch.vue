<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-04 15:18
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { computed } from "vue"

const props = defineProps<{
    text?: string | number | null
    query?: string | null
}>()

const escapeRegExp = (value: string) => value.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")

const segments = computed<{ text: string; isMatch: boolean }[]>(() => {
    const text = String(props.text ?? "")
    const query = (props.query ?? "").trim()

    if (!query || !text) {
        return [{ text, isMatch: false }]
    }

    const matcher = new RegExp(`(${escapeRegExp(query)})`, "gi")
    const normalizedQuery = query.toLowerCase()

    return text
        .split(matcher)
        .filter((part) => part !== "")
        .map((part) => ({ text: part, isMatch: part.toLowerCase() === normalizedQuery }))
})
</script>

<template>
    <span><template v-for="(segment, index) in segments" :key="index"><mark v-if="segment.isMatch" class="rounded-sm bg-yellow-400 text-black px-px text-inherit">{{ segment.text }}</mark><template v-else>{{ segment.text }}</template></template></span>
</template>

<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { computed } from "vue"

const props = defineProps<{ domain: string }>()

const initial = computed(() => props.domain.replace(/^www\./i, "").charAt(0).toUpperCase())
</script>

<template>
    <span class="flex size-5 shrink-0 items-center justify-center rounded bg-gray-200 text-xs font-semibold text-gray-600" aria-hidden="true">{{ initial }}</span>
</template>

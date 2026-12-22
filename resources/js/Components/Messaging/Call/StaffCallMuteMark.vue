<!--
  - Author Louis Perez
  - Created on 22-12-2026-13h-00m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faMicrophoneSlash } from "@fal"
import { ctrans } from "@/Composables/useTrans"

library.add(faMicrophoneSlash)

defineProps<{ byHost: boolean; tooltips?: boolean }>()
</script>

<template>
    <span v-if="byHost" v-tooltip="tooltips === false ? null : ctrans('Muted by the host')" class="inline-flex shrink-0 text-amber-400" role="img" :aria-label="ctrans('Muted by the host')">
        <svg viewBox="0 0 24 24" class="h-[1em] w-[1.25em]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="6" y="2.5" width="5.5" height="10" rx="2.75" />
            <path d="M3 10a5.75 5.75 0 0 0 9.4 4.4M8.75 16v4.5" />
            <rect x="13.5" y="15" width="8" height="6.5" rx="1.3" fill="currentColor" />
            <path d="M15.25 15v-1.6a2.25 2.25 0 0 1 4.5 0V15" />
        </svg>
    </span>
    <span v-else v-tooltip="tooltips === false ? null : ctrans('Muted')" class="inline-flex shrink-0 text-red-400" role="img" :aria-label="ctrans('Muted')">
        <FontAwesomeIcon icon="fal fa-microphone-slash" fixed-width aria-hidden="true" />
    </span>
</template>

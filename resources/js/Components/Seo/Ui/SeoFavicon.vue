<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faGlobe } from "@fal"

library.add(faGlobe)

/* A domain's own favicon, the globe when it has none (INI-731). Decorative: the domain is always written next to it */
const props = defineProps<{ domain: string }>()

const failed = ref(false)
watch(() => props.domain, () => failed.value = false)
</script>

<template>
    <img v-if="!failed" :src="`https://${domain}/favicon.ico`" alt="" width="20" height="20" class="size-5 shrink-0 rounded" loading="lazy" @error="failed = true">
    <FontAwesomeIcon v-else icon="fal fa-globe" class="size-5 shrink-0 text-gray-400" aria-hidden="true" />
</template>

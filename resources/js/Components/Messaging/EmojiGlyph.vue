<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 17 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { customEmojiName, customEmojiUrl } from "@/Composables/useCustomEmoji"

/** A reaction or status emoji: a Unicode one as text, a custom ":name:" as its image (as text until the list has loaded). */
const props = defineProps<{ emoji: string }>()

const url = computed(() => {
    const name = customEmojiName(props.emoji)
    return name === null ? null : customEmojiUrl(name)
})
</script>

<template>
    <img v-if="url" :src="url" :alt="emoji" class="inline-block h-[1.35em] w-[1.35em] object-contain align-text-bottom" draggable="false">
    <template v-else>{{ emoji }}</template>
</template>

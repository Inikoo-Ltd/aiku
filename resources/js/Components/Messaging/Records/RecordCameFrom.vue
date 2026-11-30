<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCommentDots } from "@fal"
import { ctrans } from "@/Composables/useTrans"

library.add(faCommentDots)

defineProps<{ cameFrom: { type: string; url: string | null }[] }>()
</script>

<template>
    <ul v-if="cameFrom.length" class="space-y-1 text-xs text-gray-600">
        <li v-for="(origin, index) in cameFrom" :key="index" class="flex items-center gap-1">
            <FontAwesomeIcon icon="fal fa-comment-dots" fixed-width aria-hidden="true" />
            <a v-if="origin.url" :href="origin.url" class="text-[var(--app-accent-strong)] hover:underline">
                {{ origin.type === "raised" ? ctrans("Raised from a Verba message") : ctrans("Verba message added") }}
            </a>
            <span v-else>{{ origin.type === "raised" ? ctrans("Raised from a Verba message you cannot open") : ctrans("A Verba message you cannot open was added") }}</span>
        </li>
    </ul>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, onUnmounted, watch } from "vue"
import { Link } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { hideMessageLinks, messageLinks, showMessageLinks, type MessageSource } from "@/Components/Messaging/Records/messageRecords"

const props = defineProps<{ source: MessageSource; messageId: number }>()

const links = computed(() => messageLinks(props.source, props.messageId))

watch(() => props.messageId, (id, previous) => {
    if (previous) hideMessageLinks(props.source, previous)
    showMessageLinks(props.source, id)
}, { immediate: true })
onUnmounted(() => hideMessageLinks(props.source, props.messageId))
</script>

<template>
    <div v-if="links.length" class="mt-1 flex flex-wrap gap-1">
        <component
            :is="link.url ? Link : 'span'"
            v-for="link in links"
            :key="link.reference"
            :href="link.url ?? undefined"
            v-tooltip="link.subject ?? undefined"
            class="inline-flex items-center gap-1 whitespace-nowrap rounded border border-gray-200 bg-white px-1.5 py-0.5 text-xs text-gray-700"
            :class="link.url && 'hover:bg-gray-50 hover:underline'">
            <FontAwesomeIcon :icon="link.status_icon.icon" :class="link.status_icon.class" fixed-width aria-hidden="true" />
            <span class="font-medium">{{ link.reference }}</span>
            <span class="text-gray-500">{{ link.status_label }}</span>
        </component>
    </div>
</template>

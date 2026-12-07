<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

defineProps<{
    groups: { title: string, items: { key: string, title: string, icon: string }[] }[]
    current: string
    track: string
    label: string
}>()
defineEmits<{ select: [key: string] }>()
</script>

<template>
    <nav class="mb-4 flex gap-1 overflow-x-auto lg:sticky lg:top-4 lg:mb-0 lg:w-48 lg:shrink-0 lg:flex-col lg:overflow-visible" :aria-label="label">
        <template v-for="group in groups" :key="group.title">
            <div v-if="group.title" class="hidden px-2 pb-1 pt-4 text-xs font-medium text-gray-500 lg:block">{{ group.title }}</div>
            <button v-for="item in group.items" :key="item.key" :data-track="`tab:${track}-${item.key}`" :aria-current="current === item.key ? 'page' : undefined"
                class="flex items-center gap-2 whitespace-nowrap rounded-md px-2 py-1.5 text-left text-sm"
                :class="current === item.key ? 'bg-[var(--app-accent-soft)] font-medium text-[var(--app-accent-deep)]' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900'"
                @click="$emit('select', item.key)">
                <FontAwesomeIcon :icon="item.icon" fixed-width aria-hidden="true" />
                {{ item.title }}
            </button>
        </template>
    </nav>
</template>

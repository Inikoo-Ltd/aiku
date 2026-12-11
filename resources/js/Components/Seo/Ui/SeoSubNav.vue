<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChartLine, faUsers, faSearch, faTachometerAlt, faComments, faExchange, faGlobe, faKey, faLink, faExternalLinkAlt, faTrophy, faBrowser, faMousePointer, faCashRegister, faLightbulb } from "@fal"
import type { Navigation } from "@/types/Tabs"

library.add(faChartLine, faUsers, faSearch, faTachometerAlt, faComments, faExchange, faGlobe, faKey, faLink, faExternalLinkAlt, faTrophy, faBrowser, faMousePointer, faCashRegister, faLightbulb)

/*
 * The views inside a workspace tab as one segmented control, so they read as views of the same
 * data rather than a second row of tabs (INI-731). Same props and event as Tabs.
 */
defineProps<{
    current: string
    navigation: Navigation
}>()

const emit = defineEmits<{ (e: "update:tab", slug: string): void }>()
</script>

<template>
    <div class="overflow-x-auto px-4 pt-4">
        <div role="tablist" class="inline-flex gap-1 rounded-lg bg-gray-100 p-1">
            <button
                v-for="(item, slug) in navigation"
                :key="slug"
                type="button"
                role="tab"
                :aria-selected="current === slug"
                v-tooltip="item.tooltip"
                class="inline-flex items-center gap-2 whitespace-nowrap rounded-md px-3 py-1.5 text-sm font-medium transition-colors motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-[var(--app-accent)]"
                :class="current === slug ? 'bg-white text-gray-900 shadow-sm ring-1 ring-gray-200' : 'text-gray-600 hover:bg-white/60 hover:text-gray-900'"
                @click="current !== slug && emit('update:tab', String(slug))">
                <FontAwesomeIcon v-if="item.icon" :icon="item.icon" fixed-width aria-hidden="true" :class="current === slug ? 'text-[var(--app-accent)]' : 'text-gray-400'" />
                {{ item.title }}
                <span v-if="item.number !== undefined && item.number !== null" class="rounded-full bg-gray-200 px-1.5 text-xs tabular-nums text-gray-700">{{ item.number }}</span>
            </button>
        </div>
    </div>
</template>

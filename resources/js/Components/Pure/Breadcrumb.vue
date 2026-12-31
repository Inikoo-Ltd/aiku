<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-31 09:59
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts" generic="Item extends { label?: string | null }">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faChevronRight } from "@fal"

defineProps<{
    model?: Item[] | null
}>()
</script>

<template>
    <nav class="app-breadcrumb">
        <ol class="flex items-center gap-2">
            <template v-for="(item, index) in model" :key="`${item.label}_${index}`">
                <li v-if="index" class="flex shrink-0 items-center text-xs text-slate-400" aria-hidden="true">
                    <FontAwesomeIcon :icon="faChevronRight" class="rtl:rotate-180" fixed-width />
                </li>
                <li class="shrink-0">
                    <slot name="item" :item="item" :index="index">{{ item.label }}</slot>
                </li>
            </template>
        </ol>
    </nav>
</template>

<style>
.app-breadcrumb {
    overflow-x: auto;
    scrollbar-width: none;
}
</style>

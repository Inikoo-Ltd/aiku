<!--
  - Author: stewicca <stewicalf@gmail.com>
  - Copyright (c) 2026, Steven Wicca Alfredo
  -->

<script setup lang="ts">
/* A widget of the SEO menu (INI-731): title, where its data comes from, actions, and its content */
withDefaults(defineProps<{
    title?: string
    source?: string
    padded?: boolean
}>(), { title: undefined, source: undefined, padded: true })
</script>

<template>
    <section class="flex min-w-0 flex-col rounded-xl bg-white shadow-sm ring-1 ring-gray-200" :aria-label="title">
        <header v-if="title || $slots.actions" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 px-5 pt-4">
            <div class="min-w-0">
                <h2 v-if="title" class="text-sm font-semibold text-gray-900">{{ title }}</h2>
                <p v-if="source" class="text-xs text-gray-500">{{ source }}</p>
            </div>
            <div v-if="$slots.actions" class="flex shrink-0 items-center gap-2">
                <slot name="actions" />
            </div>
        </header>
        <div class="min-w-0 flex-1" :class="padded ? 'px-5 pb-5 pt-3' : 'pt-3'">
            <slot />
        </div>
        <footer v-if="$slots.footer" class="border-t border-gray-100 px-5 py-2.5 text-xs text-gray-500">
            <slot name="footer" />
        </footer>
    </section>
</template>

<!--
  - Author Louis Perez
  - Created on 01-12-2026-16h-30m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import FloatingMenu from "@/Components/Utils/FloatingMenu.vue"
import type { MenuItem } from "@/Composables/menuRows"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCaretDown } from "@fas"
import { ctrans } from "@/Composables/useTrans"

library.add(faCaretDown)

export type ChatHeaderMenuItem = {
    key: string
    label: string
    icon: string
    isNew?: boolean
    run: (event: Event, button: HTMLElement) => void
}

const props = defineProps<{
    label: string
    icon: string
    items: ChatHeaderMenuItem[]
    buttonClass?: string
    disabled?: boolean
}>()

const menu = ref()
const button = ref<HTMLElement | null>(null)
const hasNew = computed(() => props.items.some((item) => item.isNew))

const model = computed<MenuItem[]>(() => props.items.map((item) => ({ ...item, icon: item.icon as MenuItem["icon"] })))

const runItem = ({ key }: MenuItem, originalEvent: Event) => {
    const chosen = props.items.find((item) => item.key === key)
    setTimeout(() => {
        if (button.value) {
            chosen?.run(originalEvent, button.value)
        }
    })
}
</script>

<template>
    <span class="contents">
        <button
            ref="button"
            type="button"
            v-tooltip="label"
            :aria-label="label"
            aria-haspopup="menu"
            class="relative flex h-8 shrink-0 items-center justify-center gap-x-0.5 rounded-md px-1 transition duration-200 disabled:opacity-40"
            :class="buttonClass"
            :disabled="disabled"
            @click="(event) => menu.toggle(event)">
            <FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" />
            <FontAwesomeIcon icon="fas fa-caret-down" class="text-[9px]" aria-hidden="true" />
            <span v-if="hasNew" class="absolute right-0.5 top-0.5 h-2 w-2 rounded-full bg-[var(--app-accent)]" :aria-label="ctrans('New')" />
        </button>
        <FloatingMenu ref="menu" :model="model" @choose="runItem">
            <template #item="{ item, props: itemProps }">
                <a v-bind="itemProps.action" class="flex items-center gap-x-2 text-sm">
                    <FontAwesomeIcon :icon="(item.icon as string)" class="text-gray-500" fixed-width aria-hidden="true" />
                    <span class="flex-1">{{ item.label }}</span>
                    <span v-if="item.isNew" class="h-2 w-2 rounded-full bg-[var(--app-accent)]" aria-hidden="true" />
                </a>
            </template>
        </FloatingMenu>
    </span>
</template>

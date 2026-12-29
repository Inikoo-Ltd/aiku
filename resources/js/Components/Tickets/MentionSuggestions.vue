<!--
  - Author Louis Perez
  - Created on 22-12-2026-17h-30m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { onMounted, ref } from "vue"
import { ctrans } from "@/Composables/useTrans"
import type { MentionablePerson } from "@/Composables/useMentionPicker"

defineProps<{
    people: MentionablePerson[]
    activeIndex: number
}>()

const emit = defineEmits<{
    pick: [username: string]
    hover: [index: number]
}>()

const list = ref<HTMLElement | null>(null)
const opensUpward = ref(false)

onMounted(() => {
    const element = list.value
    const field = element?.parentElement
    if (!element || !field) return

    let top = 0
    let bottom = window.innerHeight
    for (let ancestor = field.parentElement; ancestor && ancestor !== document.body; ancestor = ancestor.parentElement) {
        if (getComputedStyle(ancestor).overflowY !== "visible") {
            const box = ancestor.getBoundingClientRect()
            top = Math.max(top, box.top)
            bottom = Math.min(bottom, box.bottom)
        }
    }
    const box = field.getBoundingClientRect()
    const roomBelow = bottom - box.bottom
    opensUpward.value = roomBelow < element.offsetHeight && box.top - top > roomBelow
})
</script>

<template>
    <ul ref="list" class="absolute left-2 z-20 w-64 rounded-md border border-gray-200 bg-white py-1 text-sm shadow-lg" :class="opensUpward ? 'bottom-full mb-1' : 'top-full -mt-2'">
        <li
            v-for="(person, index) in people"
            :key="person.username"
            class="flex cursor-pointer gap-2 px-3 py-1.5"
            :class="index === activeIndex ? 'bg-[var(--app-accent-soft)] text-[var(--app-accent-strong)]' : 'text-gray-700'"
            @mousedown.prevent="emit('pick', person.username)"
            @mouseenter="emit('hover', index)"
        >
            <span class="font-medium">@{{ person.username }}</span>
            <span v-if="person.name" class="truncate text-gray-500">{{ person.name }}</span>
            <span v-if="person.is_customer" class="ml-auto shrink-0 rounded bg-blue-50 px-1.5 text-[10px] font-medium text-blue-700">{{ ctrans("Customer") }}</span>
        </li>
    </ul>
</template>

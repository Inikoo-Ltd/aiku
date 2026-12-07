<!--
  - Author Louis Perez
  - Created on 03-12-2026-20h-40m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script lang="ts">
export type PickedPerson = { id: number; name: string; avatar: Record<string, string> | null }
</script>

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faTimes, faUser } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@/Common/Components/Image.vue"
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import { ctrans } from "@/Composables/useTrans"
import { presenceLabel } from "@/Composables/useStaffPresence"
import { nameFor } from "@/Composables/useStaffNicknames"
import { useStaffCalls } from "@/Stores/staff-calls"

library.add(faTimes, faUser)

const props = withDefaults(defineProps<{ label?: string; excludeIds?: number[]; max?: number }>(), { excludeIds: () => [], max: 20 })
const picked = defineModel<PickedPerson[]>({ default: () => [] })

const calls = useStaffCalls()
const query = ref("")
const results = ref<PickedPerson[]>([])
const isSearching = ref(false)
const input = ref<HTMLInputElement | null>(null)

const isTaken = (id: number) => picked.value.some((person) => person.id === id) || props.excludeIds.includes(id)
const suggestions = computed(() => (query.value.trim().length >= 2 ? results.value : calls.quickPeople).filter((person) => !isTaken(person.id)).slice(0, 5))

let timer: ReturnType<typeof setTimeout> | null = null
let searchId = 0
watch(query, (typed) => {
    if (timer) clearTimeout(timer)
    if (typed.trim().length < 2) {
        results.value = []
        return
    }
    timer = setTimeout(async () => {
        const mine = ++searchId
        isSearching.value = true
        try {
            const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q: typed.trim() } })
            if (mine === searchId) results.value = (data.data ?? []).map((row: PickedPerson) => ({ id: row.id, name: row.name, avatar: row.avatar ?? null }))
        } catch {
            if (mine === searchId) results.value = []
        } finally {
            if (mine === searchId) isSearching.value = false
        }
    }, 250)
})

const add = (person: PickedPerson) => {
    if (isTaken(person.id) || picked.value.length >= props.max) return
    picked.value = [...picked.value, { id: person.id, name: person.name, avatar: person.avatar }]
    query.value = ""
    input.value?.focus()
}
const remove = (id: number) => (picked.value = picked.value.filter((person) => person.id !== id))
const onKeydown = (event: KeyboardEvent) => {
    if (event.key === "Backspace" && !query.value && picked.value.length) remove(picked.value[picked.value.length - 1].id)
    if (event.key === "Enter" && suggestions.value[0]) {
        event.preventDefault()
        add(suggestions.value[0])
    }
}
</script>

<template>
    <div class="flex flex-col gap-y-1.5">
        <span v-if="label" class="text-xs font-bold text-gray-600">{{ label }}</span>
        <div class="flex flex-wrap items-center gap-1.5 rounded-[10px] border border-gray-300 p-[7px] transition-colors focus-within:border-[var(--app-accent)]" @click="input?.focus()">
            <span v-for="person in picked" :key="person.id" class="inline-flex h-7 items-center gap-x-1.5 rounded-lg bg-[var(--app-accent-soft)] pl-[3px] pr-1 text-[13px] font-bold text-[var(--app-accent-deep)]">
                <span class="flex h-[22px] w-[22px] items-center justify-center overflow-hidden rounded-md bg-[var(--app-accent-muted)] text-[11px]">
                    <Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover />
                    <template v-else>{{ person.name.charAt(0).toUpperCase() }}</template>
                </span>
                {{ nameFor(person.id, person.name) }}
                <button type="button" class="flex h-5 w-5 items-center justify-center rounded text-[var(--app-accent)] hover:bg-white/60" :aria-label="ctrans('Remove :name', { name: person.name })" @click.stop="remove(person.id)">
                    <FontAwesomeIcon icon="fal fa-times" class="text-[11px]" fixed-width aria-hidden="true" />
                </button>
            </span>
            <input
                ref="input"
                v-model="query"
                type="text"
                class="h-7 min-w-[8rem] flex-1 border-0 bg-transparent p-0 text-sm text-gray-900 shadow-none outline-none ring-0 placeholder:text-gray-400 focus:border-0 focus:shadow-none focus:outline-none focus:ring-0"
                :placeholder="picked.length ? '' : ctrans('Find a colleague…')"
                :aria-label="ctrans('Find a colleague')"
                @keydown="onKeydown" />
        </div>

        <div v-if="suggestions.length || isSearching" class="flex flex-col">
            <span class="px-0.5 pb-1 text-[11px] font-bold uppercase tracking-wide text-gray-500">{{ query.trim().length >= 2 ? ctrans("Results") : ctrans("Suggestions") }}</span>
            <p v-if="isSearching && !suggestions.length" class="px-2 py-1.5 text-xs text-gray-500">{{ ctrans("Searching…") }}</p>
            <div v-for="person in suggestions" :key="person.id" class="flex items-center gap-x-2.5 rounded-[10px] px-2 py-1.5 hover:bg-gray-50">
                <span class="relative flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-gray-200 text-[13px] font-black text-gray-700">
                    <Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover />
                    <template v-else>{{ person.name.charAt(0).toUpperCase() }}</template>
                    <StaffPresenceDot class="absolute -bottom-0.5 -right-0.5" ring="ring-white" :user-id="person.id" />
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-bold text-gray-900">{{ nameFor(person.id, person.name) }}</span>
                    <span class="block truncate text-xs text-gray-500">{{ presenceLabel(person.id) }}</span>
                </span>
                <button type="button" class="h-[30px] shrink-0 rounded-lg border border-gray-300 bg-white px-3 text-[13px] font-bold text-gray-700 hover:bg-gray-50 disabled:opacity-40" :disabled="picked.length >= max" @click="add(person)">{{ ctrans("Add") }}</button>
            </div>
        </div>
    </div>
</template>

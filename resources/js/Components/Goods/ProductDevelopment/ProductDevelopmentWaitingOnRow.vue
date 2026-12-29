<!--
  - Author Louis Perez
  - Created on 22-12-2026-17h-50m
  - GitHub: https://github.com/louis-perez
  - Copyright 2026
  -->

<script setup lang="ts">
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBellOn } from "@fal"
library.add(faBellOn)

export interface WaitingOnRow {
    label: string
    role: string
    skus: string
    due_at: string | null
    is_late: boolean
    is_mine?: boolean
    tab?: string
    target?: string
    reminded?: boolean
}

defineProps<{
    row: WaitingOnRow
    remindedAt?: string | null
}>()

const emit = defineEmits<{
    jump: [target: { tab: string, target: string }]
}>()

const formatDate = (date: string) => useFormatTime(date, { formatTime: "d MMM" })
</script>

<template>
    <button
        type="button"
        class="flex w-full items-start gap-2 px-4 py-2.5 text-left transition-colors hover:bg-gray-50 active:bg-gray-100"
        :aria-label="ctrans('Go to :field', { field: row.label })"
        @click="row.tab && row.target && emit('jump', { tab: row.tab, target: row.target })"
    >
        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="row.is_late ? 'bg-red-500' : 'bg-amber-500'" aria-hidden="true" />
        <div class="min-w-0 flex-1">
            <div class="text-sm text-gray-800">{{ row.label }}</div>
            <div class="flex items-center gap-1 text-xs text-gray-500">
                <span class="min-w-0 truncate">{{ [row.role, row.skus].filter(Boolean).join(" · ") }}</span>
                <FontAwesomeIcon v-if="row.reminded && remindedAt" icon="fal fa-bell-on" class="shrink-0 text-violet-500" fixed-width v-tooltip="ctrans('Reminded :date', { date: useFormatTime(remindedAt, { formatTime: 'd MMM, HH:mm' }) })" :aria-label="ctrans('Reminded')" />
            </div>
        </div>
        <span v-if="row.due_at" class="shrink-0 text-xs tabular-nums" :class="row.is_late ? 'text-red-600' : 'text-gray-500'">
            {{ ctrans("Due :date", { date: formatDate(row.due_at) }) }}
        </span>
    </button>
</template>

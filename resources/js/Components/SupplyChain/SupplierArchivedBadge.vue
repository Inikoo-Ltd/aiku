<!--
    * Author: Vika Aqordi
    * Created on: 2026-11-26 11:36
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faArchive } from "@fal"
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"

const props = defineProps<{
    archivedAt?: string | null
    reason?: string | null
    note?: string | null
    by?: string | null
}>()

const summary = computed(() => {
    const date = props.archivedAt ? useFormatTime(props.archivedAt) : null
    if (date && props.by) return ctrans("Archived :date by :name", { date, name: props.by })
    if (date) return ctrans("Archived :date", { date })
    if (props.by) return ctrans("Archived by :name", { name: props.by })
    return ctrans("Archived")
})
</script>

<template>
    <span v-tooltip="note || ctrans('This supplier is archived in every organisation. Unarchive it to order from it again.')" class="inline-flex max-w-lg items-center gap-1 overflow-hidden whitespace-nowrap rounded border border-red-200 bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700">
        <FontAwesomeIcon :icon="faArchive" fixed-width aria-hidden="true" class="shrink-0" />
        <span class="min-w-0 shrink truncate">{{ reason ? `${summary}: ${reason}` : summary }}</span>
        <span v-if="note" class="min-w-0 truncate font-normal">· {{ note }}</span>
    </span>
</template>

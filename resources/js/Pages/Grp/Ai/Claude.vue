<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026 07:30:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { faAnthropic } from "@/Components/Ai/anthropicIcon"
import { library } from "@fortawesome/fontawesome-svg-core"
import { capitalize } from "@/Composables/capitalize"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import ClaudeAccountUsage, { ClaudeUsage } from "@/Components/Ai/ClaudeAccountUsage.vue"
import ClaudeRoutines, { ClaudeRoutinesData } from "@/Components/Ai/ClaudeRoutines.vue"
import ClaudeRunStats, { ClaudeRunStatsData } from "@/Components/Ai/ClaudeRunStats.vue"
import { PageHeadingTypes } from "@/types/PageHeading"

library.add(faAnthropic)

defineProps<{
    title: string
    pageHead: PageHeadingTypes
    claudeUsage: Record<string, ClaudeUsage>
    claudeRoutines: ClaudeRoutinesData
    claudeRunStats: ClaudeRunStatsData
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />

    <div class="space-y-6 p-4 text-sm text-gray-700">
        <div class="grid items-start gap-6 xl:grid-cols-2">
            <ClaudeAccountUsage :usage="claudeUsage" />
            <ClaudeRoutines :data="claudeRoutines" />
        </div>
        <ClaudeRunStats :data="claudeRunStats" />
    </div>
</template>

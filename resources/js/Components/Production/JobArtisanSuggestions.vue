<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { ref, watch } from "vue"
import axios from "axios"
import StepArtisanSuggestions, { type ArtisanSuggestion } from "@/Components/Production/StepArtisanSuggestions.vue"

export type SuggestionJob = {
    job_order_id?: number | null
    ids?: number[]
    lines?: { artefact_id: number, quantity: number, steps?: number[] | null, repack_from?: number | null, repack_sources?: { org_stock_id: number, quantity: number }[] | null }[]
}

const props = defineProps<{
    job: SuggestionJob
    assignedId?: number | null
    stacked?: boolean
}>()

defineEmits<{ assign: [employeeId: number] }>()

const suggestions = ref<ArtisanSuggestion[]>([])

watch(() => JSON.stringify(props.job), (_job, _previous, onCleanup) => {
    suggestions.value = []
    if (!props.job.job_order_id && !props.job.ids?.length && !props.job.lines?.length) return

    const controller = new AbortController()
    const timer = setTimeout(async () => {
        try {
            const { data } = await axios.get(route("grp.org.productions.show.to_produce.job_artisan_suggestions", [route().params["organisation"], route().params["production"]]), { params: props.job, signal: controller.signal })
            suggestions.value = data
        } catch {
            if (!controller.signal.aborted) suggestions.value = []
        }
    }, 300)
    onCleanup(() => {
        clearTimeout(timer)
        controller.abort()
    })
}, { immediate: true })
</script>

<template>
    <StepArtisanSuggestions :suggestions="suggestions" :assignedId="assignedId ?? null" :stacked="stacked" showClockedIn @assign="(employeeId) => $emit('assign', employeeId)" />
</template>

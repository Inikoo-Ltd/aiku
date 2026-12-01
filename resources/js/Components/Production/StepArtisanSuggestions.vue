<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { unitWord, type Countable } from "@/Composables/packs"
import { useLocaleStore } from "@/Stores/locale"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faUserPlus } from "@fal"

library.add(faCheck, faUserPlus)

export type ArtisanSuggestion = {
    id: number
    name: string
    rate?: number
    low?: number | null
    high?: number | null
    hours: number
    sessions: number
    steps?: number
    clocked_in: boolean
}

defineProps<{
    suggestions: ArtisanSuggestion[]
    assignedId: number | null
    unit?: Countable
    stacked?: boolean
    showClockedIn?: boolean
}>()

defineEmits<{ assign: [employeeId: number] }>()

const locale = useLocaleStore()

const hoursLabel = (hours: number) => (hours < 0.1 ? ctrans("under 0.1 h") : ctrans("about :hours h", { hours: locale.number(hours) }))

const sessionsLabel = (suggestion: ArtisanSuggestion) => ((suggestion.steps ?? 1) > 1
    ? ctrans("at least :count sessions on each of :steps steps", { count: suggestion.sessions, steps: suggestion.steps as number })
    : ctransChoice(":count session|:count sessions", suggestion.sessions))
</script>

<template>
    <div v-if="suggestions.length" class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-gray-500" :class="stacked ? 'flex-col' : 'items-center'">
        <span class="whitespace-nowrap">{{ unit ? ctrans("Fastest") : ctrans("Fastest for the whole job") }}:</span>
        <span v-for="suggestion in suggestions" :key="suggestion.id" class="flex items-center gap-1 tabular-nums" :class="stacked ? 'flex-wrap' : 'whitespace-nowrap'">
            <span v-if="suggestion.id === assignedId" class="font-medium text-gray-700">
                <FontAwesomeIcon icon="fal fa-check" class="text-green-600" fixed-width aria-hidden="true" />
                {{ suggestion.name }}
            </span>
            <Button v-else type="tertiary" size="xxs" :label="suggestion.name" @click="$emit('assign', suggestion.id)">
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-user-plus" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <span>
                <template v-if="unit && suggestion.rate">{{ ctrans(":rate :unit per hour", { rate: locale.number(suggestion.rate), unit: unitWord(unit) }) }} · </template>
                <template v-if="unit && suggestion.low && suggestion.high">{{ ctrans("usually :low–:high", { low: locale.number(suggestion.low), high: locale.number(suggestion.high) }) }} · </template>
                {{ hoursLabel(suggestion.hours) }}
                · {{ sessionsLabel(suggestion) }}
                <template v-if="showClockedIn && !suggestion.clocked_in">· {{ ctrans("not clocked in today") }}</template>
            </span>
        </span>
    </div>
</template>

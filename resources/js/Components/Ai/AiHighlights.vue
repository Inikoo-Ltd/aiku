<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 01 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script lang="ts">
export interface AuraHighlights {
    rate: number | null
    decided: number
    target: number
    this_week: number | null
    last_week: number | null
    low_shops: number
    low_below: number
    questions: number
}

export interface MerlinHighlights {
    name: string
    currency: string
    conversations: number
    orders: number
    revenue: number
    cost: number
    cost_currency: string
    paused: string[]
}
</script>

<script setup lang="ts">
import { computed } from "vue"
import { Link } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import AuraIcon from "@/Components/Chat/Agent/AuraIcon.vue"
import { faExclamationTriangle, faHatWizard } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"

const props = defineProps<{
    aura: AuraHighlights
    merlin: MerlinHighlights | null
}>()

const locale = useLocaleStore()

const percent = (rate: number | null) => rate === null ? "—" : rate + "%"

const auraFigures = computed(() => [
    {
        label: ctrans("Suggestions taken"),
        value: percent(props.aura.rate),
        note: ctrans("of :count, target :target%", { count: props.aura.decided.toLocaleString(), target: props.aura.target }),
        valueClass: props.aura.rate !== null && props.aura.rate >= props.aura.target ? "text-green-700" : "text-gray-900",
    },
    { label: ctrans("Taken this week"), value: percent(props.aura.this_week), note: ctrans("last week :rate", { rate: percent(props.aura.last_week) }), valueClass: "text-gray-900" },
    { label: ctrans("Shops below :rate%", { rate: props.aura.low_below }), value: props.aura.low_shops.toLocaleString(), note: "", valueClass: props.aura.low_shops ? "text-amber-700" : "text-gray-900" },
    { label: ctrans("Questions from staff"), value: props.aura.questions.toLocaleString(), note: "", valueClass: "text-gray-900" },
])

const merlinFigures = computed(() => props.merlin ? [
    { label: ctrans("Sales after its advice"), value: locale.currencyFormat(props.merlin.currency, props.merlin.revenue) },
    { label: ctrans("Orders"), value: props.merlin.orders.toLocaleString() },
    { label: ctrans("Conversations"), value: props.merlin.conversations.toLocaleString() },
    { label: ctrans("AI cost"), value: locale.currencyFormat(props.merlin.cost_currency, props.merlin.cost) },
] : [])
</script>

<template>
    <div class="grid gap-6" :class="merlin ? 'xl:grid-cols-2' : ''">
        <Link v-if="merlin" :href="route('grp.ai.shopping_assistant.show')" class="block rounded-xl border border-gray-200 bg-white p-4 shadow-sm hover:bg-gray-50">
            <div class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-2 font-semibold text-gray-800">
                    <FontAwesomeIcon :icon="faHatWizard" fixed-width aria-hidden="true" />{{ merlin.name }}
                </span>
                <span class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Last 30 days") }}</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div v-for="figure in merlinFigures" :key="figure.label">
                    <div class="text-xs text-gray-500">{{ figure.label }}</div>
                    <div class="mt-1 text-xl font-semibold tabular-nums text-gray-900">{{ figure.value }}</div>
                </div>
            </div>
            <div v-if="merlin.paused.length" class="mt-3 text-xs text-amber-700">
                <FontAwesomeIcon :icon="faExclamationTriangle" fixed-width aria-hidden="true" />
                {{ ctrans("Monthly AI budget used up: :websites", { websites: merlin.paused.join(", ") }) }}
            </div>
        </Link>

        <Link :href="route('grp.chat.ai.acceptance')" class="block rounded-xl border border-gray-200 bg-white p-4 shadow-sm hover:bg-gray-50">
            <div class="flex items-center justify-between gap-2">
                <span class="flex items-center gap-2 font-semibold text-gray-800">
                    <AuraIcon class="h-4 w-4" />Aura
                </span>
                <span class="whitespace-nowrap text-xs text-gray-500">{{ ctrans("Last 28 days") }}</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div v-for="figure in auraFigures" :key="figure.label">
                    <div class="text-xs text-gray-500">{{ figure.label }}</div>
                    <div class="mt-1 text-xl font-semibold tabular-nums" :class="figure.valueClass">{{ figure.value }}</div>
                    <div v-if="figure.note" class="text-xs text-gray-500">{{ figure.note }}</div>
                </div>
            </div>
        </Link>
    </div>
</template>

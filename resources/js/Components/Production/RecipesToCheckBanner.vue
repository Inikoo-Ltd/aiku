<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 24 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import { FontAwesomeIcon } from '@fortawesome/vue-fontawesome'
import { faExclamationTriangle, faChevronRight } from '@fal'
import { routeType } from '@/types/route'
import { ctrans } from '@/Composables/useTrans'

export interface RecipesToCheck {
    production: string
    number: number
    number_on_open_jobs: number
    route: routeType | null
}

defineProps<{
    data: RecipesToCheck
    showProduction?: boolean
}>()
</script>

<template>
    <component
        :is="data.route ? Link : 'div'"
        :href="data.route ? route(data.route.name, data.route.parameters) : undefined"
        class="flex items-center gap-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-700"
        :class="data.route ? 'hover:bg-red-100' : ''">
        <FontAwesomeIcon :icon="faExclamationTriangle" class="text-2xl text-red-500" fixed-width aria-hidden="true" />
        <span class="text-3xl font-semibold tabular-nums">{{ data.number }}</span>
        <span class="mr-auto min-w-0">
            <span class="block font-medium">
                {{ data.number === 1 ? ctrans('Recipe to check') : ctrans('Recipes to check') }}<template v-if="showProduction"> · {{ data.production }}</template>
            </span>
            <span class="block text-sm">
                {{ ctrans('Their raw material quantities look wrong, so making them takes the wrong stock.') }}
                <span v-if="data.number_on_open_jobs" class="font-medium">{{ ctrans('On open jobs now: :count', { count: data.number_on_open_jobs }) }}</span>
            </span>
        </span>
        <FontAwesomeIcon v-if="data.route" :icon="faChevronRight" class="text-red-500" fixed-width aria-hidden="true" />
    </component>
</template>

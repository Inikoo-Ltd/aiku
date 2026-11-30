<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faRoute } from "@fal"

type Choice = { title: string, reasons: string[] }

defineProps<{
    data: Choice & { not_possible_yet: Choice | null }
}>()
</script>

<template>
    <div class="m-3 flex items-start gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2 text-sm text-gray-700">
        <FontAwesomeIcon :icon="faRoute" class="mt-0.5 text-gray-400" fixed-width aria-hidden="true" />
        <div class="min-w-0">
            <div>{{ data.title }}</div>
            <div class="text-xs text-gray-500">{{ data.reasons.join(" · ") }}</div>
            <template v-if="data.not_possible_yet">
                <div class="mt-1">{{ data.not_possible_yet.title }}</div>
                <div class="text-xs text-gray-500">{{ data.not_possible_yet.reasons.join(" · ") }}</div>
            </template>
        </div>
    </div>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 23 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationCircle } from "@fas"

defineProps<{ report: { summary: string; url: string | null } }>()
</script>

<template>
    <div class="flex w-fit items-start gap-1 text-xs text-red-700">
        <FontAwesomeIcon :icon="faExclamationCircle" fixed-width class="mt-0.5" aria-hidden="true" />
        <Link v-if="report.url" :href="report.url" class="underline decoration-red-300 underline-offset-2 hover:decoration-red-700">{{ report.summary }}</Link>
        <span v-else>{{ report.summary }}</span>
    </div>
</template>

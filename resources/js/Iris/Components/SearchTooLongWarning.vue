<script setup lang="ts">
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faExclamationTriangle } from "@fal"
import { searchTooLong } from "@/Iris/Composables/useSearchRoute"

defineProps<{
    query: string
}>()
</script>

<template>
    <div role="alert" class="flex items-center gap-2 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-left text-sm text-amber-800">
        <FontAwesomeIcon :icon="faExclamationTriangle" class="shrink-0 text-amber-500" fixed-width aria-hidden="true" />
        <span>{{ searchTooLong(query) }}</span>
    </div>
</template>

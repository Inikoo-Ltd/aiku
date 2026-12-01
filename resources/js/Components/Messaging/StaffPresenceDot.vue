<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { presenceLabel, presenceOf } from "@/Composables/useStaffPresence"

const props = withDefaults(defineProps<{
    userId?: number | null
    size?: string
    ring?: string
}>(), { userId: null, size: "h-2 w-2", ring: "ring-white" })

const presence = computed(() => presenceOf(props.userId))
const label = computed(() => (props.userId ? presenceLabel(props.userId) : ""))
</script>

<template>
    <span
        v-if="userId"
        role="img"
        class="shrink-0 rounded-full ring-1"
        :class="[size, ring, {
            'bg-green-500': presence === 'online',
            'bg-yellow-400': presence === 'idle',
            'bg-violet-400': presence === 'focus',
            'bg-gray-400': presence === 'offline',
        }]"
        :title="label"
        :aria-label="label" />
</template>

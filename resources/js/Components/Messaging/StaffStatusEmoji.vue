<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { leaveUntilOf, presenceLabel, quietUntilOf, statusOf } from "@/Composables/useStaffPresence"

const props = defineProps<{ userId?: number | null }>()

const status = computed(() => statusOf(props.userId))
const quietLabel = computed(() => (props.userId && quietUntilOf(props.userId) && !leaveUntilOf(props.userId) ? presenceLabel(props.userId) : ""))
</script>

<template>
    <span v-if="status || quietLabel" class="shrink-0 font-normal">
        <span v-if="quietLabel" role="img" :title="quietLabel" :aria-label="quietLabel">🧘</span>
        <span v-if="status" role="img" :title="status.label" :aria-label="status.label">{{ status.emoji }}</span>
    </span>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 30 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { statusOf } from "@/Composables/useStaffPresence"

const props = defineProps<{ userId?: number | null }>()

const status = computed(() => statusOf(props.userId))
</script>

<template>
    <span v-if="status" class="shrink-0 font-normal" role="img" :title="status.label" :aria-label="status.label">{{ status.emoji }}</span>
</template>

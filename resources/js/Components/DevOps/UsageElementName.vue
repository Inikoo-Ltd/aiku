<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 18:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { elementName } from "@/Components/DevOps/usage"

const props = defineProps<{ element: string }>()
const name = computed(() => elementName(props.element))
</script>

<template>
    <span :title="element"><span class="rounded bg-gray-100 px-1 py-0.5 text-[10px] font-medium text-gray-600">{{ name.kind }}</span><span class="ml-1.5 font-mono font-normal text-gray-700">{{ name.target }}</span></span>
</template>

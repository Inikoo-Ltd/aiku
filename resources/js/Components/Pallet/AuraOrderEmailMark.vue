<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 09 Dec 2026, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import AuraAvatar from "@/Components/Chat/Agent/AuraAvatar.vue"
import { ctrans } from "@/Composables/useTrans"
</script>

<template>
    <AuraAvatar class="h-4 w-4 shrink-0" :label="ctrans(`Created by Aura from the customer's email`)" />
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import { capitalize } from "@/Composables/capitalize"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faMousePointer } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import UsagePanel, { Usage, UsageDetailData } from "@/Components/DevOps/UsagePanel.vue"

library.add(faMousePointer)

defineProps<{
    title: string
    pageHead: PageHeadingTypes
    usage?: Usage | null
    usageDetail?: UsageDetailData | null
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="p-4">
        <UsagePanel :usage="usage" :detail="usageDetail" />
    </div>
</template>

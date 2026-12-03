<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 27 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head } from "@inertiajs/vue3"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import CallSummaryView, { type CallSummaryRecording } from "@/Components/Messaging/CallSummaryView.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faMicrophone } from "@fal"

library.add(faMicrophone)

defineProps<{
    title: string
    pageHead: PageHeadingTypes
    recording: CallSummaryRecording
}>()
</script>

<template>
    <Head :title="title" />
    <PageHeading :data="pageHead" />

    <div class="mx-auto max-w-3xl px-4 py-6">
        <CallSummaryView :recording="recording" show-title />
    </div>
</template>

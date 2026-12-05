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
import { faChartLine } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { GroupData, SectionData } from "@/Components/DevOps/telemetry"
import TelemetryPanel, { Telemetry } from "@/Components/DevOps/TelemetryPanel.vue"
import { Trace } from "@/Components/DevOps/TraceWaterfall.vue"
import { ExceptionDetailData } from "@/Components/DevOps/ExceptionDetail.vue"
import { Logs } from "@/Components/DevOps/LogsView.vue"

library.add(faChartLine)

defineProps<{
    title: string
    pageHead: PageHeadingTypes
    telemetry?: Telemetry | null
    telemetryTrace?: Trace | null
    telemetryException?: ExceptionDetailData | null
    telemetryLogs?: Logs | null
    telemetrySection?: SectionData | null
    telemetryGroup?: GroupData | null
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="p-4">
        <TelemetryPanel :telemetry="telemetry" :trace="telemetryTrace" :exception="telemetryException" :logs="telemetryLogs" :section="telemetrySection" :group="telemetryGroup" />
    </div>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 05 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { capitalize } from "@/Composables/capitalize"
import { ctrans } from "@/Composables/useTrans"
import PageHeading from "@/Components/Headings/PageHeading.vue"
import { PageHeadingTypes } from "@/types/PageHeading"
import { faDatabase, faExclamationTriangle, faServer } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { computed } from "vue"
import ServerUsageCard, { ServerSummary } from "@/Components/DevOps/ServerUsageCard.vue"
import DatabaseReplicas, { DatabaseReplica } from "@/Components/DevOps/DatabaseReplicas.vue"
import DatabaseBackups, { DatabaseBackupsReport } from "@/Components/DevOps/DatabaseBackups.vue"
import DisasterRecovery, { DisasterRecoveryReport } from "@/Components/DevOps/DisasterRecovery.vue"
import ServerAlerts, { ServerAlertsReport } from "@/Components/DevOps/ServerAlerts.vue"
import { LiveServerReading, useLiveServerMetrics } from "@/Composables/useLiveServerMetrics"

library.add(faDatabase, faExclamationTriangle, faServer)

const props = defineProps<{
    title: string
    pageHead: PageHeadingTypes
    servers: ServerSummary[]
    liveReadings: Record<string, LiveServerReading[]>
    databaseReplicas: DatabaseReplica[]
    databaseBackups: DatabaseBackupsReport | null
    disasterRecovery: DisasterRecoveryReport
    alerts: ServerAlertsReport | null
}>()

const { readings: liveReadings } = useLiveServerMetrics(props.liveReadings)

const problems = computed(() => [
    ...props.databaseReplicas.map((replica) => replica.issue),
    ...(props.databaseBackups ? [props.databaseBackups.archive_issue, props.databaseBackups.backup_issue] : []),
].filter((issue): issue is string => !!issue).map((issue) => issue.replace(/`/g, "")))

const serverGroups = computed(() => props.servers.reduce<Record<string, ServerSummary[]>>((groups, server) => {
    (groups[server.group] ??= []).push(server)
    return groups
}, {}))
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div v-if="problems.length" class="mx-4 mt-3 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <div class="flex items-center gap-x-2 font-semibold">
            <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-red-600" fixed-width aria-hidden="true" />
            {{ ctrans(":count problem(s) with the production database", { count: problems.length }) }}
        </div>
        <ul class="mt-1.5 list-disc space-y-1 pl-9">
            <li v-for="problem in problems" :key="problem">{{ problem }}</li>
        </ul>
    </div>
    <div v-if="disasterRecovery.issue" class="mx-4 mt-3 flex items-center gap-x-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm font-semibold text-red-800" role="alert">
        <FontAwesomeIcon icon="fal fa-exclamation-triangle" class="text-red-600" fixed-width aria-hidden="true" />
        {{ disasterRecovery.issue }}
    </div>

    <div class="p-4">
        <ServerAlerts v-if="alerts" :report="alerts" class="mb-6" />
        <div class="mb-6 grid grid-cols-1 gap-6 xl:flex">
            <section v-for="(groupServers, group) in serverGroups" :key="group" class="min-w-0" :style="{ flexGrow: groupServers.length, flexBasis: 0, '--cols': groupServers.length }">
                <h4 class="mb-2 text-xs font-medium uppercase tracking-wide text-gray-500">{{ ctrans(group) }}</h4>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-[repeat(var(--cols),minmax(0,1fr))]">
                    <Link v-for="server in groupServers" :key="server.slug" :href="route('grp.devops.servers.show', [server.slug])" class="block hover:shadow">
                        <ServerUsageCard :server="server" :live="liveReadings[server.slug]" />
                    </Link>
                </div>
            </section>
        </div>
        <DatabaseReplicas v-if="databaseReplicas.length" :replicas="databaseReplicas" class="mb-6" />
        <DatabaseBackups v-if="databaseBackups && (databaseBackups.archive_mode || databaseBackups.backups.length)" :report="databaseBackups" class="mb-6" />
        <DisasterRecovery :report="disasterRecovery" class="mb-6" />
    </div>
</template>

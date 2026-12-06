<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 07 Dec 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { Link } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheckCircle, faSirenOn } from "@fal"
import MessageAlertCard from "@/Components/Messaging/MessageAlertCard.vue"
import type { StaffAlert } from "@/Stores/staff-messaging"

library.add(faCheckCircle, faSirenOn)

export interface ServerAlertsReport {
    feed_ulid: string
    alerts: (StaffAlert & { title: string })[]
}

const props = defineProps<{ report: ServerAlertsReport }>()

const openAlerts = computed(() => props.report.alerts.filter((alert) => alert.status !== "resolved"))
const recentlyResolved = computed(() => props.report.alerts.filter((alert) => alert.status === "resolved"))
</script>

<template>
    <section class="rounded-lg border border-gray-200 bg-white p-3">
        <div class="flex items-center gap-x-2">
            <FontAwesomeIcon icon="fal fa-siren-on" class="text-red-600" fixed-width aria-hidden="true" />
            <h3 class="text-sm font-semibold text-gray-800">{{ ctrans("Alerts") }}</h3>
            <span v-if="openAlerts.length" class="rounded-full bg-red-100 px-1.5 text-xs font-medium text-red-700">{{ openAlerts.length }}</span>
            <Link :href="route('grp.chat.staff.show', [report.feed_ulid])" class="ml-auto text-xs text-gray-500 hover:text-gray-800 hover:underline" data-track="action:devops-alerts-open-verba">{{ ctrans("Open in Verba") }}</Link>
        </div>

        <p v-if="!openAlerts.length" class="mt-2 flex items-center gap-x-2 text-sm text-green-700">
            <FontAwesomeIcon icon="fal fa-check-circle" fixed-width aria-hidden="true" />
            {{ ctrans("No open alerts") }}
        </p>

        <ul v-if="openAlerts.length" class="mt-2 space-y-3">
            <li v-for="alert in openAlerts" :key="alert.id">
                <p class="text-sm font-medium text-gray-800">{{ alert.title }}</p>
                <MessageAlertCard :alert="alert" />
            </li>
        </ul>

        <template v-if="recentlyResolved.length">
            <h4 class="mt-4 text-xs font-medium uppercase tracking-wide text-gray-500">{{ ctrans("Resolved in the last 24 hours") }}</h4>
            <ul class="mt-2 space-y-3 opacity-70">
                <li v-for="alert in recentlyResolved" :key="alert.id">
                    <p class="text-sm text-gray-700">{{ alert.title }}</p>
                    <MessageAlertCard :alert="alert" />
                </li>
            </ul>
        </template>
    </section>
</template>

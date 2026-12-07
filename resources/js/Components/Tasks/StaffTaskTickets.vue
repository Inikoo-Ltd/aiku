<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 04 Dec 2026 12:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import Icon from "@/Components/Icon.vue"
import { ctrans } from "@/Composables/useTrans"
import { ticketRoute } from "@/Composables/useTicketsRoute"

defineProps<{
    tickets: { id: number; reference: string; subject: string; status_label: string; status_icon: any }[]
}>()
</script>

<template>
    <span v-if="tickets.length" class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
        {{ ctrans("Tickets") }}:
        <span v-for="ticket in tickets" :key="ticket.id" class="flex min-w-0 items-center gap-1">
            <span v-tooltip="ticket.status_label" class="shrink-0"><Icon :data="ticket.status_icon" /></span>
            <Link v-tooltip="ticket.subject" :href="ticketRoute(ticket.reference)" class="whitespace-nowrap text-[var(--app-accent-strong)] hover:underline">{{ ticket.reference }}</Link>
        </span>
    </span>
</template>

<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 03 Sep 2026 10:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Head, Link } from "@inertiajs/vue3"
import { ctrans } from "@/Composables/useTrans"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { capitalize } from "@/Composables/capitalize"
import PageHeading from "@/Components/Headings/PageHeadingPublic.vue"
import TicketThread from "@/Components/Tickets/TicketThread.vue"
import TicketRating from "@/Components/Tickets/TicketRating.vue"
import Icon from "@/Components/Icon.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faPlus } from "@fal"

library.add(faPlus)

defineProps<{
    pageHead: any
    title: string
    ticket: any
    comments: any[]
    can_rate: boolean
    closed_to_replies: string | null
    routes: { comment: { name: string; parameters: Record<string, unknown> }; rate: { name: string; parameters: Record<string, unknown> } }
}>()
</script>

<template>
    <Head :title="capitalize(title)" />
    <PageHeading :data="pageHead" />
    <div class="p-4 max-w-3xl space-y-4">
        <div class="flex items-center gap-3">
            <span class="text-sm text-gray-600"><Icon :data="ticket.status_icon" /> {{ ticket.status_label }}</span>
        </div>
        <TicketRating :rating="ticket.rating" :rating-comment="ticket.rating_comment" :can-rate="can_rate" :rate-route="routes.rate" />
        <TicketThread :ticket="ticket" :comments="comments" :comment-route="routes.comment" :closed-to-replies="closed_to_replies">
            <template #closed-actions>
                <Link :href="route('retina.dropshipping.tickets.create')"><Button type="tertiary" :label="ctrans('Open a new ticket')"><template #icon><FontAwesomeIcon icon="fal fa-plus" class="text-green-600" fixed-width /></template></Button></Link>
            </template>
        </TicketThread>
    </div>
</template>

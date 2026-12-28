<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 09 Dec 2026 12:20:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed } from "vue"
import { ctrans } from "@/Composables/useTrans"
import type { StaffConversation, StaffMemberEvent } from "@/Stores/staff-messaging"
import { dateLocale } from "@/Composables/dateLocale"

const props = defineProps<{ conversation: StaffConversation }>()

const history = computed(() => [...(props.conversation.member_events ?? [])].reverse())
const whatOf = (kind: StaffMemberEvent["kind"]) => ({
    created: ctrans("Created it"),
    invited: ctrans("Invited"),
    joined: ctrans("Joined it"),
    left: ctrans("Left it"),
    removed: ctrans("Removed, no longer works here"),
    opened: ctrans("Made it open"),
    made_private: ctrans("Made it private"),
    kicked: ctrans("Removed"),
    members_invite: ctrans("Let every member invite people"),
    creator_invites: ctrans("Let only the creator invite people"),
    photo_changed: ctrans("Changed the photo"),
    photo_removed: ctrans("Removed the photo"),
})[kind]
const whenOf = (at: string) => new Date(at).toLocaleString(dateLocale(), { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" })
</script>

<template>
    <div class="overflow-y-auto px-4 py-3">
        <p class="mb-3 text-sm text-gray-500">
            {{ conversation.is_open ? ctrans("Open now: anyone in aiku can find it and join.") : ctrans("Private now: only invited people can see it.") }}
        </p>
        <div v-if="history.length" class="max-w-3xl">
            <table class="w-full text-sm">
                <thead class="sticky top-0 bg-white">
                    <tr class="border-b border-gray-200 text-left text-xs text-gray-500">
                        <th class="whitespace-nowrap py-1.5 pr-3 font-medium">{{ ctrans("When") }}</th>
                        <th class="whitespace-nowrap py-1.5 pr-3 font-medium">{{ ctrans("Who") }}</th>
                        <th class="whitespace-nowrap py-1.5 pr-3 font-medium">{{ ctrans("What") }}</th>
                        <th class="whitespace-nowrap py-1.5 font-medium">{{ ctrans("Person") }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="event in history" :key="`${event.kind}-${event.user_id}-${event.subject_id ?? ''}-${event.at}`">
                        <td class="whitespace-nowrap py-1.5 pr-3 text-gray-500">{{ whenOf(event.at) }}</td>
                        <td class="py-1.5 pr-3 text-gray-900">{{ event.name ?? ctrans("Someone") }}</td>
                        <td class="whitespace-nowrap py-1.5 pr-3" :class="event.kind === 'opened' ? 'font-medium text-amber-700' : 'text-gray-700'">{{ whatOf(event.kind) }}</td>
                        <td class="py-1.5 text-gray-700">{{ event.subject_name ?? "" }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="text-sm text-gray-500">{{ ctrans("Nothing recorded yet.") }}</p>
    </div>
</template>

<script setup lang="ts">
import Drawer from "@/Components/Utils/Drawer.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faUser, faUsers } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@/Common/Components/Image.vue"
import { ctrans } from "@/Composables/useTrans"
import type { StaffParticipant } from "@/Stores/staff-messaging"

library.add(faUser, faUsers)

defineProps<{
    name: string
    memberCount?: number
    participants?: StaffParticipant[]
}>()

const visible = defineModel<boolean>("visible", { required: true })
</script>

<template>
    <Drawer v-model:visible="visible" position="bottom" :header="name" class="!h-auto !max-h-[75dvh] !rounded-t-2xl font-desk" :pt="{ header: { class: '!py-2' }, title: { class: '!truncate !text-base !font-semibold' }, content: { class: '!pb-[calc(1rem+env(safe-area-inset-bottom))]' } }">
        <div class="space-y-3 text-sm text-gray-700">
            <p v-if="memberCount" class="flex items-center gap-2">
                <FontAwesomeIcon icon="fal fa-users" class="text-gray-400" fixed-width aria-hidden="true" />
                {{ memberCount === 1 ? ctrans("1 member") : ctrans(":count members", { count: String(memberCount) }) }}
            </p>
            <slot :close="() => (visible = false)" />
            <ul v-if="participants?.length" class="space-y-2">
                <li v-for="person in participants" :key="person.id" class="flex items-center gap-3">
                    <span class="h-8 w-8 shrink-0 overflow-hidden rounded-full bg-gray-100">
                        <Image v-if="person.avatar" :src="person.avatar" :alt="person.name" image-cover />
                        <FontAwesomeIcon v-else icon="fal fa-user" class="flex h-full w-full items-center justify-center text-gray-400" fixed-width aria-hidden="true" />
                    </span>
                    <span class="min-w-0 truncate">{{ person.name }}</span>
                </li>
            </ul>
        </div>
    </Drawer>
</template>

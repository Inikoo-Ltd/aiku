<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { formatDistanceToNowStrict } from "date-fns"
import Image from "@/Common/Components/Image.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import type { SharedItem } from "@/Components/Messaging/FilesAndLinksPanel.vue"
import { ctrans } from "@/Composables/useTrans"
import { useVerbaRoom } from "@/Composables/useVerbaRoom"
import { presenceOf } from "@/Composables/useStaffPresence"
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffProfileTrigger from "@/Components/Messaging/StaffProfileTrigger.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"

type Member = { id: number; name: string; avatar?: object | null }

const props = defineProps<{
    conversation: {
        ulid: string
        name: string | null
        participants: Member[]
    }
}>()

const FILES_SHOWN = 5

const { isRoomCollapsed } = useVerbaRoom("desk")

const week = ref<{ messages: number; people: number } | null>(null)
const latestFiles = ref<SharedItem[]>([])
const creatorId = ref<number | null>(null)

const load = async () => {
    const ulid = props.conversation.ulid
    const [room, files] = await Promise.allSettled([
        axios.get(route("grp.chat.staff.conversations.desk-room", { staffConversation: ulid })),
        axios.get(route("grp.chat.staff.conversations.files-links", { staffConversation: ulid }), { params: { kind: "all", sort: "newest" } }),
    ])
    if (ulid !== props.conversation.ulid) {
        return
    }
    week.value = room.status === "fulfilled" ? room.value.data.week : { messages: 0, people: 0 }
    creatorId.value = room.status === "fulfilled" ? room.value.data.creator_id ?? null : null
    latestFiles.value = files.status === "fulfilled" ? files.value.data.items.slice(0, FILES_SHOWN) : []
}

watch(() => props.conversation.ulid, () => {
    week.value = null
    latestFiles.value = []
    creatorId.value = null
    load()
}, { immediate: true })

const isOffline = (member: Member) => presenceOf(member.id) === "offline"

const members = computed(() => [...props.conversation.participants].sort((a, b) =>
    Number(isOffline(a)) - Number(isOffline(b)) || a.name.localeCompare(b.name)))

const onlineCount = computed(() => members.value.filter((member) => !isOffline(member)).length)

const titleOf = (item: SharedItem) => item.file?.name ?? item.media?.name ?? item.link?.text ?? ""
const hrefOf = (item: SharedItem) => item.link?.url ?? item.file?.url ?? item.file?.external_url ?? item.media?.image?.original ?? item.media?.gif_url ?? undefined
const iconOf = (item: SharedItem) => item.kind === "link" ? "fal fa-link" : item.kind === "media" ? "fal fa-image" : "fal fa-file"
</script>

<template>
    <div class="hidden shrink-0 lg:flex">
        <aside v-show="!isRoomCollapsed" class="flex w-72 flex-col overflow-y-auto border-l border-gray-200 bg-white text-sm" :aria-label="ctrans('V·Desk details')">
            <div class="border-b border-gray-100 px-4 py-5 text-center font-semibold text-gray-900">{{ conversation.name }}</div>

            <div v-if="!week" class="flex justify-center py-6"><LoadingIcon /></div>
            <template v-else>
                <section class="border-b border-gray-100 px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("This week") }}</h3>
                    <p v-if="!week.messages" class="text-gray-400">{{ ctrans("No messages yet") }}</p>
                    <p v-else class="text-gray-700">
                        {{ week.messages === 1 ? ctrans("1 message") : ctrans(":count messages", { count: week.messages }) }}
                        {{ week.people === 1 ? ctrans("from 1 person") : ctrans("from :count people", { count: week.people }) }}
                    </p>
                </section>

                <section class="border-b border-gray-100 px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Latest files") }}</h3>
                    <p v-if="!latestFiles.length" class="text-xs text-gray-400">{{ ctrans("Nothing shared yet") }}</p>
                    <a v-for="item in latestFiles" :key="item.key" :href="hrefOf(item)" target="_blank" rel="noopener" class="flex items-center gap-2 rounded px-1 py-1 text-gray-700 hover:bg-gray-50">
                        <FontAwesomeIcon :icon="iconOf(item)" class="text-gray-400" fixed-width aria-hidden="true" />
                        <span class="min-w-0 flex-1 truncate">{{ titleOf(item) }}</span>
                        <span v-if="item.sent_at" class="shrink-0 text-xs text-gray-400">{{ formatDistanceToNowStrict(new Date(item.sent_at)) }}</span>
                    </a>
                </section>

                <section class="px-4 py-3">
                    <h3 class="mb-1.5 flex items-baseline gap-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">
                        {{ ctrans("Members (:count)", { count: members.length }) }}
                        <span class="font-normal normal-case tracking-normal text-gray-400">{{ ctrans(":count online", { count: onlineCount }) }}</span>
                    </h3>
                    <StaffProfileTrigger v-for="member in members" :key="member.id" :user-id="member.id" class="w-full">
                        <span class="flex w-full items-center gap-2 rounded py-1 hover:bg-gray-50" tabindex="0">
                            <span class="relative shrink-0">
                                <span class="block h-6 w-6 overflow-hidden rounded-full bg-gray-200 transition" :class="{ 'opacity-50 grayscale': isOffline(member) }">
                                    <Image v-if="member.avatar" :src="member.avatar" :alt="member.name" image-cover />
                                    <span v-else class="flex h-full items-center justify-center text-[10px] text-gray-600">{{ member.name[0] }}</span>
                                </span>
                                <StaffPresenceDot :user-id="member.id" ring="ring-white ring-2" class="absolute -bottom-0.5 -right-0.5" />
                            </span>
                            <span class="min-w-0 truncate" :class="isOffline(member) ? 'text-gray-400' : 'text-gray-800'">{{ member.name }}</span>
                            <StaffStatusEmoji :user-id="member.id" />
                            <span v-if="member.id === creatorId" class="ml-auto shrink-0 rounded bg-[var(--app-accent-soft)] px-1.5 text-[10px] font-medium text-[var(--app-accent-deep)]">{{ ctrans("Creator") }}</span>
                        </span>
                    </StaffProfileTrigger>
                </section>
            </template>
        </aside>
    </div>
</template>

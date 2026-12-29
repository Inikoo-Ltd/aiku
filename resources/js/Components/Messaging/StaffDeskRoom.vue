<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sun, 29 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import ToggleSwitch from "primevue/toggleswitch"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { formatDistanceToNowStrict } from "date-fns"
import Image from "@/Common/Components/Image.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import type { SharedItem } from "@/Components/Messaging/FilesAndLinksPanel.vue"
import type { StaffConversation, StaffParticipant } from "@/Stores/staff-messaging"
import { ctrans } from "@/Composables/useTrans"
import { useVerbaRoom } from "@/Composables/useVerbaRoom"
import { presenceOf } from "@/Composables/useStaffPresence"
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffProfileTrigger from "@/Components/Messaging/StaffProfileTrigger.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { faCamera, faExclamationTriangle, faTimes, faTrashAlt, faUserMinus } from "@fal"

const props = defineProps<{ conversation: StaffConversation }>()

const FILES_SHOWN = 5

const { isRoomCollapsed } = useVerbaRoom("desk")

const week = ref<{ messages: number; people: number } | null>(null)
const latestFiles = ref<SharedItem[]>([])
const roomCreatorId = ref<number | null>(null)
const creatorId = computed(() => props.conversation.creator_id ?? roomCreatorId.value)
const canManage = computed(() => !!props.conversation.can_manage && !props.conversation.my_left_at)

const problem = ref<string | null>(null)
const confirmingRemoveId = ref<number | null>(null)
const removeProblem = ref<string | null>(null)
const removingId = ref<number | null>(null)
const isSavingSetting = ref(false)
const isSavingPhoto = ref(false)
const photoInput = ref<HTMLInputElement | null>(null)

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
    roomCreatorId.value = room.status === "fulfilled" ? room.value.data.creator_id ?? null : null
    latestFiles.value = files.status === "fulfilled" ? files.value.data.items.slice(0, FILES_SHOWN) : []
}

watch(() => props.conversation.ulid, () => {
    week.value = null
    latestFiles.value = []
    roomCreatorId.value = null
    confirmingRemoveId.value = null
    problem.value = null
    load()
}, { immediate: true })

const isOffline = (member: StaffParticipant) => presenceOf(member.id) === "offline"

const members = computed(() => [...props.conversation.participants].sort((a, b) =>
    Number(b.id === creatorId.value) - Number(a.id === creatorId.value) || Number(isOffline(a)) - Number(isOffline(b)) || a.name.localeCompare(b.name)))

const onlineCount = computed(() => members.value.filter((member) => !isOffline(member)).length)

const titleOf = (item: SharedItem) => item.file?.name ?? item.media?.name ?? item.link?.text ?? ""
const hrefOf = (item: SharedItem) => item.link?.url ?? item.file?.url ?? item.file?.external_url ?? item.media?.image?.original ?? item.media?.gif_url ?? undefined
const iconOf = (item: SharedItem) => item.kind === "link" ? "fal fa-link" : item.kind === "media" ? "fal fa-image" : "fal fa-file"

const takeUpdate = (data: Partial<StaffConversation>) => {
    props.conversation.participants = data.participants ?? props.conversation.participants
    props.conversation.member_events = data.member_events ?? props.conversation.member_events
    props.conversation.members_can_invite = data.members_can_invite ?? props.conversation.members_can_invite
    props.conversation.can_invite = data.can_invite ?? props.conversation.can_invite
    props.conversation.image = data.image ?? null
}

const firstErrorOf = (exception: any, fallback: string): string => {
    const errors = exception?.response?.status === 422 ? exception.response.data?.errors : null
    return (errors ? Object.values(errors).flat()[0] as string | undefined : undefined) ?? fallback
}

const confirmingRemove = computed(() => props.conversation.participants.find((member) => member.id === confirmingRemoveId.value) ?? null)

watch(confirmingRemoveId, () => {
    removeProblem.value = null
})

const removeMember = async (member: StaffParticipant) => {
    removingId.value = member.id
    removeProblem.value = null
    try {
        const { data } = await axios.delete(route("grp.chat.staff.conversations.members.destroy", { staffConversation: props.conversation.ulid, user: member.id }))
        takeUpdate(data.data)
        confirmingRemoveId.value = null
    } catch (exception) {
        removeProblem.value = firstErrorOf(exception, ctrans("Could not remove :name. Try again.", { name: member.name }))
    } finally {
        removingId.value = null
    }
}

const membersCanInvite = computed({
    get: () => props.conversation.members_can_invite !== false,
    set: (value: boolean) => saveMembersCanInvite(value),
})

const saveMembersCanInvite = async (value: boolean) => {
    isSavingSetting.value = true
    problem.value = null
    try {
        const { data } = await axios.patch(route("grp.chat.staff.conversations.settings.update", { staffConversation: props.conversation.ulid }), { members_can_invite: value })
        takeUpdate(data.data)
    } catch (exception) {
        problem.value = firstErrorOf(exception, ctrans("Could not save the setting. Try again."))
    } finally {
        isSavingSetting.value = false
    }
}

const choosePhoto = async (event: Event) => {
    const input = event.target as HTMLInputElement
    const file = input.files?.[0]
    input.value = ""
    if (!file) {
        return
    }
    isSavingPhoto.value = true
    problem.value = null
    try {
        const form = new FormData()
        form.append("image", file)
        const { data } = await axios.post(route("grp.chat.staff.conversations.image.update", { staffConversation: props.conversation.ulid }), form)
        takeUpdate(data.data)
    } catch (exception) {
        problem.value = firstErrorOf(exception, ctrans("Could not save the photo. Try a JPG or PNG under 2 MB."))
    } finally {
        isSavingPhoto.value = false
    }
}

const removePhoto = async () => {
    isSavingPhoto.value = true
    problem.value = null
    try {
        const { data } = await axios.delete(route("grp.chat.staff.conversations.image.destroy", { staffConversation: props.conversation.ulid }))
        takeUpdate(data.data)
    } catch (exception) {
        problem.value = firstErrorOf(exception, ctrans("Could not remove the photo. Try again."))
    } finally {
        isSavingPhoto.value = false
    }
}
</script>

<template>
    <div class="hidden shrink-0 lg:flex">
        <aside v-show="!isRoomCollapsed" class="flex w-72 flex-col overflow-y-auto border-l border-gray-200 bg-white text-sm" :aria-label="ctrans('V·Desk details')">
            <div class="flex flex-col items-center gap-2 border-b border-gray-100 px-4 py-5 text-center">
                <span class="relative">
                    <span class="flex h-16 w-16 items-center justify-center overflow-hidden rounded-full bg-gray-100 text-gray-400">
                        <Image v-if="conversation.image" :src="conversation.image" :alt="conversation.name ?? ''" image-cover />
                        <FontAwesomeIcon v-else icon="fal fa-comments" size="lg" fixed-width aria-hidden="true" />
                    </span>
                    <button
                        v-if="canManage"
                        type="button"
                        class="absolute -bottom-1 -right-1 flex h-7 w-7 items-center justify-center rounded-full border border-white bg-[var(--app-accent)] text-[var(--app-accent-text)] hover:bg-[var(--app-accent-strong)] disabled:opacity-50"
                        :disabled="isSavingPhoto"
                        v-tooltip="conversation.image ? ctrans('Change the photo') : ctrans('Add a photo')"
                        :aria-label="conversation.image ? ctrans('Change the photo') : ctrans('Add a photo')"
                        @click="photoInput?.click()">
                        <LoadingIcon v-if="isSavingPhoto" />
                        <FontAwesomeIcon v-else :icon="faCamera" fixed-width aria-hidden="true" />
                    </button>
                    <input v-if="canManage" ref="photoInput" type="file" accept="image/jpeg,image/png,image/gif,image/webp" class="hidden" @change="choosePhoto" />
                </span>
                <span class="font-semibold text-gray-900">{{ conversation.name }}</span>
                <Button v-if="canManage && conversation.image" type="tertiary" size="xs" :label="ctrans('Remove the photo')" :disabled="isSavingPhoto" @click="removePhoto">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTrashAlt" class="text-amber-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>

            <p v-if="problem" class="mx-4 mt-3 rounded bg-red-50 px-2 py-1.5 text-xs text-red-700" role="alert">{{ problem }}</p>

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

                <section v-if="canManage" class="border-b border-gray-100 px-4 py-3">
                    <h3 class="mb-1.5 text-xs font-semibold uppercase tracking-wide text-gray-500">{{ ctrans("Settings") }}</h3>
                    <label class="flex items-start justify-between gap-3">
                        <span>
                            <span class="block text-gray-800">{{ ctrans("Members can invite people") }}</span>
                            <span class="block text-xs text-gray-500">{{ membersCanInvite ? ctrans("Anyone in it can invite people and open it.") : ctrans("Only you invite people and open it.") }}</span>
                        </span>
                        <ToggleSwitch v-model="membersCanInvite" :disabled="isSavingSetting" class="shrink-0" />
                    </label>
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
                    <div v-for="member in members" :key="member.id" class="group/member">
                        <div class="flex items-center gap-1">
                            <StaffProfileTrigger :user-id="member.id" class="min-w-0 flex-1">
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
                            <button
                                v-if="canManage && member.id !== creatorId"
                                type="button"
                                class="shrink-0 rounded p-1 text-gray-400 opacity-0 hover:bg-red-50 hover:text-red-600 focus:opacity-100 group-hover/member:opacity-100"
                                v-tooltip="ctrans('Remove :name from this V·Desk', { name: member.name })"
                                :aria-label="ctrans('Remove :name from this V·Desk', { name: member.name })"
                                @click="confirmingRemoveId = member.id">
                                <FontAwesomeIcon :icon="faUserMinus" fixed-width aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </section>
            </template>
        </aside>
        <Dialog
            :visible="!!confirmingRemove"
            modal
            :header="ctrans('Remove :name?', { name: confirmingRemove?.name ?? '' })"
            :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }"
            :draggable="false"
            @update:visible="(visible) => { if (!visible) confirmingRemoveId = null }">
            <p class="text-sm text-gray-600">{{ ctrans("They keep the messages up to now and get back in only if invited again.") }}</p>
            <p v-if="removeProblem" class="mt-2 text-xs text-red-600" role="alert">{{ removeProblem }}</p>
            <template #footer>
                <div class="flex w-full gap-2">
                    <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="confirmingRemoveId = null">
                        <template #icon>
                            <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                    <Button type="tertiary" full :label="ctrans('Remove')" :loading="removingId !== null" :disabled="removingId !== null" @click="confirmingRemove && removeMember(confirmingRemove)">
                        <template #icon>
                            <FontAwesomeIcon :icon="faExclamationTriangle" class="text-amber-500" fixed-width aria-hidden="true" />
                        </template>
                    </Button>
                </div>
            </template>
        </Dialog>
    </div>
</template>

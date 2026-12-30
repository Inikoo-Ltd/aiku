<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 09 Dec 2026 10:50:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import axios from "axios"
import Dialog from "@/Components/Utils/Dialog.vue"
import AutoComplete from "@/Components/Pure/AutoComplete.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import type { StaffConversation, StaffCoworker } from "@/Stores/staff-messaging"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faTimes, faCheck, faUserPlus } from "@fal"

const props = defineProps<{ conversation: StaffConversation; buttonClass?: string }>()

const visible = ref(false)
const people = ref<StaffCoworker[]>([])
const suggestions = ref<StaffCoworker[]>([])
const error = ref<string | null>(null)
const notInvited = ref<string | null>(null)
const isSaving = ref(false)

const memberIds = computed(() => new Set(props.conversation.participants.map((participant) => participant.id)))

const isConfirmingOpen = ref(false)
const isChangingAccess = ref(false)

const open = () => {
    people.value = []
    error.value = null
    notInvited.value = null
    isConfirmingOpen.value = false
    visible.value = true
}

const setAccess = async (isOpen: boolean) => {
    isChangingAccess.value = true
    error.value = null
    try {
        const { data } = await axios.patch(route("grp.chat.staff.conversations.access.update", { staffConversation: props.conversation.ulid }), { is_open: isOpen })
        props.conversation.is_open = data.data.is_open
        props.conversation.member_events = data.data.member_events
        isConfirmingOpen.value = false
    } catch {
        error.value = ctrans("Could not change who can join. Try again.")
    } finally {
        isChangingAccess.value = false
    }
}

const search = async (event: { query: string }) => {
    const { data } = await axios.get(route("grp.chat.staff.coworkers.index"), { params: { q: event.query } })
    const chosen = new Set(people.value.map((person) => person.id))
    suggestions.value = (data.data as StaffCoworker[]).filter((person) => !chosen.has(person.id) && !memberIds.value.has(person.id))
}

const submit = async () => {
    if (!people.value.length || isSaving.value) return
    isSaving.value = true
    error.value = null
    notInvited.value = null
    try {
        const { data } = await axios.post(route("grp.chat.staff.conversations.members.store", { staffConversation: props.conversation.ulid }), { user_ids: people.value.map((person) => person.id) })
        props.conversation.participants = data.data.participants
        props.conversation.member_events = data.data.member_events
        people.value = []
        notInvited.value = data.not_invited ?? null
        visible.value = !!notInvited.value
    } catch (exception: any) {
        error.value = exception?.response?.data?.errors?.user_ids?.[0] ?? ctrans("Could not invite them. Try again.")
    } finally {
        isSaving.value = false
    }
}
</script>

<template>
    <button type="button" v-tooltip="ctrans('Invite people, who can join')" :aria-label="ctrans('Invite people, who can join')" class="p-2" :class="buttonClass" @click="open">
        <FontAwesomeIcon :icon="faUserPlus" fixed-width aria-hidden="true" />
    </button>
    <Dialog v-model:visible="visible" modal :header="ctrans('Invite to :name', { name: conversation.name ?? '' })" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-3 text-sm">
            <AutoComplete
                v-model="people"
                multiple
                fluid
                :suggestions="suggestions"
                optionLabel="name"
                dataKey="id"
                :delay="200"
                :placeholder="people.length ? '' : ctrans('Type a name')"
                @complete="search" />
            <div class="flex items-center justify-between gap-3 border-t border-gray-100 pt-3">
                <p class="text-gray-500">
                    {{ conversation.is_open
                        ? ctrans("Open: anyone in aiku can find it and join.")
                        : isConfirmingOpen
                            ? ctrans("Anyone in aiku will be able to find it and join, and read everything in it.")
                            : ctrans("Private: only invited people can see it.") }}
                </p>
                <Button v-if="conversation.is_open" type="tertiary" size="xs" class="shrink-0" :label="ctrans('Make it private')" :loading="isChangingAccess" @click="setAccess(false)" />
                <Button v-else-if="isConfirmingOpen" type="tertiary" size="xs" class="shrink-0" :label="ctrans('Yes, make it open')" :loading="isChangingAccess" @click="setAccess(true)" />
                <Button v-else type="tertiary" size="xs" class="shrink-0" :label="ctrans('Make it open')" @click="isConfirmingOpen = true" />
            </div>
            <p v-if="notInvited" class="text-xs text-amber-700" role="status">{{ notInvited }}</p>
            <p v-if="error" class="text-xs text-red-600" role="alert">{{ error }}</p>
        </div>
        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Invite')" :loading="isSaving" :disabled="!people.length || isSaving" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>

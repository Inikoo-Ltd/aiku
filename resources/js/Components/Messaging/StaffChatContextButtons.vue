<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 22 Aug 2026 14:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { usePage } from "@inertiajs/vue3"
import Menu from "primevue/menu"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Button from "@/Components/Elements/Buttons/Button.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import ChangeBubble from "@/Components/Utils/ChangeBubble.vue"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useStaffMessaging } from "@/Stores/staff-messaging"

const props = defineProps<{
    context: { context_type: string; context_id: number; audiences: { key: string; label: string }[]; chats?: { audience: string; ulid: string }[] }
    full?: boolean
    vops?: boolean
    joined?: boolean
}>()

const store = useStaffMessaging()
const AUDIENCE_NAMES: Record<string, string> = { warehouse: ctrans("Warehouse"), crm: ctrans("CRM") }
const startedHere = ref<{ audience: string; ulid: string }[]>([])
const chats = computed(() => [...(props.context.chats ?? []), ...startedHere.value.filter((chat) => !(props.context.chats ?? []).some((known) => known.ulid === chat.ulid))])
const hasUnread = computed(() => chats.value.some((chat) => store.unreadOf(store.conversationByUlid(chat.ulid)) > 0))
const myId = computed(() => (usePage().props as any).auth?.user?.id)
const isWaitingOnThem = (ulid: string) => {
    const conversation = store.conversationByUlid(ulid)
    if (!conversation || conversation.last_message_user_id !== myId.value) return false
    const sentAt = Date.parse(conversation.last_message_at ?? "") || 0
    return !conversation.participants.some((participant: any) => participant.id !== myId.value && (Date.parse(participant.last_read_at ?? "") || 0) >= sentAt)
}
const isWaiting = computed(() => chats.value.some((chat) => isWaitingOnThem(chat.ulid)))
const menu = ref<InstanceType<typeof Menu> | null>(null)
const menuItems = computed(() => [
    ...chats.value.map((chat) => ({ label: ctrans(":who chat", { who: AUDIENCE_NAMES[chat.audience] ?? chat.audience }), icon: "fal fa-comments", command: () => open(chat.audience) })),
    ...props.context.audiences.filter((audience) => !chats.value.some((chat) => chat.audience === audience.key)).map((audience) => ({ label: audience.label, command: () => open(audience.key) })),
])
const onVops = (event: MouseEvent) => {
    if (menuItems.value.length === 1) {
        menuItems.value[0].command()
        return
    }
    menu.value?.toggle(event)
}

const loadingKey = ref<string | null>(null)

const open = async (audience: string) => {
    loadingKey.value = audience
    try {
        const conversation = await store.openContext(props.context.context_type, props.context.context_id, audience)
        if (conversation && !chats.value.some((chat) => chat.ulid === conversation.ulid)) {
            startedHere.value.push({ audience, ulid: conversation.ulid })
        }
    } finally {
        loadingKey.value = null
    }
}
</script>

<template>
    <div v-if="vops" v-show="menuItems.length" class="inline-flex">
        <ChangeBubble name="task-and-vops-buttons" released="2026-12-02" align="right" below :text="ctrans('New: Task gives someone work to do. V·Ops asks customer services or the warehouse about this.')">
        <button
            type="button"
            class="leading-4 inline-flex items-center gap-x-2 font-medium focus:outline-none bg-transparent border border-gray-300 text-gray-700 hover:bg-gray-200/70 px-3 md:px-4 py-[6px] md:py-[9px] text-sm"
            :class="joined ? 'rounded-r-md border-l-0' : 'rounded-md'"
            @click="onVops">
            <LoadingIcon v-if="loadingKey" />
            <DeskIcon v-else :unread="hasUnread" :waiting="isWaiting" class="text-base" :empty="!chats.length" :aria-label="chats.length ? (hasUnread ? ctrans('A V·Ops chat about this has unread messages') : isWaiting ? ctrans('Sent, not read yet') : ctrans(':count V·Ops chats about this', { count: chats.length })) : ctrans('No V·Ops chat about this yet')" />
            {{ ctrans('V·Ops') }}
        </button>
        </ChangeBubble>
        <Menu ref="menu" :model="menuItems" popup />
    </div>
    <div v-else :class="full ? 'flex w-full flex-col gap-y-1' : 'flex items-center gap-x-2'">
        <Button
            v-for="audience in context.audiences"
            :key="audience.key"
            type="tertiary"
            icon="fal fa-comments"
            :label="audience.label"
            :full="full"
            :loading="loadingKey === audience.key"
            @click="open(audience.key)"
        />
    </div>
</template>

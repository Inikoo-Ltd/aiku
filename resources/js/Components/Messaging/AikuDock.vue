<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 02 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref } from "vue"
import { router, usePage } from "@inertiajs/vue3"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import { useStaffMessaging } from "@/Stores/staff-messaging"

const props = defineProps<{ row?: boolean, micro?: boolean }>()

const store = useStaffMessaging()
const { slackJoin } = useVerbaJoin()
const dock = computed(() => usePage().props.aiku_dock as { count: number, ulid: string } | null)
const isOpening = ref(false)

const count = computed(() => {
    if (!dock.value) return 0
    const conversation = store.conversationByUlid(dock.value.ulid)
    if (conversation && store.unreadOf(conversation) === 0) return 0
    return dock.value.count + store.aikuImportantArrived
})
const label = computed(() => count.value ? ctrans("Aiku: :count unread", { count: count.value }) : ctrans("Your chat with Aiku"))

const open = () => {
    if (!dock.value || isOpening.value) return
    isOpening.value = true
    store.aikuImportantArrived = 0
    router.visit(route("grp.chat.staff.show", dock.value.ulid), { onFinish: () => (isOpening.value = false) })
}
</script>

<template>
    <template v-if="dock && !slackJoin">
        <div v-if="props.row">
            <div data-group="aiku" class="flex items-center gap-x-2 px-3 pb-1 pt-3 text-xxs font-semibold uppercase tracking-wide text-[var(--chat-label)]"><span class="whitespace-nowrap normal-case">{{ ctrans("Aiku") }}</span></div>
            <button type="button" data-rail="aiku_dock" :aria-label="label" class="flex h-6 w-full items-center gap-x-2 px-3 text-left hover:bg-[var(--chat-line)]" @click="open">
                <span class="flex w-5 shrink-0 justify-center">
                    <LoadingIcon v-if="isOpening" class="text-xxs text-[var(--chat-muted)]" />
                    <img v-else src="/art/invader.svg" alt="" class="h-3 select-none" />
                </span>
                <span class="min-w-0 flex-1 truncate text-xs" :class="count ? 'font-semibold text-white' : 'text-[var(--chat-text)]'">{{ ctrans("Messages from Aiku") }}</span>
                <span v-if="count" class="h-2 w-2 shrink-0 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
            </button>
        </div>
        <span v-else-if="props.micro" class="relative cursor-pointer" :title="label" @click.stop="open">
            <img src="/art/invader.svg" alt="" class="h-2.5 select-none" :class="count ? '' : 'opacity-50 grayscale'" />
            <span v-if="count" class="absolute -right-1 -top-1 h-1.5 w-1.5 rounded-full bg-[var(--chat-red)]" aria-hidden="true" />
        </span>
        <button
            v-else
            type="button"
            data-rail="aiku_dock"
            :aria-label="label"
            v-tooltip="{ content: label, placement: 'left' }"
            class="relative flex h-7 w-7 shrink-0 items-center justify-center rounded-md hover:bg-[var(--chat-line)]"
            @click="open">
            <LoadingIcon v-if="isOpening" class="text-xs text-[var(--chat-muted)]" />
            <img v-else src="/art/invader.svg" alt="" :class="count ? '' : 'opacity-50 grayscale'" class="h-4 select-none" />
            <span v-if="count" class="absolute -right-0.5 -top-0.5 h-2 w-2 rounded-full bg-[var(--chat-red)] ring-2 ring-[var(--chat-bg)]" aria-hidden="true" />
        </button>
    </template>
</template>

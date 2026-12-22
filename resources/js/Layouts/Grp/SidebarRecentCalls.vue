<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue"
import axios from "axios"
import { router, usePage } from "@inertiajs/vue3"
import { isToday } from "date-fns"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faArrowDown, faArrowUp, faPhone, faPhoneSlash } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import QuickCallButton from "@/Layouts/Grp/QuickCallButton.vue"
import type { CallRow } from "@/Components/Messaging/VerbaCallsList.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { nameFor } from "@/Composables/useStaffNicknames"
import { verbaMissedCalls } from "@/Composables/useVerbaActivity"
import { readCachedList, writeCachedList } from "@/Composables/useStaffChatCache"
import { useStaffCalls } from "@/Stores/staff-calls"
import { useStaffMessaging } from "@/Stores/staff-messaging"

library.add(faArrowDown, faArrowUp, faPhone, faPhoneSlash)

const SHOWN_CALLS = 4
const RECENT_HOURS = 12

const calls = useStaffCalls()
const messaging = useStaffMessaging()
const recentCalls = ref<CallRow[] | null>(null)
const loadFailed = ref(false)

const userId = (): number | undefined => usePage().props?.auth?.user?.id

const load = async () => {
    loadFailed.value = false
    try {
        const { data } = await axios.get(route("grp.chat.staff.calls.items"), { headers: { "X-Background-Request": "1" } })
        recentCalls.value = data.data
        const id = userId()
        if (id) writeCachedList(id, "calls:all", data)
    } catch {
        loadFailed.value = true
    }
}

onMounted(async () => {
    const id = userId()
    if (id) {
        const cached = await readCachedList<{ data: CallRow[] }>(id, "calls:all")
        if (cached && !recentCalls.value) recentCalls.value = cached.data
    }
    load()
})

watch(() => calls.active, (active, previous) => {
    if (previous && !active) load()
})

const shownCalls = computed(() => {
    const cutoff = Date.now() - RECENT_HOURS * 3600_000
    return (recentCalls.value ?? []).filter(row => row.status === "live" || new Date(row.started_at).getTime() >= cutoff).slice(0, SHOWN_CALLS)
})
const missedCount = computed(() => verbaMissedCalls())
const isBad = (row: CallRow) => ["missed", "no_answer", "declined"].includes(row.status)
const whenLabel = (iso: string) => useFormatTime(iso, { formatTime: isToday(new Date(iso)) ? "HH:mm" : "d MMM" })

const openRow = (row: CallRow) => {
    if (row.conversation_ulid) messaging.openConversation(row.conversation_ulid)
    else router.visit(route("grp.chat.staff.calls.index"))
}

const callBack = (row: CallRow) => {
    if (!row.conversation_ulid || calls.active || calls.joining) return
    calls.start(row.conversation_ulid, "voice")
}
</script>

<template>
    <div v-if="calls.enabled">
        <div data-group="calls" class="flex scroll-mt-2 items-center gap-x-2 px-3 pb-1 pt-3 text-xxs font-semibold uppercase tracking-wide text-[var(--chat-label)]">
            <span class="whitespace-nowrap normal-case">{{ ctrans("Call history") }}</span>
            <span v-if="missedCount" class="rounded-full bg-[var(--chat-red)] px-1 text-[9px] leading-3 tabular-nums text-white" v-tooltip="ctrans(':count missed', { count: missedCount })">{{ missedCount > 99 ? "99+" : missedCount }}</span>
            <span class="ml-auto flex items-center font-normal normal-case tracking-normal">
                <QuickCallButton variant="header" />
            </span>
        </div>

        <div
            v-for="row in shownCalls"
            :key="'call-' + row.ulid"
            data-rail="row_call"
            class="group flex h-6 w-full items-center gap-x-2 px-3 hover:bg-[var(--chat-line)]">
            <button type="button" class="flex min-w-0 flex-1 items-center gap-x-2 text-left" @click="openRow(row)">
                <FontAwesomeIcon
                    :icon="isBad(row) ? 'fal fa-phone-slash' : row.direction === 'incoming' ? 'fal fa-arrow-down' : 'fal fa-arrow-up'"
                    :transform="isBad(row) ? undefined : 'rotate-45'"
                    class="!w-5 shrink-0 text-xxs"
                    :class="row.status === 'live' ? 'animate-pulse text-[var(--chat-green)]' : isBad(row) ? 'text-[var(--chat-red)]' : 'text-[var(--chat-muted)]'"
                    fixed-width
                    :title="row.direction === 'incoming' ? ctrans('Called you') : ctrans('You called')" />
                <span class="min-w-0 flex-1 truncate text-xs text-[var(--chat-text)]" :class="row.status === 'missed' && 'font-semibold'" :title="row.who">{{ nameFor(row.other_user_id, row.who) }}</span>
                <time :datetime="row.started_at" class="shrink-0 text-xxs tabular-nums text-[var(--chat-muted)] group-hover:hidden" :title="useFormatTime(row.started_at, { formatTime: 'short-datetime' })">{{ whenLabel(row.started_at) }}</time>
            </button>
            <button
                v-if="row.can_call_back && row.conversation_ulid"
                type="button"
                class="hidden shrink-0 text-[var(--chat-green)] hover:text-[var(--chat-text)] disabled:opacity-40 group-hover:block"
                :aria-label="ctrans('Call :name', { name: row.who })"
                v-tooltip="ctrans('Call back')"
                :disabled="!!calls.active || !!calls.joining"
                @click="callBack(row)">
                <FontAwesomeIcon icon="fal fa-phone" fixed-width aria-hidden="true" />
            </button>
        </div>

        <div v-if="recentCalls === null && !loadFailed" class="space-y-1 px-3 py-1" :aria-label="ctrans('Loading…')" aria-busy="true">
            <span v-for="row in 2" :key="'call-skeleton-' + row" class="skeleton block h-3 rounded" :class="row === 2 ? 'w-2/3' : 'w-4/5'" />
        </div>
        <button v-else-if="loadFailed" type="button" class="px-3 py-1 text-xxs text-[var(--chat-red)] hover:underline" @click="load">{{ ctrans("Your calls could not be loaded, try again") }}</button>
        <div v-else-if="!recentCalls?.length" class="px-3 py-1 text-xxs text-[var(--chat-muted)]">{{ ctrans("No calls yet") }}</div>
        <a
            v-if="recentCalls?.length"
            data-rail="calls_history"
            :href="route('grp.chat.staff.calls.index')"
            class="block px-3 py-1 text-xxs text-[var(--chat-muted)] hover:text-[var(--chat-text)] hover:underline"
            @click.prevent="router.visit(route('grp.chat.staff.calls.index'))">{{ ctrans("All calls") }}</a>
    </div>
</template>

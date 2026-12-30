<script lang="ts">
export type ActivityKind = "all" | "dms" | "mentions" | "threads"

export interface ActivityRow {
    key: string
    kind: "mention" | "thread" | "dm" | "summary"
    replies: number
    at: string
    is_unread: boolean
    user_id?: number | null
    read_key?: string
    who: string
    avatar: Record<string, string> | null
    where: string
    text: string
    url: string
}

const kept: { kind: ActivityKind; items: ActivityRow[]; nextBefore: string | null; selected: string | null; scroll: number } = { kind: "all", items: [], nextBefore: null, selected: null, scroll: 0 }
</script>

<script setup lang="ts">
import { router, usePage } from "@inertiajs/vue3"
import { computed, nextTick, onBeforeUnmount, onMounted, onUnmounted, ref, watch } from "vue"
import axios from "axios"
import InputText from "@/Components/Pure/InputText.vue"
import { isToday, isYesterday } from "date-fns"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faAt, faBell, faComments, faCommentDots, faEnvelope, faFilter, faRedo, faTimes, faUser, faChevronDown, faFileAlt, faCheckDouble } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import Image from "@/Common/Components/Image.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { markVerbaActivityRead, markVerbaActivitySeen } from "@/Composables/useVerbaActivity"
import { nameFor } from "@/Composables/useStaffNicknames"
import { readCachedList, writeCachedList } from "@/Composables/useStaffChatCache"

library.add(faAt, faBell, faComments, faCommentDots, faEnvelope, faFilter, faRedo, faTimes, faUser, faChevronDown, faFileAlt, faCheckDouble)

const kind = ref<ActivityKind>(kept.kind)
const items = ref<ActivityRow[]>(kept.items)
const nextBefore = ref<string | null>(kept.nextBefore)
const selected = ref<string | null>(kept.selected)
const onlyUnread = ref(false)
const search = ref("")
const scroller = ref<HTMLElement | null>(null)
const isLoading = ref(!kept.items.length)
const isLoadingMore = ref(false)
const error = ref<string | null>(null)

const tabs = [
    { value: "all" as const, label: ctrans("All") },
    { value: "dms" as const, label: ctrans("DMs") },
    { value: "mentions" as const, label: ctrans("Mentions") },
    { value: "threads" as const, label: ctrans("Threads") },
]
const kindModel = computed({ get: () => kind.value, set: (next: ActivityKind) => pick(next) })
const kindIcon = { mention: "fal fa-at", thread: "fal fa-comment-dots", dm: "fal fa-comments", summary: "fal fa-file-alt" }

const withoutRepeats = (rows: ActivityRow[]) => {
    const seen = new Set<string>()
    return rows.filter((row) => !seen.has(row.key) && !!seen.add(row.key))
}

type CachedActivity = { items: ActivityRow[]; next_before: string | null }
const userId = (): number | undefined => usePage().props?.auth?.user?.id
const cacheName = (activityKind: ActivityKind) => "activity:" + activityKind

const showCached = async () => {
    const id = userId()
    if (!id) return
    const shownKind = kind.value
    const cached = await readCachedList<CachedActivity>(id, cacheName(shownKind))
    if (!cached || shownKind !== kind.value || items.value.length) return
    items.value = cached.items
    nextBefore.value = cached.next_before
    isLoading.value = false
}

const remember = (activityKind: ActivityKind, data: CachedActivity) => {
    const id = userId()
    if (id) writeCachedList(id, cacheName(activityKind), { items: data.items, next_before: data.next_before })
}

let requestId = 0
const load = async (more = false, keepOlder = false) => {
    const current = ++requestId
    error.value = null
    if (more) isLoadingMore.value = true
    try {
        const { data } = await axios.get(route("grp.chat.staff.activity.items"), { params: { kind: kind.value, before: more ? nextBefore.value ?? undefined : undefined } })
        if (current !== requestId) return
        const fresh: ActivityRow[] = data.items
        if (!more) remember(kind.value, data)
        const oldestFresh = fresh[fresh.length - 1]?.at
        const older = !more && keepOlder && data.next_before && oldestFresh ? items.value.filter((row) => Date.parse(row.at) < Date.parse(oldestFresh)) : []
        items.value = withoutRepeats(more ? [...items.value, ...fresh] : [...fresh, ...older])
        if (!older.length) nextBefore.value = data.next_before
    } catch {
        if (current === requestId) error.value = ctrans("Your activity could not be loaded, try again")
    } finally {
        if (current === requestId) {
            isLoading.value = false
            isLoadingMore.value = false
        }
    }
}

const pick = (next: ActivityKind) => {
    if (next === kind.value) return
    kind.value = next
    kept.scroll = 0
    items.value = []
    nextBefore.value = null
    isLoading.value = true
    showCached()
    load()
}

const currentRoute = () => (usePage().url, route().current())
if (currentRoute() === "grp.chat.staff.activity") selected.value = null

onMounted(async () => {
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = kept.scroll
    if (!items.value.length) await showCached()
    await load(false, true)
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = kept.scroll
})
const rememberScroll = () => {
    if (scroller.value?.clientHeight) kept.scroll = scroller.value.scrollTop
}
onBeforeUnmount(rememberScroll)
watch([kind, items, nextBefore, selected], () => Object.assign(kept, { kind: kind.value, items: items.value, nextBefore: nextBefore.value, selected: selected.value }), { flush: "sync" })
onUnmounted(() => {
    requestId++
})

const open = (row: ActivityRow) => {
    rememberScroll()
    selected.value = row.key
    if (row.is_unread && row.read_key) markVerbaActivityRead(row.read_key)
    row.is_unread = false
    router.visit(row.url, { preserveState: true, preserveScroll: true })
}

const hasUnread = computed(() => items.value.some((row) => row.is_unread))
const markAllRead = async () => {
    items.value.forEach((row) => (row.is_unread = false))
    await markVerbaActivitySeen().catch(() => undefined)
}

const words = computed(() => search.value.trim().toLowerCase())
const shown = computed(() => items.value.filter((row) => (!onlyUnread.value || row.is_unread) && (!words.value || `${row.who} ${row.where} ${row.text}`.toLowerCase().includes(words.value))))
watch(shown, (rows) => {
    if (!rows.length && nextBefore.value && words.value && !isLoadingMore.value) load(true)
})

const dayLabel = (iso: string) => {
    const date = new Date(iso)
    if (isToday(date)) return ctrans("Today")
    if (isYesterday(date)) return ctrans("Yesterday")
    return useFormatTime(iso, { formatTime: "EEEE, d MMMM" })
}

const days = computed(() => {
    const groups: { key: string; label: string; rows: ActivityRow[] }[] = []
    for (const row of shown.value) {
        const key = new Date(row.at).toDateString()
        const last = groups[groups.length - 1]
        if (last?.key === key) last.rows.push(row)
        else groups.push({ key, label: dayLabel(row.at), rows: [row] })
    }
    return groups
})

const about = (row: ActivityRow) => {
    if (row.kind === "dm") return ctrans("Direct message")
    if (row.kind === "summary") return ctrans("Call summary ready")
    if (row.kind === "mention") return ctrans("Mention in :where", { where: row.where })
    return row.replies > 1 ? ctrans(":count replies in :where", { count: String(row.replies), where: row.where }) : ctrans("Thread in :where", { where: row.where })
}

const emptyText = computed(() => (words.value || onlyUnread.value ? ctrans("Nothing found") : ctrans("Nothing in the last 30 days")))
</script>

<template>
    <section class="verba-activity flex h-full w-full flex-col bg-[var(--desk-sidebar)] text-[var(--desk-text)]" :aria-label="ctrans('Activity')">
        <div class="mx-auto flex h-full w-full max-w-2xl flex-col">
            <div class="shrink-0 space-y-2 border-b border-[var(--desk-border)] px-2 pb-2 pt-3">
                <h1 class="px-2 text-lg font-semibold text-[var(--desk-strong)]">{{ ctrans("Activity") }}</h1>
                <label class="mx-2 flex h-8 items-center gap-x-2 rounded-md bg-[var(--desk-chip)] px-2 text-[13px] text-[var(--desk-text)] focus-within:bg-[var(--desk-chip-strong)] focus-within:ring-1 focus-within:ring-[var(--desk-text)] hover:bg-[var(--desk-chip-strong)]">
                    <FontAwesomeIcon icon="fal fa-filter" fixed-width aria-hidden="true" />
                    <InputText
                        v-model="search"
                        unstyled
                        maxlength="100"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[var(--desk-strong)] shadow-none outline-none ring-0 placeholder:text-[var(--desk-text)] focus:border-0 focus:shadow-none focus:outline-none focus:ring-0"
                        :placeholder="ctrans('Filter activity')"
                        :aria-label="ctrans('Filter activity')"
                        @keydown.esc.stop="search = ''" />
                    <button v-if="search" type="button" class="flex h-5 w-5 items-center justify-center rounded-full bg-[var(--desk-strong)] text-[10px] text-[var(--desk-sidebar)]" :aria-label="ctrans('Clear filter')" @click="search = ''">
                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                    </button>
                    <button type="button" class="flex h-5 w-5 items-center justify-center rounded" :class="onlyUnread ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : 'hover:bg-[var(--desk-hover)]'" :aria-pressed="onlyUnread" :aria-label="ctrans('Only unread')" v-tooltip.bottom="ctrans('Only unread')" @click.prevent="onlyUnread = !onlyUnread">
                        <FontAwesomeIcon icon="fal fa-envelope" fixed-width aria-hidden="true" />
                    </button>
                </label>
                <SegmentedToggle v-model="kindModel" :options="tabs" soft class="desk-kind-toggle mx-2" :aria-label="ctrans('Show activity')" />
                <div v-if="hasUnread" class="mx-2 flex justify-end">
                    <button type="button" class="flex h-6 items-center gap-x-1.5 rounded-md px-2 text-xs hover:bg-[var(--desk-hover)]" @click="markAllRead">
                        <FontAwesomeIcon icon="fal fa-check-double" fixed-width aria-hidden="true" />{{ ctrans("Mark all as read") }}
                    </button>
                </div>
            </div>

            <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto py-2">
                <div v-if="isLoading" class="space-y-3 px-4 pt-3" :aria-label="ctrans('Loading…')" aria-busy="true">
                    <div v-for="row in 8" :key="row" class="skeleton h-9 rounded" />
                </div>

                <template v-else>
                    <section v-for="day in days" :key="day.key" class="mt-1 mb-3">
                        <h2 class="flex h-7 items-center px-4 text-[13px] font-semibold">{{ day.label }}</h2>
                        <button
                            v-for="row in day.rows"
                            :key="row.key"
                            type="button"
                            class="mx-2 flex w-[calc(100%-1rem)] items-start gap-x-2 rounded-md px-2 py-1.5 text-left outline-none focus-visible:ring-1 focus-visible:ring-[var(--desk-strong)]"
                            :class="selected === row.key ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : row.is_unread ? 'text-[var(--desk-strong)] hover:bg-[var(--desk-hover)]' : 'hover:bg-[var(--desk-hover)]'"
                            :aria-current="selected === row.key ? 'true' : undefined"
                            @click="open(row)">
                            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center overflow-hidden rounded bg-[var(--desk-chip-strong)] text-[10px]">
                                <Image v-if="row.avatar" :src="row.avatar" :alt="row.who" image-cover />
                                <FontAwesomeIcon v-else icon="fal fa-user" fixed-width aria-hidden="true" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-baseline gap-x-2">
                                    <span class="min-w-0 flex-1 truncate leading-5" :class="row.is_unread && 'font-bold'" :title="row.who">{{ nameFor(row.user_id, row.who) }}</span>
                                    <span class="shrink-0 text-xs tabular-nums opacity-70">{{ useFormatTime(row.at, { formatTime: "HH:mm" }) }}</span>
                                    <span v-if="row.is_unread" class="h-2 w-2 shrink-0 self-center rounded-full bg-[var(--desk-badge)]" :aria-label="ctrans('New')" />
                                </span>
                                <span v-if="row.text" class="block truncate text-[13px] leading-5" :class="row.is_unread && 'font-bold'">{{ row.text }}</span>
                                <span class="flex items-center gap-x-1 text-xs leading-5 opacity-70">
                                    <FontAwesomeIcon :icon="kindIcon[row.kind]" class="shrink-0" fixed-width aria-hidden="true" /><span class="truncate">{{ about(row) }}</span>
                                </span>
                            </span>
                        </button>
                    </section>

                    <p v-if="!days.length && !error" class="flex flex-col items-center gap-2 px-4 py-8 text-center text-[13px]">
                        <FontAwesomeIcon icon="fal fa-bell" class="text-2xl opacity-50" fixed-width aria-hidden="true" />{{ emptyText }}
                    </p>
                    <div v-if="error" class="px-4 py-2 text-[13px]" role="alert">
                        <p class="text-red-600">{{ error }}</p>
                        <button type="button" class="mt-1 flex h-7 items-center gap-x-2 rounded-md px-2 text-[var(--desk-strong)] hover:bg-[var(--desk-hover)]" @click="load(items.length > 0 && !!nextBefore)">
                            <FontAwesomeIcon icon="fal fa-redo" fixed-width aria-hidden="true" />{{ ctrans("Retry") }}
                        </button>
                    </div>
                    <button v-else-if="nextBefore && !onlyUnread" type="button" class="mx-2 flex h-7 w-[calc(100%-1rem)] items-center gap-x-2 rounded-md px-2 text-left hover:bg-[var(--desk-hover)]" :disabled="isLoadingMore" @click="load(true)">
                        <LoadingIcon v-if="isLoadingMore" class="w-5" /><FontAwesomeIcon v-else icon="fal fa-chevron-down" class="w-5" fixed-width aria-hidden="true" />{{ ctrans("Show older") }}
                    </button>
                </template>
            </div>
        </div>
    </section>
</template>

<style scoped>
.desk-kind-toggle {
    display: flex;
    background-color: var(--desk-chip);
}

.desk-kind-toggle :deep(.p-togglebutton) {
    flex: 1 1 auto;
    color: var(--desk-text);
}

.desk-kind-toggle :deep(.p-togglebutton-content) {
    justify-content: center;
    padding: 0.125rem 0.25rem;
}

.desk-kind-toggle :deep(.p-togglebutton:not(.p-togglebutton-checked):hover) {
    background-color: var(--desk-chip-strong);
    color: var(--desk-strong);
}

.desk-kind-toggle :deep(.p-togglebutton-checked .p-togglebutton-content) {
    background-color: var(--desk-active);
    color: var(--desk-active-text);
    box-shadow: none;
}
</style>

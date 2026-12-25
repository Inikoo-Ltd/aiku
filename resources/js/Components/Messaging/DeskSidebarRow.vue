<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 24 Nov 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import StaffPresenceDot from "@/Components/Messaging/StaffPresenceDot.vue"
import StaffStatusEmoji from "@/Components/Messaging/StaffStatusEmoji.vue"
import { Link, router } from "@inertiajs/vue3"
import { computed, onBeforeUnmount } from "vue"
import { useIntervalFn, useNow } from "@vueuse/core"
import { formatChatAge } from "@/Composables/chatTime"
import type { VisitOptions } from "@inertiajs/core"
import { ctrans } from "@/Composables/useTrans"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBellSlash, faEllipsisH, faPencil, faStar } from "@fal"
import { faStar as faStarSolid } from "@fas"
import { CHAT_DRAG_TYPE } from "@/Composables/useChatCategories"
import { loudUnread } from "@/Components/Messaging/chatBadge"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@/Common/Components/Image.vue"
import type { Image as ImageProxy } from "@/types/Image"
import StaffTeamCrest, { type StaffTeamCrestData } from "@/Components/Messaging/Team/StaffTeamCrest.vue"

library.add(faBellSlash, faEllipsisH, faPencil, faStar, faStarSolid)

const props = defineProps<{
    label: string
    href?: string
    visit?: Partial<VisitOptions>
    icon?: string
    avatar?: ImageProxy | null
    groupSize?: number
    userId?: number | null
    unread?: number
    mentions?: number
    isActive?: boolean
    isMuted?: boolean
    hasMutedBell?: boolean
    isFaint?: boolean
    isStarred?: boolean
    hasDraft?: boolean
    compact?: boolean
    iconOnly?: boolean
    noStar?: boolean
    showCount?: boolean
    swatch?: string | null
    workspace?: string | null
    slackWorkspace?: string | null
    team?: { crest: StaffTeamCrestData; logo: object | null; region: string | null } | null
    lastAt?: string | null
    hasMenu?: boolean
    dragKey?: string
}>()

const emit = defineEmits<{ select: []; toggleStar: []; menu: [event: MouseEvent] }>()

const hasStarButton = computed(() => !props.noStar)
const linkPadding = computed(() => (props.hasMenu && hasStarButton.value ? "pr-14" : "pr-8"))

const onDragStart = (event: DragEvent) => {
    if (!props.dragKey || !event.dataTransfer) return
    event.dataTransfer.setData(CHAT_DRAG_TYPE, props.dragKey)
    event.dataTransfer.effectAllowed = "move"
}

const onContextMenu = (event: MouseEvent) => {
    if (!props.hasMenu) return
    event.preventDefault()
    emit("menu", event)
}

const hasDot = () => (props.isFaint && !props.isMuted ? props.unread ?? 0 : props.mentions ?? props.unread ?? 0) > 0
const railUnread = computed(() => (props.isFaint ? 0 : loudUnread(props.unread, props.isMuted)))
const unreadText = () => ((props.unread ?? 0) > 99 ? "99+" : String(props.unread))
const isPerson = computed(() => !props.team && !props.iconOnly && (!!props.userId || !!props.avatar || !!props.groupSize || props.icon === undefined || props.icon === "fab fa-slack"))
const now = useNow({ scheduler: (tick) => useIntervalFn(tick, 60_000) })
const railAge = computed(() => {
    now.value
    const timestamp = Date.parse(props.lastAt ?? "")
    return timestamp ? formatChatAge(timestamp) : ""
})
const slackPlaceLabel = computed(() => (props.slackWorkspace ? ctrans("Slack :workspace", { workspace: props.slackWorkspace }) : ctrans("Slack")))
const slackWorkspaceInitials = computed(() => (props.slackWorkspace ?? "").split(/\s+/).filter(Boolean).map((word) => word[0]).join("").slice(0, 2).toUpperCase() || "S")
const initials = () => props.label.replace(/[^a-z0-9]/gi, "").slice(0, 2).toUpperCase()

const linkAs = () => (props.href ? (props.visit ? "a" : Link) : "button")
const linkProps = () => (props.href ? { href: props.href, ...(props.visit ? {} : { preserveState: true, preserveScroll: true }) } : { type: "button" })
// A short rest on a row loads its page so the click does not wait a round trip to the server (most felt far from it,
// e.g. Bali). Callbacks stay out: they switch the screen. ponytail: 5 s cache keeps it close to live.
const PREFETCH_AFTER_MS = 150
let prefetchTimer: ReturnType<typeof setTimeout> | null = null
const startPrefetch = () => {
    if (!props.href || !props.visit || props.isActive) return
    prefetchTimer = setTimeout(() => {
        const options = Object.fromEntries(Object.entries(props.visit ?? {}).filter(([, value]) => typeof value !== "function"))
        router.prefetch(props.href as string, { preserveState: true, preserveScroll: true, ...options }, { cacheFor: 5000 })
    }, PREFETCH_AFTER_MS)
}
const stopPrefetch = () => {
    if (prefetchTimer) clearTimeout(prefetchTimer)
    prefetchTimer = null
}
onBeforeUnmount(stopPrefetch)

const onClick = (event: MouseEvent) => {
    if (!props.href) {
        emit("select")
        return
    }
    if (!props.visit || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return
    event.preventDefault()
    router.visit(props.href, { preserveState: true, preserveScroll: true, ...props.visit })
}
</script>

<template>
    <component
        v-if="compact"
        :is="linkAs()"
        v-bind="linkProps()"
        class="group/rail mx-auto flex w-10 shrink-0 flex-col items-center gap-y-0.5"
        :aria-label="label"
        v-tooltip.right="label"
        @click="onClick"
        @mouseenter="startPrefetch"
        @mouseleave="stopPrefetch">
        <span
            class="relative flex shrink-0 items-center justify-center"
            :class="[isPerson ? 'h-7 w-7 rounded-full' : 'h-9 w-9 rounded-md', isMuted && 'opacity-70', isActive ? 'ring-2 ring-[var(--desk-strong)]' : 'group-hover/rail:ring-2 group-hover/rail:ring-[var(--desk-chip-strong)]']">
            <StaffTeamCrest v-if="team" :name="label" :crest="team.crest" :logo="team.logo" :region="team.region" :size="30" />
            <span v-else-if="groupSize" class="flex h-full w-full items-center justify-center rounded-full bg-[var(--desk-chip-strong)] text-[11px] font-bold text-[var(--desk-strong)]">{{ groupSize }}</span>
            <span v-else-if="icon === undefined || avatar" class="h-full w-full overflow-hidden rounded-full bg-[var(--desk-chip-strong)]">
                <Image v-if="avatar" :src="avatar" :alt="label" image-cover />
                <FontAwesomeIcon v-else icon="fal fa-user" class="flex h-full items-center justify-center text-xs" fixed-width aria-hidden="true" />
            </span>
            <span v-else-if="iconOnly" class="flex h-full w-full items-center justify-center rounded-md text-[15px]" :class="isActive ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : 'hover:bg-[var(--desk-hover)]'">
                <FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" />
            </span>
            <span v-else class="flex h-full w-full items-center justify-center bg-[var(--desk-chip)] font-bold text-[var(--desk-strong)]" :class="isPerson ? 'rounded-full text-[10px]' : 'rounded-md text-xs'">{{ initials() }}</span>
            <StaffPresenceDot class="absolute -bottom-0.5 -right-0.5" ring="ring-[var(--desk-sidebar)]" :user-id="userId" />
            <span v-if="slackWorkspace !== undefined && avatar" class="absolute -bottom-0.5 -left-0.5 flex h-3 w-3 items-center justify-center rounded-sm bg-white text-[8px] text-[#4A154B] night:text-gray-900 ring-1 ring-[var(--desk-sidebar)]" :aria-label="slackPlaceLabel">
                <FontAwesomeIcon icon="fab fa-slack" fixed-width aria-hidden="true" />
            </span>
            <span v-if="hasMutedBell" class="absolute -left-1 -top-1 z-[1] flex h-3.5 w-3.5 items-center justify-center rounded-full bg-[var(--desk-sidebar)] text-[8px] text-[var(--desk-text)]" :aria-label="ctrans('Muted')">
                <FontAwesomeIcon icon="fal fa-bell-slash" fixed-width aria-hidden="true" />
            </span>
            <span
                v-if="hasDot() && !hasMutedBell && !isActive && !railAge"
                class="absolute -top-0.5 right-0 z-[1] h-2.5 w-2.5 rounded-full border-2 border-[var(--desk-sidebar)]"
                :class="isFaint ? 'bg-[var(--desk-strong)]' : 'bg-[var(--desk-badge)]'"
                :aria-label="ctrans(':count unread', { count: unreadText() })" />
        </span>
        <span v-if="railAge" class="whitespace-nowrap text-[9px] leading-none tabular-nums" :class="railUnread > 0 && !isFaint ? 'font-bold text-[var(--desk-badge)]' : 'text-[var(--desk-text)] opacity-60'">
            <template v-if="railUnread > 0">{{ unreadText() }} · </template>{{ railAge }}
        </span>
    </component>
    <div v-else class="verba-row group/row relative mx-2 my-[4px]" :draggable="dragKey ? 'true' : undefined" @dragstart="onDragStart" @contextmenu="onContextMenu">
        <component
            :is="linkAs()"
            v-bind="linkProps()"
            class="flex h-[28px] w-full items-center gap-x-2 rounded-md pl-4 text-left"
            :class="[linkPadding, isActive ? 'bg-[var(--desk-active)] text-[var(--desk-active-text)]' : [unread && !isMuted && !isFaint && 'font-bold text-[var(--desk-strong)]', isMuted && 'opacity-70', 'hover:bg-[var(--desk-hover)]']]"
            @click="onClick"
            @mouseenter="startPrefetch"
            @mouseleave="stopPrefetch">
            <StaffTeamCrest v-if="team" :name="label" :crest="team.crest" :logo="team.logo" :size="20" />
            <span v-else-if="groupSize" class="flex h-5 w-5 shrink-0 items-center justify-center rounded bg-[var(--desk-chip-strong)] text-[11px] font-bold text-[var(--desk-strong)]">{{ groupSize }}</span>
            <span v-else-if="icon === undefined || avatar" class="relative h-5 w-5 shrink-0">
                <span class="block h-full w-full overflow-hidden rounded bg-[var(--desk-chip-strong)]">
                    <Image v-if="avatar" :src="avatar" :alt="label" image-cover />
                    <FontAwesomeIcon v-else icon="fal fa-user" class="flex h-full items-center justify-center text-xs" fixed-width aria-hidden="true" />
                </span>
                <StaffPresenceDot class="absolute -bottom-0.5 -right-0.5" ring="ring-[var(--desk-sidebar)]" :user-id="userId" />
                <span v-if="slackWorkspace !== undefined && avatar" class="absolute -bottom-1 -left-1 flex h-2.5 w-2.5 items-center justify-center rounded-sm bg-white text-[7px] text-[#4A154B] night:text-gray-900 ring-1 ring-[var(--desk-sidebar)]" :aria-label="slackPlaceLabel">
                    <FontAwesomeIcon icon="fab fa-slack" fixed-width aria-hidden="true" />
                </span>
            </span>
            <span v-else class="relative shrink-0 text-[13px]">
                <FontAwesomeIcon :icon="icon" fixed-width aria-hidden="true" />
                <StaffPresenceDot class="absolute -bottom-0.5 -right-0.5" ring="ring-[var(--desk-sidebar)]" :user-id="userId" />
            </span>
            <span class="flex min-w-0 flex-1 items-center gap-x-1"><span class="truncate">{{ label }}</span><StaffStatusEmoji class="text-xs" :user-id="userId" /><FontAwesomeIcon v-if="hasMutedBell" icon="fal fa-bell-slash" class="shrink-0 text-[10px] opacity-70" fixed-width v-tooltip="ctrans('Muted')" :aria-label="ctrans('Muted')" /></span>
            <span v-if="team?.region" class="shrink-0 rounded-sm bg-[var(--desk-chip-strong)] px-[3px] text-[9px] font-bold leading-[13px]">{{ team.region }}</span>
            <span v-if="!workspace && slackWorkspace" class="shrink-0 rounded-sm bg-[var(--desk-chip-strong)] px-[3px] text-[9px] font-bold leading-[13px] text-[var(--desk-strong)]" v-tooltip="slackPlaceLabel" :aria-label="slackPlaceLabel">{{ slackWorkspaceInitials }}</span>
            <span v-if="workspace" class="shrink-0 rounded-sm bg-amber-400 px-[3px] text-[9px] font-bold leading-[13px] text-black" v-tooltip="ctrans(':workspace Slack (Bali)', { workspace })" :aria-label="ctrans(':workspace Slack (Bali)', { workspace })">B</span>
            <span v-if="swatch" class="h-2.5 w-2.5 shrink-0 rounded-full ring-1 ring-white/40" :style="{ backgroundColor: swatch }" v-tooltip="ctrans('Wallpaper colour of this chat')" />
            <FontAwesomeIcon v-if="hasDraft" icon="fal fa-pencil" class="shrink-0 text-[11px] opacity-70 group-hover/row:hidden" fixed-width v-tooltip="ctrans('Draft')" :aria-label="ctrans('Draft')" />
            <span
                v-if="showCount && (unread ?? 0) > 0"
                class="ml-auto shrink-0 rounded-full px-1.5 text-[11px] font-bold leading-[18px] tabular-nums"
                :class="isActive ? 'bg-[var(--desk-active-text)] text-[var(--desk-active)]' : 'bg-[var(--desk-badge)] text-white'"
                :aria-label="ctrans(':count unread', { count: unreadText() })">{{ unreadText() }}</span>
            <span
                v-else-if="hasDot() && !isActive"
                class="shrink-0 rounded-full group-hover/row:hidden"
                :class="isFaint ? 'h-1.5 w-1.5 bg-[var(--desk-strong)] opacity-80' : 'h-2 w-2 bg-[var(--desk-badge)]'"
                :aria-label="ctrans(':count unread', { count: unreadText() })" />
        </component>
        <button
            v-if="hasMenu"
            type="button"
            class="absolute right-1 top-1 flex h-5 w-6 items-center justify-center rounded opacity-0 hover:bg-[var(--desk-chip-strong)] focus:opacity-100 group-hover/row:opacity-100"
            :aria-label="ctrans('Chat options')"
            v-tooltip="ctrans('Chat options')"
            aria-haspopup="menu"
            @click="(event: MouseEvent) => emit('menu', event)">
            <FontAwesomeIcon icon="fal fa-ellipsis-h" class="text-xs" fixed-width aria-hidden="true" />
        </button>
        <button
            v-if="!noStar"
            type="button"
            :class="hasMenu ? 'right-7' : 'right-1'"
            class="absolute top-1 flex h-5 w-6 items-center justify-center rounded opacity-0 hover:bg-[var(--desk-chip-strong)] focus:opacity-100 group-hover/row:opacity-100"
            :aria-label="isStarred ? ctrans('Remove from Starred') : ctrans('Add to Starred')"
            v-tooltip="isStarred ? ctrans('Remove from Starred') : ctrans('Add to Starred')"
            @click="emit('toggleStar')">
            <FontAwesomeIcon :icon="isStarred ? 'fas fa-star' : 'fal fa-star'" class="text-xs" fixed-width aria-hidden="true" />
        </button>
    </div>
</template>

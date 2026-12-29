<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch, watchEffect } from "vue"
import { Link, router, usePage } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faComments, faEllipsisH, faHashtag, faHome, faPhone, faSearch } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import VOpsIcon from "@/Components/Messaging/VOpsIcon.vue"
import { ctrans } from "@/Composables/useTrans"
import { isVerbaPhoneSearchOpen } from "@/Composables/useVerbaPhone"
import { isVerbaActivityOpen, verbaActivityUnread, verbaCallsBadge } from "@/Composables/useVerbaActivity"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import { useLayoutStore } from "@/Stores/layout"
import { useStaffCalls } from "@/Stores/staff-calls"
import { useStaffMessaging } from "@/Stores/staff-messaging"

library.add(faBell, faComments, faEllipsisH, faHashtag, faHome, faPhone, faSearch)

const OPEN_CHAT_ROUTES = ["grp.chat.staff.show", "grp.chat.staff.groups.show", "grp.chat.staff.slack.show", "grp.chat.staff.groups.slack.show", "grp.chat.staff.direct.slack.show"]

const layout = useLayoutStore()
const calls = useStaffCalls()
const messaging = useStaffMessaging()
const { mustJoin } = useVerbaJoin()
const isPhone = useMediaQuery("(max-width: 767px)")
const isTyping = ref(false)

const currentRoute = computed<string>(() => (usePage().url, route().current() ?? layout.currentRoute ?? ""))
const isAvailable = computed(() => isPhone.value && currentRoute.value.startsWith("grp.chat.staff.") && !mustJoin.value)
const isShown = computed(() => isAvailable.value && !OPEN_CHAT_ROUTES.includes(currentRoute.value) && !messaging.fullViewUlid && !isTyping.value)
const isSearching = computed(() => isVerbaPhoneSearchOpen.value)

const hasCalls = computed(() => calls.enabled || !!usePage().props.staff_calls)
const tabs = computed(() => [
    { key: "home", label: ctrans("Home"), icon: "fal fa-home", route: "grp.chat.staff.feed", roots: ["grp.chat.staff.feed"], unread: 0, quiet: 0 },
    { key: "ops", label: "V·Ops", icon: null, route: "grp.chat.staff.ops.index", roots: ["grp.chat.staff.ops."], unread: messaging.opsUnread, quiet: 0 },
    { key: "directs", label: "Verbs", icon: "fal fa-comments", route: "grp.chat.staff.index", roots: ["grp.chat.staff.index", "grp.chat.staff.show"], unread: messaging.directsUnread, quiet: 0 },
    { key: "desks", label: "V·Desks", icon: "fal fa-hashtag", route: "grp.chat.staff.slack.index", roots: ["grp.chat.staff.slack.", "grp.chat.staff.groups."], unread: messaging.desksUnread, quiet: messaging.desksWithNew },
])
const moreItems = computed(() => [
    { key: "activity", label: ctrans("Activity"), icon: "fal fa-bell", route: "grp.chat.staff.activity", roots: ["grp.chat.staff.activity"], unread: verbaActivityUnread() },
    ...(hasCalls.value ? [{ key: "calls", label: ctrans("Calls"), icon: "fal fa-phone", route: "grp.chat.staff.calls.index", roots: ["grp.chat.staff.calls."], unread: verbaCallsBadge() }] : []),
])
const isActive = (roots: string[]) => !isSearching.value && (isVerbaActivityOpen.value ? roots.includes("grp.chat.staff.activity") : roots.some((root) => currentRoute.value.startsWith(root)))

const isMoreOpen = ref(false)
const moreUnread = computed(() => moreItems.value.reduce((sum, item) => sum + item.unread, 0))
const isMoreActive = computed(() => isMoreOpen.value || isSearching.value || moreItems.value.some((item) => isActive(item.roots)))
watch(() => usePage().url, () => (isMoreOpen.value = false))
watch(isShown, (shown) => !shown && (isMoreOpen.value = false))
const onKeydown = (event: KeyboardEvent) => event.key === "Escape" && (isMoreOpen.value = false)

const openSearch = () => {
    isMoreOpen.value = false
    if (currentRoute.value === "grp.chat.staff.slack.index") {
        isVerbaPhoneSearchOpen.value = true
        return
    }
    router.visit(route("grp.chat.staff.slack.index"), { onSuccess: () => (isVerbaPhoneSearchOpen.value = true) })
}

const isTextField = (target: EventTarget | null) => target instanceof HTMLElement && target.matches("input:not([type=checkbox]):not([type=radio]), textarea, [contenteditable=true]")
const onFocusIn = (event: FocusEvent) => (isTyping.value = isTextField(event.target))
const onFocusOut = (event: FocusEvent) => (isTyping.value = isTextField(event.relatedTarget))

watchEffect(() => {
    document.documentElement.classList.toggle("verba-nav", isAvailable.value)
    document.documentElement.classList.toggle("verba-nav-shown", isShown.value)
})

onMounted(() => {
    document.addEventListener("focusin", onFocusIn)
    document.addEventListener("focusout", onFocusOut)
    document.addEventListener("keydown", onKeydown)
})
onUnmounted(() => {
    document.removeEventListener("focusin", onFocusIn)
    document.removeEventListener("focusout", onFocusOut)
    document.removeEventListener("keydown", onKeydown)
    document.documentElement.classList.remove("verba-nav", "verba-nav-shown")
})

const itemClass = "flex min-h-[44px] min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-2xl text-[12px] leading-none transition-colors"
const activeClass = "bg-[var(--vx-sidebar-active,rgba(255,255,255,0.92))] font-bold text-[var(--vx-sidebar-active-text,#39063a)]"
const idleClass = "text-[var(--vx-sidebar-text,rgba(255,255,255,0.7))]"
</script>

<template>
    <div v-if="isShown && isMoreOpen" class="fixed inset-0 z-[44] bg-gray-900/45 md:hidden" aria-hidden="true" @click="isMoreOpen = false" />
    <nav
        v-if="isShown"
        id="VerbaBottomNav"
        class="fixed inset-x-0 bottom-0 z-[45] border-t border-[var(--vx-sidebar-border,#522653)] bg-[var(--vx-sidebar,#3f0e40)] px-2 pt-1 pb-[calc(0.25rem_+_env(safe-area-inset-bottom))] font-desk"
        :aria-label="ctrans('Verba')">
        <div v-if="isMoreOpen" id="VerbaMoreSheet" class="absolute inset-x-2 bottom-full mb-2 flex flex-col rounded-2xl bg-white p-2 text-gray-900 shadow-xl" role="menu" :aria-label="ctrans('More')">
            <Link
                v-for="item in moreItems"
                :key="item.key"
                :href="route(item.route)"
                role="menuitem"
                class="flex min-h-[52px] items-center gap-x-3 rounded-xl px-3 text-base"
                :class="isActive(item.roots) ? 'bg-gray-100 font-bold' : 'hover:bg-gray-50'"
                :aria-current="isActive(item.roots) ? 'page' : undefined"
                @click="isVerbaPhoneSearchOpen = false; isMoreOpen = false">
                <FontAwesomeIcon :icon="item.icon" class="text-lg text-[var(--vx-sidebar,#3f0e40)] night:text-gray-600" fixed-width aria-hidden="true" />
                <span class="flex-1">{{ item.label }}</span>
                <span
                    v-if="item.unread"
                    class="min-w-[20px] rounded-full bg-[var(--vx-sidebar-badge,#cd2553)] px-1.5 text-center text-[12px] font-bold leading-5 text-white"
                    :aria-label="ctrans(':count unread', { count: String(item.unread) })">{{ item.unread > 99 ? "99+" : item.unread }}</span>
            </Link>
            <button type="button" role="menuitem" class="flex min-h-[52px] items-center gap-x-3 rounded-xl px-3 text-left text-base sm:hidden" :class="isSearching ? 'bg-gray-100 font-bold' : 'hover:bg-gray-50'" @click="openSearch">
                <FontAwesomeIcon icon="fal fa-search" class="text-lg text-[var(--vx-sidebar,#3f0e40)] night:text-gray-600" fixed-width aria-hidden="true" />
                <span class="flex-1">{{ ctrans("Search V·Desks") }}</span>
            </button>
        </div>
        <div class="flex items-stretch gap-1">
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="route(tab.route)"
                :class="[itemClass, !isMoreOpen && isActive(tab.roots) ? activeClass : idleClass]"
                :aria-current="isActive(tab.roots) ? 'page' : undefined"
                @click="isVerbaPhoneSearchOpen = false; isMoreOpen = false">
                <span class="relative">
                    <VOpsIcon v-if="tab.key === 'ops'" class="h-[18px] w-[18px]" />
                    <FontAwesomeIcon v-else :icon="tab.icon" class="text-lg" fixed-width aria-hidden="true" />
                    <span
                        v-if="tab.unread"
                        class="absolute -right-3 -top-1.5 min-w-[18px] rounded-full bg-[var(--vx-sidebar-badge,#cd2553)] px-1 text-center text-[12px] font-bold leading-[18px] text-white"
                        :aria-label="ctrans(':count unread', { count: String(tab.unread) })">{{ tab.unread > 99 ? "99+" : tab.unread }}</span>
                    <span
                        v-else-if="tab.quiet"
                        class="absolute -right-3 -top-1.5 min-w-[18px] rounded-full bg-gray-200 px-1 text-center text-[12px] font-semibold leading-[18px] text-gray-700"
                        :aria-label="ctrans(':count unread', { count: String(tab.quiet) })">{{ tab.quiet > 99 ? "99+" : tab.quiet }}</span>
                </span>
                {{ tab.label }}
            </Link>
            <button type="button" :class="[itemClass, isMoreActive ? activeClass : idleClass]" aria-haspopup="menu" :aria-expanded="isMoreOpen" aria-controls="VerbaMoreSheet" @click="isMoreOpen = !isMoreOpen">
                <span class="relative">
                    <FontAwesomeIcon icon="fal fa-ellipsis-h" class="text-lg" fixed-width aria-hidden="true" />
                    <span
                        v-if="moreUnread"
                        class="absolute -right-3 -top-1.5 min-w-[18px] rounded-full bg-[var(--vx-sidebar-badge,#cd2553)] px-1 text-center text-[12px] font-bold leading-[18px] text-white"
                        :aria-label="ctrans(':count unread', { count: String(moreUnread) })">{{ moreUnread > 99 ? "99+" : moreUnread }}</span>
                </span>
                {{ ctrans("More") }}
            </button>
        </div>
    </nav>
</template>

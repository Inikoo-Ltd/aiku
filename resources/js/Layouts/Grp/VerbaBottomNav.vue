<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watchEffect } from "vue"
import { Link, router, usePage } from "@inertiajs/vue3"
import { useMediaQuery } from "@vueuse/core"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faBell, faComments, faHashtag, faHome, faPhone, faSearch } from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { ctrans } from "@/Composables/useTrans"
import { isVerbaPhoneSearchOpen } from "@/Composables/useVerbaPhone"
import { isVerbaActivityOpen, verbaActivityUnread, verbaCallSummariesUnread } from "@/Composables/useVerbaActivity"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import { useLayoutStore } from "@/Stores/layout"
import { useStaffCalls } from "@/Stores/staff-calls"
import { useStaffMessaging } from "@/Stores/staff-messaging"

library.add(faBell, faComments, faHashtag, faHome, faPhone, faSearch)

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

const tabs = computed(() => [
    { key: "home", label: ctrans("Home"), icon: "fal fa-home", route: "grp.chat.staff.feed", roots: ["grp.chat.staff.feed"], unread: 0 },
    { key: "desks", label: "V·Desks", icon: "fal fa-hashtag", route: "grp.chat.staff.slack.index", roots: ["grp.chat.staff.slack.", "grp.chat.staff.groups."], unread: 0 },
    { key: "directs", label: "Verbs", icon: "fal fa-comments", route: "grp.chat.staff.index", roots: ["grp.chat.staff.index", "grp.chat.staff.show"], unread: messaging.totalUnread },
    { key: "activity", label: ctrans("Activity"), icon: "fal fa-bell", route: "grp.chat.staff.activity", roots: ["grp.chat.staff.activity"], unread: verbaActivityUnread() },
    ...(calls.enabled ? [{ key: "calls", label: ctrans("Calls"), icon: "fal fa-phone", route: "grp.chat.staff.calls.index", roots: ["grp.chat.staff.calls."], unread: verbaCallSummariesUnread() }] : []),
])
const isActive = (roots: string[]) => !isSearching.value && (isVerbaActivityOpen.value ? roots.includes("grp.chat.staff.activity") : roots.some((root) => currentRoute.value.startsWith(root)))

const openSearch = () => {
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
})
onUnmounted(() => {
    document.removeEventListener("focusin", onFocusIn)
    document.removeEventListener("focusout", onFocusOut)
    document.documentElement.classList.remove("verba-nav", "verba-nav-shown")
})

const itemClass = "flex min-h-[44px] min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-2xl text-[12px] leading-none transition-colors"
const activeClass = "bg-[var(--vx-sidebar-active,rgba(255,255,255,0.92))] font-bold text-[var(--vx-sidebar-active-text,#39063a)]"
const idleClass = "text-[var(--vx-sidebar-text,rgba(255,255,255,0.7))]"
</script>

<template>
    <nav
        v-if="isShown"
        id="VerbaBottomNav"
        class="fixed inset-x-0 bottom-0 z-[45] border-t border-[var(--vx-sidebar-border,#522653)] bg-[var(--vx-sidebar,#3f0e40)] px-2 pt-1 pb-[calc(0.25rem_+_env(safe-area-inset-bottom))] font-desk"
        :aria-label="ctrans('Verba')">
        <div class="flex items-stretch gap-1">
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="route(tab.route)"
                :class="[itemClass, isActive(tab.roots) ? activeClass : idleClass]"
                :aria-current="isActive(tab.roots) ? 'page' : undefined"
                @click="isVerbaPhoneSearchOpen = false">
                <span class="relative">
                    <FontAwesomeIcon :icon="tab.icon" class="text-lg" fixed-width aria-hidden="true" />
                    <span
                        v-if="tab.unread"
                        class="absolute -right-3 -top-1.5 min-w-[18px] rounded-full bg-[var(--vx-sidebar-badge,#cd2553)] px-1 text-center text-[12px] font-bold leading-[18px] text-white"
                        :aria-label="ctrans(':count unread', { count: String(tab.unread) })">{{ tab.unread > 99 ? "99+" : tab.unread }}</span>
                </span>
                {{ tab.label }}
            </Link>
            <button type="button" class="sm:hidden" :class="[itemClass, isSearching ? activeClass : idleClass]" :aria-label="ctrans('Search V·Desks messages')" @click="openSearch">
                <FontAwesomeIcon icon="fal fa-search" class="text-lg" fixed-width aria-hidden="true" />
                {{ ctrans("Search") }}
            </button>
        </div>
    </nav>
</template>

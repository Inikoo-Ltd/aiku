<script setup lang="ts">
import { Link } from "@inertiajs/vue3";
import { useLayoutStore } from "@/Stores/layout";
import { capitalize } from "@/Composables/capitalize";
import { ctrans } from "@/Composables/useTrans";
import { FontAwesomeIcon, FontAwesomeLayers } from "@fortawesome/vue-fontawesome";
import { faClock as falClock, faPencil as falPencil, faDrawSquare, faTvRetro } from "@fal";
import { faDotCircle } from "@fas";
import { faPallet, faUsers, faMapSigns, faTruckCouch, faSignOut, faSitemap, faUserFriends, faColumns, faChartLine, faMousePointer, faBoxOpen, faHistory, faBarcode, faTags, faChartNetwork, faHandHoldingUsd, faMoneyCheckAlt, faFileInvoice, faComments, faPersonDolly, faBoxUsd, faPeopleCarry, faTasks, faClipboardList, faAnalytics, faWarehouseAlt, faIndustryAlt, faInboxIn, faClipboardCheck, faCogs, faTachometerAltFast, faSpider, faUniversity, faTruckContainer, faCog, faHome } from "@fal";
import { faBalanceScale, faCoins, faHandHoldingBox, faCreditCard, faTachometerAlt, faFileInvoiceDollar, faPiggyBank, faEnvelopeOpenText, faPassport, faFlag, faArchive, faCalendarDay, faMobile } from "@fal";
import { library, type IconDefinition } from "@fortawesome/fontawesome-svg-core";
import { SubSection } from "@/types/Navigation";
import { nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import { useVerbaJoin } from "@/Composables/useVerbaJoin"
import { isVerbaActivityOpen } from "@/Composables/useVerbaActivity"
import LoadingIcon from "@/Components/Utils/LoadingIcon.vue"
import PingIcon from "@/Components/Utils/PingIcon.vue"
import AuraIcon from "@/Components/Chat/Agent/AuraIcon.vue"
import VOpsIcon from "@/Components/Messaging/VOpsIcon.vue"
import { faAnthropic } from "@/Components/Ai/anthropicIcon"
import { useStaffMessaging, isWorkThread, isHiddenChat } from "@/Stores/staff-messaging"

const faSquareCompass = {
    prefix: "fac",
    iconName: "square-compass",
    icon: [512, 512, [], "", "M256 30L420 470L380 470L256 120L132 470L92 470Z M20 250L80 250L256 426L432 250L492 250L256 486Z M212 248Q256 192 300 248Q256 304 212 248Z M230 248Q256 268 282 248Q256 228 230 248Z M243 248a13 13 0 1 0 26 0a13 13 0 1 0 -26 0Z"],
} as unknown as IconDefinition

library.add(faAnthropic, faSquareCompass, faTvRetro, falClock, falPencil, faDrawSquare, faDotCircle, faPallet, faUsers, faMapSigns, faTruckCouch, faSignOut, faSitemap, faUserFriends, faColumns, faChartLine, faMousePointer, faBoxOpen, faHistory, faBarcode, faTags, faChartNetwork, faHandHoldingUsd, faMoneyCheckAlt, faFileInvoice, faComments, faPersonDolly, faBoxUsd, faPeopleCarry, faTasks, faClipboardList, faAnalytics, faWarehouseAlt, faIndustryAlt, faInboxIn, faClipboardCheck, faCogs, faTachometerAltFast, faSpider, faUniversity, faTruckContainer, faCog, faHome, faBalanceScale, faCoins, faHandHoldingBox, faCreditCard, faTachometerAlt, faFileInvoiceDollar, faPiggyBank, faEnvelopeOpenText, faPassport, faFlag, faArchive, faCalendarDay, faMobile);

const layoutStore = useLayoutStore();
const { mustJoin } = useVerbaJoin();

const props = defineProps<{
    subSections: SubSection[]
}>();

const matchLength = (subSection: SubSection) => Math.max(0, ...[subSection.root, ...(subSection.roots ?? [])]
    .filter((root): root is string => !!root && (layoutStore.currentRoute ?? "").includes(root))
    .map((root) => root.length));

const isSubSectionActive = (subSection: SubSection) => {
    if (isVerbaActivityOpen.value) return subSection.root === "grp.chat.staff.activity"

    const length = matchLength(subSection)

    return length > 0 && length === Math.max(...props.subSections.filter(Boolean).map(matchLength))
};

const isLoading = ref<string | boolean>(false)

const badgeCount = (subSection: SubSection): number => {
    if (!subSection.badge) {
        return 0
    }

    return Number((layoutStore as Record<string, unknown>)[subSection.badge] ?? 0)
}

const messaging = useStaffMessaging()
const isDesk = (conversation: { type?: string; context_type?: string | null; name?: string | null; is_alerts_feed?: boolean }) => conversation.type === "group" && !conversation.context_type && !!conversation.name && !conversation.is_alerts_feed
const verbaUnreadChats = (subSection: SubSection): number => {
    if (subSection.root === "grp.chat.staff.ops.") {
        return messaging.conversations.filter((conversation) => isWorkThread(conversation) && !isHiddenChat(conversation) && !conversation.is_muted && messaging.unreadOf(conversation) > 0).length
    }
    if (subSection.root === "grp.chat.staff.index") {
        const directs = messaging.conversations.filter((conversation) => !isWorkThread(conversation) && !conversation.is_alerts_feed && !isDesk(conversation))
        const withAikuChat = new Set(directs.filter((conversation) => conversation.type === "dm").flatMap((conversation) => conversation.participants.map((participant) => participant.id)))
        const slackOnly = Object.entries(messaging.slackDirects).filter(([userId, direct]) => direct.count > 0 && !withAikuChat.has(Number(userId))).length
        return directs.filter((conversation) => !conversation.is_muted && messaging.unreadOf(conversation) > 0).length + slackOnly
    }
    if (subSection.root === "grp.chat.staff.slack.") {
        const desks = messaging.conversations.filter((conversation) => isDesk(conversation) && !conversation.my_left_at && !conversation.team?.is_archived && !conversation.is_muted && (conversation.unread_count ?? 0) > 0).length
        return desks + messaging.slackDesks.filter((desk) => desk.unread > 0).length
    }
    return 0
}

const startsGroup = (idx: number) => idx > 0 && !!props.subSections[idx]?.label && !props.subSections[idx - 1]?.label

const startsRightGroup = (idx: number) => !!props.subSections[idx]?.alignRight && !props.subSections[idx - 1]?.alignRight

const BOTTOM_NAV_ROOTS = ["grp.chat.staff.feed", "grp.chat.staff.ops.", "grp.chat.staff.slack.", "grp.chat.staff.index", "grp.chat.staff.activity", "grp.chat.staff.calls.index"]
const isInBottomNav = (subSection: SubSection) => BOTTOM_NAV_ROOTS.includes(subSection.root ?? "")

const isPartActive = (root: string) => (layoutStore.currentRoute ?? "").includes(root)

const showActiveTab = async () => {
    await nextTick()
    const strip = document.getElementById("TopBarSubsections")
    const active = strip?.querySelector(".bottomNavigationActive")?.parentElement
    if (!strip || !active || strip.scrollWidth <= strip.clientWidth) return
    const left = active.getBoundingClientRect().left - strip.getBoundingClientRect().left
    const edge = Math.max(0, Math.min(32, (strip.clientWidth - active.offsetWidth) / 2))
    if (left < edge) strip.scrollLeft += left - edge
    else if (left + active.offsetWidth > strip.clientWidth - edge) strip.scrollLeft += left + active.offsetWidth - strip.clientWidth + edge
}
let stripObserver: ResizeObserver | null = null
onMounted(() => {
    const strip = document.getElementById("TopBarSubsections")
    if (!strip) return
    stripObserver = new ResizeObserver(() => showActiveTab())
    stripObserver.observe(strip)
})
onUnmounted(() => stripObserver?.disconnect())
watch([() => layoutStore.currentRoute, isVerbaActivityOpen, () => props.subSections], showActiveTab)

const getTooltip = (subSection: SubSection) => {
    if (!subSection.tooltip || subSection.tooltip === subSection.label) {
        return false
    }

    return capitalize(subSection.tooltip)
}
</script>

<template>
    <template v-for="(subSection, idxSubSec) in (mustJoin ? [] : subSections)">
        <div
            v-if="subSection?.parts?.length"
            class="relative text-gray-700 text-sm flex justify-end items-center gap-x-1 px-3 md:px-4 lg:px-4"
            :class="startsGroup(idxSubSec) ? 'ml-4' : ''"
            v-tooltip="getTooltip(subSection)"
        >
            <FontAwesomeIcon v-if="subSection.icon" :icon="subSection.icon" fixed-width class="h-5 lg:h-3.5 w-auto opacity-70" aria-hidden="true" />
            <span v-if="subSection.label" class="hidden lg:inline whitespace-nowrap mr-1">{{ subSection.label }}</span>
            <template v-for="(part, idxPart) in subSection.parts" :key="part.root">
                <span v-if="idxPart > 0" class="text-gray-300" aria-hidden="true">|</span>
                <Link
                    :href="route(part.route.name, part.route.parameters)"
                    :data-track="`top:${part.route.name}`"
                    class="group relative flex items-center whitespace-nowrap px-1.5 py-3 outline-none focus-visible:bg-gray-100"
                    :class="isPartActive(part.root) ? 'font-semibold text-gray-900' : 'text-gray-600 hover:text-gray-900'"
                    :aria-current="isPartActive(part.root) ? 'page' : undefined"
                >
                    <div :class="isPartActive(part.root) ? 'bottomNavigationActive' : 'bottomNavigation'" />
                    {{ part.label }}
                </Link>
            </template>
            <span v-if="badgeCount(subSection) > 0" class="absolute top-1.5 right-1.5">
                <PingIcon v-tooltip="ctrans(':count waiting', { count: badgeCount(subSection) })" class="text-[7px] text-amber-500 self-start" aria-hidden="true" />
            </span>
        </div>
        <component
            v-else-if="subSection"
            :is="subSection.route?.name ? Link : 'div'"
            :href="subSection.route?.name ? route(subSection.route.name, subSection.route.parameters) : '#'"
            :data-track="subSection.route?.name ? `top:${subSection.route.name}` : undefined"
            class="group relative text-gray-700 text-sm flex justify-end items-center cursor-pointer py-3 gap-x-2 outline-none focus-visible:bg-gray-100"
            :class="[isInBottomNav(subSection) && 'max-md:hidden', subSection.label ? 'px-3 md:px-4 lg:px-4' : 'px-2 lg:px-2.5', startsRightGroup(idxSubSec) ? 'ml-auto' : startsGroup(idxSubSec) ? 'ml-4' : '']"
            v-tooltip="getTooltip(subSection)"
            @start="() => isLoading = 'subSection' + idxSubSec"
            @finish="() => isLoading = false"
        >
            <div :class="[
                isSubSectionActive(subSection)
                    ? 'bottomNavigationActive'
                    : 'bottomNavigation'
            ]" />
            <!-- {{ route(subSection.route.name, subSection.route.parameters) }} -->
            <!-- <FontAwesomeIcon :icon="subSection.icon" fixed-width class="h-5 lg:h-3.5 w-auto group-hover:opacity-100 opacity-70 transition duration-100 ease-in-out" aria-hidden="true" /> -->
            <LoadingIcon v-if="isLoading === 'subSection' + idxSubSec" class="h-5 lg:h-3.5 w-auto " />
            <FontAwesomeLayers v-else-if="subSection.icon_layers" class="inline-block shrink-0 h-5 w-5 lg:h-4 lg:w-4 mr-1 text-base lg:text-sm group-hover:opacity-100 opacity-70" aria-hidden="true">
                <FontAwesomeIcon :icon="subSection.icon_layers[0]" transform="shrink-2 left-2 up-1" />
                <FontAwesomeIcon :icon="subSection.icon_layers[1]" transform="shrink-8 right-5 down-5" />
            </FontAwesomeLayers>
            <AuraIcon v-else-if="subSection.root === 'grp.ai.aura.'" class="h-5 w-5 opacity-70 group-hover:opacity-100 lg:h-4 lg:w-4" />
            <VOpsIcon v-else-if="subSection.root === 'grp.chat.staff.ops.'" class="h-5 w-5 opacity-70 group-hover:opacity-100 lg:h-4 lg:w-4" />
            <FontAwesomeIcon v-else-if="subSection.icon" :icon="subSection.icon" fixed-width class="h-5 lg:h-3.5 w-auto group-hover:opacity-100 opacity-70" aria-hidden="true" />
            <FontAwesomeIcon v-else icon="fas fa-dot-circle" fixed-width class="h-5 lg:h-3.5" aria-hidden="true" />
            <span v-if="subSection.label" class="hidden lg:inline whitespace-nowrap">{{ subSection.label }}<span v-if="subSection.note" class="ml-1 text-xs text-gray-400">{{ subSection.note }}<FontAwesomeIcon v-if="subSection.noteIcon" :icon="subSection.noteIcon" class="ml-1" aria-hidden="true" /></span></span>
            <span v-if="verbaUnreadChats(subSection) > 0" class="min-w-[1.25rem] rounded-full bg-gray-200 px-1.5 text-center text-xs font-semibold leading-5 text-gray-700 tabular-nums" :aria-label="ctrans(':count chats with unread messages', { count: verbaUnreadChats(subSection) })">{{ verbaUnreadChats(subSection) > 99 ? "99+" : verbaUnreadChats(subSection) }}</span>
            <span v-if="badgeCount(subSection) > 0" class="absolute top-1.5 right-1.5">
                <PingIcon v-tooltip="ctrans(':count waiting', { count: badgeCount(subSection) })" class="text-[7px] text-amber-500 self-start" aria-hidden="true" />
            </span>
        </component>
    </template>
</template>

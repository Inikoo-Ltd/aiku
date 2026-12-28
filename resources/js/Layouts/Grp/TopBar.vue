<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Tue, 20 Feb 2024 07:54:36 Central Standard Time, Mexico City, Mexico
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { isDark } from "@/Composables/isDark"
import { menuStripColour, menuTheme } from "@/Composables/useNavigationTheme"
import { useDeskSidebar } from "@/Composables/useDeskSidebar"
import { faGoogle } from "@fortawesome/free-brands-svg-icons"
import { Link, router } from "@inertiajs/vue3"
import { computed, defineAsyncComponent, reactive, inject, nextTick, onMounted, onUnmounted, ref, watch } from "vue"
import { onKeyStroke } from "@vueuse/core"
import { useScrollArrows } from "@/Composables/useScrollArrows"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import MenuPopoverList from "@/Layouts/Grp/MenuPopoverList.vue"
import TopBarSelectButton from "@/Layouts/Grp/TopBarSelectButton.vue"
import { Menu, MenuButton, MenuItems, Disclosure, MenuItem } from "@headlessui/vue"
import { ctrans } from "@/Composables/useTrans"
import Image from "@common/Components/Image.vue"
import { faChevronDown } from "@far"
import {
    faTerminal,
    faUserAlien,
    faCog,
    faInbox,
    faCity,
    faBuilding,
    faNetworkWired,
    faUserHardHat,
    faCalendar,
    faStopwatch,
    faStoreAlt,
    faWarehouseAlt,
    faChartNetwork,
    faFolderTree,
    faFolderDownload,
    faFolder,
    faCube,
    faUserPlus,
    faBox,
    faBoxesAlt,
    faMoneyCheckAlt,
    faCashRegister,
    faCoins,
    faFileInvoiceDollar,
    faReceipt,
    faPersonDolly,
    faPeopleArrows,
    faConciergeBell,
    faGarage,
    faHamsa,
    faCodeMerge,
    faSortShapesDownAlt,
    faHatChef,
    faTags,
    faCommentDollar,
    faNewspaper,
    faMailBulk,
    faBell,
    faLaptopHouse,
    faHandHoldingBox,
    faStream,
    faShippingFast,
    faChessClock,
    faHouseDamage,
    faSign,
    faClipboardListCheck,
    faClipboardList,
    faPiggyBank, faLongArrowRight, faTruckContainer, faNarwhal, faUsersClass, faAlbumCollection, faBooks, faUserTie, faCodeBranch, faSatelliteDish, faBullseyeArrow, faAnalytics, faUserCircle, faAppleCrate, faChevronRight, faChevronLeft, faExchange, faHandsHelping } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import MenuTopRight from "@/Layouts/Grp/MenuTopRight.vue"
const TopBarDropdownScope = defineAsyncComponent(() => import("@/Layouts/Grp/TopBarDropdownScope.vue"))
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { faBallot } from "@fas"
import ScreenWarning from "@/Components/Utils/ScreenWarning.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { isMac } from "@/Composables/useDeskShortcuts"
import { faEdit, faAddressBook } from "@fal"
import DeskIcon from "@/Components/Messaging/DeskIcon.vue"
import { useTruncate } from "@/Composables/useTruncate"

library.add(faEdit, faAddressBook, faHandsHelping, faExchange, faChevronLeft, faGoogle, faChevronDown, faTerminal, faUserAlien, faCog, faInbox, faCity, faBuilding, faNetworkWired, faUserHardHat, faCalendar, faStopwatch, faStoreAlt, faWarehouseAlt, faChartNetwork, faFolderTree, faFolderDownload, faFolder, faCube, faUserPlus,
    faBox, faBoxesAlt, faMoneyCheckAlt, faCashRegister, faCoins, faFileInvoiceDollar, faReceipt, faPersonDolly, faPeopleArrows, faStream, faAppleCrate,
    faConciergeBell, faGarage, faHamsa, faCodeMerge, faSortShapesDownAlt, faHatChef, faTags, faCommentDollar, faNewspaper, faMailBulk, faBell, faLaptopHouse, faHandHoldingBox,
    faShippingFast, faChessClock, faBallot, faHouseDamage, faSign, faClipboardListCheck, faClipboardList, faPiggyBank, faLongArrowRight, faTruckContainer, faNarwhal, faUsersClass, faAlbumCollection, faBooks, faUserTie, faCodeBranch, faSatelliteDish, faBullseyeArrow, faAnalytics, faUserCircle, faChevronRight
)

defineProps<{
    sidebarOpen: boolean
    logoRoute: string
    urlPrefix: string
}>()

defineEmits<{
    (e: "sidebarOpen", value: boolean): void
}>()

// To handle skeleton image in dropdown
const imageSkeleton: { [key: string]: boolean } = reactive({})

const layoutStore = inject("layout", layoutStructure)
const isVerbaRoute = computed(() => (layoutStore.currentRoute ?? "").startsWith("grp.chat.staff."))
const { isSidebarCollapsed: isDeskSidebarCollapsed, isJumpOpen: isDeskJumpOpen } = useDeskSidebar()
const isVerbaChatRoute = computed(() => isVerbaRoute.value && layoutStore.currentRoute !== "grp.chat.staff.reports")

const subsectionScroller = ref<HTMLElement | null>(null)
const COUNTRY_OUTLINES = ["CN", "ID", "IN", "MA", "NP", "TR"]
const ORGANISATION_OUTLINES: Record<string, string> = { indo: "bali" }
const loadedLogo = ref<string | null>(null)
const currentOutline = computed<string | null>(() => {
    const organisation = layoutStore.currentParams?.organisation
    if (organisation && ORGANISATION_OUTLINES[organisation]) return ORGANISATION_OUTLINES[organisation]
    return currentCountryCode.value && COUNTRY_OUTLINES.includes(currentCountryCode.value) ? currentCountryCode.value.toLowerCase() : null
})
const currentCountryCode = computed<string | null>(() => {
    const organisation = layoutStore.currentParams?.organisation
    return (layoutStore.organisations.data?.find((item) => item.slug == organisation) ?? layoutStore.agents.data?.find((item) => item.slug == organisation))?.country_code ?? null
})
const currentLogo = computed(() => layoutStore.organisations.data?.find((item) => item.slug == (layoutStore.currentParams?.organisation || false))?.logo || layoutStore.agents.data?.find((item) => item.slug == (layoutStore.currentParams?.organisation || false))?.logo || layoutStore.group?.logo)
const { canScrollLeft: canScrollSubsectionsLeft, canScrollRight: canScrollSubsectionsRight, scrollBy: scrollSubsections } = useScrollArrows(subsectionScroller)

const isSubsectionSheetOpen = ref(false)
const hasSubsections = ref(false)
const activeSubsectionLabel = ref("")

const readSubsections = () => {
    const strip = subsectionScroller.value
    hasSubsections.value = !!strip?.children.length
    activeSubsectionLabel.value = strip?.querySelector(".bottomNavigationActive")?.parentElement?.textContent?.replace(/\s+/g, " ").trim() ?? ""
}

const closeSubsectionSheetAfterChoice = (event: MouseEvent) => {
    if ((event.target as HTMLElement).closest("a")) {
        isSubsectionSheetOpen.value = false
    }
}

let subsectionObserver: MutationObserver | null = null
onMounted(() => {
    readSubsections()
    if (subsectionScroller.value) {
        subsectionObserver = new MutationObserver(readSubsections)
        subsectionObserver.observe(subsectionScroller.value, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ["class"] })
    }
})
onUnmounted(() => subsectionObserver?.disconnect())
watch(() => layoutStore.currentRoute, () => {
    isSubsectionSheetOpen.value = false
    nextTick(readSubsections)
})
onKeyStroke("Escape", () => (isSubsectionSheetOpen.value = false))

const currentLocation = computed(() => {
    const params = layoutStore.currentParams ?? {}
    const entity: any = params.organisation
        ? layoutStore.organisations.data?.find((item: any) => item.slug == params.organisation)
            ?? layoutStore.agents.data?.find((item: any) => item.slug == params.organisation)
            ?? layoutStore.digital_agency?.data?.find((item: any) => item.slug == params.organisation)
        : null
    const place = params.shop
        ? entity?.authorised_shops?.find((shop: any) => shop.slug == params.shop)?.label ?? params.shop
        : params.fulfilment
            ? entity?.authorised_fulfilments?.find((fulfilment: any) => fulfilment.slug == params.fulfilment)?.label ?? params.fulfilment
            : params.warehouse
                ? entity?.authorised_warehouses?.find((warehouse: any) => warehouse.slug == params.warehouse)?.label ?? params.warehouse
                : null

    return {
        organisation: entity?.label ?? layoutStore.group?.label ?? "",
        place,
    }
})

// For label
const label = {
    shopSelect: ctrans("Go to shop"),
    warehouseSelect: ctrans("Select warehouses"),
    fulfilmentSelect: ctrans("Select fulfilments")
}

</script>

<template>
    <Disclosure id="topbar_grp" as="nav" class="fixed top-0 z-[21] w-full md:max-w-[calc(100%_-_var(--chat-pane,0px))] bg-gray-50 text-gray-700 transition-all duration-300 ease-in-out" :class="['pr-6', layoutStore.messagingSidebar?.show ? 'md:pr-56' : (layoutStore.messagingSidebar?.micro ? 'md:pr-6' : 'md:pr-12')]" v-slot="{ open }">
        <ScreenWarning v-if="layoutStore.hasTopBanner" class="relative top-0" />

        <div class="px-0">
            <div class="flex h-11 lg:h-10 flex-shrink-0 w-full">
                <div class="flex items-center border-b border-gray-300">
                    <!-- Mobile: Hamburger -->
                    <button class="block md:hidden w-10 h-10 relative focus:outline-none" @click="$emit('sidebarOpen', !sidebarOpen)">
                        <span class="sr-only">{{ ctrans("Open sidebar") }}</span>
                        <div class="block w-5 absolute left-1/2 top-1/2   transform  -translate-x-1/2 -translate-y-1/2">
                            <span aria-hidden="true" class="block absolute rounded-full h-0.5 w-5 bg-current text-gray-900 transform transition duration-200 ease-in-out"
                                  :class="{'rotate-45': sidebarOpen,' -translate-y-1.5': !sidebarOpen }"></span>
                            <span aria-hidden="true" class="block absolute rounded-full h-0.5 w-5 bg-current text-gray-900 transform transition duration-100 ease-in-out" :class="{'opacity-0': sidebarOpen } "></span>
                            <span aria-hidden="true" class="block absolute rounded-full h-0.5 w-5 bg-current text-gray-900 transform transition duration-200 ease-in-out"
                                  :class="{'-rotate-45': sidebarOpen, ' translate-y-1.5': !sidebarOpen}"></span>
                        </div>
                    </button>

                    <!-- App Title: Image and Title -->
                    <div v-if="!layoutStore.user?.settings?.hide_logo" class="verba-full-hidden overflow-hidden relative flex flex-1 items-center justify-center md:justify-start transition-all duration-300 ease-in-out"
                         :class="[layoutStore.leftSidebar.show ? 'md:w-48 md:pr-4' : 'md:w-12']"
                         :style="{
                            'background-color': menuTheme(layoutStore.app.navigation_theme)[0],
                            'color': menuTheme(layoutStore.app.navigation_theme)[1],
                            'box-shadow': isDark ? `inset 3px 0 0 ${menuStripColour(layoutStore.app.navigation_theme, layoutStore.app.theme)}` : undefined,
                            'border-bottom': `1px solid ${layoutStore.app.navigation_theme[2]}3F`
                        }"
                    >
                        <Transition name="spin-to-down">
                            <Link :href="layoutStore.currentParams?.organisation ? route('grp.org.dashboard.show', layoutStore.currentParams?.organisation) : route('grp.dashboard.show')"
                                  :key="layoutStore.currentParams?.organisation"
                                  class="py-3 hidden md:flex flex-nowrap items-center h-full overflow-hidden gap-x-1.5 transition-all duration-200 ease-in-out"
                                  :class="[layoutStore.leftSidebar.show ? 'pl-4' : 'pl-2.5 w-full']"
                            >
                                <template v-if="loadedLogo !== currentLogo?.original">
                                    <img v-if="currentOutline" :src="`/country-outlines/${currentOutline}.svg`" :alt="currentCountryCode ?? ''" class="aspect-square h-6 w-6" />
                                    <img v-else-if="currentCountryCode" :src="`/flags/${currentCountryCode.toLowerCase()}.png`" :alt="currentCountryCode" class="h-4 w-auto rounded-sm shadow-sm" />
                                    <FontAwesomeIcon v-else icon="fal fa-building" class="aspect-square h-5 opacity-80" fixed-width aria-hidden="true" />
                                </template>
                                <Image v-if="currentLogo" v-show="loadedLogo === currentLogo?.original" :src="currentLogo" preload class="aspect-square h-5" @onLoadImage="loadedLogo = currentLogo?.original ?? null" />
                                <Transition name="slide-to-left">
                                    <p v-if="layoutStore.leftSidebar.show" class="text-lg bg-clip-text font-bold whitespace-nowrap leading-none lg:truncate">
                                        {{ layoutStore.currentParams?.organisation
                                        ? layoutStore.organisations.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                        ?? layoutStore.agents.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                        ?? layoutStore.group?.label
                                        : layoutStore.group?.label }}
                                    </p>
                                </Transition>
                            </Link>
                        </Transition>
                    </div>

                    <div v-if="isVerbaRoute" class="relative z-[1] -mb-px hidden md:flex shrink-0 self-stretch items-center transition-[width] duration-200 ease-in-out bg-[var(--vx-sidebar,#3f0e40)] text-white" :class="isDeskSidebarCollapsed ? 'w-14 justify-center' : 'w-64 justify-start pl-4'">
                        <button
                            v-if="isDeskSidebarCollapsed && isVerbaChatRoute"
                            type="button"
                            class="flex h-8 w-8 items-center justify-center rounded-full bg-[var(--vx-sidebar-strong,#ffffff)] text-[var(--vx-sidebar,#3f0e40)] shadow-sm transition-opacity hover:opacity-90"
                            :aria-label="ctrans('New message')"
                            v-tooltip.right="ctrans('New message') + (isMac ? ' (⌘J)' : ' (Ctrl+J)')"
                            @click="isDeskJumpOpen = true">
                            <FontAwesomeIcon icon="fal fa-edit" class="translate-x-[1px] -translate-y-[1px] text-sm" fixed-width aria-hidden="true" />
                        </button>
                        <Link v-else-if="!isDeskSidebarCollapsed" :href="route('grp.chat.staff.feed')" class="flex items-center gap-x-2.5 hover:opacity-90" :aria-label="ctrans('Verba')">
                            <DeskIcon class="text-[28px]" />
                            <span v-if="!isDeskSidebarCollapsed" class="font-[Lobster] text-[28px] leading-none tracking-[0.01em]">{{ ctrans("Verba") }}</span>
                        </Link>
                    </div>

                    <Link v-if="isVerbaRoute" :href="route('grp.chat.staff.feed')" class="verba-brand flex items-center gap-x-1.5 md:hidden" :aria-label="ctrans('Verba')">
                        <DeskIcon class="text-2xl" />
                        <span class="font-[Lobster] text-[22px] leading-none text-[var(--vx-sidebar,#3f0e40)] max-[379px]:hidden">{{ ctrans("Verba") }}</span>
                    </Link>

                    <!-- Dropdown: TopBars -->
                    <Menu v-if="!isVerbaRoute && (layoutStore.group || (layoutStore.organisations.data?.length > 1))" as="div" class="ml-2 relative text-left" v-slot="{ open: isOrgMenuOpen, close: closeOrgMenu }">
                        <MenuButton v-slot="{ open }"
                                    class="inline-flex lg:min-w-32 lg:w-[184px] h-[26px] lg:h-8 overflow-ellipsis rounded border border-gray-300 w-full whitespace-nowrap justify-between items-center gap-x-2 px-2.5 py-2 text-xxs font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-white/75 max-lg:h-7 max-lg:w-auto max-lg:gap-x-2.5 max-lg:rounded-md max-lg:border-0 max-lg:px-3 max-lg:py-0 max-lg:text-gray-500 max-lg:ring-1 max-lg:ring-gray-300"
                                    :class="[!!(layoutStore.organisations.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)) || !!layoutStore.agents.data?.find((item) => item.slug == layoutStore.currentParams?.organisation) ? 'bg-slate-200 text-slate-600 hover:bg-slate-300' : 'hover:bg-slate-200 text-slate-600']">
                            <div class="flex items-center gap-x-1 w-full truncate overflow-ellipsis line-clamp-2 max-lg:w-auto">
                                <FontAwesomeIcon :icon="layoutStore.currentParams?.organisation
                                            ? layoutStore.organisations.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                                ? 'fal fa-building'
                                                : layoutStore.agents.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                                    ? 'fal fa-people-arrows'
                                                    : layoutStore.digital_agency.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                                        ? 'fal fa-laptop-house'
                                                        : 'fal fa-city'
                                            : 'fal fa-city'" class="opacity-60 text-xs" fixed-width aria-hidden="true" />
                                <Transition name="spin-to-down">
                          <span :key="layoutStore.currentParams?.organisation
                                              ? layoutStore.organisations.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                                  ?? layoutStore.agents.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                                  ?? layoutStore.digital_agency.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                                                  ?? layoutStore.group?.label
                                              : layoutStore.group?.label"
                                class="hidden lg:inline whitespace-pre-line">
                                              {{ useTruncate(layoutStore.currentParams?.organisation
                              ? layoutStore.organisations.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                              ?? layoutStore.agents.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                              ?? layoutStore.digital_agency.data?.find((item) => item.slug == layoutStore.currentParams?.organisation)?.label
                              ?? layoutStore.group?.label
                              : layoutStore.group?.label, 44) }}</span>
                                </Transition>
                            </div>
                            <FontAwesomeIcon icon="far fa-chevron-down" class="hidden text-xs transition-all duration-200 ease-in-out lg:inline-block" :class="[open ? 'rotate-180' : '']" fixed-width aria-hidden="true" />
                            <FontAwesomeIcon icon="fal fa-exchange" class="text-xs lg:hidden" fixed-width aria-hidden="true" />
                        </MenuButton>

                        <transition
                            enter-active-class="transition-opacity duration-200 ease-out"
                            enter-from-class="opacity-0"
                            leave-active-class="transition-opacity duration-150 ease-in"
                            leave-to-class="opacity-0">
                            <div v-if="isOrgMenuOpen" class="fixed inset-0 z-[1] bg-gray-900/30 lg:hidden" aria-hidden="true" />
                        </transition>
                        <transition
                            enter-active-class="max-lg:transition-transform max-lg:duration-200 max-lg:ease-out"
                            enter-from-class="max-lg:-translate-x-full"
                            leave-active-class="max-lg:transition-transform max-lg:duration-150 max-lg:ease-in"
                            leave-to-class="max-lg:-translate-x-full">
                            <MenuItems
                                class="px-1 py-1 space-y-2.5 min-w-24 w-fit max-w-96 absolute left-0 mt-2 origin-top-right rounded-lg bg-white shadow-lg ring-1 ring-black/5 focus:outline-none max-lg:fixed max-lg:inset-y-0 max-lg:z-[2] max-lg:mt-0 max-lg:w-72 max-lg:max-w-[85vw] max-lg:overflow-y-auto max-lg:rounded-none max-lg:px-2 max-lg:py-3">
                                <div class="flex items-center justify-between gap-x-2 px-1 pb-1 lg:hidden">
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-slate-700">{{ ctrans("Switch organisation") }}</p>
                                        <p class="mt-0.5 truncate text-xs text-slate-500">
                                            {{ ctrans("You're in") }}
                                            <span class="font-medium text-slate-700">{{ currentLocation.organisation }}</span>
                                            <template v-if="currentLocation.place"> › <span class="font-medium text-slate-700">{{ currentLocation.place }}</span></template>
                                        </p>
                                    </div>
                                    <button type="button" class="rounded p-2 text-gray-400 hover:text-gray-700" :aria-label="ctrans('Close')" @click="closeOrgMenu">
                                        <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                                    </button>
                                </div>
                                <!-- Dropdown: Group -->
                                <TopBarDropdownScope
                                    v-if="layoutStore.group && layoutStore.has_group_access"
                                    class=""
                                    :menuItems="[{
                                        label: layoutStore.group?.label,
                                    }]"
                                    menuKey="group"
                                    :imageSkeleton="imageSkeleton"
                                    :label="ctrans('Corporates')"
                                    icon="fal fa-user-tie"
                                />

                                <!-- Dropdown: Organisation (E-Commerce) -->
                                <TopBarDropdownScope
                                    v-if="layoutStore.organisations.data?.length"
                                    :menuItems="layoutStore.organisations.data"
                                    :imageSkeleton="imageSkeleton"
                                    :label="ctrans('E-Commerce')"
                                    icon="fal fa-cash-register"
                                    :closeMenu="closeOrgMenu"
                                />

                                <!-- Dropdown: Agents -->
                                <TopBarDropdownScope
                                    v-if="layoutStore.agents?.data?.length"
                                    :menuItems="layoutStore.agents?.data"
                                    :imageSkeleton="imageSkeleton"
                                    :label="ctrans('Agents')"
                                    icon="fal fa-people-arrows"
                                    :closeMenu="closeOrgMenu"
                                />

                                <!-- Dropdown: Digital Agency -->
                                <TopBarDropdownScope
                                    v-if="layoutStore.digital_agency?.data?.length"
                                    :menuItems="layoutStore.digital_agency?.data"
                                    :imageSkeleton="imageSkeleton"
                                    :label="ctrans('Digital Agency')"
                                    icon="fal fa-laptop-house"
                                    :closeMenu="closeOrgMenu"
                                />
                            </MenuItems>
                        </transition>
                    </Menu>
                </div>

                <div class="flex items-center justify-between isolate xpr-6 gap-x-3 flex-1 min-w-0 border-b border-gray-200">
                    <!-- Section: Dropdown + subsections -->
                    <div class="flex items-center gap-x-2 pl-2 xoverflow-x-auto flex-1 min-w-0">
                        <!-- Section: Dropdown -->
                        <div
                            v-if="
                    !isVerbaRoute && (layoutStore.group
                    || (layoutStore.organisations.data?.length > 1)
                    || (
                            layoutStore.organisations.data?.find(organisation => organisation.slug == layoutStore.currentParams.organisation) &&
                            (
                                (route(layoutStore.currentRoute, layoutStore.currentParams)).includes('shops')
                                || layoutStore.currentRoute.includes('grp.org.dashboard.')
                            )
                        )
                    || (layoutStore.navigation.org?.[layoutStore.currentParams.organisation]?.warehouses_navigation && (route(layoutStore.currentRoute, layoutStore.currentParams)).includes('warehouse')))
                "
                            class="hidden lg:flex border border-gray-300 rounded"
                        >


                            <!-- Dropdown: Shops and Fulfilment-->
                            <Menu
                                v-if="
                    layoutStore.currentParams?.organisation
                    && ((layoutStore.isShopPage || layoutStore.isFulfilmentPage)
                        || layoutStore.currentRoute.includes('grp.org.dashboard.'))
                    && (layoutStore.organisations.data?.find(organisation => organisation.slug == layoutStore.currentParams.organisation)?.authorised_shops.length
                        || layoutStore.agents.data?.find(agent => agent.slug == layoutStore.currentParams.organisation)?.authorised_fulfilments.length)
                "
                                as="div" class="relative inline-block text-left"
                                v-slot="{ close: closeMenu }"
                            >
                                <TopBarSelectButton
                                    :icon="layoutStore.isFulfilmentPage ? 'fal fa-hand-holding-box' : 'fal fa-store-alt'"
                                    :activeButton="
                        !!((layoutStore.isFulfilmentPage && layoutStore.organisationsState[layoutStore.currentParams.organisation].currentFulfilment)
                        || (layoutStore.isShopPage && layoutStore.organisationsState[layoutStore.currentParams.organisation].currentShop))
                    "
                                    :label="
                        layoutStore.isFulfilmentPage
                            ? layoutStore.organisationsState?.[layoutStore.currentParams.organisation]?.currentFulfilment || label.fulfilmentSelect
                            : layoutStore.isShopPage
                                ? layoutStore.organisationsState?.[layoutStore.currentParams.organisation]?.currentShop || label.shopSelect
                                : 'Select shops/fulfilments'
                    "
                                    :key="`shop` + layoutStore.currentParams.shop + layoutStore.currentParams.fulfilment"
                                />

                                <transition>
                                    <MenuItems class="absolute left-0 mt-2 w-64 origin-top-right divide-y-0 divide-gray-400 rounded bg-white shadow-lg ring-1 ring-black/5 focus:outline-none">
                                        <MenuItem v-slot="{ active }" as="div"
                                                @click="() => router.visit(route('grp.org.shops.index', {
                                                    organisation: layoutStore.currentParams.organisation
                                                }))"
                                                class="group cursor-pointer flex gap-x-2 w-full border-b border-gray-300 justify-between items-center px-2 py-1 mt-0.5 text-xs"
                                                :class="layoutStore.currentRoute === 'grp.org.shops.index' ? 'bg-indigo-100 font-semibold text-gray-700' : 'hover:bg-gray-100 text-gray-500 hover:text-gray-700'"
                                            >
                                                <div class="w-full text-center">
                                                    {{ ctrans("Show all shops") }}
                                                    <FontAwesomeIcon icon="fal fa-long-arrow-right" class="group-hover:translate-x-1 transition-all" fixed-width aria-hidden="true" />
                                                </div>
                                        </MenuItem>

                                        <!-- Popover: shops list -->
                                        <MenuPopoverList
                                            v-if="layoutStore.organisations.data?.find(organisation => organisation.slug == layoutStore.currentParams.organisation)?.authorised_shops?.length || layoutStore.agents.data?.find(agent => agent.slug == layoutStore.currentParams.organisation)?.authorised_shops?.length"
                                            xicon="fal fa-store-alt"
                                            :navKey="'shop'"
                                            :closeMenu="closeMenu"
                                            class="pt-1"
                                        />

                                        <!-- Popover: fulfilment list -->
                                        <MenuPopoverList
                                            v-if="layoutStore.organisations.data?.find(organisation => organisation.slug == layoutStore.currentParams.organisation)?.authorised_fulfilments.length || layoutStore.agents.data?.find(agent => agent.slug == layoutStore.currentParams.organisation)?.authorised_fulfilments.length"
                                            xicon="fal fa-hand-holding-box"
                                            :navKey="'fulfilment'"
                                            :closeMenu="closeMenu"
                                            class="pb-1"
                                        />
                                    </MenuItems>
                                </transition>
                            </Menu>

                            <!-- Dropdown: Warehouse -->
                            <Menu
                                v-if="
                    layoutStore.currentParams?.organisation
                    && Object.keys(layoutStore.navigation.org[layoutStore.currentParams?.organisation]?.warehouses_navigation || []).length > 1
                    && (route(layoutStore.currentRoute, layoutStore.currentParams)).includes('warehouses')
                "
                                as="div"
                                class="relative inline-block text-left"
                                v-slot="{ close: closeMenu }"
                            >
                                <TopBarSelectButton
                                    icon="fal fa-warehouse-alt"
                                    :activeButton="!!(layoutStore.currentParams.warehouse)"
                                    :label="(layoutStore.organisations.data?.find(organisation => organisation.slug == layoutStore.currentParams.organisation)?.authorised_warehouses?.find(warehouse => warehouse.slug == layoutStore.currentParams.warehouse)?.label || layoutStore.agents.data?.find(agent => agent.slug == layoutStore.currentParams.organisation)?.authorised_warehouses?.find(warehouse => warehouse.slug == layoutStore.currentParams.warehouse)?.label) ?? label.warehouseSelect"
                                />

                                <transition>
                                    <MenuItems class="absolute left-0 mt-2 w-56 origin-top-right divide-y divide-gray-100 rounded bg-white shadow-lg ring-1 ring-black/5 focus:outline-none">
                                        <MenuPopoverList icon="fal fa-warehouse-alt" :navKey="'warehouse'" :closeMenu="closeMenu" />
                                    </MenuItems>
                                </transition>
                            </Menu>


                        </div>

                        <!-- Section: Subsections (Something will teleport to this section) -->
                        <div class="relative flex h-full min-w-0 flex-1">
                            <button
                                v-if="hasSubsections"
                                type="button"
                                class="flex min-w-0 items-center gap-x-1.5 px-3 text-sm font-medium text-gray-700 md:hidden"
                                :aria-expanded="isSubsectionSheetOpen"
                                aria-haspopup="dialog"
                                data-track="button:topbar-subsections-sheet"
                                @click="isSubsectionSheetOpen = true">
                                <span class="truncate">{{ activeSubsectionLabel || ctrans("Menu") }}</span>
                                <FontAwesomeIcon :icon="faChevronDown" class="shrink-0 text-xs text-gray-500" fixed-width aria-hidden="true" />
                            </button>
                            <div
                                class="md:contents"
                                :class="isSubsectionSheetOpen ? 'max-md:fixed max-md:inset-0 max-md:z-50 max-md:flex max-md:flex-col max-md:justify-end' : 'max-md:hidden'"
                                :role="isSubsectionSheetOpen ? 'dialog' : undefined"
                                :aria-label="isSubsectionSheetOpen ? ctrans('Menu') : undefined">
                                <div v-if="isSubsectionSheetOpen" class="absolute inset-0 bg-black/40 md:hidden" aria-hidden="true" @click="isSubsectionSheetOpen = false" />
                                <div class="md:contents max-md:relative max-md:flex max-md:max-h-[75vh] max-md:flex-col max-md:rounded-t-2xl max-md:bg-white max-md:pb-[env(safe-area-inset-bottom)] max-md:shadow-2xl">
                                    <div class="flex shrink-0 flex-col items-center border-b border-gray-100 px-4 pb-2 pt-2 md:hidden">
                                        <span class="mb-2 h-1 w-10 rounded-full bg-gray-300" aria-hidden="true" />
                                        <div class="flex w-full items-center justify-between">
                                            <span class="text-sm font-semibold text-gray-700">{{ ctrans("Menu") }}</span>
                                            <button type="button" class="flex h-8 w-8 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100" :aria-label="ctrans('Close')" @click="isSubsectionSheetOpen = false">
                                                <FontAwesomeIcon icon="fal fa-times" fixed-width aria-hidden="true" />
                                            </button>
                                        </div>
                                    </div>
                                    <div
                                        ref="subsectionScroller"
                                        id="TopBarSubsections"
                                        class="topbar-subsections flex h-full min-w-0 flex-1 md:overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden [&>*]:shrink-0 md:[&>*>span]:inline max-md:flex-col max-md:overflow-y-auto max-md:overscroll-contain max-md:p-2"
                                        @click="closeSubsectionSheetAfterChoice">
                                    </div>
                                </div>
                            </div>
                            <ScrollFadeArrow direction="left" tone="gray" wrapperClass="max-md:hidden" :visible="canScrollSubsectionsLeft" @click="scrollSubsections(-1)" />
                            <ScrollFadeArrow direction="right" tone="gray" wrapperClass="max-md:hidden" :visible="canScrollSubsectionsRight" @click="scrollSubsections(1)" />
                        </div>

                    </div>

                    <!-- Section: Search, Notification, Profile -->
                    <MenuTopRight :urlPrefix="urlPrefix" />
                </div>
            </div>
        </div>
    </Disclosure>
</template>

<style scoped>
@media (max-width: 767px) {
    .topbar-subsections > :deep(*) {
        justify-content: flex-start;
        margin-left: 0;
        min-height: 2.75rem;
        border-radius: 0.5rem;
        padding-left: 0.875rem;
        padding-right: 0.875rem;
    }

    .topbar-subsections > :deep(*:has(.bottomNavigationActive)) {
        background-color: var(--app-accent-soft);
        color: var(--app-accent-deep);
        font-weight: 600;
    }

    .topbar-subsections > :deep(* > span.hidden) {
        display: inline;
    }

    .topbar-subsections :deep(.bottomNavigation) {
        display: none;
    }

    .topbar-subsections :deep(.bottomNavigationActive) {
        top: 25%;
        bottom: 25%;
        left: 0;
        width: 3px;
        height: auto;
        transform: none;
    }
}
</style>

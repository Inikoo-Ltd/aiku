<script setup lang="ts">
import { themeInk } from "@/Composables/useNavigationTheme"
import { routeType } from "@/types/route"
import { Link } from "@inertiajs/vue3"
import { inject, ref } from "vue"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome";
import LayeredIcon from "@/Components/Utils/LayeredIcon.vue";
import { asProcurementRouteName } from "@/Composables/useAgentRoutes";
import { ctrans } from "@/Composables/useTrans";
import { faAtomAlt, faDotCircle, faUserFriends, faChessBoard,faStopwatch,faClipboardListCheck, faMedal, faBoxOpen, faShip, faWarehouseAlt, faShareAlt, faPersonDolly, faBoxUsd, faClipboard, faTruckContainer, faChartLine } from "@fal";
import { library } from "@fortawesome/fontawesome-svg-core";

library.add(faAtomAlt, faDotCircle, faUserFriends, faChessBoard, faStopwatch, faClipboardListCheck, faMedal, faBoxOpen, faShip, faWarehouseAlt, faShareAlt, faPersonDolly, faBoxUsd, faClipboard, faTruckContainer, faChartLine);

const layout = inject("layout", layoutStructure)

interface SubNav {
    isAnchor?: boolean
    leftIcon: {
        icon: string | string[]
        tooltip: string
    }
    active?: boolean
    align: "left" | "right"
    root?: string
    route: routeType
    label: string
    number: string
    openNumber?: number | null
}

const props = defineProps<{
    dataNavigation: SubNav[]
}>()

const isLoading = ref<string | boolean | number>(false)
const locale = inject("locale", aikuLocaleStructure)

const isCurrentRoute = (routeName?: string) =>
    !!routeName && (layout.currentRoute === routeName || asProcurementRouteName(layout.currentRoute) === routeName)

const isRouteUnderRoot = (subNav: SubNav) =>
    !!subNav.root && (layout.currentRoute.includes(subNav.root) || !!asProcurementRouteName(layout.currentRoute)?.includes(subNav.root))

const isSubNavActive = (subNav: SubNav) => {
    if (typeof subNav.active === 'boolean') {
        return subNav.active
    }
    const isRouteIncludeRoot = isRouteUnderRoot(subNav)
    const isRouteSameAsRoot = isCurrentRoute(subNav.route?.name)
    const isLayoutRootActiveExist = subNav.route?.name?.includes(layout.root_active || 'xxxxxxxxxxxxxxxxxxxxxxxxxxx')

    return  isRouteIncludeRoot || isRouteSameAsRoot || isLayoutRootActiveExist
}

</script>

<template>
    <div class="relative select-none w-full flex pr-4 sm:mt-1 lg:mt-0 border-b border-gray-300 sm:gap-y-1 items-end text-gray-400 text-xs">
        <!-- Tab: Home/dashboard -->

        <!-- Tabs: Left -->
        <div class="flex-1 min-w-0 flex customOverflowX">
            <TransitionGroup>
                <template v-for="subNav, itemIdx in dataNavigation" :key="'subNav' + itemIdx">
                    <component v-if="subNav && subNav.align !== 'right'" :is="subNav.route?.name ? Link : 'div'"
                        :href="subNav.route?.name ? route(subNav.route.name, subNav.route.parameters) : '#'"
                        @start="() => isLoading = itemIdx" @finish="() => isLoading = false"
                        class="group pt-2 pb-1.5 px-3 flex w-fit items-center gap-x-2" :class="[
                            isSubNavActive(subNav) ? subNav.isAnchor ? 'anchorSubnavActive mr-3' : 'tabSubNavActive' : subNav.isAnchor ? 'anchorSubnavNotActive mr-3' : 'tabSubNav',
                        ]">
                        <div class="flex items-center">
                            <FontAwesomeIcon v-if="isLoading === itemIdx" icon="fad fa-spinner-third"
                                v-tooltip="subNav.leftIcon?.tooltip" fixed-width aria-hidden="true"
                                class="text-base animate-spin" />
                            <LayeredIcon v-else-if="subNav.leftIcon?.icon_layers" :layers="subNav.leftIcon.icon_layers"
                                v-tooltip="subNav.leftIcon?.tooltip" class="text-sm group-hover:opacity-100 opacity-50" />
                            <FontAwesomeIcon v-else-if="subNav.leftIcon" :icon="subNav.leftIcon?.icon"
                                v-tooltip="subNav.leftIcon?.tooltip"
                                class="text-base group-hover:opacity-100 opacity-50" fixed-width aria-hidden="true" />
                        </div>

                        <div class="xl:whitespace-nowrap flex items-center gap-x-1.5">
                            <span class="leading-none text-sm xl:text-base">{{ subNav.label }}</span>
                            <div v-if="typeof subNav.number == 'number'"
                                class="inline-flex items-center w-fit rounded-full px-2 py-0.5 text-xs font-medium tabular-nums"
                                :class="isRouteUnderRoot(subNav) || isCurrentRoute(subNav.route?.name) ? 'bg-[var(--app-accent-soft)]' : 'bg-gray-200'">
                                {{ locale.number(subNav.number || 0) }}
                                <template v-if="typeof subNav.openNumber == 'number'">
                                    ({{ ctrans(":count open", { count: locale.number(subNav.openNumber) }) }})
                                </template>
                            </div>
                        </div>
                    </component>
                </template>
            </TransitionGroup>
        </div>

        <!-- Tabs: Right -->
        <div class="flex shrink-0">
            <TransitionGroup>
                <template v-for="subNav, itemIdx in dataNavigation" :key="'subNav' + itemIdx">
                    <component v-if="subNav && subNav.align === 'right'" :is="subNav.route?.name ? Link : 'div'"
                        :href="subNav.route?.name ? route(subNav.route.name, subNav.route.parameters) : '#'"
                        @start="() => isLoading = itemIdx" @finish="() => isLoading = false"
                        class="group py-1.5 px-3 flex items-center gap-x-2 transition-all" :class="[
                            isRouteUnderRoot(subNav) || isCurrentRoute(subNav.route?.name) ? 'tabSubNavActive' : 'tabSubNav',
                        ]">

                        <div class="flex items-center">
                            <FontAwesomeIcon v-if="isLoading === itemIdx" icon="fad fa-spinner-third"
                                v-tooltip="subNav.leftIcon?.tooltip" fixed-width aria-hidden="true"
                                class="text-sm animate-spin" />
                            <LayeredIcon v-else-if="subNav.leftIcon?.icon_layers" :layers="subNav.leftIcon.icon_layers"
                                v-tooltip="subNav.leftIcon?.tooltip" class="text-sm group-hover:opacity-100 opacity-50" />
                            <FontAwesomeIcon v-else-if="subNav.leftIcon" :icon="subNav.leftIcon?.icon"
                                v-tooltip="subNav.leftIcon?.tooltip"
                                class="text-sm group-hover:opacity-100 opacity-50" fixed-width aria-hidden="true" />
                        </div>

                        <div v-if="subNav.label || typeof subNav.number == 'number'" class="xl:whitespace-nowrap flex items-center gap-x-1.5">
                            <span v-if="subNav.label" class="leading-none text-sm xl:text-base">{{ subNav.label }}</span>
                            <div v-if="typeof subNav.number == 'number'"
                                class="inline-flex items-center w-fit rounded-full px-2 py-0.5 text-xs font-medium tabular-nums"
                                :class="isRouteUnderRoot(subNav) || isCurrentRoute(subNav.route?.name) ? 'bg-[var(--app-accent-soft)]' : 'bg-gray-200'">
                                {{ locale.number(subNav.number || 0) }}
                                <template v-if="typeof subNav.openNumber == 'number'">
                                    <span class="mx-1 opacity-50">·</span>{{ ctrans(":count open", { count: locale.number(subNav.openNumber) }) }}
                                </template>
                            </div>
                        </div>
                    </component>

                </template>
            </TransitionGroup>
        </div>

    </div>
</template>

<style lang="scss" scoped>
// .tabSubNavActive {
//     @apply px-2 bg-white border sm:border-b-transparent rounded-md sm:rounded-b-none sm:rounded-t-md border-gray-300;

//     color: v-bind('`color-mix(in srgb, ${layout?.app?.theme[4]} 40%, black)`') !important;
// }

// .tabSubNav {
//     @apply px-2 sm:border border-transparent border-b-gray-300;

//     color: v-bind('`color-mix(in srgb, ${layout?.app?.theme[4]} 80%, black)`') !important;

//     &:hover {
//         color: v-bind('`color-mix(in srgb, ${layout?.app?.theme[4]} 60%, black)`') !important;
//     }
// }

.tabSubNavActive {
    border-bottom: v-bind('`1px solid ${themeInk(layout.app.theme[0])}`');
    color: v-bind('`${themeInk(layout?.app?.theme[0])}`') !important;
}

.tabSubNav {
    @apply text-gray-500 border-b border-transparent;
}

.customOverflowX{
    overflow-x: scroll;
    scrollbar-width: none;
}

.anchorSubnavActive {
    background: v-bind('`color-mix(in srgb, ${themeInk(layout?.app?.theme[0])} 15%, transparent)`') !important;
    color: v-bind('`${themeInk(layout?.app?.theme[0])}`') !important;
    outline: none !important;
    position: sticky;
    left: 0;
    z-index: 20;
    text-decoration: none;
}

.anchorSubnavActive:focus:after,
.anchorSubnavActive:focus,
.anchorSubnavActive:hover {
    background: v-bind('`color-mix(in srgb, ${themeInk(layout?.app?.theme[0])} 30%, transparent)`') !important;
}

.anchorSubnavActive:hover:after {
    background: v-bind('`color-mix(in srgb, ${themeInk(layout?.app?.theme[0])} 18%, transparent)`') !important;
}

.anchorSubnavActive:after,
.anchorSubnavActive:before {
    // background: v-bind('`color-mix(in srgb, ${themeInk(layout?.app?.theme[0])} 15%, transparent)`') !important;
    bottom: 0;
    clip-path: polygon(50% 50%, -50% -50%, 0 100%);
    content: "";
    left: 100%;
    position: absolute;
    top: 0;
    width: 20px;
    z-index: 1;
}

.anchorSubnavActive:before {
    background: v-bind('`color-mix(in srgb, ${themeInk(layout?.app?.theme[0])} 15%, transparent)`') !important;
}

.anchorSubnavNotActive {
    @apply text-gray-500 bg-gray-200;

    outline: none;
    position: sticky;
    left: 0;
    z-index: 20;
    text-decoration: none;
}


.anchorSubnavNotActive:focus:after,
.anchorSubnavNotActive:focus,
.anchorSubnavNotActive:hover:after,
.anchorSubnavNotActive:hover {
    background: #e1e1e1 !important;
}

.anchorSubnavNotActive:after,
.anchorSubnavNotActive:before {
    @apply bg-gray-200;

    bottom: 0;
    clip-path: polygon(50% 50%, -50% -50%, 0 100%);
    content: "";
    left: 99.3%;
    position: absolute;
    top: 0;
    width: 20px;
    z-index: 1;
}

.anchorSubnavNotActive:before {
    @apply bg-gray-300;
}

</style>

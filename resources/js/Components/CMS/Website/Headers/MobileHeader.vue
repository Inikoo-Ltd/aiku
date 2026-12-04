<script setup lang="ts">
import IrisSidebar from '@/Components/IrisSidebar.vue'
import { getStyles } from "@/Composables/styles";
import { ctrans } from "@/Composables/useTrans"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import Image from "@common/Components/Image.vue"
import { inject, ref, onMounted, defineAsyncComponent } from 'vue';
import { library } from "@fortawesome/fontawesome-svg-core";
import { faGalaxy, faTimesCircle, faUserCircle } from "@fas";
import { faBaby, faShoppingCart as falShoppingCart, faCactus, faObjectGroup, faUser, faHouse, faTruck, faTag, faPhone, faUserCircle as falUserCircle, faBars, faSignIn } from "@fal";
import {
    faBackpack,
    faTruckLoading,
    faTruckMoving,
    faTruckContainer,
    faUser as faUserRegular,
    faWarehouse,
    faWarehouseAlt,
    faShippingFast,
    faInventory,
    faDollyFlatbedAlt,
    faBoxes,
    faShoppingCart,
    faBadgePercent,
    faChevronRight,
    faCaretRight,
    faPhoneAlt,
    faGlobe,
    faPercent,
    faPoundSign,
    faClock
} from "@far";
import { faLambda } from "@fad";
import { retinaLayoutStructure } from '@/Composables/useRetinaLayoutStructure'
import { computed } from 'vue'
import LinkIris from '@/Iris/Components/LinkIris.vue'
const IrisSearchMobile = defineAsyncComponent(() => import('@/Iris/Components/IrisSearchMobile.vue'))
import { urlLoginWithRedirect } from '@/Composables/urlLoginWithRedirect'

// Add icons to the library
library.add(
    faTimesCircle, faUser, faCactus, faBaby, falShoppingCart, faObjectGroup, faGalaxy, faLambda, faBackpack, faHouse, faTruck, faTag, faPhone, faBars,
    faTruckLoading, faTruckMoving, faTruckContainer, faUserRegular, faWarehouse, faWarehouseAlt, faShippingFast, faInventory, faUserCircle,
    faDollyFlatbedAlt, faBoxes, faShoppingCart, faBadgePercent, faChevronRight, faCaretRight, faPhoneAlt, faGlobe, faPercent, faPoundSign, faClock, falUserCircle, faSignIn
);


const props = defineProps<{
    headerData: {
        logo: {
            properties: object
            image: {
                source: Object
            }
            alt: string
        }
    },
    menuData: Object
    productCategories: Array<any>
    screenType?: 'mobile' | 'tablet' | 'desktop'
}>()

// console.log('-- Header data', props)
const layout = inject('layout', retinaLayoutStructure)
const isLoggedIn = inject('isPreviewLoggedIn', false)
// const isLoggedIn = false
const sidebarMenu = inject('sidebarMenu', null) // come from layout PreviewLayout (workshop), will null if in Iris

const computedSelectedSidebarData = computed(() => {
    return sidebarMenu?.value || layout.iris?.sidebar
})

const screenType = inject('screenType', 'desktop')

const mobileLogoSource = computed(() => props.headerData?.mobile?.logo?.image?.source || props.headerData?.logo?.image?.source)
const mobileLogoHeight = computed(() => Math.min(120, Math.max(30, Number(props.headerData?.mobile?.logo?.height) || 50)))

// Method: to remove fontSize from properties
const getStylesRemoveFontSize = (properties, screenType) => {
    const xxx = { ...getStyles(properties, screenType) }
    delete xxx?.fontSize

    return xxx
}
</script>

<template>
    <div id="mobile-header" class="block md:hidden p-3">
        <div class="grid grid-cols-[1fr_minmax(0,auto)_1fr] items-center gap-x-2">
            <!-- Section: Hamburger & Search -->
            <div class="flex items-center gap-x-1 w-fit">
                <!-- Hamburger Sidebar -->
                <IrisSidebar
                    :header="headerData"
                    :menu="menuData"
                    :productCategories="productCategories"
                    :screenType="screenType"
                    :sidebarLogo="computedSelectedSidebarData?.data?.fieldValue?.sidebar_logo"
                    :sidebar="computedSelectedSidebarData"
                    
                >
                    <template #icon>
                        <FontAwesomeIcon
                            :icon="headerData?.mobile?.menu?.icon || 'fal fa-bars'"
                            :style="getStylesRemoveFontSize(headerData?.mobile?.menu?.container?.properties, screenType)"
                            fixed-width
                            aria-hidden="true"
                            class="text-3xl"
                        />
                    </template>
                </IrisSidebar>

                <!-- Search Bar -->
                <IrisSearchMobile
                    v-if="screenType !== 'desktop'"
                    id="iris_search_mobile"
                    :style="{
                        ...getStyles(headerData?.mobile?.profile?.container?.properties, screenType),
                    }"
                    class="text-3xl"
                />
            </div>

            <!-- Section: Logo -->
            <div class="xcol-span-2 flex items-center w-full" :class="layout.retina?.type == 'b2b' ? 'justify-start' : 'justify-center'">
                <component :is="LinkIris" :href="'/'" class="block max-w-full" :style="{ height: `${mobileLogoHeight}px` }">
                    <Image v-if="mobileLogoSource" :src="mobileLogoSource" :alt="headerData.logo?.alt || 'logo'"
                        :imgAttributes="{ loading: 'eager', decoding: 'async' }"
                        class="w-full h-full"
                        :style="{ maxWidth: '100%', objectFit: 'contain' }" />
                </component>
            </div>

            <!-- Section: Profile -->
            <div class="xcol-span-2 flex items-center justify-end gap-x-2 w-full mr-3">
                <!-- Not Logged In -->
                <LinkIris v-if="!isLoggedIn" :href="urlLoginWithRedirect()" class="px-1" :aria-label="ctrans('Login')">
                    <FontAwesomeIcon icon="fal fa-sign-in" fixed-width aria-hidden="true"
                        :style="getStyles(headerData?.mobile?.profile?.container?.properties, screenType)"
                        class="text-3xl"
                    />
                </LinkIris>

                <!-- Logged In -->
                <template v-else>
                    <div v-if="layout.retina?.type == 'b2b'" class="relative inline-flex">
                        <LinkIris href="/app/basket" class="px-1">
                            <FontAwesomeIcon
                                icon="fal fa-shopping-cart"
                                fixed-width
                                aria-hidden="true"
                                :style="getStyles(headerData?.mobile?.profile?.container?.properties, screenType)"
                                class="text-3xl"
                            />
                        </LinkIris>
                        <span
                            v-if="layout?.iris_variables?.cart_count"
                            class="absolute -top-1 -right-0.5 min-w-[1rem] h-4 px-1 rounded-full bg-gray-700 text-white text-[10px] leading-none flex items-center justify-center"
                        >{{ layout?.iris_variables?.cart_count }}</span>
                    </div>

                    <LinkIris href="/app/dashboard" class="px-1">
                        <FontAwesomeIcon
                            :icon="'fal fa-user-circle'"
                            fixed-width
                            aria-hidden="true"
                            class="text-3xl"
                            :style="getStyles(headerData?.mobile?.profile?.container?.properties, screenType)" />
                    </LinkIris>
                </template>
            </div>
        </div>
    </div>

</template>

<style scoped></style>
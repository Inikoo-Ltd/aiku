<script setup lang="ts">
import { Link, usePage } from "@inertiajs/vue3"
import { PageProps as InertiaPageProps } from "@inertiajs/core"
import { useLayoutStore } from "@/Stores/retinaLayout"
import { inject, provide, ref } from "vue"
import { useLocaleStore } from "@/Stores/locale"
import { useColorTheme } from "@/Composables/useStockList"

import IrisHeader from "@/Layouts/Iris/Header.vue"
import IrisFooter from "@/Layouts/Iris/Footer.vue"
import RetinaDsLeftSidebar from "./Retina/RetinaDsLeftSidebar.vue"
import ScreenWarning from "@/Components/Utils/ScreenWarning.vue"

import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import {
	faShoppingBasket,
	faFax,
	faCog,
	faUserCircle,
	faMoneyBillWave,
	faFolder,
	faBuilding,
	faCreditCard,
	faLifeRing,
	faEllipsisV,
} from "@fal"
import { faArrowRight, faExclamationCircle, faCheckCircle } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
library.add(
	faShoppingBasket,
	faFax,
	faCog,
	faUserCircle,
	faMoneyBillWave,
	faFolder,
	faBuilding,
	faCreditCard,
	faLifeRing,
	faExclamationCircle,
	faCheckCircle,
	faArrowRight,
	faListUl, faEye
)
import { faListUl, faEye } from "@far"

import { ctrans } from "@/Composables/useTrans"
import BreadcrumbsIris from "@/Components/Navigation/BreadcrumbsIris.vue"
import RetinaBottomNavigationOnMobile from "./Retina/RetinaBottomNavigationOnMobile.vue"
import PureMultiselect from "@/Components/Pure/PureMultiselect.vue";
import Modal from "@/Components/Utils/Modal.vue";
import PureInputNumber from "@/Components/Pure/PureInputNumber.vue";
import Button from "@/Components/Elements/Buttons/Button.vue";
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue";
import { useAutoCollapseLeftSidebar } from "@/Composables/useAutoCollapseLeftSidebar"
import WebsiteLanguageSwitch from "@/Components/Utils/WebsiteLanguageSwitch.vue"
import DisplayCurrencySwitch from "@/Components/Utils/DisplayCurrencySwitch.vue"
library.add(faShoppingBasket, faFax, faCog, faUserCircle, faMoneyBillWave, faFolder)

const layout = useLayoutStore()
useAutoCollapseLeftSidebar(layout)
const locale = useLocaleStore()
const isOpenMenuMobile = ref(false)
provide("layout", layout)
provide("locale", locale)
provide('isOpenMenuMobile', isOpenMenuMobile)
interface RetinaPageProps extends InertiaPageProps {
	retina?: {
		show_cards_modal?: boolean
	}
}

const { props } = usePage<RetinaPageProps>()
const isOpenModalCreditCard = ref(props.retina?.show_cards_modal ?? false)
const irisTheme = props?.iris?.theme ?? { color: [...useColorTheme[2]] }

const sidebarOpen = ref(false)

const screenType = inject('screenType', ref<'mobile' | 'tablet' | 'desktop'>('desktop'))

</script>

<template>
	<!-- page background -->
	<div class="-z-[1] fixed inset-0 bg-gray-100" />

	<ScreenWarning v-if="layout.app.environment === 'staging'">
		{{ ctrans("This environment is for testing and development purposes only. The data you enter will be deleted in the future.") }}
	</ScreenWarning>

	<div class="isolate relative transition-all pb-12 md:pb-0"
		:class="{
			'mr-44': Object.values(layout.rightSidebar || {}).some((v) => v.show),
			'mr-0': !Object.values(layout.rightSidebar || {}).some((v) => v.show),
		}">
		<!-- header always on top -->
		<IrisHeader
			v-if="layout.iris?.header?.header"
			class="relative z-50 md:z-0"
			:data="layout.iris.header"
			:colorThemed="irisTheme"
			:menu="layout.iris.menu"
		/>

		<!-- wrapper for mobile overlay + content -->
		<div class="relative">

			<!-- sidebar + main content -->
			<main
				class="flex flex-col sm:flex-row gap-x-2 lg:max-w-7xl w-full lg:mx-auto my-2 md:my-10 pl-2 pr-2 sm:pl-3 xl:pl-0 transition-all" :style="screenType === 'mobile' ? undefined : { paddingRight: 'max(0.75rem, min(4.25rem, calc(4.25rem - (100vw - 80rem) / 2)))' }">
				<Transition>
					<RetinaDsLeftSidebar
						v-if="layout.user && layout.iris.is_logged_in && screenType !== 'mobile'"
						:class="[
							'fixed inset-y-0 left-0 sm:h-fit bg-white shadow-lg transform z-50 sm:z-0 transition-all',
							sidebarOpen ? 'translate-x-0' : '-translate-x-full',
							'sm:relative sm:translate-x-0 sm:flex sm:flex-col',
							layout.leftSidebar.show ? 'min-w-56 w-1/2 sm:w-56' : 'min-w-56 w-56 sm:min-w-14 sm:w-14 '
						]"
					/>
				</Transition>

				<!-- RetinaLayoutDS -->
				<div class="flex-1 min-w-0 flex flex-col pb-6 text-gray-800 relative">
					<div class="z-[1] flex flex-col md:flex-row md:justify-between md:items-end md:absolute bottom-full w-full border-b-0 mx-auto transition-all mb-1">
						<div>
							<BreadcrumbsIris
								class=""
								:breadcrumbs="usePage().props.breadcrumbs ?? []"
								:navigation="usePage().props.navigation ?? []"
								:layout="layout"
								style="max-width: calc(1280px - 200px)"
							/>
						</div>

						<div class="flex justify-between">
							<!-- Customer Reference (mobile only) -->
							<div class="md:hidden">
								<div
									class="bottom-full left-3"
									:class="layout.leftSidebar.show ? '' : 'px-2'"
									v-tooltip="layout.leftSidebar.show ? '' : ctrans('Reference: #:reference', { reference: layout?.iris_variables?.reference })"
								>
									<div class="text-xxs text-gray-500 -mb-1 italic">
										{{ ctrans("Customer reference:") }}
									</div>

									<div class="text-xl text-[#1d252e] font-semibold flex items-center gap-2">
										<Transition name="slide-to-left">
											<span>#{{ layout?.iris_variables?.reference ?? '-' }}</span>
										</Transition>
									</div>
								</div>
							</div>

							<WebsiteLanguageSwitch
								v-if="(layout.iris?.website_i18n?.enabled_languages?.length ?? 0) > 1"
								class="place-self-end mr-2"
								:languages="layout.iris.website_i18n.enabled_languages"
								:currentCode="layout.iris.locale"
								:shopLanguageCode="layout.iris.website_i18n.shop_language?.code"
								:saveToProfileUrl="layout.user && layout.iris?.is_logged_in ? route('retina.models.profile.update') : null"
								:documentsLanguage="layout.iris?.documents_language"
							/>

							<DisplayCurrencySwitch
								v-if="layout.user && layout.iris?.is_logged_in && (layout.retina?.display_currencies?.length ?? 0) > 1"
								class="place-self-end mr-2"
								:currencies="layout.retina.display_currencies"
								:currentCode="layout.retina.display_currency?.code ?? layout.retina.currency?.code"
								:saveToProfileUrl="route('retina.models.profile.update')"
							/>

							<!-- My Balance -->
							<Link
								v-if="layout.iris?.is_logged_in"
								:href="route('retina.top_up.dashboard')"
								class="place-self-end bg-pink-100 border border-pink-300 text-sm px-3 md:px-4 md:py-0.5 rounded-full w-fit flex items-center gap-x-2"
							>
								{{ ctrans("My balance") }}:
								<span translate="no" class="font-semibold tabular-nums">
									{{ locale.currencyFormat(layout.retina?.currency?.code, layout.retina?.balance || 0) }}
								</span>
							</Link>
						</div>
					</div>

					<div
						class="pb-6 bg-white w-full mx-auto shadow-lg rounded-lg">
						<div id="RetinaTopBarSubsections" class="pl-2 py-2 flex gap-x-2 overflow-x-auto empty:hidden" />

						<!-- Main content of the page -->
						<slot name="default" />
					</div>
				</div>
			</main>
		</div>


        <Modal :isOpen="isOpenModalCreditCard" @onClose="isOpenModalCreditCard = false" width="w-full max-w-[600px]" closeButton>
            <div class="isolate bg-white px-6 lg:px-8">
                <div class="mx-auto max-w-2xl text-center">
                    <h2 class="text-lg font-bold tracking-tight sm:text-2xl mb-2">{{ ctrans("Add Credit Card") }}</h2>
                    <p class="text-sm leading-5 text-gray-400">
                        {{ ctrans("Important Update: To ensure the fastest and most seamless experience with our fully automated order processing system via our sales channels, we strongly recommend saving your payment card in your account. This allows your future orders to be processed instantly and without any manual delays") }}
                    </p>
                </div>

                <div class="mt-6 mb-4 relative">
                    <ButtonWithLink @click="isOpenModalCreditCard = false" :url="route('retina.dropshipping.mit_saved_cards.dashboard')" :label="ctrans('Add Credit Card')" full />
                </div>
            </div>
        </Modal>

		<IrisFooter :colorThemed="irisTheme" />


		<!-- Section: bottom navigation -->
		<div v-if="layout.user && screenType === 'mobile'" class="bg-[rgb(20,20,20)] text-white fixed bottom-0 w-full z-10">
			<RetinaBottomNavigationOnMobile>
				<template #default>
					<a
                        v-if="layout.retina?.portal_link"
                        :href="layout.retina.portal_link"
                        class="relative group flex items-center px-2 text-[20px] gap-x-2 navigation"
                        v-tooltip="{ content: ctrans('Open help portal'), delay: { show: layout.leftSidebar.show ? 500 : 100, hide: 100 } }"
                        :style="{
                            color: layout?.app?.theme[1],
                        }"
                        target="_blank"
                    >
                        <FontAwesomeIcon aria-hidden="true" class="flex-shrink-0" fixed-width icon="fal fa-life-ring" />

                        <FontAwesomeIcon icon="fal fa-external-link-alt" class="opacity-80 absolute right-0 top-0 text-xxs text-[var(--theme-color-1)]" fixed-width aria-hidden="true" />
                    </a>
				</template>
			</RetinaBottomNavigationOnMobile>
		</div>
	</div>
</template>

<style lang="scss">
@media (max-width: 767px) {
	#launcher {
		// Widget: Help chat (JIRA)
		bottom: 50px !important;
	}
	#cookiescript_badge {
		// Widget: Cookies acceptation
		bottom: 70px !important;
	}
	#superchat-widget-content-root {
		// Widget: Superchat
		bottom: 45px !important;
	}
}
</style>

<style lang="scss" scoped>
:deep(.topbarNavigationActive) {
	@apply transition-all duration-100 rounded-md py-1.5 pl-2 pr-3;
	background-color: v-bind("layout.app.theme[4]");
	color: v-bind("layout.app.theme[5]");
}

:deep(.topbarNavigation) {
	@apply transition-all duration-100 rounded-md py-1.5 pl-2 pr-3;
	&:hover {
		background-color: v-bind("layout.app.theme[4] + '25'");
	}
}

#RetinaTopBarSubsections:has(> *) {
	@apply pb-2;
}
</style>

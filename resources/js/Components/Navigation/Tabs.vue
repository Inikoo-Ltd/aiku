<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Sat, 18 Mar 2023 04:04:35 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<!--
    TODO: Icon loading is unlimited if change tabs is failed
-->
<script setup lang="ts">
import { themeInk } from "@/Composables/useNavigationTheme"
import { isDark } from "@/Composables/isDark"
import { inject, nextTick, onMounted, ref, watch } from "vue"
import { FontAwesomeIcon, FontAwesomeLayers } from "@fortawesome/vue-fontawesome"
import { faClock as falClock, faPencil as falPencil, faCoins as falCoins } from "@fal"
import { faInfoCircle, faPallet, faCircle, faUndo } from "@fas"
import { faSpinnerThird } from "@fad"
import Icon from "@/Components/Icon.vue"
import {
	faRoad,
	faClock,
	faDatabase,
	faNetworkWired,
	faEye,
	faThLarge,
	faTachometerAltFast,
	faMoneyBillWave,
	faHeart,
	faShoppingCart,
	faCameraRetro,
	faStream,
	faTachometerAlt,
	faTransporter,
	faDotCircle,
	faFolderTree,
	faAlbumCollection,
	faPenAlt,
	faShapes,
	faLayerGroup,
	faSortShapesUpAlt,
	faLightbulb,
	faRepeat,
	faListUl,
	faThList,
	faUpload,
} from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import type { Navigation } from "@/types/Tabs"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { Listbox, ListboxButton, ListboxOptions, ListboxOption } from "@headlessui/vue"
import { ctrans } from "@/Composables/useTrans"
import PingIcon from "../Utils/PingIcon.vue"
import ScrollFadeArrow from "@/Components/Utils/ScrollFadeArrow.vue"
import { useScrollArrows } from "@/Composables/useScrollArrows"
library.add(falClock, falPencil, falCoins, 
	faListUl,
	faShapes,
	faRepeat,
	faLightbulb,
	faInfoCircle,
	faRoad,
	faClock,
	faDatabase,
	faPallet,
	faCircle,
	faNetworkWired,
	faSpinnerThird,
	faEye,
	faThLarge,
	faTachometerAltFast,
	faMoneyBillWave,
	faHeart,
	faShoppingCart,
	faCameraRetro,
	faStream,
	faTachometerAlt,
	faTransporter,
	faDotCircle,
	faFolderTree,
	faAlbumCollection,
	faUndo,
	faPenAlt,
	faLayerGroup,
	faSortShapesUpAlt,
	faThList,
	faUpload,
)

const layoutStore = inject("layout", layoutStructure)
const locale = inject("locale", aikuLocaleStructure)

const props = defineProps<{
	navigation: Navigation
	current: string | number
}>()

const emits = defineEmits<{
	(e: "update:tab", value: string): void
}>()

const currentTab = ref<string | number>(props.current)
const tabLoading = ref<boolean | string>(false)

// Method: click Tab
const onChangeTab = async (tabSlug: string) => {
	if (tabSlug === currentTab.value) return // To avoid click on the current tab occurs loading
	tabLoading.value = tabSlug
	emits("update:tab", tabSlug)
}

const leftTabsElement = ref<HTMLElement | null>(null)
const { canScrollLeft, canScrollRight, scrollBy } = useScrollArrows(leftTabsElement)

const scrollActiveTabIntoView = () => {
	const scroller = leftTabsElement.value
	const activeTab = scroller?.querySelector<HTMLElement>('[aria-current="page"]')
	if (!scroller || !activeTab || scroller.scrollWidth <= scroller.clientWidth) {
		return
	}
	const overflowLeft = activeTab.offsetLeft - scroller.offsetLeft - scroller.scrollLeft
	const overflowRight = overflowLeft + activeTab.offsetWidth - scroller.clientWidth
	if (overflowLeft < 0) {
		scroller.scrollLeft += overflowLeft
	} else if (overflowRight > 0) {
		scroller.scrollLeft += overflowRight
	}
}

onMounted(scrollActiveTabIntoView)

// Set new active Tab after parent has changed page
watch(
	() => props.current,
	(newVal) => {
		currentTab.value = newVal
		tabLoading.value = false
		nextTick(scrollActiveTabIntoView)
	}
)

// Section: Tabs color
const TAB_COLOR_SCHEMES: Record<string, { tab: string; active: string; number: string; soft: string }> = {
	amber: {
		tab: "rounded-t-md px-2 border-b-2 border-transparent text-amber-700 xbg-amber-100 hover:bg-amber-200",
		active: "rounded-t-md px-2 border-b-2 border-amber-700 text-amber-900 bg-amber-300",
		number: "bg-amber-200 text-amber-900",
		soft: "bg-amber-50 text-amber-800",
	},
	green: {
		tab: "rounded-t-md px-2 border-b-2 border-transparent text-green-700 xbg-green-100 hover:bg-green-200",
		active: "rounded-t-md px-2 border-b-2 border-green-700 text-green-900 bg-green-300",
		number: "bg-green-200 text-green-900",
		soft: "bg-green-50 text-green-800",
	},
}

const tabColorScheme = (tab: { colorScheme?: string }) =>
	tab.colorScheme ? TAB_COLOR_SCHEMES[tab.colorScheme] : undefined

const tabButtonClass = (tab: { colorScheme?: string }, isCurrent: boolean) => {
	const scheme = tabColorScheme(tab)

	if (scheme) {
		return isCurrent ? scheme.active : scheme.tab
	}

	return isCurrent ? "tabNavigationActive" : "tabNavigation"
}

const tabNumberClass = (tab: { colorScheme?: string }, isCurrent: boolean) => {
	const scheme = tabColorScheme(tab)

	if (scheme) {
		return scheme.number
	}

	return isCurrent ? "bg-[var(--theme-color-0)] text-[var(--theme-color-1)]" : "bg-gray-200"
}

const tabIconClass = function (
	isCurrent: boolean,
	type: string | undefined,
	align: string | undefined,
	extraIconClass: string
) {
	let iconClass = "-ml-0.5 h-5 w-5 " + extraIconClass + " "
	iconClass += type == "icon" && align == "right" ? "xml-2 " : "mr-2 "
	return iconClass
}

const mobileTabsElement = ref<HTMLElement | null>(null)
const mobileTabOptionsPlacement = ref({ upwards: false, maxHeight: 240 })

const placeMobileTabOptions = () => {
	const rect = mobileTabsElement.value?.getBoundingClientRect()
	if (!rect) return

	const preferredHeight = 240
	const spaceBelow = window.innerHeight - rect.bottom - 48
	const spaceAbove = rect.top - 8
	const upwards = spaceBelow < preferredHeight && spaceAbove > spaceBelow

	mobileTabOptionsPlacement.value = {
		upwards,
		maxHeight: Math.max(120, Math.min(preferredHeight, upwards ? spaceAbove : spaceBelow)),
	}
}
</script>

<template>
	<div>
		<!-- Tabs: Mobile view -->
		<div v-if="Object.keys(navigation ?? {})?.length > 1" class="sm:hidden px-3 pt-2">
			<Listbox :model-value="currentTab" @update:modelValue="onChangeTab">
				<div ref="mobileTabsElement" class="relative">
					<!-- Button -->
					<ListboxButton
						@click="placeMobileTabOptions"
						@keydown="placeMobileTabOptions"
						:class="tabColorScheme(navigation[currentTab] ?? {})?.soft || 'bg-white'"
						class="relative w-full cursor-pointer rounded-md border border-gray-300 py-2 pl-3 pr-10 text-left shadow-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500 sm:text-sm">
						<span class="flex items-center">
							<!-- Loading spinner -->
							<FontAwesomeIcon
								v-if="tabLoading"
								icon="fad fa-spinner-third"
								class="animate-spin mr-2 h-5 w-5" fixed-width />

							<!-- Icon -->
							<FontAwesomeIcon
								v-else-if="navigation[currentTab]?.icon"
								:icon="navigation[currentTab].icon"
								class="mr-2 h-5 w-5" fixed-width />

							<!-- Title -->
							<span class="block truncate">
								{{ navigation[currentTab]?.title }}
							</span>
						</span>
					</ListboxButton>

					<!-- Options -->
					<ListboxOptions
						:class="mobileTabOptionsPlacement.upwards ? 'bottom-full mb-1' : 'mt-1'"
						:style="{ maxHeight: `${mobileTabOptionsPlacement.maxHeight}px` }"
						class="absolute z-20 w-full overflow-auto rounded-md bg-white py-1 shadow-lg ring-1 ring-black ring-opacity-5 focus:outline-none sm:text-sm">
						<ListboxOption
							v-for="(tab, tabSlug) in navigation"
							:key="tabSlug"
							:value="tabSlug"
							v-slot="{ active, selected }">
							<li
								:data-track="`tab:${tabSlug}`"
								:class="[
									tabColorScheme(tab)?.soft || '',
									active ? (tabColorScheme(tab) ? 'brightness-95' : 'bg-gray-100') : '',
									'relative cursor-pointer select-none py-2 pl-3 pr-9',
								]">
								<div class="flex items-center">
									<!-- Spinner -->
									<FontAwesomeIcon
										v-if="tabLoading === tabSlug"
										icon="fad fa-spinner-third"
										class="animate-spin mr-2 h-5 w-5" fixed-width />

									<!-- Icon -->
									<FontAwesomeIcon
										v-else-if="tab.icon"
										:icon="tab.icon"
										class="mr-2 h-5 w-5" fixed-width />

									<!-- Title -->
									<span
										:class="[
											selected ? 'font-semibold' : 'font-normal',
											'block truncate',
										]">
										{{ tab.title }}
									</span>
								</div>
							</li>
						</ListboxOption>
					</ListboxOptions>
				</div>
			</Listbox>
		</div>
		<!-- Tabs: Desktop view -->
		<div class="hidden sm:block">
			<div class="border-b border-gray-200 flex">
				<!-- Left section -->
				<div class="relative isolate -mb-px flex min-w-0 flex-1 ml-4">
				<nav ref="leftTabsElement" class="flex min-w-0 flex-1 gap-x-6 pr-4 overflow-x-auto overflow-y-hidden [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" :aria-label="ctrans('Tabs')">
					<template v-for="(tab, tabSlug) in navigation" :key="tabSlug">
						<button
							v-if="tab.align !== 'right'"
							:data-track="`tab:${tabSlug}`"
							v-tooltip="tab.tooltip"
							@click="onChangeTab(tabSlug)"
							:class="tabButtonClass(tab, tabSlug === currentTab)"
							class="relative group flex shrink-0 items-center py-2 px-1 font-medium text-left text-sm md:text-base w-fit focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
							:aria-current="tabSlug === currentTab ? 'page' : undefined">
							<FontAwesomeIcon
								v-if="tabLoading === tabSlug"
								icon="fad fa-spinner-third"
								class="animate-spin"
								:class="
									tabIconClass(
										tabSlug === currentTab,
										tab.type,
										tab.align,
										tab.iconClass || ''
									)
								"
								fixed-width aria-hidden="true" />
							<FontAwesomeLayers
								v-else-if="tab.icon_layers"
								class="inline-block shrink-0 mr-2 h-5 w-5 text-base"
								aria-hidden="true">
								<FontAwesomeIcon :icon="tab.icon_layers[0]" transform="shrink-2 left-2 up-1" />
								<FontAwesomeIcon :icon="tab.icon_layers[1]" transform="shrink-8 right-5 down-5" />
							</FontAwesomeLayers>
							<FontAwesomeIcon
								v-else-if="tab.icon"
								:icon="tab.icon"
								:class="
									tabIconClass(
										tabSlug === currentTab,
										tab.type,
										tab.align,
										tab.iconClass || ''
									) + (tab.iconClass ? ' tabIconKeepsColour' : '')
								"
								fixed-width aria-hidden="true"
								:rotation="tab.icon_rotation" />
							<span class="relative whitespace-nowrap">
								{{ tab.title }}
								<FontAwesomeIcon
									v-if="tab.tooltip"
									icon="fal fa-question-circle"
									class="ml-0.5 text-xs text-gray-400"
									fixed-width aria-hidden="true" />
								<span
									v-if="tabSlug === 'bundles'"
									class="absolute -top-2 -right-12 text-[8px] px-1.5 py-[1px] rounded
										bg-red-500 text-white font-semibold tracking-wide
										whitespace-nowrap scale-90 origin-left impulse"
								>
									{{ctrans('BETA VERSION')}}
								</span>
							</span>

							<div
								v-if="typeof tab.number == 'number'"
								class="ml-2 inline-flex items-center w-fit rounded-full px-2 py-0.5 text-xs font-medium tabular-nums"
								:class="tabNumberClass(tab, tabSlug === currentTab)">
								{{ locale.number(tab.number || 0) }}
							</div>

							<Icon
								v-if="tab.icon_right"
								:data="tab.icon_right"
								:class="tab.icon_right.class"
								style="margin-left: 4px" />

							<span v-if="tab.indicator" class="absolute top-1 -right-1 text-orange-500 text-[6px]">
								<PingIcon />
							</span>
						</button>
					</template>
				</nav>
				<ScrollFadeArrow direction="left" :visible="canScrollLeft" @click="scrollBy(-1)" />
				<ScrollFadeArrow direction="right" :visible="canScrollRight" @click="scrollBy(1)" />
				</div>

				<!-- Right section -->
				<nav class="flex shrink-0 flex-row-reverse mr-4" :aria-label="ctrans('Secondary Tabs')">
					<template v-for="(tab, tabSlug) in navigation" :key="tabSlug">
						<button
							v-if="tab.align === 'right'"
							:data-track="`tab:${tabSlug}`"
							@click="onChangeTab(tabSlug)"
							:class="[
								tabSlug === currentTab ? 'tabNavigationActive' : 'tabNavigation',
							]"
							class="relative group inline-flex gap-x-1.5 justify-center items-center py-2 px-2 border-b-2 font-medium text-sm focus:outline-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2"
							:aria-current="tabSlug === currentTab ? 'page' : undefined"
							v-tooltip="tab.title">
							<span v-if="tabLoading === tabSlug">
								<FontAwesomeIcon
									icon="fad fa-spinner-third"
									class="animate-spin h-5 w-5"
									fixed-width aria-hidden="true" />
							</span>
							<span v-else-if="tab.icon" class="relative inline-flex">
								<FontAwesomeIcon
									:icon="tab.icon"
									class="h-5 w-5"
									fixed-width aria-hidden="true"
									:class="
										tabIconClass(
											tabSlug === currentTab,
											tab.type,
											tab.align,
											tab.iconClass || ''
										)
									"
								/>
								<FontAwesomeIcon
									v-if="tab.icon_badge"
									:icon="tab.icon_badge"
									class="absolute -bottom-1 -right-1.5 rounded-full bg-white text-[10px]"
									fixed-width aria-hidden="true"
								/>
							</span>
							<span v-if="tab.type !== 'icon'" class="whitespace-nowrap">{{
								tab.title
							}}</span>

							<div
								v-if="typeof tab.number == 'number'"
								class="ml-0.5 inline-flex items-center w-fit rounded-full px-2 py-0.5 text-xs font-medium tabular-nums"
								:class="tabNumberClass(tab, tabSlug === currentTab)">
								{{ locale.number(tab.number || 0) }}
							</div>

							<Icon
								v-if="tab.icon_right"
								:data="tab.icon_right"
								:class="tab.icon_right.class"
								style="margin-left: 4px" />

							<span v-if="tab.indicator" class="absolute top-0 right-0.5 text-orange-500 text-[6px]">
								<PingIcon  />
							</span>
						</button>
					</template>
				</nav>
			</div>
		</div>
	</div>
</template>

<style lang="scss" scoped>
.tabNavigation {
	@apply transition-all duration-75;
	border-bottom: v-bind("`2px solid transparent`");
	color: v-bind("isDark ? 'var(--tone-ink-soft)' : `${layoutStore.app.theme[0]}99`");

	& > :not(.tabIconKeepsColour) {
		filter: saturate(0);
	}

	&:hover {
		border-bottom: v-bind("`2px solid ${themeInk(layoutStore.app.theme[0])}AA`");
		color: v-bind("isDark ? 'var(--tone-ink)' : `${layoutStore.app.theme[0]}AA`");

		& > :not(.tabIconKeepsColour) {
			filter: saturate(0.85);
		}
	}
}

.tabNavigationActive {
	border-bottom: v-bind("`2px solid ${themeInk(layoutStore.app.theme[0])}`");
	color: v-bind("themeInk(layoutStore.app.theme[0], 7)");
}
</style>

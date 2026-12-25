<!--
  -  Author: Raul Perusquia <raul@inikoo.com>
  -  Created: Fri, 07 Oct 2022 09:34:00 Central European Summer Time, Kuala Lumpur, Malaysia
  -  Copyright (c) 2022, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { themeInk } from "@/Composables/useNavigationTheme"
import ActionWithReason from "@/Components/Utils/ActionWithReason.vue"
import { Link, usePage } from "@inertiajs/vue3"
import AgentOrganisationSelector from "@/Components/Procurement/AgentOrganisationSelector.vue"
import { library } from "@fortawesome/fontawesome-svg-core"
import {
	faMapSigns,
	faPallet,
	faTruckCouch,
	faFilePdf,
	faUpload,
	faWarehouse,
	faEmptySet,
	faMoneyBillWave,
	faEllipsisH,
	faShapes,
	faLock,
	faChartLine,
	faBoxes,
    faPause,
    faPlay,
	faStore,
	faExchange,
    faFileCertificate,
    faEnvelopeOpenText, 
	faPaperclip,
	faCogs
} from "@fal"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import LayeredIcon from "@/Components/Utils/LayeredIcon.vue"
import MetaLabel from "@/Components/Headings/MetaLabel.vue"
import Container from "@/Components/Headings/Container.vue"
import Action from "@/Components/Forms/Fields/Action.vue"
import { actionTrack } from "@/Composables/useUiUsage"
import SubNavigation from "@//Components/Navigation/SubNavigation.vue"
import { kebabCase } from "lodash-es"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { faNarwhal, faReceipt, faWarehouseAlt } from "@fas"
import { faLayerPlus } from "@far"
import { PageHeadingTypes } from "@/types/PageHeading"
import { inject, onMounted, onUnmounted, reactive, ref, watch } from "vue"
import { onClickOutside, onKeyStroke, useMediaQuery, useResizeObserver } from "@vueuse/core"
import { faChevronLeft as faChevronLeftLight, faChevronRight as faChevronRightLight } from "@fal"
import { layoutStructure } from "@/Composables/useLayoutStructure"
import { useTruncate } from "@/Composables/useTruncate"
import { Popover, PopoverButton, PopoverPanel } from "@headlessui/vue"
import ButtonWithLink from "../Elements/Buttons/ButtonWithLink.vue"
import LoadingIcon from "../Utils/LoadingIcon.vue"
import Icon from "../Icon.vue"
import ButtonExport from "@/Components/ButtonExport.vue"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"

library.add(
	faTruckCouch,
	faUpload,
	faFilePdf,
	faMapSigns,
	faNarwhal,
	faReceipt,
	faLayerPlus,
	faPallet,
	faWarehouse,
	faEmptySet,
	faMoneyBillWave,
	faShapes,
	faLock,
	faChartLine,
	faBoxes,
    faPause,
    faPlay,
	faStore,
	faExchange,
	faWarehouseAlt,
    faFileCertificate,
    faEnvelopeOpenText,
    faPaperclip,
	faCogs,
	faChevronLeftLight,
	faChevronRightLight,
	faEllipsisH
)

const props = defineProps<{
	data: PageHeadingTypes
	dataToSubmit?: any
	dataToSubmitIsDirty?: any
	isButtonGroupWithBorder?: boolean
	ignoreIsolate?: boolean
}>()

const isButtonLoading = ref<boolean | string>(false)

const isPlatformOrderIdCopied = ref(false)

const OVERFLOW_ITEM_ATTRIBUTE = "data-page-heading-overflow"
const MENU_CHROME_ATTRIBUTE = "data-page-heading-menu-chrome"
const ROW_GAP = 8
const MORE_BUTTON_WIDTH = 36
const MENU_PADDING = 6
const MENU_ROW_GAP = 4

const actionsArea = ref<HTMLElement | null>(null)
const actionRow = ref<HTMLElement | null>(null)
const isMobileScreen = useMediaQuery("(max-width: 639px)")
const isOverflowMenuOpen = ref(false)
const overflowMenu = reactive({ isActive: false, width: 0, height: 0 })

const actionItems = (): HTMLElement[] =>
	Array.from(actionRow.value?.children ?? []).filter(
		(element): element is HTMLElement => element instanceof HTMLElement && !element.hasAttribute(MENU_CHROME_ATTRIBUTE)
	)

const resetOverflow = (items: HTMLElement[]) => {
	items.forEach((item) => {
		item.removeAttribute(OVERFLOW_ITEM_ATTRIBUTE)
		item.style.removeProperty("--overflow-top")
		item.style.removeProperty("--overflow-width")
	})
	overflowMenu.isActive = false
}

const layoutActions = () => {
	const row = actionRow.value
	const area = actionsArea.value
	if (!row || !area) {
		return
	}

	const items = actionItems()
	resetOverflow(items)
	if (!isMobileScreen.value) {
		isOverflowMenuOpen.value = false
		return
	}

	const shownItems = items.filter((item) => item.offsetWidth > 0)
	const availableWidth = area.clientWidth
	const itemWidths = shownItems.map((item) => item.offsetWidth)
	const inlineWidth = itemWidths.reduce((sum, width) => sum + width, 0) + ROW_GAP * Math.max(itemWidths.length - 1, 0)
	if (inlineWidth <= availableWidth || shownItems.length < 2) {
		isOverflowMenuOpen.value = false
		return
	}

	let usedWidth = MORE_BUTTON_WIDTH
	let fittingCount = 0
	for (const width of itemWidths) {
		if (usedWidth + ROW_GAP + width > availableWidth) {
			break
		}
		usedWidth += ROW_GAP + width
		fittingCount++
	}

	const overflowItems = shownItems.slice(fittingCount)
	overflowItems.forEach((item) => item.setAttribute(OVERFLOW_ITEM_ATTRIBUTE, ""))

	const menuContentWidth = Math.min(Math.max(...overflowItems.map((item) => item.offsetWidth)), availableWidth - MENU_PADDING * 2)
	let nextTop = MENU_PADDING
	overflowItems.forEach((item) => {
		item.style.setProperty("--overflow-width", `${menuContentWidth}px`)
		item.style.setProperty("--overflow-top", `${nextTop}px`)
		nextTop += item.offsetHeight + MENU_ROW_GAP
	})

	overflowMenu.width = menuContentWidth + MENU_PADDING * 2
	overflowMenu.height = nextTop - MENU_ROW_GAP + MENU_PADDING
	overflowMenu.isActive = true
}

let pendingLayoutFrame: number | null = null
const scheduleLayoutActions = () => {
	if (pendingLayoutFrame !== null) {
		return
	}
	pendingLayoutFrame = requestAnimationFrame(() => {
		pendingLayoutFrame = null
		layoutActions()
	})
}

let actionRowObserver: MutationObserver | null = null
onMounted(() => {
	layoutActions()
	if (actionRow.value) {
		actionRowObserver = new MutationObserver(scheduleLayoutActions)
		actionRowObserver.observe(actionRow.value, { childList: true, subtree: true, characterData: true })
	}
})
onUnmounted(() => {
	actionRowObserver?.disconnect()
	if (pendingLayoutFrame !== null) {
		cancelAnimationFrame(pendingLayoutFrame)
	}
})
useResizeObserver(actionsArea, scheduleLayoutActions)
watch(isMobileScreen, scheduleLayoutActions)

const closeOverflowMenuAfterChoice = (event: MouseEvent) => {
	const target = event.target as HTMLElement
	if (target.closest(`[${OVERFLOW_ITEM_ATTRIBUTE}]`) && target.closest("button, a")) {
		isOverflowMenuOpen.value = false
	}
}

onClickOutside(actionsArea, () => (isOverflowMenuOpen.value = false))
onKeyStroke("Escape", () => (isOverflowMenuOpen.value = false))

const breakableId = (id: string) => id.replace(/([/:.-])/g, "$1\u200b")

const copyPlatformOrderId = async (id: string) => {
	await navigator.clipboard.writeText(id)
	isPlatformOrderIdCopied.value = true
	setTimeout(() => (isPlatformOrderIdCopied.value = false), 2000)
}

if (props.dataToSubmit && props.data.actionActualMethod) {
	props.dataToSubmit["_method"] = props.data.actionActualMethod
}

const originUrl = typeof window !== "undefined" ? window.location.origin : ""
const layout = inject("layout", layoutStructure)

const isShowDummySlotName = false

const setError = (e) => {
	console.error("Error", e)
	notify({
		title: ctrans("Something went wrong"),
		text: e.message || "failed.",
		type: "error",
	})
}
</script>

<template>
	<!-- Sub Navigation -->
	<SubNavigation v-if="data.subNavigation?.length" :dataNavigation="data.subNavigation" />
	<SubNavigation v-if="data.subNavigation2?.length" :dataNavigation="data.subNavigation2" />
	<slot name="afterSubNav"></slot>

	<div
		class="relative  px-4 py-2 flex flex-wrap justify-between items-center gap-x-3 gap-y-2"
		:class="[
			props.ignoreIsolate ? '' : 'isolate z-10',
		]"
	>
		<!-- Section: Left accent bar + fade decoration -->
		<div
			v-if="data.color || data.is_negative"
			class="pointer-events-none absolute inset-0 -z-10 border-l-4"
			:style="{
				borderColor: data.is_negative ? '#df1c1c' : data.color,
				background: `linear-gradient(90deg, color-mix(in srgb, ${data.is_negative ? '#df1c1c' : data.color} 18%, transparent), transparent 35%)`,
			}" />
		<div class="flex items-end gap-x-3">
			<!-- Section: Main Title -->
			<div
				:class="
					Object.keys(data?.parentTag || {}).length || data?.parentTag?.length
						? '-mt-1.5'
						: ''
				">
				<template
					v-if="Object.keys(data?.parentTag || {}).length || data?.parentTag?.length">
					<div v-if="data?.parentTag?.length" class="flex gap-x-2">
						<ButtonWithLink
							v-for="tag in data?.parentTag"
							:routeTarget="tag.route"
							@error="setError">
							<template #default="{ isLoadingVisit }">
								<div
									class="cursor-pointer inline-flex items-center gap-x-1 rounded-sm select-none px-1 py-0.5 text-xxs w-fit font-medium border"
									:class="`bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-500`">
									<LoadingIcon v-if="isLoadingVisit" />
									<FontAwesomeIcon
										v-else
										:icon="tag.icon"
										class=""
										fixed-width
										aria-hidden="true" />
									{{ tag.label }}
								</div>
							</template>
						</ButtonWithLink>
					</div>
				</template>

				<!-- Section: Main title group -->
				<div
					class="flex leading-none py-1.5 items-start sm:items-center gap-x-2 text-gray-700 tracking-tight"
					:class="data.titleStyle ?? 'font-bold text-2xl'">
					<div v-if="data.container" class="text-slate-500 text-lg">
						<Link
							v-if="data.container.href"
							:href="
								route(
									data.container.href['name'],
									data.container.href['parameters']
								)
							">
							<Container :data="data.container" />
						</Link>
						<div v-else class="flex items-center gap-x-1">
							<Container :data="data.container" />
						</div>
					</div>
					<div v-if="data.icon" class="inline text-gray-400">
						<slot name="mainIcon">
							<LayeredIcon v-if="data.icon.icon_layers" v-tooltip="data.icon.title || ''" :layers="data.icon.icon_layers" class="text-[0.8em] mr-1" />

							<Icon v-else-if="data.icon.icon" :data="data.icon" size="sm" />

							<FontAwesomeIcon
								v-else
								v-tooltip="data.icon.tooltip || ''"
								aria-hidden="true"
								:icon="data.icon"
								:rotation="data?.icon_rotation"
								size="sm"
								fixed-width />
						</slot>
					</div>

					<img
						v-if="data.image"
						v-tooltip="data.image.tooltip"
						:src="data.image.src"
						:alt="data.image.alt"
						class="w-6 h-6" />

					<div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1.5 sm:gap-x-3">
						<div class="xspace-x-2">
							<template v-if="data.model">
								<span class="text-gray-400 font-medium" :class="data.modelStyle">{{ data.model }}</span>
								<span>&nbsp;</span>
							</template>
							<slot name="title" :data="data">
								<span class="inline-block" v-tooltip="data.title?.length > 30 ? data.title : undefined">{{ useTruncate(data.title, 30) }}</span>
							</slot>
						</div>
						<!-- Section: After Title -->
						<slot name="afterTitle" :data="data">
							<component
								v-if="data.iconRight || data.titleRight || data.afterTitle"
								:is="data?.iconRight?.url ? 'a' : 'div'"
								:href="
									data?.iconRight?.url
										? route(
												data?.iconRight?.url.name,
												data?.iconRight?.url.parameters
											)
										: undefined
								">
								<div class="flex gap-x-2 items-center">
									<FontAwesomeIcon
										v-if="data.iconRight"
										v-tooltip="data.iconRight.tooltip || ''"
										:icon="data.iconRight?.icon || data.iconRight"
										class="align-top"
										:class="data.iconRight.class"
										fixed-width aria-hidden="true"
										:color="data.iconRight.color"
										:rotation="data?.iconRight?.icon_rotation" />
									<span v-if="data.titleRight" class="text-lg">{{
										data.titleRight
									}}</span>
									<div
										v-if="data.afterTitle"
										class="font-normal text-lg leading-none"
										v-tooltip="data.afterTitle.tooltip || ''"
									>
										{{ data.afterTitle.label }}
									</div>
								</div>
							</component>
						</slot>

						<slot name="platform">
							<img
								v-if="data.platform"
								:src="`/assets/channel_logo/${data.platform.type}.svg`"
								class="h-6 max-w-7 min-w-5 w-auto text-gray-400 font-normal text-lg leading-none"
								:alt="data.platform.type"
								v-tooltip="data.platform.title || data.platform.name" />
                            <button
                                v-if="data.platform?.order_id"
                                v-tooltip="isPlatformOrderIdCopied ? ctrans('Copied') : ctrans('Click to copy') + ': ' + breakableId(data.platform.order_id)"
                                type="button"
                                class="inline-block max-w-[14rem] truncate align-middle text-sm font-normal tracking-normal transition duration-200 hover:text-gray-800"
                                :class="isPlatformOrderIdCopied ? 'text-green-600' : 'text-gray-500'"
                                @click="copyPlatformOrderId(data.platform.order_id)">{{ data.platform.order_id }}</button>
						</slot>

						<span
							v-if="data.api_order"
							v-tooltip="data.api_order.tooltip"
							class="rounded-md bg-orange-100 border border-orange-300 px-2 py-0.5 text-sm font-semibold text-orange-700 leading-none">
							{{ data.api_order.label }}
						</span>

						<slot name="afterTitle2" />

						<!-- Section: Icon Links (to show master Octopus icon) -->
						<template v-if="data.iconLinks?.length">
							<Link
								v-for="(iconLink, idxLink) in data.iconLinks"
								:key="`iconLink-${idxLink}`"
								:href="
									iconLink.route?.name
										? route(iconLink.route.name, iconLink.route.parameters)
										: '#'
								"
								v-tooltip="iconLink.tooltip || ''">
								<FontAwesomeIcon
									:icon="iconLink.icon"
									class="text-gray-400 hover:text-gray-600"
									:style="[
										iconLink.color ? `color: ${iconLink.color}` : ''
									]"
									fixed-width
									aria-hidden="true" />
							</Link>
						</template>
					</div>
				</div>
			</div>

			<!-- Section: mini Tabs -->
			<div v-if="data.meta?.length" class="mb-2 block h-full">
				<div
					class="w-fit flex flex-col sm:mt-0 sm:flex-row items-end sm:flex-wrap sm:gap-x-0.5 sm:gap-y-0.5 text-gray-500 text-sm">
					<template v-for="item in data.meta">
						<slot :name="`tabs-${item.key}`" :data="item">
							<component
								:is="item.route?.name ? Link : 'div'"
								:href="
									item.route?.name
										? route(item.route.name, item.route.parameters)
										: '#'
								"
								:class="[
									item.route?.name
										? $page.url.startsWith(
												route(
													item.route.name,
													item.route.parameters
												).replace(new RegExp(originUrl, 'g'), '')
											)
											? 'text-gray-500 font-medium'
											: 'text-gray-500 hover:text-gray-800'
										: 'text-gray-500',
								]"
								class="group first:pl-0 px-1 flex gap-x-1 items-center">
								<FontAwesomeIcon
									v-if="item.leftIcon"
									:title="item.leftIcon.tooltip"
									fixed-width
									aria-hidden="true"
									:icon="item.leftIcon.icon"
									class="opacity-70 group-hover:opacity-100" />
								<MetaLabel :item="item" class="leading-none" />
							</component>
						</slot>
					</template>
				</div>
			</div>
		</div>
		<!-- Section: Button and/or ButtonGroup -->
		<slot name="button" :dataPageHead="{ ...props }">
			<div
				class="ml-auto flex items-center gap-x-2 rounded-md max-sm:w-full">
				<div ref="actionsArea" class="relative max-sm:min-w-0 max-sm:flex-1">
				<div
					ref="actionRow"
					class="page-heading-action-row flex items-center gap-x-2 max-sm:justify-end sm:flex-wrap sm:justify-end sm:gap-y-1 [&>*]:shrink-0"
					:class="{ 'is-overflow-open': isOverflowMenuOpen }"
					@click="closeOverflowMenuAfterChoice">
				<slot name="otherBefore" :dataPageHead="{ ...props }" />

				<template v-for="(action, actIndex) in data.actions">
					<template v-if="action">
						<!-- Button -->
						<slot
							v-if="action.type == 'button'"
							:name="`button-${kebabCase(action.key ? action.key : action.label)}`"
							:action="action">
							<slot :name="`button-index-${actIndex}`" :action="action">
								<span v-if="isShowDummySlotName">{{
									`button-${kebabCase(action.key ? action.key : action.label)}`
								}}</span>
								<Action
									v-if="action"
									:action="action"
									:dataToSubmit="dataToSubmit" />
							</slot>
						</slot>
						<!-- ButtonGroup -->
						<slot
							v-else-if="action.type == 'buttonGroup'"
							:name="`button-group-${action.key}`"
							:action="action">
							<span v-if="isShowDummySlotName">{{
								`button-group-${action.key}`
							}}</span>
							<div
								v-if="action.button?.length"
								class="rounded-md flex flex-wrap justify-end gap-y-1"
								:class="[(action.button?.length || 0) > 1 ? '' : '']"
								:style="{
									border: isButtonGroupWithBorder
										? `1px solid ${action?.button?.length > 1 ? themeInk(layout?.app?.theme[4]) + '88' : 'transparent'}`
										: '',
								}">
								<slot
									v-for="(button, index) in action.button"
									:name="`button-group-${kebabCase(button.key ? button.key : button.label)}`"
									:action="button">
									<span v-if="isShowDummySlotName">{{
										`button-group-${kebabCase(button.key ? button.key : button.label)}`
									}}</span>
									<ActionWithReason
										v-if="button.requireReason && button.route?.name"
										:key="'buttonPHReason' + index + button.label"
										:action="button"
										:buttonClass="[
											'inline-flex items-center h-full rounded-none text-sm border-none font-medium shadow-sm focus:ring-transparent focus:ring-offset-transparent focus:ring-0',
											index === 0 ? 'rounded-l-md rounded-r-none' : index === action.button?.length - 1 ? 'rounded-l-none rounded-r-md' : 'rounded-l-none rounded-r-none',
										]" />
									<component
										v-else
										:key="'buttonPH' + index + button.label"
										:is="button.route?.name ? Link : 'div'"
										:href="
											button.route?.name
												? route(button.route.name, button.route.parameters)
												: '#'
										"
										class=""
										:method="button.route?.method || 'get'"
										@start="() => (isButtonLoading = 'buttonGroup' + index)"
										@error="(err) => {
											let msg = ctrans('Error processing action.\n')
											Object.entries(err).forEach(([key, value]) => {
												msg += value + '. \n'
											})

											notify({
												title: 'Failed',
												text: msg,
												type: 'error'
											});
										}"
										@finish="
											() =>
												button.fullLoading
													? false
													: (isButtonLoading = false)
										"
										:as="button.target ? 'a' : 'div'"
										:target="button.target">
										<Button
											:data-track="actionTrack(button)"
											:style="button.style"
											:label="button.label"
											:icon="button.icon"
											:loading="isButtonLoading === 'buttonGroup' + index"
											:iconRight="button.iconRight"
											:disabled="button.disabled"
											:key="`ActionButton${button.label}${button.style}`"
											:tooltip="button.tooltip"
											class="inline-flex items-center h-full rounded-none text-sm border-none font-medium shadow-sm focus:ring-transparent focus:ring-offset-transparent focus:ring-0"
											:class="[
												index === 0
													? 'rounded-l-md rounded-r-none'
													: index === action.button?.length - 1
														? 'rounded-l-none rounded-r-md'
														: 'rounded-l-none rounded-r-none',
											]">
										</Button>
									</component>
								</slot>
							</div>
						</slot>
					</template>
				</template>

				<AgentOrganisationSelector v-if="usePage().props.organisationSelector" :selector="usePage().props.organisationSelector" />
				<slot name="other" :dataPageHead="{ ...props }" />
				<div
					v-show="overflowMenu.isActive && isOverflowMenuOpen"
					data-page-heading-menu-chrome
					class="absolute right-0 top-full z-40 mt-1 rounded-md border border-gray-200 bg-white shadow-lg"
					:style="{ width: `${overflowMenu.width}px`, height: `${overflowMenu.height}px` }"
					aria-hidden="true" />
				<Button
					v-show="overflowMenu.isActive"
					data-page-heading-menu-chrome
					type="tertiary"
					size="s"
					icon="fal fa-ellipsis-h"
					:tooltip="ctrans('More actions')"
					:aria-expanded="isOverflowMenuOpen"
					data-track="button:page-heading-more-actions"
					@click.stop="isOverflowMenuOpen = !isOverflowMenuOpen" />
				</div>
				</div>

				<Popover
					v-if="data?.wrapped_actions?.length"
					class="relative shrink-0"
					v-slot="{ open: isOpen }">
					<PopoverButton>
						<div
							class="cursor-pointer"
							:class="
								isOpen ? 'text-indigo-500' : 'text-gray-400 hover:text-indigo-500'
							">
							<FontAwesomeIcon
								:icon="faEllipsisH"
								class="text-4xl"
								fixed-width
								aria-hidden="true" />
						</div>
					</PopoverButton>

					<Transition name="headlessui">
						<PopoverPanel
							class="top-[120%] absolute z-50 right-0 bg-white shadow-lg border border-gray-300 rounded-md"
							:class="data.wrapped_menu ? 'w-max p-1.5' : 'p-4 min-w-32 w-fit max-w-96'">
							<div
								class="flex rounded-md"
								:class="data.wrapped_menu
									? 'flex-col items-stretch gap-y-0.5 whitespace-nowrap [&>a]:block [&>a>button]:w-full [&>button]:w-full [&_button]:justify-start [&>a>button]:!border-transparent [&>button]:!border-transparent [&>a>button]:!shadow-none [&>button]:!shadow-none'
									: 'flex-col items-end sm:flex-row flex-wrap justify-end sm:items-center gap-y-1 gap-x-2'">
								<template v-for="(action, wrappedIdx) in data.wrapped_actions">
									<template v-if="action">
										<slot
											:name="`wrapped-${kebabCase(action.key ? action.key : wrappedIdx.toString())}`"
											:action="action">
											<span v-if="isShowDummySlotName">
												{{
													`wrapped-${kebabCase(action.key ? action.key : wrappedIdx.toString())}`
												}}
											</span>
											<!-- Button -->
											<Action
												v-if="action.type == 'button'"
												:action="action"
												:dataToSubmit="dataToSubmit" />

											<!-- ButtonGroup -->
											<div
												v-if="
													action.type == 'buttonGroup' &&
													action.button?.length
												"
												class="rounded-md flex flex-wrap justify-end gap-y-1"
												:class="[
													(action.button?.length || 0) > 1 ? '' : '',
												]"
												:style="{}">
												<component
													v-for="(button, index) in action.button"
													:key="'buttonPH' + index + button.label"
													:is="button.route?.name ? Link : 'div'"
													:href="
														button.route?.name
															? route(
																	button.route.name,
																	button.route.parameters
																)
															: '#'
													"
													class=""
													:method="button.route?.method || 'get'"
													@start="
														() =>
															(isButtonLoading =
																'buttonGroup' + index)
													"
													@finish="
														() =>
															button.fullLoading
																? false
																: (isButtonLoading = false)
													"
													@error="
														() =>
															button.fullLoading
																? (isButtonLoading = false)
																: false
													"
													:as="button.target ? 'a' : 'div'"
													:target="button.target">
													<Button
														:data-track="actionTrack(button)"
														:style="button.style"
														:label="button.label"
														:icon="button.icon"
														:loading="
															isButtonLoading ===
															'buttonGroup' + index
														"
														:iconRight="button.iconRight"
														:disabled="button.disabled"
														:key="`ActionButton${button.label}${button.style}`"
														:tooltip="button.tooltip"
														class="inline-flex items-center h-full rounded-none text-sm border-none font-medium shadow-sm focus:ring-transparent focus:ring-offset-transparent focus:ring-0"
														:class="{
															'rounded-l-md': index === 0,
															'rounded-r-md ':
																index === action.button?.length - 1,
														}">
													</Button>
												</component>
											</div>
										</slot>
									</template>
								</template>
							</div>
						</PopoverPanel>
					</Transition>
				</Popover>

				<ButtonExport v-if="data?.exports" :data="data?.exports" />
			</div>
		</slot>
	</div>
	<hr class="border-gray-300 !my-0" />
</template>

<style scoped>
.page-heading-action-row > :deep([data-page-heading-overflow]) {
	position: absolute;
	top: calc(100% + 0.25rem + var(--overflow-top, 0px));
	right: 6px;
	z-index: 50;
	width: var(--overflow-width, auto);
	visibility: hidden;
	pointer-events: none;
}

.page-heading-action-row.is-overflow-open > :deep([data-page-heading-overflow]) {
	visibility: visible;
	pointer-events: auto;
}

.page-heading-action-row > :deep(div[data-page-heading-overflow]),
.page-heading-action-row :deep([data-page-heading-overflow] .flex-wrap) {
	display: flex;
	flex-direction: column;
	align-items: stretch;
	gap: 0.25rem;
}

.page-heading-action-row :deep([data-page-heading-overflow] button) {
	width: 100%;
	justify-content: flex-start;
	white-space: nowrap;
}

.page-heading-action-row :deep([data-page-heading-overflow] .flex-wrap button) {
	border-radius: 0.375rem !important;
}

.page-heading-action-row :deep([data-page-heading-overflow] button[aria-label]:not(:has(span))::after),
.page-heading-action-row > :deep(a[data-page-heading-overflow][aria-label]:not(:has(span, button))::after) {
	content: attr(aria-label);
	font-weight: 500;
}

.page-heading-action-row > :deep(a[data-page-heading-overflow]:not(:has(button))) {
	display: flex;
	align-items: center;
	gap: 0.5rem;
	padding: 0.375rem 0.5rem;
	white-space: nowrap;
}
</style>

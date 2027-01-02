<script setup lang="ts">
import {FontAwesomeIcon} from "@fortawesome/vue-fontawesome"
import CountUp from "vue-countup-v3"
import {faArrowRight, faCube, faInfoCircle, faLink, faSyncAlt, faStoreAltSlash} from "@fal"
import {faArrowRight as farArrowRight} from "@far"
import {library} from "@fortawesome/fontawesome-svg-core"
import {Link, router} from "@inertiajs/vue3"
import {computed, inject, ref} from "vue"
import Timeline from '@/Components/Utils/Timeline.vue'

import {aikuLocaleStructure} from "@/Composables/useLocaleStructure"
import { ctrans } from "@/Composables/useTrans"
import ButtonWithLink from "@/Components/Elements/Buttons/ButtonWithLink.vue"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import CloseSalesChannel from "@/Components/Retina/Platform/CloseSalesChannel.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import PlatformWarningNotConnected from "@/Components/Retina/Platform/PlatformWarningNotConnected.vue"
import PlatformEbayWarningNotComplete from "@/Components/Retina/Platform/PlatformEbayWarningNotComplete.vue"
import PlatformTiktokWarningNotComplete from "@/Components/Retina/Platform/PlatformTiktokWarningNotComplete.vue"
import Message from "@/Components/Pure/Message.vue"
import { routeType } from "@/types/route"
import { CustomerSalesChannel } from "@/types/customer-sales-channel"
import PlatformWarningNotConnectedShopify from "@/Components/Retina/Platform/PlatformWarningNotConnectedShopify.vue"
import PlatformWarningChannelDeleted from "@/Components/Retina/Platform/PlatformWarningChannelDeleted.vue"
import { layoutStructure } from "@/Composables/useLayoutStructure";
import axios from "axios"
import { sub } from "date-fns"

library.add(faArrowRight, faCube, faInfoCircle, faLink, faSyncAlt, faStoreAltSlash, farArrowRight)

const isFetchingOrders = ref(false)

const onFetchOrders = () => {
    if (!props.fetch_orders_route) return

    router.post(
        route(props.fetch_orders_route.name, props.fetch_orders_route.parameters),
        {},
        {
            preserveScroll: true,
            onStart: () => { isFetchingOrders.value = true },
            onFinish: () => { isFetchingOrders.value = false },
        }
    )
}


const props = defineProps<{
    platformData: {
        orders: {
            label: string
        }
    }
    platform_status: boolean
    fetch_orders_route?: routeType | null
    ebay_registration_notice?: boolean
    shopify_permission_notice?: {
        url: string
    } | null
    exist_in_platform: boolean
    can_connect_to_platform: boolean
    deleted_notice?: {
        create_route: routeType
    } | null
    platform_logo: string,
    platform: {
        name: string
        code: string
        icon: string
    }
    ebay_warehouse_policy_msg: {
        show_msg: boolean
        customer_country: string
    }
    customer_sales_channel: CustomerSalesChannel
    ebay_seller_notice: {
        dismiss_route: routeType
    }
    pricing_notice: {
        mode: string
        pricing_type?: string
        pricing_value?: number
        number_not_following?: number
        edit_route: routeType
    }
    stock_update_notice: {
        enabled: boolean
        edit_route: {
            name: string
            parameters: {}
        }
    }
    error_captcha: any
    timeline: {
        current_state: string
        options: {}[]
    }
    step: {
        label: string
        title: string
        description: string
    }
    portfolios_count: number
}>()

const dismissNotice = (notice: string) => {
    router.patch(
        route(props.ebay_seller_notice.dismiss_route.name, props.ebay_seller_notice.dismiss_route.parameters),
        { notice },
        { preserveScroll: true }
    )
}

const reconnectError = ref<string | null>(null)

const onSubmitReconnect = async () => {
	reconnectError.value = null
	try {
		const response = await axios.get(route('retina.dropshipping.customer_sales_channels.reconnect', route().params));
		window.location.href = response.data
	} catch (err) {
		reconnectError.value = ctrans("Something went wrong, please try again later.")
	}
};

const canReconnect = computed(() => {
	if (props.deleted_notice) return false

	const type = props.customer_sales_channel?.type

	return type === 'wix' ? props.platform_status : ['ebay', 'allegro', 'tiktok'].includes(type) && !props.platform_status
})

const locale = inject('locale', aikuLocaleStructure)
const layout = inject('layout', layoutStructure)
</script>

<template>
    <div class="relative isolate py-6 px-8 max-w-6xl">

        <!-- Section: Timeline -->
        <div v-if="props.timeline" class="mt-4 mb-8 sm:mt-0 border-b border-gray-200 pb-2">
            <Timeline :options="props.timeline.options" :state="props.timeline.current_state" :slidesPerView="6"/>
        </div>



        <div v-if="props.timeline">
            <div class="relative isolate">


                <FontAwesomeIcon :icon="props.step.icon"
                                 class="text-[200px] absolute opacity-15 right-12 top-1/2 -translate-y-3/4 -rotate-12"
                                 fixed-width aria-hidden="true"/>

                <div class="mx-auto max-w-7xl px-6 lg:flex lg:items-center lg:gap-x-10 lg:px-8">
                    <div class="mx-auto max-w-2xl lg:mx-0 lg:flex-auto">
                        <div
                            class="relative flex w-fit items-center gap-x-4 rounded-full bg-gray-100 px-4 py-1 text-sm/6 text-gray-600 ring-1 ring-gray-900/10 hover:ring-gray-900/20">
                            <span class="font-medium text-[var(--app-accent)] italic">
                                {{ props.step.label }}
                            </span>
                        </div>
                        <h1 class="mt-4 text-pretty text-5xl font-semibold tracking-tight sm:text-7xl">
                            {{ props.step.title }}
                        </h1>
                        <p class="mt-8 text-pretty text-lg text-gray-500 text-justify">
                            {{ props.step.description }}
                        </p>
                        <div class="mt-10 flex items-center gap-x-6">
                            <ButtonWithLink
                                :routeTarget="props.step?.button?.route_target"
                                :label="props.step?.button?.label"
                                iconRight="far fa-arrow-right"
                                xxbindToLink="{
                                    preserveScroll: true,
                                }"
                            />
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <div v-else>
            <div class="flex justify-between">
                <h3 class="text-2xl font-semibold">
                    <img
                        :src="`/assets/channel_logo/${platform.code}.svg`"
                        class="align-middle inline-block h-7 w-7"
                        :alt="platform.code"
                        v-tooltip="platform.name"
                    />
                    {{ customer_sales_channel.name || 'n/a' }}
                    <span class="text-gray-500 font-normal">({{ customer_sales_channel.reference }})</span>
                    <span v-if="can_connect_to_platform" class="ml-2 whitespace-nowrap">
                        <FontAwesomeIcon v-if="can_connect_to_platform" v-tooltip="ctrans('App installed')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-else v-tooltip="ctrans('App not installed yet')" icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-if="exist_in_platform" v-tooltip="ctrans('Exist in platform')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-else v-tooltip="ctrans('Exist in platform')" icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-if="platform_status" v-tooltip="ctrans('Platform status')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                        <FontAwesomeIcon v-else v-tooltip="ctrans('Platform status')" icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    </span>
                </h3>

                <!-- Button: delete channel -->
                <div v-if="platform_status && exist_in_platform && can_connect_to_platform" class="flex flex-nowrap items-center gap-4">
                    <CloseSalesChannel v-if="platform.type === 'shopify'" :customerSalesChannel="customer_sales_channel">
                        <template #default="{ open }">
                            <Button :label="ctrans('Delete channel')" type="tertiary" @click="open">
                                <template #icon>
                                    <FontAwesomeIcon icon="fal fa-store-alt-slash" class="text-red-500" fixed-width aria-hidden="true" />
                                </template>
                            </Button>
                        </template>
                    </CloseSalesChannel>
                </div>

                <!-- Button: reset channel -->
                <div v-else-if="!platform_status && portfolios_count && !deleted_notice && !customer_sales_channel.shopify_uninstall_url" class="flex flex-nowrap items-center gap-4">
                    <ModalConfirmationDelete
                        v-if="platform.type === 'shopify'"
                        :routeDelete="{
                            method: 'patch',
                            name: 'retina.models.customer_sales_channel.shopify_reset',
                            parameters: {
                                customerSalesChannel: customer_sales_channel?.id,
                            }
                        }"
                        :title="ctrans('Are you sure you want to reset channel :channel?', { channel: customer_sales_channel?.name || '' })"
                        :description="ctrans('This will reset the products as will and will need to be re-matched, orders  associated with this channel will not be affected.')"
                        isFullLoading
                        :noLabel="ctrans('Yes, reset channel')"
                    >
                        <template #default="{ isOpenModal, changeModel }">
                            <Button
                                @click="changeModel"
                                v-tooltip="ctrans('This will reset the products')"
                                :label="ctrans('Reset channel')"
                                type="negative"
                            >

                            </Button>
                        </template>
                    </ModalConfirmationDelete>
                </div>

				<div class="flex flex-nowrap items-center gap-2">
					<div v-if="canReconnect">
						<ButtonWithLink @click="onSubmitReconnect" type="tertiary"
										:label="ctrans('Reconnect')"
										:icon="['fal', 'fa-link']">
						</ButtonWithLink>
						<p v-if="reconnectError" class="mt-1 text-xs text-red-600">{{ reconnectError }}</p>
					</div>
					<div v-if="route().params?.['customerSalesChannel'] && platform_status">
						<ButtonWithLink :url="route('retina.dropshipping.customer_sales_channels.edit', route().params)"
										type="tertiary"
										:icon="['fal', 'fa-pencil']"
										:label="ctrans('Manage Sales Channel')">
						</ButtonWithLink>
					</div>
				</div>

            </div>

            <!-- Section: Alert if the channel was deleted -->
            <PlatformWarningChannelDeleted
                v-if="deleted_notice"
                :create_route="deleted_notice.create_route"
            />

            <!-- Section: Alert if platform not connected yet -->
            <template v-else-if="!can_connect_to_platform || !platform_status">
                <PlatformWarningNotConnectedShopify
                    v-if="platform.type === 'shopify'"
                    :customer_sales_channel="customer_sales_channel"
                />

				<PlatformTiktokWarningNotComplete
					v-else-if="platform.type === 'tiktok' && can_connect_to_platform"
					:customer_sales_channel="customer_sales_channel"
					:tiktok_user="platformData"
				/>

                <PlatformWarningNotConnected
                    v-else-if="platform.type !== 'ebay'"
                    :customer_sales_channel="customer_sales_channel"
                    :error_captcha="error_captcha"
                />

                <PlatformEbayWarningNotComplete
					v-else-if="platform.type === 'ebay'"
                    :customer_sales_channel="customer_sales_channel"
                    :error_captcha="error_captcha"
                />
            </template>

            <div v-else>
                <Message v-if="customer_sales_channel.stock_management_off" severity="warn" class="mt-5">
                <div class="ml-2 font-normal text-sm">
                    <div class="font-bold">{{ ctrans("Your store is ignoring the stock we send") }}</div>
                    <div class="mt-1">
                        {{ ctrans("Stock management is switched off in your WooCommerce store, so your products stay in stock there whatever we have. Switch it on in WooCommerce > Settings > Products > Inventory > Enable stock management.") }}
                    </div>
                </div>
                </Message>
                <Message v-if="shopify_permission_notice" severity="error" class="mt-5">
                    <div class="ml-2 font-normal text-sm">
                        <div class="font-bold">{{ ctrans("AW Connect needs you to approve a new permission") }}</div>
                        <div class="mt-1">
                            {{ ctrans("Shopify only sells our products when our location is in your shipping settings, and AW Connect needs permission to manage shipping to put it there. Until you approve it, new products can show as sold out. Open AW Connect in your Shopify admin and approve the update.") }}
                        </div>
                        <a :href="shopify_permission_notice.url" target="_blank" rel="noopener" class="inline-block mt-3">
                            <Button :label="ctrans('Open AW Connect in Shopify')" type="tertiary" icon="fal fa-link" />
                        </a>
                    </div>
                </Message>
                <!-- Notice: eBay will not list until the seller account is finished -->
                <Message v-if="ebay_registration_notice" severity="error" class="mt-5">
                    <div class="ml-2 font-normal text-sm">
                        <div class="font-bold">{{ ctrans("eBay has not finished setting up your seller account") }}</div>
                        <div class="mt-1">
                            {{ ctrans("Until it is complete eBay refuses every listing, so uploads and drafts here cannot go live. Sign in to eBay and finish the outstanding registration details, then upload again.") }}
                        </div>
                    </div>
                </Message>

                <!-- Notice: Stock update status -->
                <div v-if="stock_update_notice" class="flex justify-between mt-5">
                    <div class="w-full border-2 rounded-lg p-4"
                        :class="stock_update_notice.enabled ? 'border-blue-500 bg-blue-50' : 'border-yellow-500 bg-yellow-50'"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                            <div class="flex items-start">
                                <FontAwesomeIcon icon="fal fa-info-circle" class="h-5 w-5 mt-0.5 flex-shrink-0"
                                    :class="stock_update_notice.enabled ? 'text-blue-500' : 'text-yellow-500'"
                                    fixed-width aria-hidden="true" />
                                <p class="ml-3 text-sm" :class="stock_update_notice.enabled ? 'text-blue-700' : 'text-yellow-700'">
                                    <template v-if="stock_update_notice.enabled">
                                        <strong>{{ ctrans('Stock Update is enabled:') }}</strong>
                                        {{ ctrans('We automatically sync your stock levels to this channel. You can set the maximum quantity advertised and the stock threshold at which products show as out of stock, or disable stock updates entirely.') }}
                                    </template>
                                    <template v-else>
                                        <strong>{{ ctrans('Stock Update is disabled:') }}</strong>
                                        {{ ctrans('Your stock levels are not synced to this channel, so quantities shown on the channel may not match your available stock. You can enable automatic stock updates in the channel settings.') }}
                                    </template>
                                </p>
                            </div>
                            <div class="flex-shrink-0 sm:ml-3">
                                <ButtonWithLink
                                    :url="route(stock_update_notice.edit_route.name, stock_update_notice.edit_route.parameters)"
                                    type="tertiary"
                                    :icon="['fal', 'fa-pencil']"
                                    :label="ctrans('Manage stock settings')"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Notice: Pricing rule status -->
                <div v-if="pricing_notice" class="flex justify-between mt-5">
                    <div class="w-full border-2 rounded-lg p-4"
                        :class="pricing_notice.mode === 'none' ? 'border-yellow-500 bg-yellow-50' : 'border-blue-500 bg-blue-50'"
                    >
                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                            <div class="flex items-start">
                                <FontAwesomeIcon icon="fal fa-info-circle" class="h-5 w-5 mt-0.5 flex-shrink-0"
                                    :class="pricing_notice.mode === 'none' ? 'text-yellow-500' : 'text-blue-500'"
                                    fixed-width aria-hidden="true" />
                                <p class="ml-3 text-sm" :class="pricing_notice.mode === 'none' ? 'text-yellow-700' : 'text-blue-700'">
                                    <template v-if="pricing_notice.mode === 'manual'">
                                        <strong>{{ ctrans('You manage prices yourself:') }}</strong>
                                        {{ ctrans('We never upload or overwrite prices on eBay for this channel.') }}
                                    </template>
                                    <template v-else-if="pricing_notice.mode === 'all_products'">
                                        <strong>{{ ctrans('All products follow the pricing rule:') }}</strong>
                                        {{ pricing_notice.pricing_type === 'percent'
                                            ? ctrans('prices are set at base price :value% and kept in sync. Products where you set your own price are not touched.', { value: (pricing_notice.pricing_value >= 0 ? '+' : '') + pricing_notice.pricing_value })
                                            : ctrans('prices are set at base price + :value and kept in sync. Products where you set your own price are not touched.', { value: pricing_notice.pricing_value }) }}
                                        <template v-if="pricing_notice.number_not_following">
                                            {{ ctrans(':count products have their own price and do not follow the rule.', { count: locale.number(pricing_notice.number_not_following) }) }}
                                        </template>
                                    </template>
                                    <template v-else-if="pricing_notice.mode === 'new_only'">
                                        <strong>{{ ctrans('Pricing rule for new products:') }}</strong>
                                        {{ pricing_notice.pricing_type === 'percent'
                                            ? ctrans('products are priced at base price :value% when you add them. Existing products keep their own prices.', { value: (pricing_notice.pricing_value >= 0 ? '+' : '') + pricing_notice.pricing_value })
                                            : ctrans('products are priced at base price + :value when you add them. Existing products keep their own prices.', { value: pricing_notice.pricing_value }) }}
                                    </template>
                                    <template v-else>
                                        <strong>{{ ctrans('No pricing rule set:') }}</strong>
                                        {{ ctrans('products are priced at their base price (RRP) when added. You can set a channel pricing rule, or manage each product individually.') }}
                                    </template>
                                </p>
                            </div>
                            <div class="flex-shrink-0 sm:ml-3">
                                <ButtonWithLink
                                    :url="route(pricing_notice.edit_route.name, pricing_notice.edit_route.parameters)"
                                    type="tertiary"
                                    :icon="['fal', 'fa-pencil']"
                                    :label="ctrans('Manage pricing settings')"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Warning: Ebay seller registered under Countries that got affected by eBay OWBP -->
                <div v-if="ebay_warehouse_policy_msg?.show_msg" class="flex justify-between mt-5">
                    <div class="w-full border-2 border-red-500 rounded-lg p-4 bg-red-50">
                        <div class="flex flex-col sm:flex-row sm:items-start">
                            <div class="flex items-center mb-2 sm:mb-0 sm:flex-shrink-0">
                                <svg class="h-5 w-5 text-red-500 mr-2 sm:mr-0 sm:mt-0.5" fill="currentColor"
                                     viewBox="0 0 20 20">
                                    <path fill-rule="evenodd"
                                          d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                                          clip-rule="evenodd"></path>
                                </svg>
                                <strong class="text-sm text-red-700 sm:hidden">{{ ctrans('Important Notice:') }}</strong>
                            </div>
                            <div class="sm:ml-3">
                                <p class="text-sm text-red-700">
                                    <strong class="hidden sm:inline">{{ ctrans('Important Notice:') }}</strong>
                                    {{ ctrans('We noticed your account is registered in') }} <strong> {{ ebay_warehouse_policy_msg.customer_country + '.' }} </strong>
                                    {{  ctrans('In accordance to eBay’s Overseas Warehouse Block Policy, listings from this region may be blocked when the item is stored overseas.') }}
                                    <a href="https://export.ebay.com/en/fees-regulations-policies/ebay-policies/overseas-warehouse-block-policy-authorization-requirements-for-forward-deployed-inventory/"
                                       target="_blank"
                                       class="underline text-red-800 hover:text-red-900">
                                        [eBay Overseas Warehouse Block Policy]
                                    </a>
                                    <br> <br>
                                    {{ ctrans('If this happens, please contact eBay Support to request approval or further assistance:') }}
                                    <a href="https://www.ebay.com/help/contact_us?id=4105&st=10"
                                       target="_blank"
                                       class="underline text-red-800 hover:text-red-900">
                                        eBay Customer Support
                                    </a>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Warning: Ebay seller -->
                <div v-if="platform.type == 'ebay' && ebay_seller_notice" class="flex justify-between mt-5">
                    <div class="w-full border-2 border-yellow-500 rounded-lg p-4 bg-yellow-50">
                        <div class="flex flex-col sm:flex-row sm:items-start">
                            <div class="flex items-center mb-2 sm:mb-0 sm:flex-shrink-0">
                                <svg class="h-5 w-5 text-yellow-500 mr-2 sm:mr-0 sm:mt-0.5" fill="currentColor"
                                     viewBox="0 0 20 20">
                                    <path fill-rule="evenodd"
                                          d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z"
                                          clip-rule="evenodd"></path>
                                </svg>
                                <strong class="text-sm text-yellow-700 sm:hidden">{{ ctrans('Important Notice:') }}</strong>
                            </div>
                            <div class="sm:ml-3">
                                <p class="text-sm text-yellow-700">
                                    <strong class="hidden sm:inline">{{ ctrans('Important Notice:') }}</strong>
                                    {{ ctrans('To prevent any issues or misunderstandings with the eBay platform, please ensure your eBay account is registered as a seller account. For more information, visit:') }}
                                    <a href="https://www.ebay.com/help/selling/getting-paid/registering-seller?id=4792"
                                       target="_blank"
                                       class="underline text-yellow-800 hover:text-yellow-900">
                                        eBay Seller Registration Guide
                                    </a>
                                </p>
                            </div>
                        </div>
                        <div class="mt-2 text-right">
                            <button type="button"
                                class="text-xs text-yellow-700 underline hover:text-yellow-900"
                                @click="dismissNotice('ebay_seller')">
                                {{ ctrans("I understand, hide this message") }}
                            </button>
                        </div>
                    </div>
                </div>
                <div v-if="fetch_orders_route" class="mt-5 flex flex-wrap items-center gap-x-3 gap-y-1">
                    <Button
                        :label="ctrans('Fetch orders')"
                        :icon="faSyncAlt"
                        type="tertiary"
                        :loading="isFetchingOrders"
                        @click="onFetchOrders" />
                    <span class="text-xs text-gray-500">
                        {{ ctrans("Checks :platform for orders that have not reached us yet.", { platform: platform.name }) }}
                    </span>
                </div>

                <dl class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 max-w-6xl">
                    <Link v-for="platform in platformData" :key="platform.id"
                          :href="route(platform.route.name, platform.route.parameters)"
                          class="relative overflow-hidden rounded-lg ring-1 ring-gray-300 bg-white px-4 pt-5 pb-12 shadow-sm sm:px-6 sm:pt-6 hover:ring-gray-400 hover:shadow cursor-pointer group">
                        <dt>
                            <div class="absolute rounded-md bg-slate-800 p-3 flex justify-center items-center">
                                <FontAwesomeIcon :icon="platform.icon" class="size-6 text-white" fixed-width aria-hidden="true"/>
                            </div>
                            <p class="ml-16 truncate text-sm font-bold">{{ platform.label }}</p>
                        </dt>
                        <dd class="ml-16 flex items-baseline pb-6 sm:pb-7">
                            <p class="text-2xl font-semibold">
                                <CountUp
                                    :endVal="platform.count"
                                    :duration="1.5"
                                    :scrollSpyOnce="true"
                                    :options="{
                                        formattingFn: (value: number) => locale.number(value)
                                    }"
                                />
                            </p>
                            <p class="ml-2 flex items-baseline text-sm text-gray-500">
                                {{ platform.description }}
                            </p>
                            <div class="absolute inset-x-0 bottom-0 bg-gray-50 px-4 py-4 sm:px-6 text-sm">
                                <span class="font-medium text-slate-600 group-hover:text-slate-500">
                                    {{ ctrans("View all") }}<span class="sr-only"> {{ platform.name }}</span>
                                    <FontAwesomeIcon icon="fal fa-arrow-right" class="ml-1 text-gray-500 text-xs"
                                                     fixed-width aria-hidden="true"/>
                                </span>
                            </div>
                        </dd>
                    </Link>
                </dl>
            </div>
        </div>
    </div>
</template>

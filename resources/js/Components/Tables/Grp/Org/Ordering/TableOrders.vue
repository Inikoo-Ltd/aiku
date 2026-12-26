<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Mon, 20 Mar 2023 23:18:59 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2023, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import { Order } from "@/types/order"
import type { Links, Meta } from "@/types/Table"
import { useFormatTime, useRangeFromNow } from "@/Composables/useFormatTime"
import Icon from "@/Components/Icon.vue"
import { useLocaleStore } from "@/Stores/locale"
import { VueDatePicker as DatePicker } from '@vuepic/vue-datepicker'
import { faSeedling, faPaperPlane, faWarehouse, faHandsHelping, faBox, faTasks, faShippingFast, faTimesCircle, faCalendar, faCalendarAlt, faInfoCircle, faGlobeStand, faClock, faCheckCircle, faCheck, faHandPaper, faBoxOpen, faCircle, faAdjust, faPlusCircle, faUndoAlt, faQuestionCircle } from "@fal"
import { faShieldAlt, faStar, faHighlighter, faPennant, faCertificate } from "@fas"
import { library } from "@fortawesome/fontawesome-svg-core"
import { RouteParams } from "@/types/route-params"
import { routeType } from "@/types/route"
import { ctrans, ctransChoice } from "@/Composables/useTrans"
import { FontAwesomeLayers, FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import NotesDisplay from "@/Components/NotesDisplay.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import CopyButton from "@/Components/Utils/CopyButton.vue"
import { computed, inject, ref } from "vue"

library.add(faCircle, faAdjust, faPlusCircle, faUndoAlt, faQuestionCircle, faCheckCircle, faCheck, faStar, faSeedling, faPaperPlane, faWarehouse, faHandsHelping, faBox, faTasks, faShippingFast, faTimesCircle, faInfoCircle)

const props = defineProps<{
    data: {
        data: {}[]
        links: Links
        meta: Meta
    },
    showMarkerFeature?: boolean
    tab?: string
    useTopPagination?: boolean
    productionReviewBulkRoute?: routeType | null
    payInNet?: boolean
}>()

const selectedOrders = ref<{[key: string]: boolean}>({})
const selectedOrderIds = computed(() => props.data?.data
    ?.map((order: any) => order.id)
    .filter((id: number) => selectedOrders.value[id]) ?? [])
const tableKey = ref(0)
const isSavingReview = ref(false)

const markSelectedAsReviewed = () => {
    if (!props.productionReviewBulkRoute) return

    router.patch(
        route(props.productionReviewBulkRoute.name, props.productionReviewBulkRoute.parameters),
        { reviewed: true, order_ids: selectedOrderIds.value },
        {
            preserveScroll: true,
            onStart: () => { isSavingReview.value = true },
            onSuccess: () => { selectedOrders.value = {}; tableKey.value++ },
            onFinish: () => { isSavingReview.value = false },
        }
    )
}

const locale = useLocaleStore()

const progressPercentage = (order: any) => order.warehouse_progress?.lines
    ? Math.round(100 * order.warehouse_progress.lines_handled / order.warehouse_progress.lines)
    : 0

function orderHref(order: Order) {
    const url = orderRoute(order) as unknown as string

    return url ? url + bucketQuery() : ''
}

function bucketQuery() {
    if (!props.tab) return ''

    const scope = {
        "grp.overview.ordering.backlog": "group",
        "grp.org.overview.ordering.backlog": "organisation",
    }[route().current() as string] ?? "shop"

    const query = new URLSearchParams({ bucket: props.tab, bucket_scope: scope })
    const sort = new URLSearchParams(location.search).get(`${props.tab}_sort`)

    if (sort) {
        query.set('bucket_sort', sort)
    }

    return `?${query.toString()}`
}

function orderRoute(order: Order) {
    switch (route().current()) {
        case "grp.org.shops.show.ordering.backlog":
        case "grp.org.shops.show.ordering.orders.index":
        case "grp.org.shops.show.discounts.offers.show":
        case "grp.org.shops.show.catalogue.departments.show.offers.show":
        case "grp.org.shops.show.catalogue.sub_departments.show.offers.show":
        case "grp.org.shops.show.catalogue.families.show.offers.show":
        case "grp.org.shops.show.discounts.campaigns.offer.show":
        case "grp.org.shops.show.discounts.campaigns.gift.show":
        case "grp.org.shops.show.discounts.campaigns.amnesty.show":
        case "grp.org.shops.show.billables.packagings.show":
        case "grp.org.shops.show.billables.leaflets.show":
            return route(
                "grp.org.shops.show.ordering.orders.show",
                [(route().params as RouteParams).organisation, (route().params as RouteParams).shop, order.slug])
        case "grp.org.shops.show.catalogue.products.pending_back_in_stock_reminders.show":
        case "grp.org.shops.show.catalogue.products.missing_description_products.show":
        case "grp.org.shops.show.catalogue.products.independent_products.all.show":
        case "grp.org.shops.show.catalogue.products.rrp_violation_products.show":
        case "grp.org.shops.show.catalogue.products.discontinued_products.show":
        case "grp.org.shops.show.catalogue.products.in_process_products.show":
        case "grp.org.shops.show.catalogue.products.not_online_products.show":
        case "grp.org.shops.show.catalogue.products.mismatched_families.show":
        case "grp.org.shops.show.catalogue.products.no_image_product.show":
        case "grp.org.shops.show.catalogue.products.current_products.show":
        case "grp.org.shops.show.catalogue.products.orphan_products.show":
        case "grp.org.shops.show.catalogue.products.all_products.show":
        case "grp.org.overview.ordering.backlog":
        case "grp.overview.ordering.backlog":
        case "grp.org.accounting.invoice-categories.show.backlog.index":
            return route(
                "grp.org.shops.show.ordering.orders.show",
                [order.organisation_slug, order.shop_slug, order.slug])

        case "grp.org.shops.show.marketing.traffic_sources.show":
            return route(
                "grp.org.shops.show.ordering.orders.show",
                [(route().params as RouteParams).organisation, (route().params as RouteParams).shop, order.slug])
        case "grp.org.marketing.channels.show":
            return route(
                "grp.org.shops.show.ordering.orders.show",
                [(route().params as RouteParams).organisation, order.shop_slug, order.slug])
        case "grp.marketing.channels.show":
            return route(
                "grp.org.shops.show.ordering.orders.show",
                [order.organisation_slug, order.shop_slug, order.slug])
        case "grp.org.shops.show.crm.show.orders.index":
            return route(
                "grp.org.shops.show.crm.show.orders.show",
                [(route().params as RouteParams).organisation, (route().params as RouteParams).shop, (route().params as RouteParams).customer, order.slug])
        case "grp.org.overview.orders_in_basket.index":
        case "grp.overview.ordering.orders_in_basket.index":
            return route(
                "grp.org.shops.show.ordering.orders.show",
                [order.organisation_slug, order.shop_slug, order.slug])
        case "grp.org.shops.show.crm.customers.show.orders.index":
            return route(
                "grp.org.shops.show.crm.customers.show.orders.show",
                [(route().params as RouteParams).organisation, (route().params as RouteParams).shop, (route().params as RouteParams).customer, order.slug])
        case "grp.org.shops.show.crm.customers.show.customer_clients.orders.index":
            return route(
                "grp.org.shops.show.crm.customers.show.customer_clients.orders.show",
                [(route().params as RouteParams).organisation, (route().params as RouteParams).shop, (route().params as RouteParams).customer, (route().params as RouteParams).customerClient, order.slug])
        case "grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.index":
            return route(
                "grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show.orders.show",
                [(route().params as RouteParams).organisation, (route().params as RouteParams).shop, (route().params as RouteParams).customer, (route().params as RouteParams).customerSalesChannel, (route().params as RouteParams).customerClient, order.slug])
        default:
            return ""
    }
}

function shopRoute(order: Order) {
    return route(
        "grp.org.shops.show.ordering.backlog",
        [order.organisation_slug, order.shop_slug])
}

function organisationRoute(order: Order) {
    return route(
        "grp.org.overview.orders_in_basket.index",
        [order.organisation_slug])
}


function customerRoute(order: Order) {
    let routeCurr = route().current()
    switch (routeCurr) {
        case "grp.overview.ordering.orders.index":
        case "grp.org.overview.orders_in_basket.index":
        case "grp.org.overview.orders.index":
        case "grp.overview.ordering.orders_in_basket.index":
        case "grp.org.overview.ordering.backlog":
        case "grp.overview.ordering.backlog":
        case "grp.org.accounting.invoice-categories.show.backlog.index":
        case "grp.marketing.channels.show":
            return route(
                "grp.org.shops.show.crm.customers.show",
                [order.organisation_slug, order.shop_slug, order.customer_slug]
            )
        case "grp.org.marketing.channels.show":
            return route(
                "grp.org.shops.show.crm.customers.show",
                [(route().params as RouteParams).organisation, order.shop_slug, order.customer_slug]
            )
        default:
            return route(
                "grp.org.shops.show.crm.customers.show",
                [
                    (route().params as RouteParams).organisation,
                    (route().params as RouteParams).shop,
                    order.customer_slug
                ]
            )
    }
}

const generateRouteDeliveryNote = (id: string) => {
    if (!id) return ''

    return route('grp.majordomo.redirect_delivery_notes', {
        deliveryNote: id
    })
}

const initialDate = localStorage.getItem('markerDate');
const markerDate = ref(initialDate ? new Date(initialDate) : new Date());

const toDateOnly = (date: Date) => {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
}

const getDateLocaleString = (date: Date) => {
    return date.toLocaleDateString('en-GB', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    })
}

const isValidMark = computed(() => {
    return toDateOnly(markerDate.value) < toDateOnly(new Date())
});

const isBeforeMark = (dateString: string) => {
    return toDateOnly(new Date(dateString)) < toDateOnly(markerDate.value)
}

const setNewMarkerDate = (newVal: Date) => {
    markerDate.value = newVal;
    localStorage.setItem('markerDate', markerDate.value.toDateString())
}
</script>

<template>
    <Table :key="tableKey" :resource="data" :name="tab" :useTopPagination="useTopPagination" class="mt-5"
        :isCheckBox="!!productionReviewBulkRoute" @onSelectRow="(rows) => selectedOrders = { ...rows }">
        <template #add-on-button-in-before>
            <Button v-if="productionReviewBulkRoute && selectedOrderIds.length"
                type="secondary"
                icon="fal fa-check"
                :label="ctrans('Mark selected as production reviewed (:count)', { count: selectedOrderIds.length })"
                :loading="isSavingReview"
                @click="markSelectedAsReviewed"
            />
            <DatePicker
                v-tooltip="isValidMark ? ctrans('Order before :_selectedDate will be marked', {_selectedDate: getDateLocaleString(markerDate)}) : ctrans('Nothing is marked')"
                @update:modelValue="(newVal: Date) => { setNewMarkerDate(newVal ?? new Date()) }"
                :modelValue="markerDate"
                :action-row="{ selectBtnLabel: ctrans('Select') }"
                :time-config="{ enableTimePicker: false }"
                week-start="1"
                :input-attrs="{ clearable: isValidMark }"
                @menu-mounted="(menu: HTMLElement) => menu.focus({ preventScroll: true })"
            >
                <template #dp-input>
                    <span class="h-9 rounded flex justify-center items-center border border-gray-300 hover:bg-gray-300 text-gray-600 hover:cursor-pointer" :class="isValidMark ? 'ps-3 pe-10 ' : 'px-3'">
                        <FontAwesomeLayers class="mr-5">
                            <FontAwesomeIcon :icon="faCalendarAlt" fixed-width/>
                            <FontAwesomeIcon :icon="faHighlighter" style="right: -16px; bottom: -8px" class="text-red-500" fixed-width/>
                        </FontAwesomeLayers>
                        {{ isValidMark ? getDateLocaleString(markerDate) : '-' }}
                    </span>
                </template>
            </DatePicker>
        </template>

        <template #cell(organisation_code)="{ item: order }">
            <Link :href="organisationRoute(order)" class="secondaryLink">
                {{ order["organisation_code"] }}
            </Link>
        </template>

        <template #cell(shop_code)="{ item: order }">
            <Link :href="shopRoute(order)" class="secondaryLink">
                {{ order["shop_code"] }}
            </Link>
        </template>

        <template #cell(state)="{ item: order }">
            <FontAwesomeIcon v-if="order.state === 'in_warehouse'" v-tooltip="ctrans('Ready to be picked: picking has not started')" :icon="faClock" class="text-gray-500" fixed-width aria-hidden="true" />
            <Icon v-else :data="order.state_icon" />
            <FontAwesomeIcon v-if="order.is_export" v-tooltip="ctrans('Export')" :icon="faGlobeStand" class="ml-1 text-sky-600" fixed-width />
        </template>


        <template #cell(pay_status)="{ item: order }">
      <span v-if="order.pay_status == 'waiting'" class="text-blue-400">
        {{ order["pay_status"] }}
      </span>
            <span v-else-if="order.pay_status == 'success'" class="text-green-500">
        {{ order["pay_status"] }}
      </span>
            <span v-else-if="order.pay_status == 'fail'" class="text-red-500">
        {{ order["pay_status"] }}
      </span>
            <span v-else>
        {{ order["pay_status"] }}
      </span>
        </template>

        <template #cell(reference)="{ item: order }">
            <div class="flex gap-2 flex-wrap items-center">
                <Link :href="orderHref(order)" class="primaryLink">
                    <FontAwesomeIcon
                        v-if="isValidMark && isBeforeMark(order['date'])"
                        v-tooltip="ctrans('Order created at :_dateCreated', {_dateCreated: getDateLocaleString(new Date(order['date']))})"
                        :icon="faPennant"
                        class="mr-1 text-red-500" fixed-width
                    />
                    {{ order["reference"] }}
                </Link>

                <img v-if="order?.platform" :src="order?.platform" class="w-4" alt="platform" loading="lazy" decoding="async" />

                <span v-if="order.sales_channel_type === 'api'"
                    v-tooltip="ctrans('Placed automatically through the customer API')"
                    class="rounded bg-orange-100 border border-orange-300 px-1 text-xs font-semibold text-orange-700 leading-tight">API</span>

                <span v-if="order.is_intercompany"
                    v-tooltip="ctrans('Partner order: raised from the partner shopping list, not placed by an outside customer')"
                    class="rounded bg-sky-100 border border-sky-300 px-1 text-xs font-semibold text-sky-700 leading-tight">{{ ctrans("Partner") }}</span>

                <span v-if="order.held_reason"
                    v-tooltip="ctrans('Held, not sent to the warehouse: :reason', { reason: order.held_reason })"
                    class="rounded border px-1 text-xs font-semibold leading-tight"
                    :class="order.held_days >= 2 ? 'bg-red-100 border-red-300 text-red-700' : 'bg-gray-100 border-gray-300 text-gray-600'">
                    {{ ctransChoice("Held :count day|Held :count days", order.held_days ?? 0, { count: order.held_days ?? 0 }) }}
                </span>

                <span v-if="order.is_pre_order"
                    v-tooltip="ctrans('Pre-order: held until its goods arrive, then sent')"
                    class="rounded bg-amber-100 border border-amber-300 px-1 text-xs font-semibold text-amber-700 leading-tight">{{ ctrans("Pre-order") }}</span>

                <span v-if="order.is_collection && !['dispatched', 'cancelled'].includes(order.state)"
                    v-tooltip="ctrans('For collection: the customer collects it at the warehouse, do not dispatch it')"
                    class="rounded bg-pink-100 border border-pink-300 px-1 text-xs font-semibold text-pink-700 leading-tight">{{ ctrans("Collection") }}</span>

                <span v-if="order.is_dropshipping"
                    v-tooltip="ctrans('Dropshipping order, came in through a customer sales channel')"
                    class="rounded bg-fuchsia-100 border border-fuchsia-300 px-1 text-xs font-semibold text-fuchsia-700 leading-tight">DS</span>

                <span v-if="order.handled_in_aurora"
                    v-tooltip="ctrans('Submitted in Aurora: process it in Aurora, not here')"
                    class="rounded bg-red-600 px-1.5 py-0.5 text-xs font-semibold text-white">{{ ctrans("Aurora") }}</span>

                <FontAwesomeIcon v-if="order.is_premium_dispatch" v-tooltip="ctrans('Premium dispatch')" icon="fas fa-star"
                                 class="text-yellow-500" fixed-width aria-hidden="true" />
                <FontAwesomeIcon
         			v-if="order.is_customer_vip"
         			v-tooltip="ctrans('VIP Customer')"
         			:icon="faCertificate"
                    color="#191970"
         			fixed-width
    			/>
                <FontAwesomeIcon v-if="order.has_extra_packing" v-tooltip="ctrans('Extra packing')" icon="fas fa-box-heart"
                                 class="text-yellow-500" fixed-width aria-hidden="true" />
                <NotesDisplay :item="order" reference-field="reference" />

                <a v-if="JSON.parse(order.tracking_urls || '{}')?.[0]"
                   :href="JSON.parse(order.tracking_urls || '{}')[0]"
                   class="underline whitespace-nowrap"
                   target="_blank"
                >
                    <Button size="xxs" :label="ctrans('Open tracking')" type="tertiary" iconRight="fal fa-external-link-alt" />
                </a>
            </div>


        </template>

        <template #cell(production_reviewed_at)="{ item: order }">
            <span v-if="order.production_reviewed_at"
                v-tooltip="ctrans('Reviewed by :name on :date', { name: order.production_reviewed_by_name ?? '-', date: useFormatTime(order.production_reviewed_at, { localeCode: locale.language.code, formatTime: 'hm' }) })"
                class="inline-flex items-center gap-1 whitespace-nowrap rounded border border-green-300 bg-green-50 px-1.5 py-0.5 text-xs text-green-700">
                <FontAwesomeIcon :icon="faCheckCircle" fixed-width aria-hidden="true" />
                {{ ctrans("Reviewed") }}
            </span>
            <span v-else class="inline-flex items-center gap-1 whitespace-nowrap rounded border border-gray-200 bg-gray-50 px-1.5 py-0.5 text-xs text-gray-500">
                <FontAwesomeIcon :icon="faClock" fixed-width aria-hidden="true" />
                {{ ctrans("Pending review") }}
            </span>
        </template>

        <template #cell(customer_name)="{ item: order }">
            <Link v-if="order.customer_slug" :href="customerRoute(order)" class="secondaryLink inline-block max-w-[24ch] truncate align-bottom"
                v-tooltip="order.customer_name?.length > 24 ? order.customer_name : undefined">
                {{ order["customer_name"] }}
            </Link>
            <div v-else class="max-w-[24ch] truncate" v-tooltip="order.customer_name?.length > 24 ? order.customer_name : undefined">
                {{ order["customer_name"] }}
            </div>
        </template>


        <template #cell(date)="{ item: order }">
            <div class="text-right flex items-center justify-end gap-1.5">
                <span v-if="order.platform_milestones?.draft_created_at && order.platform_milestones?.placed_at && order.platform_milestones.draft_created_at !== order.platform_milestones.placed_at"
                      v-tooltip="
                          ctrans('Order Timeline:') + '<br>' +
                          ctrans('Draft Initiated:') + ' ' + useFormatTime(order.platform_milestones.draft_created_at, { localeCode: locale.language.code, formatTime: 'aiku' }) + '<br>' +
                          ctrans('Paid / Placed:') + ' ' + useFormatTime(order.platform_milestones.placed_at, { localeCode: locale.language.code, formatTime: 'aiku' }) +
                          (order.submitted_at ? ('<br>' + ctrans('Warehouse Submitted:') + ' ' + useFormatTime(order.submitted_at, { localeCode: locale.language.code, formatTime: 'aiku' })) : '') +
                          (order.dispatched_at ? ('<br>' + ctrans('Dispatched:') + ' ' + useFormatTime(order.dispatched_at, { localeCode: locale.language.code, formatTime: 'aiku' })) : '')
                      "
                      class="text-gray-400 cursor-help"
                >
                    <FontAwesomeIcon :icon="faInfoCircle" size="xs" fixed-width />
                </span>
                <span>
                    {{ useFormatTime(order.platform_milestones?.placed_at || order.date, { localeCode: locale.language.code, formatTime: "aiku" }) }}
                </span>
            </div>
        </template>

        <template #cell(submitted_at)="{ item: order }">
            <div class="whitespace-nowrap text-right">
                {{ order.submitted_at ? useFormatTime(order.submitted_at, { localeCode: locale.language.code, formatTime: "aiku" }) : '-' }}
            </div>
        </template>

        <template #cell(net_amount)="{ item: order }">
            <div class="flex items-center justify-end gap-1.5 whitespace-nowrap tabular-nums">
                <Icon v-if="payInNet && order.pay_icon" :data="order.pay_icon" />
                {{ locale.currencyFormat(order.currency_code || '', order.net_amount) }}
            </div>
        </template>

        <template #cell(stage_since)="{ item: order }">
            <span v-if="order.stage_since"
                v-tooltip="(order.is_stuck ? ctrans('Stuck: in this stage since :date', { date: useFormatTime(order.stage_since, { localeCode: locale.language.code, formatTime: 'aiku' }) }) : ctrans('In this stage since :date', { date: useFormatTime(order.stage_since, { localeCode: locale.language.code, formatTime: 'aiku' }) }))"
                class="whitespace-nowrap"
                :class="order.is_stuck ? 'rounded border border-red-300 bg-red-50 px-1.5 py-0.5 text-xs font-semibold text-red-700' : 'text-gray-600'">
                {{ useRangeFromNow(order.stage_since, { localeCode: locale.language.code }) }}
            </span>
        </template>

        <template #cell(warehouse_progress)="{ item: order }">
            <div v-if="order.warehouse_progress" class="flex flex-wrap items-center justify-end gap-1.5 text-xs">
                <div v-tooltip="order.warehouse_progress.is_packing
                        ? ctrans(':done of :total picked lines packed', { done: order.warehouse_progress.lines_handled, total: order.warehouse_progress.lines })
                        : ctrans(':done of :total lines dealt with by the picker', { done: order.warehouse_progress.lines_handled, total: order.warehouse_progress.lines })"
                    class="flex items-center gap-1.5 whitespace-nowrap tabular-nums text-gray-600">
                    <div class="h-1.5 w-16 overflow-hidden rounded-full bg-gray-200">
                        <div class="h-full rounded-full transition-all"
                            :class="progressPercentage(order) === 100 ? 'bg-green-500' : 'bg-green-400'"
                            :style="{ width: progressPercentage(order) + '%' }" />
                    </div>
                    <span class="w-9 text-right">{{ progressPercentage(order) }}%</span>
                    <span class="w-10 text-right text-gray-400">({{ order.warehouse_progress.lines }})</span>
                </div>
                <span v-if="order.warehouse_progress.lines_waiting_stock"
                    v-tooltip="ctrans('The picker could not find these lines and is waiting for the warehouse. Customer service has not been told.')"
                    class="whitespace-nowrap rounded border border-amber-300 bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-700">
                    {{ ctrans(":count waiting for stock", { count: order.warehouse_progress.lines_waiting_stock }) }}
                </span>
                <span v-if="order.warehouse_progress.lines_waiting_cs"
                    v-tooltip="ctrans('Lines the picker sent to customer service to decide')"
                    class="whitespace-nowrap rounded border border-amber-300 bg-amber-50 px-1.5 py-0.5 font-semibold text-amber-700">
                    {{ ctrans(":count with customer service", { count: order.warehouse_progress.lines_waiting_cs }) }}
                </span>
            </div>
        </template>

        <template #cell(picker_name)="{ item: order }">
            <div class="min-w-40 whitespace-nowrap text-xs leading-5 text-gray-600">
                <div v-if="order.picker_name" v-tooltip="ctrans('Picker')">
                    <FontAwesomeIcon :icon="faHandPaper" class="text-gray-400" fixed-width aria-hidden="true" />
                    {{ order.picker_name }}
                </div>
                <div v-if="order.packer_name && ['packed', 'finalised'].includes(order.state)" v-tooltip="ctrans('Packer')">
                    <FontAwesomeIcon :icon="faBoxOpen" class="text-gray-400" fixed-width aria-hidden="true" />
                    {{ order.packer_name }}
                </div>
            </div>
        </template>

        <template #cell(packer_name)="{ item: order }">
            <div class="min-w-40 whitespace-nowrap text-xs text-gray-600">
                <template v-if="order.packer_name">
                    <FontAwesomeIcon :icon="faBoxOpen" fixed-width aria-hidden="true" />
                    {{ order.packer_name }}
                </template>
            </div>
        </template>

        <template #cell(pre_order_state)="{ item: order }">
            <div v-if="order.pre_order" class="flex flex-col gap-0.5 text-xs">
                <span class="whitespace-nowrap font-semibold" :class="order.pre_order.state === 'released' ? 'text-green-700' : 'text-gray-700'">
                    {{ order.pre_order.state_label }}
                </span>
                <span class="whitespace-nowrap text-gray-500">
                    {{ [order.pre_order.has_back_order ? ctrans('Back-order') : null, order.pre_order.has_made_to_order ? ctrans('Made to order') : null].filter(Boolean).join(' · ') }}
                </span>
            </div>
        </template>

        <template #cell(pre_order_goods)="{ item: order }">
            <div v-if="order.pre_order" class="whitespace-nowrap text-xs leading-5 text-gray-600">
                <div v-if="order.pre_order.goods_arrived_at" class="text-green-700">
                    {{ ctrans('Arrived :date', { date: useFormatTime(order.pre_order.goods_arrived_at, { localeCode: locale.language.code, formatTime: 'aiku' }) }) }}
                </div>
                <div v-else-if="order.pre_order.supplier_ordered_at">
                    {{ ctrans('Ordered :date', { date: useFormatTime(order.pre_order.supplier_ordered_at, { localeCode: locale.language.code, formatTime: 'aiku' }) }) }}
                </div>
                <div v-else class="text-amber-700">{{ ctrans('Not ordered from supplier yet') }}</div>
            </div>
        </template>

        <template #cell(estimated_dispatch_to)="{ item: order }">
            <div v-if="order.pre_order?.estimated_dispatch_to" class="flex items-center gap-1.5 whitespace-nowrap text-xs">
                <span class="text-gray-600">
                    <template v-if="order.pre_order.estimated_dispatch_from && order.pre_order.estimated_dispatch_from !== order.pre_order.estimated_dispatch_to">
                        {{ useFormatTime(order.pre_order.estimated_dispatch_from, { localeCode: locale.language.code, formatTime: 'aiku' }) }} –
                    </template>
                    {{ useFormatTime(order.pre_order.estimated_dispatch_to, { localeCode: locale.language.code, formatTime: 'aiku' }) }}
                </span>
                <span v-if="order.pre_order.estimated_dispatch_to.slice(0, 10) < new Date().toLocaleDateString('sv-SE')"
                    v-tooltip="ctrans('Past the estimated dispatch date and not dispatched yet')"
                    class="rounded border border-red-300 bg-red-50 px-1.5 py-0.5 font-semibold text-red-700">
                    {{ ctrans('Late') }}
                </span>
            </div>
        </template>

        <template #cell(pre_order_balance)="{ item: order }">
            <div v-if="order.pre_order" class="whitespace-nowrap text-xs leading-5 text-gray-600">
                <div v-if="order.pre_order.balance_paid_at" class="text-green-700">
                    {{ ctrans('Paid :date', { date: useFormatTime(order.pre_order.balance_paid_at, { localeCode: locale.language.code, formatTime: 'aiku' }) }) }}
                </div>
                <template v-else-if="order.pre_order.balance_requested_at">
                    <div class="text-amber-700">
                        {{ ctrans(':amount requested', { amount: locale.currencyFormat(order.currency_code || '', order.pre_order.deferred_amount) }) }}
                    </div>
                    <div v-if="order.pre_order.balance_due_at">
                        {{ ctrans('Due :date', { date: useFormatTime(order.pre_order.balance_due_at, { localeCode: locale.language.code, formatTime: 'aiku' }) }) }}
                    </div>
                </template>
                <div v-else-if="Number(order.pre_order.deferred_amount) > 0">
                    {{ ctrans(':amount on arrival', { amount: locale.currencyFormat(order.currency_code || '', order.pre_order.deferred_amount) }) }}
                </div>
            </div>
        </template>

        <template #cell(delivery)="{ item: order }">

            <div v-if="order.state === 'cancelled'">

            </div>
            <div v-else-if="order.is_collection && order.state === 'dispatched'" class="border rounded border-green-500 w-fit px-1 py-0.5 text-green-500 bg-green-50">
                {{ ctrans("Collected") }}
                <FontAwesomeIcon icon="fal fa-check" class="" fixed-width aria-hidden="true" />
            </div>
            <div v-else-if="order.is_collection" class="border rounded border-pink-500 w-fit px-1 py-0.5 text-pink-500 bg-pink-50">
                {{ ctrans("For Collection") }}
            </div>

            <div v-else-if="order.shipping_data?.[0]?.trackings?.[0]" class="py-1 pr-2">
                <div class="flex items-center gap-1.5 whitespace-nowrap text-xs text-gray-600">
                    <Link
                        v-if="order.shipping_data?.[0].delivery_note_reference"
                        :href="generateRouteDeliveryNote(order.shipping_data?.[0].delivery_note_id)"
                        class="secondaryLink"
                        v-tooltip="ctrans('Delivery Note') + ': ' + order.shipping_data?.[0].delivery_note_reference"
                    >
                        <FontAwesomeIcon icon="fal fa-truck" fixed-width aria-hidden="true" />
                    </Link>
                    <img v-if="order.shipping_data?.[0].shipper_slug"
                        :src="`/assets/shipper_logo/${order.shipping_data?.[0].shipper_slug}.png`"
                        :alt="order.shipping_data?.[0].shipper_label"
                        class="h-4 w-4 object-contain"
                        loading="lazy" decoding="async"
                    />
                    <span>{{ order.shipping_data?.[0].shipper_label }}</span>
                    <CopyButton :text="order.shipping_data?.[0].trackings?.[0]" />
                </div>
                <div class="group whitespace-nowrap text-[10px] leading-4 tabular-nums text-gray-500">
                    <a v-if="order.shipping_data?.[0].tracking_urls?.length"
                        :href="order.shipping_data?.[0].tracking_urls[0]"
                        class="hover:underline"
                        target="_blank"
                        rel="noopener"
                    >
                        {{ order.shipping_data?.[0].trackings?.[0] }}
                        <FontAwesomeIcon icon="fal fa-external-link-alt" class="opacity-50 group-hover:opacity-100" aria-hidden="true" />
                    </a>
                    <span v-else>{{ order.shipping_data?.[0].trackings?.[0] }}</span>
                </div>
            </div>
            <div v-else>

            </div>
        </template>

    </Table>
</template>

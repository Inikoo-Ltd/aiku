<script setup lang="ts">
import { Link, router } from "@inertiajs/vue3"
import Table from "@/Components/Table/Table.vue"
import type { Table as TableTS } from "@/types/Table"
import { RouteParams } from "@/types/route-params"
import { CustomerSalesChannel } from "@/types/customer-sales-channel"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ref, computed } from "vue"
import ConfirmPopup from "primevue/confirmpopup"
import { useConfirm } from "primevue/useconfirm"
import { faExclamationTriangle } from "@far"
import { notify } from "@kyvg/vue3-notification"
import { ctrans } from "@/Composables/useTrans"
import ModalConfirmationDelete from "@/Components/Utils/ModalConfirmationDelete.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faUndoAlt, faTrashAlt } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"

library.add(faUndoAlt, faExclamationTriangle)

defineProps<{
    data: TableTS,
    tab?: string
}>()

const confirm = useConfirm()
const deletingId = ref<number | null>(null)
const isPlatformShow = computed(() => route().current() === "grp.dashboard.platforms.show")

function customerSalesChannelRoute(customerSalesChannel: CustomerSalesChannel) {
    const current = route().current()

    if (current === "grp.org.shops.show.crm.platforms.show") {
        return route(
            "grp.org.shops.show.crm.platforms.show.customer_sales_channels.show",
            [
                (route().params as RouteParams).organisation,
                (route().params as RouteParams).shop,
                (route().params as RouteParams).platform,
                customerSalesChannel.slug
            ]
        )
    }

    return route(
        "grp.org.shops.show.crm.customers.show.customer_sales_channels.show",
        [
            (route().params as RouteParams).organisation,
            (route().params as RouteParams).shop,
            (route().params as RouteParams).customer,
            customerSalesChannel.slug
        ]
    )
}

function customerRoute(customerSalesChannel: CustomerSalesChannel) {
    return route(
        "grp.org.shops.show.crm.customers.show",
        [
            (route().params as RouteParams).organisation,
            (route().params as RouteParams).shop,
            customerSalesChannel.customer_slug
        ]
    )
}

function portfoliosRoute(customerSalesChannel: CustomerSalesChannel) {
    const current = route().current()

    if (current === "grp.org.shops.show.crm.platforms.show") {
        return route(
            "grp.org.shops.show.crm.customers.show.customer_sales_channels.show.portfolios.index",
            [
                (route().params as RouteParams).organisation,
                (route().params as RouteParams).shop,
                customerSalesChannel.customer_slug,
                customerSalesChannel.slug
            ]
        )
    }

    return route(
        "grp.org.shops.show.crm.customers.show.customer_sales_channels.show.portfolios.index",
        [
            (route().params as RouteParams).organisation,
            (route().params as RouteParams).shop,
            (route().params as RouteParams).customer,
            customerSalesChannel.slug
        ]
    )
}

function clientsRoute(customerSalesChannel: CustomerSalesChannel) {
    const current = route().current()

    if (current === "grp.org.shops.show.crm.platforms.show") {
        return ""
    }

    return route(
        "grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.index",
        [
            (route().params as RouteParams).organisation,
            (route().params as RouteParams).shop,
            (route().params as RouteParams).customer,
            customerSalesChannel.slug
        ]
    )
}

function ordersRoute(customerSalesChannel: CustomerSalesChannel) {
    const current = route().current()

    if (current === "grp.org.shops.show.crm.platforms.show") {
        return ""
    }

    return route(
        "grp.org.shops.show.crm.customers.show.customer_sales_channels.show.orders.index",
        [
            (route().params as RouteParams).organisation,
            (route().params as RouteParams).shop,
            (route().params as RouteParams).customer,
            customerSalesChannel.slug
        ]
    )
}

function confirmDelete(event: MouseEvent, customerSalesChannel: CustomerSalesChannel) {
    confirm.require({
        target: event.currentTarget as HTMLElement,
        message: ctrans("Are you sure to delete this channel?"),
        icon: "pi pi-exclamation-triangle",
        acceptLabel: ctrans("Delete"),
        rejectLabel: ctrans("Cancel"),
        acceptClass: "p-button-danger",
        rejectClass: "p-button-text",
        accept: () => {
            deletingId.value = customerSalesChannel.id

            router.delete(
                route("grp.models.customer_sales_channel.delete", {
                    customerSalesChannel: customerSalesChannel.id
                    }
                ), {
                    preserveScroll: true,
                    onFinish: () => {
                        deletingId.value = null
                    },
                    onError: (errors) => {
                        console.error("Delete failed:", errors)
                        notify({
                            title: ctrans("Failed to delete"),
                            text: "error",
                            type: "error"
                        })
                    }
                }
            )
        }
    })
}
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(name)="{ item: customerSalesChannel }">
            <div class="flex items-center gap-2">
                <img v-tooltip="customerSalesChannel.platform_name" :src="customerSalesChannel.platform_image" :alt="customerSalesChannel.platform_name" class="w-6 h-6" loading="lazy" decoding="async"/>
                <Link v-if="!isPlatformShow" :href="(customerSalesChannelRoute(customerSalesChannel) as string)" class="primaryLink">
                    {{ customerSalesChannel.name || customerSalesChannel.reference }}
                </Link>
                <span v-else>{{ customerSalesChannel.name || customerSalesChannel.reference }}</span>
            </div>
        </template>

        <template #cell(customer_company_name)="{ item: customerSalesChannel }">
            <div class="flex items-center gap-2">
                <Link v-if="!isPlatformShow" :href="(customerRoute(customerSalesChannel) as string)" class="primaryLink">
                    {{ customerSalesChannel.customer_company_name }}
                </Link>
                <span v-else>{{ customerSalesChannel.customer_company_name }}</span>
            </div>
        </template>

        <template #cell(platform_status)="{ item }">
            <template v-if="item.status==='open'">
                <template v-if="item.platform_code=='manual'">
                    <FontAwesomeIcon v-tooltip="ctrans('Manual/Api channel active')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                </template>
                <template v-else>
                    <FontAwesomeIcon v-if="item.can_connect_to_platform" v-tooltip="ctrans('App installed ok')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-else v-tooltip="ctrans('Broken channel delete it and create new one')" icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-if="item.exist_in_platform" v-tooltip="ctrans('Exist in platform')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-else v-tooltip="ctrans('Exist in platform')" icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-if="item.platform_status" v-tooltip="ctrans('Platform status')" icon="fal fa-check" class="text-green-500" fixed-width aria-hidden="true" />
                    <FontAwesomeIcon v-else v-tooltip="ctrans('Platform status')" icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    <template v-if="item.connection_failure">
                        <FontAwesomeIcon v-tooltip="item.connection_failure" :icon="item.is_blocked ? 'fal fa-ban' : 'fal fa-unlink'" :class="item.is_blocked ? 'text-orange-500' : 'text-gray-400'" fixed-width aria-hidden="true" />
                        <span class="sr-only">{{ item.connection_failure }}</span>
                    </template>
                    <template v-if="item.stock_management_off">
                        <FontAwesomeIcon v-tooltip="ctrans('Stock management is switched off in the store, it ignores the stock we send')" icon="far fa-exclamation-triangle" class="text-amber-500" fixed-width aria-hidden="true" />
                        <span class="sr-only">{{ ctrans('Stock management is switched off in the store, it ignores the stock we send') }}</span>
                    </template>
                </template>
            </template>
            <template v-else>
                {{ item.status }}
            </template>
        </template>

        <template #cell(number_portfolios)="{ item: customerSalesChannel }">
            <Link v-if="!isPlatformShow" :href="(portfoliosRoute(customerSalesChannel) as string)" class="secondaryLink">
                <span v-if="customerSalesChannel.platform_type=='manual'">
                    {{ customerSalesChannel.number_portfolios }}
                </span>
                <template v-else>
                    <span v-if="customerSalesChannel.number_portfolio_broken === 0 && customerSalesChannel.number_portfolios === 0">
                        {{ customerSalesChannel.number_portfolios }}
                    </span>
                    <span v-else-if="customerSalesChannel.number_portfolio_broken === customerSalesChannel.number_portfolios" class="text-red-500">
                        {{ customerSalesChannel.number_portfolio_broken }}
                    </span>
                    <span v-else>
                        <span class="text-red-500">{{ customerSalesChannel.number_portfolio_broken }}</span>/{{ customerSalesChannel.number_portfolios }}
                    </span>
                </template>
            </Link>
            <template v-else>
                <span v-if="customerSalesChannel.platform_type=='manual'">
                    {{ customerSalesChannel.number_portfolios }}
                </span>
                <template v-else>
                    <span v-if="customerSalesChannel.number_portfolio_broken === 0 && customerSalesChannel.number_portfolios === 0">
                        {{ customerSalesChannel.number_portfolios }}
                    </span>
                    <span v-else-if="customerSalesChannel.number_portfolio_broken === customerSalesChannel.number_portfolios" class="text-red-500">
                        {{ customerSalesChannel.number_portfolio_broken }}
                    </span>
                    <span v-else>
                        <span class="text-red-500">{{ customerSalesChannel.number_portfolio_broken }}</span>/{{ customerSalesChannel.number_portfolios }}
                    </span>
                </template>
            </template>
        </template>

        <template #cell(number_clients)="{ item: customerSalesChannel }">
            <Link v-if="!isPlatformShow" :href="(clientsRoute(customerSalesChannel) as string)" class="secondaryLink">
                {{ customerSalesChannel.number_clients }}
            </Link>
            <span v-else>{{ customerSalesChannel.number_clients }}</span>
        </template>

        <template #cell(number_orders)="{ item: customerSalesChannel }">
            <Link v-if="!isPlatformShow" :href="(ordersRoute(customerSalesChannel) as string)" class="secondaryLink">
                {{ customerSalesChannel.number_orders }}
            </Link>
            <span v-else>{{ customerSalesChannel.number_orders }}</span>
        </template>

        <template #cell(action)="{ item }">
            <div v-if="item.status=='open'" class="space-y-1">
                <ModalConfirmationDelete
                    v-if="item.platform_type === 'shopify' && item.can_connect_to_platform && !item.platform_status"
                    :routeDelete="{
                        name: 'grp.models.customer_sales_channel.shopify_reset',
                        parameters: {
                            customerSalesChannel: item.id,
                        },
                        method: 'patch'
                    }"
                >
                    <template #default="{ isOpenModal, changeModel }">
                        <Button @click.stop="changeModel" :label="ctrans('Reset channel')" type="negative" icon="fal fa-undo-alt"></Button>
                    </template>
                </ModalConfirmationDelete>

                <Button type="negative" :label="ctrans('Delete')" :icon="faTrashAlt" @click="(event) => confirmDelete(event, item)" />
            </div>
        </template>
    </Table>

    <ConfirmPopup>
        <template #icon>
            <FontAwesomeIcon :icon="faExclamationTriangle" class="text-yellow-500" fixed-width/>
        </template>
    </ConfirmPopup>
</template>

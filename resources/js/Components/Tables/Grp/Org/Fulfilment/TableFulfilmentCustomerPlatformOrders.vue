<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import Table from '@/Components/Table/Table.vue'
import AuraOrderEmailMark from "@/Components/Pallet/AuraOrderEmailMark.vue"
import type { Table as TableTS } from "@/types/Table"

defineProps<{
    data: TableTS,
}>()

function orderRoute(order: {}) {
    switch (route().current()) {
         case "grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.orders.index":
            return route(
               "grp.org.fulfilments.show.crm.customers.show.customer_sales_channels.show.orders.show",
                [route().params["organisation"], route().params["fulfilment"], route().params["fulfilmentCustomer"], route().params["customerSalesChannel"],  order.slug])
    }
}

</script>
<template>
     <Table :resource="data" >
        <template #cell(reference)="{ item: order }">
            <div class="flex items-center gap-1.5">
                <Link :href="orderRoute(order)" class="primaryLink">
                    {{ order["reference"] }}
                </Link>
                <AuraOrderEmailMark v-if="order.from_order_email" />
            </div>
        </template>
    </Table>
</template>

<!--
    * Author: Vika Aqordi
    * Created on: 2026-12-17 13:17
    * Github: https://github.com/aqordeon
    * Copyright: 2026
-->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import { inject } from "vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faHourglassHalf, faCheckCircle, faTimesCircle } from "@fal"
import Table from "@/Components/Table/Table.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"

defineProps<{
    data: {}
    tab?: string
}>()

const locale = inject("locale", aikuLocaleStructure)

const stateIcon: Record<string, { icon: any, class: string }> = {
    in_review: { icon: faHourglassHalf, class: "text-amber-500" },
    settled: { icon: faCheckCircle, class: "text-green-600" },
    rejected: { icon: faTimesCircle, class: "text-red-500" },
}
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(state)="{ item }">
            <FontAwesomeIcon v-tooltip="item.state_label" :icon="stateIcon[item.state]?.icon" :class="stateIcon[item.state]?.class" fixed-width aria-hidden="true" />
        </template>
        <template #cell(reference)="{ item }">
            <Link :href="route('grp.org.shops.show.claims.show', { organisation: item.organisation_slug, shop: item.shop_slug, customerClaim: item.ulid })" class="primaryLink whitespace-nowrap">
                {{ item.reference }}
            </Link>
        </template>
        <template #cell(customer_name)="{ item }">
            <Link v-if="item.customer_slug" :href="route('grp.org.shops.show.crm.customers.show', { organisation: item.organisation_slug, shop: item.shop_slug, customer: item.customer_slug })" class="secondaryLink">
                {{ item.customer_name }}
            </Link>
        </template>
        <template #cell(order_reference)="{ item }">
            <Link v-if="item.order_slug" :href="route('grp.org.shops.show.ordering.orders.show', { organisation: item.organisation_slug, shop: item.shop_slug, order: item.order_slug })" class="secondaryLink whitespace-nowrap">
                {{ item.order_reference }}
            </Link>
        </template>
        <template #cell(shop_code)="{ item }">
            <span class="whitespace-nowrap">{{ item.shop_code }}</span>
        </template>
        <template #cell(code)="{ item }">
            <span class="whitespace-nowrap">{{ item.code }}</span>
        </template>
        <template #cell(sko_codes)="{ item }">
            <span class="whitespace-nowrap">{{ item.sko_codes }}</span>
        </template>
        <template #cell(quantity)="{ item }">
            {{ locale.number(item.quantity) }}
        </template>
    </Table>
</template>

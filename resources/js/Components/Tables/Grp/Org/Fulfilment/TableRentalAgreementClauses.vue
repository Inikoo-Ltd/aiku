<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 19 Jun 2024 15:34:14 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2024, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import Table from '@/Components/Table/Table.vue'
import Tag from '@/Components/Tag.vue';
import { useLocaleStore } from '@/Stores/locale'


const locale = useLocaleStore()

defineProps<{
    data: object
    tab?: string,
}>()
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(asset_code)="{ item: item }">
            <span class="whitespace-nowrap">{{ item["asset_code"] }}</span>
        </template>
        <template #cell(percentage_off)="{ item: item }">
           <Tag :label="item.percentage_off"/>
        </template>
        <template #cell(agreed_price)="{ item: item }">
            {{ locale.currencyFormat(item.currency_code, item.agreed_price) }}
        </template>
    </Table>
</template>

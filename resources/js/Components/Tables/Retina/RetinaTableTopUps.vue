<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Thu, 06 Feb 2025 21:46:44 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2025, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import Table from "@/Components/Table/Table.vue"
import { inject } from "vue"
import Button from "@/Components/Elements/Buttons/Button.vue";
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import { library } from "@fortawesome/fontawesome-svg-core"
import { ctrans } from "@/Composables/useTrans"
library.add(faCheck, faTimes)


const props = defineProps<{
    data: {}
    tab?: string
}>()

const openSingleTopUpReceipt = (topupSlug: string) => {
    const url = route('retina.top_up.single_top_up_pdf.export', {
        topUp: topupSlug
    });
    window.open(url, '_blank')
}

const locale = inject('locale', {})
</script>

<template>
    <Table :resource="data" :name="tab" class="mt-5">
        <template #cell(amount)="{ item }">
            {{ locale.currencyFormat(item.currency_code, item.amount) }}
        </template>

        <template #cell(status)="{ item }">
            <FontAwesomeIcon v-if="item.status === 'success'" v-tooltip="ctrans('Success')" icon="fal fa-check"
                class="text-green-500" fixed-width aria-hidden="true" />
            <FontAwesomeIcon v-if="item.status === 'fail'" v-tooltip="ctrans('Failed')" icon="fal fa-times"
                class="text-red-500" fixed-width aria-hidden="true" />
        </template>
        <template #cell(action)="{ item }">
            <Button v-if="item.status === 'success'" v-tooltip="ctrans('Download Receipt')" class="rounded-md" type="tertiary" v-on:click="openSingleTopUpReceipt(item.reference)" >
                <FontAwesomeIcon icon="fas fa-file-pdf" class="text-red-500" fixed-width aria-hidden="true" /> 
            </Button>
        </template>
    </Table>
</template>

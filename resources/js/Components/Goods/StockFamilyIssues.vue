<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 18 Dec 2026 23:00:00 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { Link } from "@inertiajs/vue3"
import { inject, ref } from "vue"
import Table from "@/Components/Table/Table.vue"
import SegmentedToggle from "@/Components/Utils/SegmentedToggle.vue"
import TableStockCustomerClaims from "@/Components/Tables/Grp/Org/CRM/TableStockCustomerClaims.vue"
import { aikuLocaleStructure } from "@/Composables/useLocaleStructure"
import { ctrans } from "@/Composables/useTrans"

defineProps<{
    data: {}
    bySko?: {}
    tab?: string
}>()

const locale = inject("locale", aikuLocaleStructure)

const view = ref<"by_sko" | "claims">("by_sko")
const viewOptions = [
    { label: ctrans("By SKO"), value: "by_sko" as const },
    { label: ctrans("Claims"), value: "claims" as const },
]
</script>

<template>
    <div>
        <div class="px-4 pt-4">
            <SegmentedToggle v-model="view" :options="viewOptions" :aria-label="ctrans('Issues')" />
        </div>
        <Table v-if="view === 'by_sko'" :resource="bySko" name="feedbacks_by_sko" class="mt-5">
            <template #cell(code)="{ item }">
                <Link :href="route('grp.goods.stocks.show', { stock: item.slug, tab: 'feedbacks' })" class="primaryLink whitespace-nowrap">
                    {{ item.code }}
                </Link>
            </template>
            <template #cell(claims)="{ item }">
                {{ locale.number(item.claims) }}
            </template>
        </Table>
        <TableStockCustomerClaims v-else :data="data" :tab="tab" />
    </div>
</template>

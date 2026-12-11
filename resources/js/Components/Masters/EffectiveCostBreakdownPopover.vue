<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { defineAsyncComponent, ref } from "vue"
import HoverPopover from "@/Components/Utils/HoverPopover.vue"
import EffectiveCostBreakdown, { type CostFixTask } from "@/Components/Masters/EffectiveCostBreakdown.vue"

const StaffTaskDialog = defineAsyncComponent(() => import("@/Components/Tasks/StaffTaskDialog.vue"))

defineProps<{
    breakdown: { flagged: boolean, above_price?: boolean, trade_units: any[] } | null
    rate: number | null
    currencyCode: string
    price: number | string | null
    productCode?: string
}>()

const popover = ref<InstanceType<typeof HoverPopover> | null>(null)
const taskDialog = ref<CostFixTask | null>(null)
const onAskToFix = (task: CostFixTask) => {
    taskDialog.value = task
    popover.value?.hide()
}
</script>

<template>
    <span>
        <HoverPopover
            ref="popover"
            :enabled="Boolean(breakdown)"
            :class="breakdown ? '[&_span]:underline [&_span]:decoration-dotted [&_span]:decoration-gray-400 [&_span]:underline-offset-2' : ''"
        >
            <slot />
            <template #content>
                <EffectiveCostBreakdown
                    :breakdown="breakdown"
                    :rate="rate"
                    :currency-code="currencyCode"
                    :price="price"
                    :product-code="productCode"
                    @ask-to-fix="onAskToFix"
                />
            </template>
        </HoverPopover>

        <StaffTaskDialog
            v-if="taskDialog"
            :is-open="Boolean(taskDialog)"
            :subject="taskDialog.subject"
            :description="taskDialog.description"
            :department="taskDialog.department"
            :assignee="taskDialog.assignee"
            model-type="OrgStock"
            :model-id="taskDialog.orgStockId"
            @close="taskDialog = null"
            @created="taskDialog = null"
        />
    </span>
</template>

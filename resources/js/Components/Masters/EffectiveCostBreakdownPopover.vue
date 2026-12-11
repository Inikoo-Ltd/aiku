<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Fri, 11 Dec 2026 Malaysia Time, Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->


<script setup lang="ts">
import { defineAsyncComponent, onBeforeUnmount, ref } from "vue"
import Popover from "primevue/popover"
import EffectiveCostBreakdown, { type CostFixTask } from "@/Components/Masters/EffectiveCostBreakdown.vue"

const StaffTaskDialog = defineAsyncComponent(() => import("@/Components/Tasks/StaffTaskDialog.vue"))

defineProps<{
    breakdown: { flagged: boolean, above_price?: boolean, trade_units: any[] } | null
    rate: number | null
    currencyCode: string
    price: number | string | null
    productCode?: string
}>()

const taskDialog = ref<CostFixTask | null>(null)
const onAskToFix = (task: CostFixTask) => {
    taskDialog.value = task
    _popover.value?.hide()
}

const _popover = ref()
const _trigger = ref<HTMLElement | null>(null)
// Opens after the mouse rests on the cost, so passing over the column does not flash it; a click pins it open for its buttons
const OPEN_DELAY_IN_MS = 1000
const HIDE_DELAY_IN_MS = 300
const isPinned = ref(false)
let openTimeout: ReturnType<typeof setTimeout> | undefined
let hideTimeout: ReturnType<typeof setTimeout> | undefined

const clearTimers = () => {
    clearTimeout(openTimeout)
    clearTimeout(hideTimeout)
}
const show = () => {
    if (!_popover.value?.visible) {
        _popover.value?.show({ currentTarget: _trigger.value }, _trigger.value)
    }
}
const onTriggerEnter = () => {
    clearTimers()
    openTimeout = setTimeout(show, OPEN_DELAY_IN_MS)
}
const scheduleHide = () => {
    clearTimers()
    if (!isPinned.value) {
        hideTimeout = setTimeout(() => _popover.value?.hide(), HIDE_DELAY_IN_MS)
    }
}
const onTriggerClick = () => {
    clearTimers()
    if (isPinned.value) {
        _popover.value?.hide()
        return
    }
    isPinned.value = true
    show()
}
const onPopoverHide = () => {
    clearTimers()
    isPinned.value = false
}

onBeforeUnmount(clearTimers)
</script>

<template>
    <span
        ref="_trigger"
        :class="breakdown ? 'cursor-pointer [&_span]:underline [&_span]:decoration-dotted [&_span]:decoration-gray-400 [&_span]:underline-offset-2' : ''"
        :role="breakdown ? 'button' : undefined"
        :tabindex="breakdown ? 0 : undefined"
        @mouseenter="breakdown && onTriggerEnter()"
        @mouseleave="breakdown && scheduleHide()"
        @click="breakdown && onTriggerClick()"
        @keydown.enter="breakdown && onTriggerClick()"
    >
        <slot />

        <Popover v-if="breakdown" ref="_popover" class="max-w-[95vw]" @hide="onPopoverHide">
            <div @mouseenter="clearTimers" @mouseleave="scheduleHide">
                <EffectiveCostBreakdown
                    :breakdown="breakdown"
                    :rate="rate"
                    :currency-code="currencyCode"
                    :price="price"
                    :product-code="productCode"
                    @ask-to-fix="onAskToFix"
                />
            </div>
        </Popover>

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

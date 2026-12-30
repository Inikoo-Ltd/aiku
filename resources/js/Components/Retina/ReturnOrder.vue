<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import Checkbox from "@/Components/Pure/Checkbox.vue"
import InputNumber from "@/Components/Pure/InputNumber.vue"
import type { InputNumberInputEvent } from "@/Composables/numberInputValue"
import Textarea from "@/Components/Pure/Textarea.vue"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { ctrans } from "@/Composables/useTrans"
import { useFormatTime } from "@/Composables/useFormatTime"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faUndoAlt, faShippingFast, faCheck, faTimes } from "@fal"

library.add(faUndoAlt, faShippingFast, faCheck, faTimes)

interface Line {
    transaction_id: number
    code: string | null
    name: string | null
    returnable: number
}

interface CustomerReturn {
    reference: string
    state: string
    label: string
    reason: string | null
    created_at: string | null
    address: string
}

interface CustomerReturnForm {
    order_id: number
    window_days: number
    last_day: string
    can_return: boolean
    lines: Line[]
    returns: CustomerReturn[]
}

const props = defineProps<{ customerReturn: CustomerReturnForm }>()

const visible = ref(false)
const wholeOrder = ref(false)
const picked = ref<Record<number, { checked: boolean, quantity: number }>>({})
const reason = ref("")
const sending = ref(false)
const errors = ref<Record<string, string>>({})

const resetPicked = () => {
    picked.value = Object.fromEntries(props.customerReturn.lines.map((line) => [line.transaction_id, { checked: false, quantity: line.returnable }]))
}
resetPicked()
watch(() => props.customerReturn.lines, resetPicked)

const quantities = computed(() => Object.fromEntries(props.customerReturn.lines
    .filter((line) => wholeOrder.value || picked.value[line.transaction_id]?.checked)
    .map((line) => [line.transaction_id, wholeOrder.value ? line.returnable : picked.value[line.transaction_id].quantity || 0])
    .filter(([, quantity]) => quantity > 0)))

const canSend = computed(() => Object.keys(quantities.value).length > 0 && reason.value.trim().length >= 3 && !sending.value)

const send = () => {
    errors.value = {}
    sending.value = true
    router.post(route("retina.models.order.customer_return.store", { order: props.customerReturn.order_id }), {
        quantities: quantities.value,
        reason: reason.value.trim(),
    }, {
        preserveScroll: true,
        onError: (formErrors) => {
            errors.value = Object.fromEntries(Object.entries(formErrors).map(([key, message]) => [key.startsWith("quantities") ? "quantities" : key, String(message)]))
        },
        onSuccess: () => {
            wholeOrder.value = false
            reason.value = ""
        },
        onFinish: () => {
            sending.value = false
        },
    })
}
</script>

<template>
    <div>
        <Button type="tertiary" icon="fal fa-undo-alt" :label="ctrans('Return order')" @click="visible = true" />
        <Dialog v-model:visible="visible" modal :header="ctrans('Return order')" :style="{ width: '36rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
            <div class="space-y-4 text-sm text-gray-800">
                <div v-for="customerReturn in customerReturn.returns" :key="customerReturn.reference" class="space-y-2 rounded border bg-gray-50 p-3">
                    <p class="font-semibold">
                        <FontAwesomeIcon :icon="customerReturn.state === 'expected' ? faShippingFast : faCheck" :class="customerReturn.state === 'expected' ? 'text-amber-500' : 'text-green-600'" fixed-width aria-hidden="true" />
                        {{ ctrans("Return :reference", { reference: customerReturn.reference }) }} · {{ customerReturn.label }}
                    </p>
                    <template v-if="customerReturn.state === 'expected'">
                        <p class="text-xs text-gray-600">{{ ctrans("Send the products back at your own cost to this address and write :reference on the parcel:", { reference: customerReturn.reference }) }}</p>
                        <p class="whitespace-pre-line rounded border bg-white p-2 text-xs">{{ customerReturn.address }}</p>
                    </template>
                    <p v-if="customerReturn.reason" class="whitespace-pre-line text-xs text-gray-500">{{ customerReturn.reason }}</p>
                </div>

                <template v-if="customerReturn.can_return">
                    <p class="text-xs text-gray-600">
                        {{ ctrans("Choose what you want to send back. You pay the shipping. Returns are accepted until :date.", { date: useFormatTime(customerReturn.last_day) }) }}
                    </p>

                    <label class="flex cursor-pointer items-center gap-2 rounded border bg-gray-50 p-2 text-xs">
                        <Checkbox v-model="wholeOrder" binary :input-id="`return-${customerReturn.order_id}-whole`" />
                        <span class="font-semibold">{{ ctrans("Return the whole order") }}</span>
                    </label>

                    <div v-if="!wholeOrder">
                        <div v-for="line in customerReturn.lines" :key="line.transaction_id" class="flex items-center gap-2 border-t py-2 first:border-t-0">
                            <label class="flex flex-1 cursor-pointer items-start gap-2">
                                <Checkbox v-model="picked[line.transaction_id].checked" binary :input-id="`return-${customerReturn.order_id}-${line.transaction_id}`" />
                                <span class="text-xs">{{ line.name || line.code }} <span class="whitespace-nowrap text-gray-400">{{ line.code }}</span></span>
                            </label>
                            <InputNumber
                                v-if="picked[line.transaction_id].checked"
                                v-model="picked[line.transaction_id].quantity"
                                @input="(event: InputNumberInputEvent) => (picked[line.transaction_id].quantity = typeof event.value === 'number' ? event.value : 0)"
                                :min="1"
                                :max="line.returnable"
                                show-buttons
                                button-layout="horizontal"
                                size="small"
                                :input-style="{ width: '3.5rem', textAlign: 'center' }"
                                :aria-label="ctrans('Quantity')"
                            />
                            <span class="w-14 whitespace-nowrap text-right text-xs text-gray-400">{{ ctrans("of :quantity", { quantity: line.returnable }) }}</span>
                        </div>
                    </div>
                    <ul v-else class="list-disc pl-5 text-xs text-gray-600">
                        <li v-for="line in customerReturn.lines" :key="line.transaction_id">{{ line.name || line.code }} × {{ line.returnable }}</li>
                    </ul>
                    <p v-if="errors.quantities" class="text-xs text-red-500">{{ errors.quantities }}</p>

                    <div>
                        <label :for="`return-${customerReturn.order_id}-reason`" class="mb-1 block text-xs text-gray-600">{{ ctrans("Why are you returning these products?") }} <span class="text-red-500">*</span></label>
                        <Textarea :id="`return-${customerReturn.order_id}-reason`" v-model="reason" rows="3" auto-resize class="w-full text-sm" maxlength="2000" />
                        <p v-if="errors.reason" class="text-xs text-red-500">{{ errors.reason }}</p>
                    </div>

                    <div class="flex w-full gap-2">
                        <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                            <template #icon><FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" /></template>
                        </Button>
                        <Button type="primary" full :label="ctrans('Send return request')" :disabled="!canSend" :loading="sending" @click="send">
                            <template #icon><FontAwesomeIcon :icon="faUndoAlt" fixed-width aria-hidden="true" /></template>
                        </Button>
                    </div>
                </template>

                <p v-else-if="!customerReturn.returns.length" class="text-xs text-gray-600">{{ ctrans("Returns are accepted for :days days after an order is dispatched.", { days: customerReturn.window_days }) }}</p>
            </div>
        </Dialog>
    </div>
</template>

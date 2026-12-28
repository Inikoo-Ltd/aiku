<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "@/Components/Utils/Dialog.vue"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import Textarea from "primevue/textarea"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { faCheck, faTimes } from "@fal"
import { ctrans } from "@/Composables/useTrans"
import { useLocaleStore } from "@/Stores/locale"
import { routeType } from "@/types/route"

export type OrgStockRevalue = {
    route: routeType
    code: string
    cost_per_sku: number
    quantity: number
    value: number
    currency_code: string
}

const props = defineProps<{
    revalue: OrgStockRevalue
}>()

const visible = defineModel<boolean>("visible", { default: false })
const locale = useLocaleStore()
const fieldFocusClass = "[&.p-focus]:!border-[var(--app-accent)] [&_input:focus]:!border-[var(--app-accent)]"

const costPerSku = ref<number | null>(null)
const note = ref("")
const isSaving = ref(false)
const error = ref<string | null>(null)

watch(visible, (isVisible) => {
    if (isVisible) {
        costPerSku.value = null
        note.value = ""
        error.value = null
    }
})

const money = (amount: number) => locale.currencyFormat(props.revalue.currency_code, amount)
const newValue = computed(() => (costPerSku.value ?? 0) * props.revalue.quantity)
const change = computed(() => newValue.value - props.revalue.value)
const canSubmit = computed(() => !!costPerSku.value && costPerSku.value > 0 && note.value.trim() !== "" && !isSaving.value)

function submit() {
    if (!canSubmit.value) {
        return
    }
    router.post(
        route(props.revalue.route.name, props.revalue.route.parameters),
        { cost_per_sku: costPerSku.value, note: note.value.trim() },
        {
            preserveScroll: true,
            onStart: () => {
                isSaving.value = true
                error.value = null
            },
            onFinish: () => (isSaving.value = false),
            onSuccess: () => (visible.value = false),
            onError: (errors: Record<string, string>) => (error.value = Object.values(errors ?? {})[0] ?? ctrans("Something went wrong")),
        }
    )
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :header="ctrans('Revalue :code', { code: revalue.code })" :style="{ width: '28rem', maxWidth: 'calc(100vw - 2rem)' }" :draggable="false">
        <div class="space-y-4 text-sm">
            <p class="text-gray-600">
                {{ ctrans("Sets what each SKO on hand is worth from now on. No stock moves; the change is booked as a revaluation in the stock history.") }}
            </p>

            <div class="grid grid-cols-2 gap-x-4 gap-y-1 rounded-md bg-gray-50 px-3 py-2">
                <span class="text-gray-500">{{ ctrans("Value per SKO now") }}</span>
                <span class="text-right tabular-nums">{{ locale.currencyFormatUnitCost(revalue.currency_code, revalue.cost_per_sku) }}</span>
                <span class="text-gray-500">{{ ctrans("On hand") }}</span>
                <span class="text-right tabular-nums">{{ locale.number(revalue.quantity) }}</span>
                <span class="text-gray-500">{{ ctrans("Stock value now") }}</span>
                <span class="text-right tabular-nums">{{ money(revalue.value) }}</span>
            </div>

            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("New value per SKO") }} <span class="text-red-500">*</span></span>
                <InputNumber
                    v-model="costPerSku"
                    v-bind="locale.unitCostInputOptions(revalue.currency_code)"
                    :min="0"
                    :class="fieldFocusClass"
                    fluid
                    @input="(event: InputNumberInputEvent) => (costPerSku = typeof event.value === 'number' ? event.value : null)"
                />
            </label>

            <label class="block space-y-1">
                <span class="font-medium text-gray-700">{{ ctrans("Reason") }} <span class="text-red-500">*</span></span>
                <Textarea v-model="note" rows="2" maxlength="255" :class="fieldFocusClass" :placeholder="ctrans('e.g. last invoice cost per box')" fluid autoResize />
            </label>

            <div v-if="costPerSku" class="grid grid-cols-2 gap-x-4 gap-y-1 rounded-md border border-gray-200 px-3 py-2">
                <span class="text-gray-500">{{ ctrans("Stock value after") }}</span>
                <span class="text-right tabular-nums">{{ money(newValue) }}</span>
                <span class="text-gray-500">{{ ctrans("Change") }}</span>
                <span class="text-right font-medium tabular-nums" :class="change < 0 ? 'text-red-600' : 'text-green-600'">{{ change > 0 ? "+" : "" }}{{ money(change) }}</span>
            </div>

            <p v-if="error" class="text-xs text-red-500">{{ error }}</p>
        </div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Cancel')" @click="visible = false">
                    <template #icon>
                        <FontAwesomeIcon :icon="faTimes" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button type="primary" full :label="ctrans('Revalue')" :loading="isSaving" :disabled="!canSubmit" @click="submit">
                    <template #icon>
                        <FontAwesomeIcon :icon="faCheck" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>

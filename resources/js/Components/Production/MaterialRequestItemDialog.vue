<!--
  - Author: Raul Perusquia <raul@inikoo.com>
  - Created: Wed, 02 Dec 2026 Kuala Lumpur, Malaysia
  - Copyright (c) 2026, Raul A Perusquia Flores
  -->

<script setup lang="ts">
import { computed, ref, watch } from "vue"
import { router } from "@inertiajs/vue3"
import Dialog from "primevue/dialog"
import InputNumber, { type InputNumberInputEvent } from "primevue/inputnumber"
import InputText from "primevue/inputtext"
import Select from "primevue/select"
import Checkbox from "primevue/checkbox"
import DatePicker from "primevue/datepicker"
import Button from "@/Components/Elements/Buttons/Button.vue"
import { FontAwesomeIcon } from "@fortawesome/vue-fontawesome"
import { library } from "@fortawesome/fontawesome-svg-core"
import { faCheck, faTimes, faBan, faBolt } from "@fal"
import { ctrans } from "@/Composables/useTrans"

library.add(faCheck, faTimes, faBan, faBolt)

export type EditableRequestItem = {
    id: number
    code: string
    name: string | null
    bring: string
    requested_quantity: number | null
    requested_unit: string | null
    production_drop_point_id: number | null
    is_urgent: boolean
    needed_by: string | null
    note: string | null
    delivered_skos: number
}

const props = defineProps<{
    item: EditableRequestItem | null
    productionId: number
    dropPoints: { id: number, name: string }[]
    units: { value: string, label: string }[]
}>()

const emit = defineEmits<{ close: [] }>()

const quantity = ref<number | null>(null)
const unit = ref("sko")
const dropPointId = ref<number | null>(null)
const isUrgent = ref(false)
const neededBy = ref<Date | null>(null)
const note = ref("")
const errors = ref<Record<string, string>>({})
const isSaving = ref(false)
const confirmCancel = ref(false)

const today = new Date(new Date().setHours(0, 0, 0, 0))
const toLocalIsoDate = (date: Date): string => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`

watch(() => props.item, item => {
    if (!item) return
    quantity.value = item.requested_quantity
    unit.value = item.requested_unit ?? "sko"
    dropPointId.value = item.production_drop_point_id
    isUrgent.value = item.is_urgent
    neededBy.value = item.needed_by ? new Date(`${item.needed_by.slice(0, 10)}T00:00:00`) : null
    note.value = item.note ?? ""
    errors.value = {}
    confirmCancel.value = false
}, { immediate: true })

const canEdit = computed(() => !!props.item?.requested_unit)
const minDate = computed(() => neededBy.value && neededBy.value < today ? neededBy.value : today)

const options = () => ({
    preserveScroll: true,
    onStart: () => {
        isSaving.value = true
        errors.value = {}
    },
    onError: (formErrors: Record<string, string>) => errors.value = formErrors,
    onSuccess: () => emit("close"),
    onFinish: () => isSaving.value = false,
})

function save() {
    if (!props.item) return
    router.patch(route("grp.models.production.material_request_items.update", { production: props.productionId, productionMaterialRequestItem: props.item.id }), {
        requested_quantity: unit.value === "all" ? null : quantity.value,
        requested_unit: unit.value,
        production_drop_point_id: dropPointId.value,
        is_urgent: isUrgent.value,
        needed_by: neededBy.value ? toLocalIsoDate(neededBy.value) : null,
        note: note.value || null,
    }, options())
}

function cancelLine() {
    if (!props.item) return
    if (!confirmCancel.value) {
        confirmCancel.value = true
        return
    }
    router.post(route("grp.models.production.material_request_items.cancel", { production: props.productionId, productionMaterialRequestItem: props.item.id }), {}, options())
}
</script>

<template>
    <Dialog :visible="!!item" modal :header="ctrans('Change :code', { code: item?.code ?? '' })" :style="{ width: '32rem' }" @update:visible="(open: boolean) => { if (!open) emit('close') }">
        <div class="text-xs text-gray-500">{{ item?.name }} · {{ ctrans("Asked: :bring", { bring: item?.bring ?? "" }) }}</div>

        <div v-if="canEdit" class="mt-3 flex flex-col gap-3 text-sm text-gray-700">
            <div>
                <span>{{ ctrans("Bring") }} <span class="text-red-500">*</span></span>
                <div class="mt-1 flex items-center gap-2">
                    <InputNumber
                        v-if="unit !== 'all'"
                        v-model="quantity"
                        :min="0"
                        :maxFractionDigits="3"
                        :placeholder="ctrans('Qty')"
                        :pt="{ pcInputText: { root: { class: '!w-24 !py-1 !text-sm !text-right' } } }"
                        :aria-label="ctrans('Quantity')"
                        @input="(event: InputNumberInputEvent) => (quantity = typeof event.value === 'number' ? event.value : null)" />
                    <Select v-model="unit" :options="units" optionLabel="label" optionValue="value" class="w-40" :disabled="(item?.delivered_skos ?? 0) > 0" :pt="{ label: { class: '!py-1 !text-sm' } }" :aria-label="ctrans('Unit')" />
                </div>
                <div v-if="errors.requested_quantity || errors.requested_unit" class="mt-1 text-xs text-red-600">{{ errors.requested_quantity ?? errors.requested_unit }}</div>
            </div>
            <div>
                <span>{{ ctrans("Drop point") }} <span class="text-red-500">*</span></span>
                <Select v-model="dropPointId" :options="dropPoints" optionLabel="name" optionValue="id" class="mt-1 w-full" :pt="{ label: { class: '!py-1 !text-sm' } }" :aria-label="ctrans('Drop point')" />
                <div v-if="errors.production_drop_point_id" class="mt-1 text-xs text-red-600">{{ errors.production_drop_point_id }}</div>
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <label class="flex items-center gap-1.5" :class="isUrgent ? 'text-amber-700' : 'text-gray-600'">
                    <Checkbox v-model="isUrgent" binary />
                    <FontAwesomeIcon icon="fal fa-bolt" fixed-width aria-hidden="true" />
                    {{ ctrans("Urgent") }}
                </label>
                <DatePicker
                    v-model="neededBy"
                    :minDate="minDate"
                    dateFormat="d M yy"
                    :manualInput="false"
                    showClear
                    :placeholder="ctrans('Needed by')"
                    :pt="{ pcInputText: { root: { class: '!w-32 !py-1 !text-sm' } } }"
                    :aria-label="ctrans('Needed by')" />
            </div>
            <div v-if="errors.needed_by" class="text-xs text-red-600">{{ errors.needed_by }}</div>
            <InputText v-model="note" :placeholder="ctrans('Note (optional)')" maxlength="500" class="w-full !py-1 !text-sm" :aria-label="ctrans('Note')" />
        </div>

        <div class="mt-4 flex items-center gap-3 border-t border-gray-100 pt-3">
            <Button type="tertiary" size="s" :label="confirmCancel ? ctrans('Yes, the warehouse should not bring it') : ctrans('Not needed any more')" :disabled="isSaving || (item?.delivered_skos ?? 0) > 0" @click="cancelLine">
                <template #icon>
                    <FontAwesomeIcon icon="fal fa-ban" class="text-amber-500" fixed-width aria-hidden="true" />
                </template>
            </Button>
            <span v-if="(item?.delivered_skos ?? 0) > 0" class="text-xs text-gray-500">{{ ctrans("Part of it is already brought") }}</span>
        </div>
        <div v-if="errors.item" class="mt-1 text-xs text-red-600">{{ errors.item }}</div>

        <template #footer>
            <div class="flex w-full gap-2">
                <Button type="tertiary" class="shrink-0" :label="ctrans('Close')" @click="emit('close')">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-times" class="text-red-500" fixed-width aria-hidden="true" />
                    </template>
                </Button>
                <Button v-if="canEdit" type="primary" full :label="ctrans('Save and tell the warehouse')" :loading="isSaving" :disabled="!dropPointId || (unit !== 'all' && !(quantity && quantity > 0))" @click="save">
                    <template #icon>
                        <FontAwesomeIcon icon="fal fa-check" fixed-width aria-hidden="true" />
                    </template>
                </Button>
            </div>
        </template>
    </Dialog>
</template>
